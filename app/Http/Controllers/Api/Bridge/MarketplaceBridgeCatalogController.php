<?php

namespace App\Http\Controllers\Api\Bridge;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\BuybackDevice;
use App\Models\DeviceInspection;
use App\Models\OnlineStockReservation;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\TradeIn;
use App\Services\EcommerceCatalogCurationService;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\OnlineStockService;
use App\Services\SecondUnitShowcaseService;
use App\Support\CatalogMerchandisingHelper;
use App\Support\TokoponBridgeSigner;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class MarketplaceBridgeCatalogController extends Controller
{
    private const DEMO_NAME_KEYWORDS = ['LDU', 'LIVE DEMO', 'DEMO UNIT', 'DUMMY', 'DISPLAY UNIT'];

    private const DEMO_CATEGORY_KEYWORDS = ['LDU', 'DEMO', 'DUMMY'];

    private const BUYBACK_EXCLUDED_NAME_KEYWORDS = [
        'ANTI GORES',
        '3D TPG',
        'CASING',
        'CASE ',
        'TEMPERED',
        'CHARGER',
        'KABEL',
        'ADAPTOR',
        'HEADSET',
        'EARPHONE',
        'TWS',
    ];

    private const BUYBACK_EXCLUDED_CAT_KEYWORDS = [
        'ACCESSORIES',
        'AKSESORIS',
        'SPAREPART',
        'ANTI GORES',
        'TEMPERED',
        'CASE',
    ];

    protected EcommerceCatalogCurationService $curationService;

    public function __construct(
        protected OnlineStockService $onlineStockService,
        protected SecondUnitShowcaseService $secondUnitService,
        protected EcommerceCatalogExclusionService $catalogExclusionService,
        ?EcommerceCatalogCurationService $curationService = null
    ) {
        $this->curationService = $curationService ?? app(EcommerceCatalogCurationService::class);
    }

    /**
     * Healthcheck ringan & info Business Unit aktif untuk Tokopon Core.
     */
    public function health(): JsonResponse
    {
        $businessUnits = BusinessUnit::where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (BusinessUnit $bu) => [
                'id' => (int) $bu->id,
                'external_ref' => 'BU-' . $bu->id,
                'code' => (string) $bu->code,
                'name' => (string) $bu->name,
                'mobile_category' => $bu->mobile_category,
                'is_visible_mobile' => (bool) $bu->is_visible_mobile,
            ])
            ->values();

        $warehousesCount = $this->onlineStockService->getOnlineWarehouses(null, 'any')->count();

        return response()->json([
            'success' => true,
            'service' => 'zedpos-1p-bridge',
            'server_time' => now()->toIso8601String(),
            'business_units' => $businessUnits,
            'online_warehouses_count' => $warehousesCount,
            'catalog_curation' => [
                'second_display_mode' => $this->curationService->getSecondDisplayMode(),
            ],
        ]);
    }

    /**
     * Daftar Business Unit & cabang/gudang online untuk titik Pick-Up & O2O Branch QC.
     */
    public function branches(): JsonResponse
    {
        $businessUnits = BusinessUnit::where('is_active', true)
            ->where('is_visible_mobile', true)
            ->orderBy('id')
            ->get()
            ->map(fn (BusinessUnit $bu) => [
                'id' => (int) $bu->id,
                'external_ref' => 'BU-' . $bu->id,
                'code' => (string) $bu->code,
                'name' => (string) $bu->name,
                'mobile_category' => $bu->mobile_category,
                'is_visible_mobile' => (bool) $bu->is_visible_mobile,
            ])
            ->values();

        $warehouses = $this->onlineStockService->getOnlineWarehouses(null, 'any')
            ->load('businessUnit')
            ->map(fn ($w) => array_merge([
                'id' => (int) $w->id,
                'branch_code' => 'WH-' . $w->id,
                'business_unit_id' => (int) $w->business_unit_id,
                'business_unit_ref' => 'BU-' . $w->business_unit_id,
                'business_unit_code' => $w->businessUnit?->code,
                'name' => (string) $w->name,
                'allow_online_delivery' => (bool) $w->allow_online_delivery,
                'allow_store_pickup' => (bool) $w->allow_store_pickup,
                'fulfillment_priority' => (int) ($w->fulfillment_priority ?? 0),
            ], $w->toStorefrontMetadata()))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'business_units' => $businessUnits,
                'warehouses' => $warehouses,
            ],
        ]);
    }

    /**
     * Ekspor bertahap katalog produk 1P (`ProductAccurate`) lengkap dengan ATP Delivery/Pickup.
     */
    public function products(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->query('per_page', 50), 200));
        $buId = $this->resolveBusinessUnitId(
            $request->query('business_unit_id'),
            $request->query('business_unit_ref')
        );
        $condition = strtolower(trim((string) $request->query('condition', 'all')));
        $includeAddons = filter_var($request->query('include_addons', false), FILTER_VALIDATE_BOOLEAN);
        $inStockOnly = filter_var($request->query('in_stock_only', false), FILTER_VALIDATE_BOOLEAN);
        $respectCuration = filter_var($request->query('respect_curation', true), FILTER_VALIDATE_BOOLEAN);
        $updatedSince = $this->parseUpdatedSince($request->query('updated_since'));

        if ($respectCuration) {
            $targetBuIds = $this->curationService->getVisibleBusinessUnitIds($buId !== null ? [$buId] : null);
        } else {
            $activeBuIds = BusinessUnit::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($buId !== null) {
                $targetBuIds = in_array($buId, $activeBuIds, true) ? [$buId] : [];
            } else {
                $targetBuIds = $activeBuIds;
            }
        }

        if (empty($targetBuIds)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'respect_curation' => $respectCuration,
                    'second_display_mode' => $this->curationService->getSecondDisplayMode(),
                    'brand_priority' => CatalogMerchandisingHelper::getBrandPriorityForBu($buId),
                    'server_time' => now()->toIso8601String(),
                ],
            ]);
        }

        $deliveryWhIds = $this->onlineStockService
            ->getOnlineWarehouses($targetBuIds, 'delivery')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $pickupWhIds = $this->onlineStockService
            ->getOnlineWarehouses($targetBuIds, 'pickup')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allOnlineWhIds = array_values(array_unique(array_merge($deliveryWhIds, $pickupWhIds)));

        $query = ProductAccurate::query()
            ->whereIn('business_unit_id', $targetBuIds)
            ->with([
                'businessUnit',
                'media',
                'mediaSource.media',
                'mediaSource.product.media',
                'product.media',
                'productVariants.media',
                'secondProductVariants.media',
            ]);

        $this->catalogExclusionService->applyToProductQuery($query, 'product_accurates');
        $this->curationService->applyDemoUnitGuard($query, 'product_accurates');

        if (!$includeAddons) {
            $this->curationService->applyNonAddonFilter($query, 'product_accurates');
        }

        if ($respectCuration) {
            $this->curationService->applyBusinessUnitCurationFilters($query, $targetBuIds, 'product_accurates');
            $this->curationService->applyPriceAndStockEligibilityFilter(
                $query,
                $allOnlineWhIds,
                $inStockOnly,
                'any',
                'product_accurates'
            );
        }

        if ($updatedSince !== null) {
            $query->where('updated_at', '>=', $updatedSince);
        }

        if (!$respectCuration && $inStockOnly) {
            if (empty($allOnlineWhIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $whPlaceholders = implode(',', array_fill(0, count($allOnlineWhIds), '?'));
                $nowSql = now()->toDateTimeString();
                $variantTypes = [
                    ProductAccurate::class,
                    'App\\Models\\ProductAccurate',
                    'ProductAccurate',
                ];

                $query->where(function (Builder $stockQ) use ($allOnlineWhIds, $whPlaceholders, $nowSql, $variantTypes) {
                    $stockQ->whereRaw(
                        "COALESCE((SELECT SUM(ws.stock) FROM warehouse_stocks ws WHERE ws.variant_id = product_accurates.id AND ws.variant_type IN (?, ?, ?) AND ws.warehouse_id IN ({$whPlaceholders})), 0) > " .
                        "COALESCE((SELECT SUM(osr.qty) FROM online_stock_reservations osr WHERE osr.product_accurate_id = product_accurates.id AND osr.status = 'ACTIVE' AND (osr.expires_at IS NULL OR osr.expires_at > ?)), 0)",
                        array_merge($variantTypes, $allOnlineWhIds, [$nowSql])
                    )->orWhereRaw(
                        "EXISTS (SELECT 1 FROM product_serial_numbers psn WHERE psn.product_accurate_id = product_accurates.id AND psn.status = 'Available' AND psn.sell_price IS NOT NULL AND psn.sell_price > 0 AND psn.warehouse_id IN ({$whPlaceholders}) AND NOT EXISTS (SELECT 1 FROM online_stock_reservations osr2 WHERE osr2.product_serial_number_id = psn.id AND osr2.status = 'ACTIVE' AND (osr2.expires_at IS NULL OR osr2.expires_at > ?)))",
                        array_merge($allOnlineWhIds, [$nowSql])
                    );
                });
            }
        }

        if ($condition === 'second') {
            $secondBuIds = BusinessUnit::whereIn('id', $targetBuIds)
                ->where(function (Builder $q) {
                    $q->whereRaw("UPPER(COALESCE(mobile_category, '')) = 'SECOND'")
                        ->orWhereRaw("UPPER(COALESCE(code, '')) = 'SECOND'")
                        ->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%SECOND%'");
                })
                ->pluck('id')
                ->all();

            $query->where(function (Builder $q) use ($secondBuIds) {
                if (!empty($secondBuIds)) {
                    $q->whereIn('business_unit_id', $secondBuIds);
                }
                $q->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%HP 2ND%'")
                    ->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%SECOND%'")
                    ->orWhereRaw("UPPER(COALESCE(categoryName, '')) LIKE '%SECOND%'");
            });
        } elseif ($condition === 'new') {
            $query->whereRaw("UPPER(COALESCE(name, '')) NOT LIKE '%HP 2ND%'")
                ->whereRaw("UPPER(COALESCE(name, '')) NOT LIKE '%SECOND%'")
                ->whereRaw("UPPER(COALESCE(categoryName, '')) NOT LIKE '%SECOND%'")
                ->whereHas('businessUnit', function (Builder $bq) {
                    $bq->whereRaw("UPPER(COALESCE(mobile_category, '')) != 'SECOND'")
                        ->whereRaw("UPPER(COALESCE(code, '')) != 'SECOND'")
                        ->whereRaw("UPPER(COALESCE(name, '')) NOT LIKE '%SECOND%'");
                });
        }

        $query->orderBy('updated_at')->orderBy('id');

        $paginated = $query->paginate($perPage);
        $pageProducts = $paginated->getCollection();

        $normalIds = [];
        $secondSerializedIds = [];
        foreach ($pageProducts as $product) {
            if ($this->secondUnitService->isSecondProduct($product) && (bool) $product->has_sn) {
                $secondSerializedIds[] = (int) $product->id;
            } else {
                $normalIds[] = (int) $product->id;
            }
        }

        $normalStockMap = !empty($normalIds)
            ? $this->onlineStockService->getBatchAvailableStock($normalIds, $deliveryWhIds, $pickupWhIds)
            : [];

        $secondMetricsMap = !empty($secondSerializedIds)
            ? $this->secondUnitService->getBatchPricedSecondMetrics($secondSerializedIds, $deliveryWhIds, $pickupWhIds)
            : [];

        $formatted = $pageProducts->map(function (ProductAccurate $product) use ($normalStockMap, $secondMetricsMap) {
            $isSecond = $this->secondUnitService->isSecondProduct($product);
            $isSecondSerialized = $isSecond && (bool) $product->has_sn;
            $pid = (int) $product->id;

            if ($isSecondSerialized) {
                $metrics = $secondMetricsMap[$pid] ?? [
                    'min_price' => 0,
                    'max_price' => 0,
                    'delivery_stock' => 0,
                    'pickup_stock_total' => 0,
                    'per_warehouse' => [],
                ];
                $minPrice = (int) round((float) ($metrics['min_price'] ?? 0));
                $maxPrice = (int) round((float) ($metrics['max_price'] ?? 0));
                $price = $minPrice > 0 ? $minPrice : (int) round((float) ($product->base_price ?? 0));
                $deliveryStock = (int) ($metrics['delivery_stock'] ?? 0);
                $pickupStock = (int) ($metrics['pickup_stock_total'] ?? 0);
                $perWh = $metrics['per_warehouse'] ?? [];
            } else {
                $stock = $normalStockMap[$pid] ?? [
                    'delivery_stock' => 0,
                    'pickup_stock_total' => 0,
                    'per_warehouse' => [],
                ];
                $price = (int) round((float) ($product->base_price ?? 0));
                $minPrice = $price;
                $maxPrice = $price;
                $deliveryStock = (int) ($stock['delivery_stock'] ?? 0);
                $pickupStock = (int) ($stock['pickup_stock_total'] ?? 0);
                $perWh = $stock['per_warehouse'] ?? [];
            }

            $perWarehouseStock = [];
            foreach ($perWh as $whId => $qty) {
                $perWarehouseStock[] = [
                    'warehouse_id' => (int) $whId,
                    'branch_code' => 'WH-' . $whId,
                    'qty' => (int) $qty,
                ];
            }

            return [
                'external_product_id' => (string) $product->id,
                'item_no' => $product->item_no,
                'business_unit_id' => (int) $product->business_unit_id,
                'business_unit_ref' => 'BU-' . $product->business_unit_id,
                'business_unit_code' => $product->businessUnit?->code,
                'name' => (string) $product->name,
                'brand' => $product->brandName,
                'category' => $product->categoryName,
                'proyek' => $product->proyek,
                'os' => $product->os,
                'condition' => $isSecond ? 'SECOND' : 'NEW',
                'is_serialized' => (bool) $product->has_sn,
                'is_second_serialized' => $isSecondSerialized,
                'is_addon' => (bool) ($product->is_addon ?? false),
                'is_featured' => (bool) ($product->is_featured ?? false),
                'featured_order' => (int) ($product->featured_order ?? 0),
                'price' => $price,
                'min_unit_price' => $minPrice,
                'max_unit_price' => $maxPrice,
                'stock_atp_delivery' => $deliveryStock,
                'stock_atp_pickup' => $pickupStock,
                'per_warehouse_stock' => $perWarehouseStock,
                'cover_url' => $product->getEffectiveCoverUrl(),
                'image_urls' => $product->getEffectiveImageUrls(),
                'description' => $product->getEffectiveDescription(),
                'specifications' => $product->getEffectiveSpecifications(),
                'updated_at' => $product->updated_at?->toIso8601String(),
            ];
        });

        if (!$respectCuration && $inStockOnly) {
            $formatted = $formatted->filter(
                fn (array $row) => $row['stock_atp_delivery'] > 0 || $row['stock_atp_pickup'] > 0
            )->values();
        } else {
            $formatted = $formatted->values();
        }

        return response()->json([
            'success' => true,
            'data' => $formatted,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'respect_curation' => $respectCuration,
                'second_display_mode' => $this->curationService->getSecondDisplayMode(),
                'brand_priority' => CatalogMerchandisingHelper::getBrandPriorityForBu($buId),
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Ekspor unit Second per-IMEI (`ProductSerialNumber`) lengkap dengan Digital Device Passport 22 titik.
     * IMEI asli TIDAK pernah dikirim — hanya `imei_hash` (SHA-256 + pepper) dan `imei_last4`.
     */
    public function secondUnits(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->query('per_page', 50), 200));
        $buId = $this->resolveBusinessUnitId(
            $request->query('business_unit_id'),
            $request->query('business_unit_ref')
        );
        $warehouseId = is_numeric($request->query('warehouse_id')) ? (int) $request->query('warehouse_id') : null;
        $productAccurateId = is_numeric($request->query('product_accurate_id')) ? (int) $request->query('product_accurate_id') : null;
        $includeUnavailable = filter_var($request->query('include_unavailable', false), FILTER_VALIDATE_BOOLEAN);
        $respectCuration = filter_var($request->query('respect_curation', true), FILTER_VALIDATE_BOOLEAN);
        $updatedSince = $this->parseUpdatedSince($request->query('updated_since'));

        $visibleBuIds = $respectCuration
            ? $this->curationService->getVisibleBusinessUnitIds($buId !== null ? [$buId] : null)
            : BusinessUnit::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($respectCuration && empty($visibleBuIds)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'respect_curation' => $respectCuration,
                    'server_time' => now()->toIso8601String(),
                ],
            ]);
        }

        $onlineWhIds = $this->onlineStockService
            ->getOnlineWarehouses($buId, 'any')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($warehouseId !== null) {
            $onlineWhIds = in_array($warehouseId, $onlineWhIds, true) ? [$warehouseId] : [];
        }

        if (empty($onlineWhIds)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'respect_curation' => $respectCuration,
                    'server_time' => now()->toIso8601String(),
                ],
            ]);
        }

        $reservedSnIds = OnlineStockReservation::query()
            ->active()
            ->whereNotNull('product_serial_number_id')
            ->pluck('product_serial_number_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $snQuery = ProductSerialNumber::query()
            ->pricedForOnline()
            ->whereIn('warehouse_id', $onlineWhIds)
            ->with([
                'warehouse',
                'productAccurate.businessUnit',
                'productAccurate.media',
                'productAccurate.mediaSource.media',
                'productAccurate.product.media',
                'productAccurate.productVariants.media',
                'productAccurate.secondProductVariants.media',
            ]);

        if ($buId !== null) {
            $snQuery->where('business_unit_id', $buId);
        }

        if ($productAccurateId !== null) {
            $snQuery->where('product_accurate_id', $productAccurateId);
        }

        if ($respectCuration) {
            $snQuery->where(function (Builder $q) use ($visibleBuIds) {
                $q->whereNull('product_accurate_id')
                    ->orWhereHas('productAccurate', function (Builder $paQ) use ($visibleBuIds) {
                        $paQ->whereIn('business_unit_id', $visibleBuIds);
                        $this->catalogExclusionService->applyToProductQuery($paQ, 'product_accurates');
                        $this->curationService->applyDemoUnitGuard($paQ, 'product_accurates');
                        $this->curationService->applyNonAddonFilter($paQ, 'product_accurates');
                        $this->curationService->applyBusinessUnitCurationFilters($paQ, $visibleBuIds, 'product_accurates');
                    });
            });
        }

        if (!$includeUnavailable) {
            $snQuery->where('status', 'Available');
            if (!empty($reservedSnIds)) {
                $snQuery->whereNotIn('id', $reservedSnIds);
            }
        }

        if ($updatedSince !== null) {
            $snQuery->where('updated_at', '>=', $updatedSince);
        }

        $snQuery->orderBy('updated_at')->orderBy('id');

        $paginated = $snQuery->paginate($perPage);
        $serialNumbers = $paginated->getCollection();

        if ($serialNumbers->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                    'respect_curation' => $respectCuration,
                    'server_time' => now()->toIso8601String(),
                ],
            ]);
        }

        // Validasi exclusion & demo unit untuk seluruh product_accurate_id pada halaman ini dalam 1 query
        $paIds = $serialNumbers->pluck('product_accurate_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $allowedPaLookup = [];
        if (!empty($paIds)) {
            $allowedPaQuery = ProductAccurate::query()->whereIn('id', $paIds);
            $this->catalogExclusionService->applyToProductQuery($allowedPaQuery, 'product_accurates');
            $this->curationService->applyDemoUnitGuard($allowedPaQuery, 'product_accurates');
            if ($respectCuration) {
                $this->curationService->applyNonAddonFilter($allowedPaQuery, 'product_accurates');
                $this->curationService->applyBusinessUnitCurationFilters($allowedPaQuery, $visibleBuIds, 'product_accurates');
            }
            $allowedPaLookup = array_fill_keys(
                $allowedPaQuery->pluck('id')->map(fn ($id) => (int) $id)->all(),
                true
            );
        }

        // Batch prefetch DeviceInspection & SellPhone berdasarkan IMEI (0 N+1)
        $imeis = $serialNumbers->pluck('serial_number')
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $inspectionsByImei = empty($imeis) ? collect() : DeviceInspection::with([
            'media',
            'inspectable' => fn ($morphTo) => $morphTo->morphWith([
                SellPhone::class => ['media'],
                TradeIn::class => ['media'],
            ]),
        ])
            ->whereIn('imei', $imeis)
            ->orderByDesc('inspected_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn ($row) => strtoupper(trim((string) $row->imei)));

        $sellPhonesByImei = empty($imeis) ? collect() : SellPhone::with('media')
            ->whereIn('imei', $imeis)
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->get()
            ->groupBy(fn ($row) => strtoupper(trim((string) $row->imei)))
            ->map(fn ($group) => $group->first());

        $reservedLookup = array_fill_keys($reservedSnIds, true);

        $data = $serialNumbers
            ->filter(function (ProductSerialNumber $sn) use ($allowedPaLookup) {
                $pa = $sn->productAccurate;
                if ($pa) {
                    if ($this->isDemoProduct($pa)) {
                        return false;
                    }
                    if (!isset($allowedPaLookup[(int) $pa->id])) {
                        return false;
                    }
                }

                return true;
            })
            ->map(function (ProductSerialNumber $sn) use ($inspectionsByImei, $sellPhonesByImei, $reservedLookup) {
                $normImei = strtoupper(trim((string) $sn->serial_number));
                /** @var Collection<int, DeviceInspection>|null $inspectionGroup */
                $inspectionGroup = $inspectionsByImei->get($normImei);
                /** @var DeviceInspection|null $inspection */
                $inspection = $inspectionGroup?->first();
                /** @var SellPhone|null $sellPhone */
                $sellPhone = $sellPhonesByImei->get($normImei);

                $qcProfile = $this->secondUnitService->formatInspectionForCustomer(
                    $inspection,
                    $inspectionGroup,
                    true,
                    $sellPhone
                );

                $isAvailable = strcasecmp((string) $sn->status, 'Available') === 0
                    && !isset($reservedLookup[(int) $sn->id]);

                $mappedStatus = $isAvailable
                    ? 'AVAILABLE'
                    : ((strcasecmp((string) $sn->status, 'Reserved') === 0 || isset($reservedLookup[(int) $sn->id]))
                        ? 'RESERVED'
                        : 'SOLD');

                $pa = $sn->productAccurate;
                $buIdValue = $sn->business_unit_id ?: ($pa?->business_unit_id ?? null);

                return [
                    'external_unit_id' => (string) $sn->id,
                    'unit_code' => 'UNIT-' . $sn->id,
                    'external_product_id' => $pa ? (string) $pa->id : null,
                    'item_no' => $sn->item_no,
                    'business_unit_id' => $buIdValue ? (int) $buIdValue : null,
                    'business_unit_ref' => $buIdValue ? 'BU-' . $buIdValue : null,
                    'product_name' => $pa?->name ?? $sn->item_no,
                    'brand' => $pa?->brandName,
                    'category' => $pa?->categoryName,
                    'proyek' => $pa?->proyek,
                    'imei_hash' => TokoponBridgeSigner::hashImei((string) $sn->serial_number),
                    'imei_last4' => TokoponBridgeSigner::extractImeiLast4((string) $sn->serial_number),
                    'status' => $mappedStatus,
                    'stock_qty' => $isAvailable ? 1 : 0,
                    'price' => (int) round((float) $sn->sell_price),
                    'price_notes' => $sn->price_notes,
                    'warehouse' => $sn->warehouse ? [
                        'id' => (int) $sn->warehouse->id,
                        'branch_code' => 'WH-' . $sn->warehouse->id,
                        'name' => (string) $sn->warehouse->name,
                        'city' => $sn->warehouse->city,
                        'allow_online_delivery' => (bool) $sn->warehouse->allow_online_delivery,
                        'allow_store_pickup' => (bool) $sn->warehouse->allow_store_pickup,
                    ] : null,
                    'qc_verified' => (bool) ($qcProfile['has_qc_report'] ?? false),
                    'qc_score_passed' => (int) ($qcProfile['passed_count'] ?? 0),
                    'qc_score_total' => (int) ($qcProfile['total_items'] ?? 0),
                    'qc_passport' => $qcProfile,
                    'is_featured' => (bool) ($pa?->is_featured ?? false),
                    'featured_order' => (int) ($pa?->featured_order ?? 0),
                    'description' => $pa?->getEffectiveDescription(),
                    'specifications' => $pa?->getEffectiveSpecifications() ?? [],
                    'cover_url' => $pa?->getEffectiveCoverUrl(),
                    'image_urls' => $pa?->getEffectiveImageUrls() ?? [],
                    'updated_at' => $sn->updated_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'respect_curation' => $respectCuration,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Ekspor model referensi harga pasar (`BuybackDevice` + `BuybackTier`) untuk fitur
     * saran harga wajar C2C ala OLX dan CTA "Jual Instan ke Tokopon".
     */
    public function buybackReferenceModels(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->query('per_page', 100), 250));
        $brand = trim((string) $request->query('brand', ''));
        $category = trim((string) $request->query('category', ''));
        $updatedSince = $this->parseUpdatedSince($request->query('updated_since'));

        $query = ProductAccurate::query()
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0);

        $this->applyDemoUnitGuard($query, 'product_accurates');

        foreach (self::BUYBACK_EXCLUDED_NAME_KEYWORDS as $kw) {
            $query->whereRaw("UPPER(COALESCE(product_accurates.name, '')) NOT LIKE ?", ['%' . $kw . '%']);
        }
        foreach (self::BUYBACK_EXCLUDED_CAT_KEYWORDS as $kw) {
            $query->whereRaw("UPPER(COALESCE(product_accurates.categoryName, '')) NOT LIKE ?", ['%' . $kw . '%']);
        }
        $query->where(function (Builder $q) {
            $q->whereNull('proyek')
                ->orWhereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'");
        });

        if ($brand !== '') {
            $query->whereRaw('UPPER(TRIM(COALESCE(brandName, ""))) = ?', [strtoupper($brand)]);
        }
        if ($category !== '') {
            $query->whereRaw('UPPER(TRIM(COALESCE(categoryName, ""))) = ?', [strtoupper($category)]);
        }
        if ($updatedSince !== null) {
            $query->where('updated_at', '>=', $updatedSince);
        }

        $query->orderBy('updated_at')->orderBy('id');

        $paginated = $query->paginate($perPage);

        // Preload seluruh mapping BuybackDevice aktif beserta tier sekali saja (hindari N+1 7 query/SKU)
        $activeMappings = BuybackDevice::with('tier')
            ->where('is_active', true)
            ->get();

        $referencedTiers = [];
        $models = $paginated->getCollection()->map(function (ProductAccurate $pa) use ($activeMappings, &$referencedTiers) {
            $mapping = $this->resolveBuybackMappingInMemory($pa, $activeMappings);
            $tier = $mapping?->tier;
            if ($tier && !isset($referencedTiers[$tier->id])) {
                $referencedTiers[$tier->id] = [
                    'id' => (int) $tier->id,
                    'name' => (string) ($tier->name ?? ('Tier #' . $tier->id)),
                    'rules' => $tier->getRulesByCategory(),
                ];
            }

            $buyPrice = (int) $pa->buy_price;
            $retailBenchmark = (int) round((float) ($pa->custom_sell_price ?: $pa->base_price ?: 0));
            $marketMin = (int) round($buyPrice * 0.95);
            $marketMax = $retailBenchmark > $buyPrice
                ? $retailBenchmark
                : (int) round($buyPrice * 1.2);

            return [
                'external_ref_id' => (string) $pa->id,
                'item_no' => $pa->item_no,
                'brand' => $pa->brandName,
                'category' => $pa->categoryName,
                'proyek' => $pa->proyek,
                'os' => $pa->os,
                'model_name' => (string) $pa->name,
                'instant_buyback_price' => $buyPrice,
                'retail_benchmark_price' => $retailBenchmark,
                'market_price_min' => $marketMin,
                'market_price_max' => $marketMax,
                'buyback_tier_id' => $tier ? (int) $tier->id : null,
                'updated_at' => $pa->updated_at?->toIso8601String(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'models' => $models,
                'tiers' => array_values($referencedTiers),
            ],
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Resolusi mapping BuybackDevice 7 level di memori selaras `BuybackDevice::findByProductAccurate()`.
     */
    protected function resolveBuybackMappingInMemory(ProductAccurate $pa, Collection $mappings): ?BuybackDevice
    {
        $bySku = $mappings->first(fn (BuybackDevice $m) => (int) ($m->product_accurate_id ?? 0) === (int) $pa->id);
        if ($bySku) {
            return $bySku;
        }

        $generic = $mappings->filter(fn (BuybackDevice $m) => empty($m->product_accurate_id));
        $os = (string) ($pa->os ?? '');
        $category = (string) ($pa->categoryName ?? '');
        $brand = (string) ($pa->brandName ?? '');

        $match = fn (?string $mOs, ?string $mCat, ?string $mBrand) => $generic->first(
            fn (BuybackDevice $m) => ($mOs === null ? empty($m->os_name) : strcasecmp((string) $m->os_name, $mOs) === 0)
                && ($mCat === null ? empty($m->category_name) : strcasecmp((string) $m->category_name, $mCat) === 0)
                && ($mBrand === null ? empty($m->brand_name) : strcasecmp((string) $m->brand_name, $mBrand) === 0)
        );

        if ($os !== '' && $category !== '' && $brand !== '' && ($hit = $match($os, $category, $brand))) {
            return $hit;
        }
        if ($category !== '' && $brand !== '' && ($hit = $match(null, $category, $brand))) {
            return $hit;
        }
        if ($os !== '' && $category !== '' && ($hit = $match($os, $category, null))) {
            return $hit;
        }
        if ($category !== '' && ($hit = $match(null, $category, null))) {
            return $hit;
        }
        if ($brand !== '' && ($hit = $match(null, null, $brand))) {
            return $hit;
        }

        return $match(null, null, null);
    }

    protected function resolveBusinessUnitId(mixed $rawBuId, mixed $rawBuRef): ?int
    {
        if (is_numeric($rawBuId) && (int) $rawBuId > 0) {
            return (int) $rawBuId;
        }

        if (is_string($rawBuRef) && preg_match('/^BU-(\d+)$/i', trim($rawBuRef), $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    protected function parseUpdatedSince(mixed $raw): ?Carbon
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($raw));
        } catch (\Throwable) {
            return null;
        }
    }

    protected function applyDemoUnitGuard(Builder $query, string $table = 'product_accurates'): void
    {
        $this->curationService->applyDemoUnitGuard($query, $table);
    }

    protected function isDemoProduct(ProductAccurate $product): bool
    {
        return $this->curationService->isDemoProduct($product);
    }
}
