<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\DeviceInspection;
use App\Models\EcommerceFlashSaleItem;
use App\Models\OnlineStockReservation;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\Warehouse;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\FlashSalePricingService;
use App\Services\OnlineStockService;
use App\Services\SecondUnitShowcaseService;
use App\Services\SettingService;
use App\Support\CatalogMerchandisingHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    protected OnlineStockService $onlineStockService;
    protected SecondUnitShowcaseService $secondUnitService;
    protected EcommerceCatalogExclusionService $catalogExclusionService;
    protected static ?bool $hasFlashSaleTables = null;

    protected const VARIANT_TYPES = [
        ProductAccurate::class,
        'App\\Models\\ProductAccurate',
        'ProductAccurate',
    ];

    public function __construct(
        OnlineStockService $onlineStockService,
        SecondUnitShowcaseService $secondUnitService,
        ?EcommerceCatalogExclusionService $catalogExclusionService = null
    ) {
        $this->onlineStockService = $onlineStockService;
        $this->secondUnitService = $secondUnitService;
        $this->catalogExclusionService = $catalogExclusionService ?? app(EcommerceCatalogExclusionService::class);
    }

    /**
     * Mengambil daftar produk yang tersedia di online store (Mobile App & Web E-Commerce).
     * 100% membaca DB lokal + pengurangan reservasi online aktif (ATP) langsung di SQL agar akurat & < 50ms.
     *
     * Supported query params:
     *   - business_unit_id : int atau CSV/array ("1,2")
     *   - fulfillment_type : delivery | pickup | any (default: any)
     *   - warehouse_id     : int atau CSV/array ("1,3")
     *   - city             : string atau CSV/array ("Banjarmasin,Banjarbaru")
     *   - search           : string (tokenized multi-word search di name, item_no, brand, category, proyek)
     *   - category         : string atau CSV/array (case-insensitive exact match)
     *   - brand            : string atau CSV/array (case-insensitive exact match)
     *   - proyek           : string atau CSV/array ("RESMI,INTER")
     *   - os               : string atau CSV/array ("IOS,ANDROID")
     *   - condition        : new | second
     *   - min_price        : numeric
     *   - max_price        : numeric
     *   - on_flash_sale    : boolean (1/true)
     *   - has_qc_report    : boolean (1/true — khusus unit yang punya laporan QC device_inspections)
     *   - in_stock_only    : boolean (default: true — ATP > 0)
     *   - exclude_addon    : boolean (default: true — kecualikan item is_addon=1)
     *   - sort             : latest | price_asc | price_desc | name_asc | name_desc | stock_desc | best_seller
     *   - per_page         : int (default: 20, max: 50)
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $ctx = $this->resolveWarehouseContext($filters);
        $perPage = max(1, min((int) ($request->query('per_page', $request->query('limit', 20))), 50));

        if ($filters['in_stock_only'] && empty($ctx['filter_warehouse_ids'])) {
            return response()->json([
                'success' => true,
                'message' => 'Tidak ada produk atau gudang online store yang aktif untuk filter ini.',
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'applied_filters' => $this->formatAppliedFilters($filters),
                ],
            ]);
        }

        $query = $this->buildCatalogQuery($ctx, $filters)
            ->with([
                'businessUnit.media',
                'media',
                'mediaSource.media',
                'mediaSource.product.media',
                'product.media',
                'productVariants.media',
                'secondProductVariants.media',
            ]);

        $this->applySorting(
            $query,
            $filters['sort'],
            $ctx['filter_warehouse_ids'],
            $filters['business_unit_ids'][0] ?? null
        );

        $paginated = $query->paginate($perPage);

        $pageProducts = $paginated->getCollection();
        $pageProductIds = $pageProducts->pluck('id')->map(fn($id) => (int) $id)->all();

        $secondSerializedIds = [];
        $normalProductIds = [];
        foreach ($pageProducts as $p) {
            if ($this->isSecondSerializedProduct($p)) {
                $secondSerializedIds[] = (int) $p->id;
            } else {
                $normalProductIds[] = (int) $p->id;
            }
        }

        // Hitung ATP produk reguler & metrik harga/stok unit Second siap jual dalam batch (0 N+1)
        $atpMap = $this->onlineStockService->getBatchAvailableStock(
            $normalProductIds,
            $ctx['delivery_warehouse_ids'],
            $ctx['pickup_warehouse_ids']
        );
        $secondMetricsMap = $this->secondUnitService->getBatchPricedSecondMetrics(
            $secondSerializedIds,
            $ctx['delivery_warehouse_ids'],
            $ctx['pickup_warehouse_ids']
        );

        // Batch query Flash Sale aktif untuk halaman ini (0 N+1)
        $normalPriceMap = [];
        foreach ($pageProducts as $pp) {
            $ppIsSecond = $this->secondUnitService->isSecondProduct($pp) && (bool) $pp->has_sn;
            $normalPriceMap[(int) $pp->id] = $ppIsSecond
                ? (float) ($secondMetricsMap[$pp->id]['min_price'] ?? $pp->base_price ?? 0)
                : (float) ($pp->base_price ?? 0);
        }
        $flashSaleMap = $this->getActiveFlashSaleMap($pageProductIds, $normalPriceMap);

        $selectedWhIds = $filters['warehouse_ids'];
        $fulfillmentType = $filters['fulfillment_type'];
        $filteredWhIds = $ctx['filter_warehouse_ids'];

        $items = $pageProducts->map(function ($product) use ($atpMap, $secondMetricsMap, $flashSaleMap, $fulfillmentType, $selectedWhIds, $filteredWhIds, $filters) {
            $isSecond = $this->secondUnitService->isSecondProduct($product);
            $isSecondSerialized = $isSecond && (bool) $product->has_sn;

            if ($isSecondSerialized) {
                $metrics = $secondMetricsMap[$product->id] ?? [
                    'min_price' => 0.0,
                    'max_price' => 0.0,
                    'has_varied_price' => false,
                    'delivery_stock' => 0,
                    'pickup_stock_total' => 0,
                    'available_warehouse_count' => 0,
                    'per_warehouse' => [],
                ];
            } else {
                $metrics = $atpMap[$product->id] ?? [
                    'delivery_stock' => 0,
                    'pickup_stock_total' => 0,
                    'available_warehouse_count' => 0,
                    'per_warehouse' => [],
                ];
            }

            $deliveryStock = (int) $metrics['delivery_stock'];
            $pickupStockTotal = (int) $metrics['pickup_stock_total'];

            if (!empty($selectedWhIds) || !empty($filters['cities'])) {
                $effectiveStock = 0;
                foreach ($filteredWhIds as $wId) {
                    $effectiveStock += (int) ($metrics['per_warehouse'][$wId] ?? 0);
                }
            } elseif ($fulfillmentType === 'delivery') {
                $effectiveStock = $deliveryStock;
            } elseif ($fulfillmentType === 'pickup') {
                $effectiveStock = $pickupStockTotal;
            } else {
                $effectiveStock = max($deliveryStock, $pickupStockTotal);
            }

            $imageUrl = $this->resolvePrimaryImage($product);
            $flashInfo = $flashSaleMap[$product->id] ?? null;

            $basePrice = $isSecondSerialized
                ? (float) ($metrics['min_price'] ?? 0)
                : (float) $product->base_price;
            $minPrice = $isSecondSerialized ? (float) ($metrics['min_price'] ?? $basePrice) : $basePrice;
            $maxPrice = $isSecondSerialized ? (float) ($metrics['max_price'] ?? $basePrice) : $basePrice;
            $hasVariedPrice = $isSecondSerialized && (bool) ($metrics['has_varied_price'] ?? false);

            $flashPrice = $flashInfo ? (float) $flashInfo['flash_sale_price'] : null;
            $originalPrice = $flashInfo ? (float) $flashInfo['original_price'] : $basePrice;
            $discountPercent = $flashInfo ? (int) $flashInfo['discount_percent'] : 0;

            $displayPrice = $flashPrice ?? $basePrice;
            $priceLabel = ($hasVariedPrice && $flashPrice === null)
                ? 'Mulai dari Rp ' . number_format($minPrice, 0, ',', '.')
                : 'Rp ' . number_format($displayPrice, 0, ',', '.');

            return [
                'id' => $product->id,
                'slug' => $this->makeProductSlug($product),
                'item_no' => $product->item_no,
                'name' => $product->name,
                'category' => $product->categoryName,
                'brand' => $product->brandName,
                'proyek' => $product->proyek,
                'os' => $product->os,
                'condition' => $isSecond ? 'second' : 'new',
                'is_addon' => (bool) $product->is_addon,
                'price' => $basePrice,
                'formatted_price' => 'Rp ' . number_format($basePrice, 0, ',', '.'),
                'min_price' => $minPrice,
                'max_price' => $maxPrice,
                'formatted_min_price' => 'Rp ' . number_format($minPrice, 0, ',', '.'),
                'formatted_max_price' => 'Rp ' . number_format($maxPrice, 0, ',', '.'),
                'has_varied_price' => $hasVariedPrice,
                'price_label' => $priceLabel,
                'is_flash_sale' => $flashInfo !== null,
                'flash_sale_price' => $flashPrice,
                'formatted_flash_sale_price' => $flashPrice !== null ? 'Rp ' . number_format($flashPrice, 0, ',', '.') : null,
                'flash_sale_title' => $flashInfo['flash_sale_title'] ?? null,
                'flash_sale_end_time' => $flashInfo['flash_sale_end_time'] ?? null,
                'flash_sale_seconds_remaining' => $flashInfo['flash_sale_seconds_remaining'] ?? null,
                'flash_sale_available_stock' => $flashInfo['available_quota'] ?? null,
                'flash_sale_stock_percentage' => $flashInfo['stock_percentage'] ?? null,
                'original_price' => $originalPrice,
                'discount_percent' => $discountPercent,
                'stock' => $effectiveStock,
                'stock_delivery' => $deliveryStock,
                'stock_pickup_total' => $pickupStockTotal,
                'available_warehouse_count' => (int) $metrics['available_warehouse_count'],
                'supports_pickup' => $pickupStockTotal > 0,
                'supports_delivery' => $deliveryStock > 0,
                'has_sn' => (bool) $product->has_sn,
                'is_second_unit' => $isSecond,
                'requires_unit_selection' => $isSecondSerialized,
                'is_featured' => (bool) ($product->is_featured ?? false),
                'featured_order' => $product->featured_order !== null ? (int) $product->featured_order : null,
                'image_url' => $imageUrl,
                'business_unit' => $this->formatBusinessUnit($product->businessUnit),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar produk online store berhasil dimuat.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'applied_filters' => $this->formatAppliedFilters($filters),
            ],
        ]);
    }

    /**
     * Endpoint Unified Faceted Filters untuk Sidebar Web E-Commerce & Filter Drawer Mobile App.
     * Mengembalikan seluruh opsi filter beserta jumlah produk (cross-filtered) dan rentang harga dalam 1 request.
     */
    public function filters(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $ctx = $this->resolveWarehouseContext($filters);

        if ($filters['in_stock_only'] && empty($ctx['all_online_warehouse_ids'])) {
            return response()->json([
                'success' => true,
                'message' => 'Opsi filter katalog berhasil dimuat.',
                'data' => [
                    'categories' => [],
                    'brands' => [],
                    'proyeks' => [],
                    'os' => [],
                    'conditions' => [],
                    'warehouses' => [],
                    'cities' => [],
                    'price_range' => ['min' => 0, 'max' => 0],
                    'sort_options' => $this->getSortOptions(),
                ],
            ]);
        }

        // 1. Facet Categories (terapkan semua filter aktif KECUALI category)
        $categories = [];
        if (!$filters['in_stock_only'] || !empty($ctx['filter_warehouse_ids'])) {
            $categories = $this->aggregateStringFacet(
                $this->buildCatalogQuery($ctx, $filters, ['category']),
                'categoryName'
            );
        }

        // 2. Facet Brands (terapkan semua filter aktif KECUALI brand — case-normalized agar APPLE & Apple menyatu)
        $brands = [];
        if (!$filters['in_stock_only'] || !empty($ctx['filter_warehouse_ids'])) {
            $brands = $this->aggregateStringFacet(
                $this->buildCatalogQuery($ctx, $filters, ['brand']),
                'brandName'
            );
            $brands = CatalogMerchandisingHelper::sortBrandFacetsByPriority(
                $brands,
                CatalogMerchandisingHelper::getBrandPriorityForBu($filters['business_unit_ids'][0] ?? null)
            );
        }

        // 3. Facet Proyek / Garansi (RESMI, INTER, ACCESSORIES, dll.)
        $proyeks = [];
        if (!$filters['in_stock_only'] || !empty($ctx['filter_warehouse_ids'])) {
            $proyeks = $this->aggregateStringFacet(
                $this->buildCatalogQuery($ctx, $filters, ['proyek']),
                'proyek'
            );
        }

        // 4. Facet OS (IOS, ANDROID, NON)
        $osList = [];
        if (!$filters['in_stock_only'] || !empty($ctx['filter_warehouse_ids'])) {
            $osList = $this->aggregateStringFacet(
                $this->buildCatalogQuery($ctx, $filters, ['os']),
                'os'
            );
        }

        // 5. Facet Condition (new vs second — terapkan semua filter KECUALI condition)
        $conditions = [];
        if (!$filters['in_stock_only'] || !empty($ctx['filter_warehouse_ids'])) {
            $newCount = (clone $this->buildCatalogQuery($ctx, $filters, ['condition']))
                ->tap(fn($q) => $this->applyConditionFilter($q, 'new'))
                ->count();
            $secondCount = (clone $this->buildCatalogQuery($ctx, $filters, ['condition']))
                ->tap(fn($q) => $this->applyConditionFilter($q, 'second'))
                ->count();

            if ($newCount > 0) {
                $conditions[] = ['value' => 'new', 'label' => 'Baru', 'count' => $newCount];
            }
            if ($secondCount > 0) {
                $conditions[] = ['value' => 'second', 'label' => 'Second / Bekas', 'count' => $secondCount];
            }
        }

        // 6. Facet Price Range (terapkan semua filter aktif KECUALI min_price & max_price)
        $priceRange = ['min' => 0.0, 'max' => 0.0];
        if (!$filters['in_stock_only'] || !empty($ctx['filter_warehouse_ids'])) {
            $basePriceQuery = $this->buildCatalogQuery($ctx, $filters, ['min_price', 'max_price']);
            $secondSerSql = $this->getSecondSerializedSqlCondition('product_accurates');

            $regularRow = (clone $basePriceQuery)
                ->whereRaw("NOT ({$secondSerSql})")
                ->selectRaw('MIN(product_accurates.base_price) as min_price, MAX(product_accurates.base_price) as max_price')
                ->first();

            $secondProductIds = (clone $basePriceQuery)
                ->whereRaw($secondSerSql)
                ->pluck('product_accurates.id')
                ->map(fn($id) => (int) $id)
                ->all();

            $minCandidates = [];
            $maxCandidates = [];
            if ($regularRow && $regularRow->min_price !== null) {
                $minCandidates[] = (float) $regularRow->min_price;
                $maxCandidates[] = (float) $regularRow->max_price;
            }

            if (!empty($secondProductIds) && !empty($ctx['filter_warehouse_ids'])) {
                $secMetrics = $this->secondUnitService->getBatchPricedSecondMetrics(
                    $secondProductIds,
                    $ctx['filter_warehouse_ids'],
                    $ctx['filter_warehouse_ids']
                );
                foreach ($secMetrics as $m) {
                    if (($m['min_price'] ?? 0) > 0) {
                        $minCandidates[] = (float) $m['min_price'];
                        $maxCandidates[] = (float) $m['max_price'];
                    }
                }
            }

            $priceRange = [
                'min' => !empty($minCandidates) ? (float) min($minCandidates) : 0.0,
                'max' => !empty($maxCandidates) ? (float) max($maxCandidates) : 0.0,
            ];
        }

        // 7. Facet Warehouses & Cities (gunakan semua gudang mode fulfillment tanpa filter warehouse_id & city)
        $baseWarehouseFilters = array_merge($filters, ['warehouse_ids' => [], 'cities' => []]);
        $unfilteredWhCtx = $this->resolveWarehouseContext($baseWarehouseFilters);
        $candidateWhIds = $unfilteredWhCtx['filter_warehouse_ids'];

        $warehousesFacet = [];
        $citiesFacet = [];
        if (!empty($candidateWhIds)) {
            // Pisahkan ID produk reguler vs Second ber-SN agar hitungan gudang & kota akurat terhadap rule sell_price > 0
            $matchingQuery = $this->buildCatalogQuery(
                $unfilteredWhCtx,
                $baseWarehouseFilters,
                ['in_stock_only']
            );
            $secondSerSql = $this->getSecondSerializedSqlCondition('product_accurates');

            $matchingNormalIds = (clone $matchingQuery)
                ->whereRaw("NOT ({$secondSerSql})")
                ->pluck('product_accurates.id')
                ->map(fn($id) => (int) $id)
                ->all();

            $matchingSecondIds = (clone $matchingQuery)
                ->whereRaw($secondSerSql)
                ->pluck('product_accurates.id')
                ->map(fn($id) => (int) $id)
                ->all();

            $whProductSet = [];

            if (!empty($matchingNormalIds)) {
                $wsPairs = DB::table('warehouse_stocks as ws')
                    ->whereIn('ws.warehouse_id', $candidateWhIds)
                    ->whereIn('ws.variant_type', self::VARIANT_TYPES)
                    ->where('ws.stock', '>', 0)
                    ->whereIn('ws.variant_id', $matchingNormalIds)
                    ->get(['ws.warehouse_id', 'ws.variant_id']);

                foreach ($wsPairs as $pair) {
                    $whProductSet[(int) $pair->warehouse_id][(int) $pair->variant_id] = true;
                }
            }

            if (!empty($matchingSecondIds)) {
                $secMetrics = $this->secondUnitService->getBatchPricedSecondMetrics(
                    $matchingSecondIds,
                    $candidateWhIds,
                    $candidateWhIds
                );
                foreach ($secMetrics as $pId => $m) {
                    foreach (($m['per_warehouse'] ?? []) as $wId => $cnt) {
                        if ($cnt > 0) {
                            $whProductSet[(int) $wId][(int) $pId] = true;
                        }
                    }
                }
            }

            $cityProductSet = [];
            foreach ($unfilteredWhCtx['mode_warehouses'] as $wh) {
                $cityName = trim((string) ($wh->city ?? ''));
                if ($cityName === '') {
                    continue;
                }
                $key = mb_strtolower($cityName);
                if (!isset($cityProductSet[$key])) {
                    $cityProductSet[$key] = ['name' => $cityName, 'products' => []];
                }
                foreach (($whProductSet[$wh->id] ?? []) as $pId => $flag) {
                    $cityProductSet[$key]['products'][$pId] = true;
                }
            }

            $citiesFacet = [];
            foreach ($cityProductSet as $entry) {
                $cnt = count($entry['products']);
                if ($cnt > 0) {
                    $citiesFacet[] = ['name' => $entry['name'], 'count' => $cnt];
                }
            }
            usort($citiesFacet, fn($a, $b) => strcasecmp($a['name'], $b['name']));

            $warehousesFacet = $unfilteredWhCtx['mode_warehouses']->map(function ($wh) use ($whProductSet) {
                $count = isset($whProductSet[$wh->id]) ? count($whProductSet[$wh->id]) : 0;
                return [
                    'id' => $wh->id,
                    'business_unit_id' => $wh->business_unit_id,
                    'name' => $wh->name,
                    'city' => $wh->city,
                    'allow_store_pickup' => (bool) $wh->allow_store_pickup,
                    'allow_online_delivery' => (bool) $wh->allow_online_delivery,
                    'count' => $count,
                ];
            })->values()->all();
        }

        return response()->json([
            'success' => true,
            'message' => 'Opsi filter katalog berhasil dimuat.',
            'data' => [
                'categories' => $categories,
                'brands' => $brands,
                'proyeks' => $proyeks,
                'os' => $osList,
                'conditions' => $conditions,
                'warehouses' => $warehousesFacet,
                'cities' => $citiesFacet,
                'price_range' => $priceRange,
                'sort_options' => $this->getSortOptions(),
            ],
        ]);
    }

    /**
     * Mengambil detail lengkap spesifikasi, foto, ketersediaan stok Multi-Warehouse (Live Accurate Cached 30s),
     * serta preview unit QC (khusus GSK Second dari tabel `device_inspections`).
     * Mendukung lookup via numeric ID, item_no (SKU), maupun SEO slug (`nama-produk-{id}`).
     */
    public function show(string $id): JsonResponse
    {
        $product = $this->resolveProductByIdentifier($id, [
            'businessUnit.media',
            'media',
            'mediaSource.media',
            'mediaSource.product.media',
            'mediaSource.productVariants.media',
            'mediaSource.secondProductVariants.media',
            'product.media',
            'productVariants.media',
            'secondProductVariants.media',
        ]);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        if ($this->catalogExclusionService->isProductExcluded($product)) {
            return response()->json([
                'success' => false,
                'message' => 'Produk ini tidak tersedia untuk e-commerce.',
            ], 404);
        }

        // Validasi kurasi kategori & merek aktif untuk Unit Usaha produk ini
        if ($product->business_unit_id) {
            $cats = $this->getActiveCategoriesForBu($product->business_unit_id);
            if ($cats !== null && !$this->inArrayCaseInsensitive((string) $product->categoryName, $cats)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk ini tidak tersedia untuk e-commerce.',
                ], 404);
            }

            $brands = $this->getActiveBrandsForBu($product->business_unit_id);
            if ($brands !== null && !$this->inArrayCaseInsensitive((string) $product->brandName, $brands)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk ini tidak tersedia untuk e-commerce.',
                ], 404);
            }
        }

        // Hybrid Stock Check: Live Accurate dengan Cache TTL 30s + dikurangi reservasi online lokal
        $stockBreakdown = $this->onlineStockService->getProductStockBreakdown($product, refreshLiveFromAccurate: true);

        // Kumpulkan semua foto produk
        $images = $this->collectAllImages($product);

        // Transparansi Unit GSK Second dari `device_inspections` (hanya unit yang sudah diset sell_price > 0)
        $isSecond = $this->secondUnitService->isSecondProduct($product);
        $isSecondSerialized = $isSecond && (bool) $product->has_sn;
        $secondUnits = $isSecond ? $this->secondUnitService->getAvailableUnitsForProduct($product) : [];

        if ($isSecondSerialized && empty($secondUnits)) {
            return response()->json([
                'success' => false,
                'message' => 'Unit produk second ini belum siap ditayangkan atau stok sedang kosong.',
            ], 404);
        }

        $unitsWithQcCount = count(array_filter($secondUnits, fn($u) => !empty($u['has_qc_report'])));
        $representativeQcUnit = collect($secondUnits)->first(fn($u) => !empty($u['qc_photos']));
        $skuQcPhotos = $representativeQcUnit['qc_photos'] ?? [];
        $skuQcPhotoItems = $representativeQcUnit['qc_photo_items'] ?? [];

        if (!empty($secondUnits)) {
            $secondUnits = $this->applyFlashSaleToUnitArrays($secondUnits, (int) $product->id);
        }

        // Cek Flash Sale aktif untuk produk ini
        $flashMap = $this->getActiveFlashSaleMap([$product->id], [(int) $product->id => (float) $product->base_price]);
        $flashInfo = $flashMap[$product->id] ?? null;
        $flashPrice = $flashInfo ? (float) $flashInfo['flash_sale_price'] : null;

        if ($isSecondSerialized) {
            $unitPrices = array_values(array_filter(array_map(fn($u) => (float) ($u['price'] ?? 0), $secondUnits), fn($p) => $p > 0));
            $minPrice = !empty($unitPrices) ? (float) min($unitPrices) : (float) $product->base_price;
            $maxPrice = !empty($unitPrices) ? (float) max($unitPrices) : $minPrice;
            $basePrice = $minPrice;
            $hasVariedPrice = $maxPrice > $minPrice;

            // Hitung stok per gudang langsung dari unit IMEI yang sudah diset harganya
            $unitCountsByWh = [];
            foreach ($secondUnits as $u) {
                $wId = (int) ($u['warehouse_id'] ?? 0);
                if ($wId > 0) {
                    $unitCountsByWh[$wId] = ($unitCountsByWh[$wId] ?? 0) + 1;
                }
            }

            $pickupWarehouses = collect($stockBreakdown['pickup_warehouses'])
                ->map(function ($w) use ($unitCountsByWh) {
                    $cnt = (int) ($unitCountsByWh[(int) $w['warehouse_id']] ?? 0);
                    $w['stock'] = $cnt;
                    $w['is_ready_today'] = $cnt > 0;
                    return $w;
                })
                ->values()
                ->all();

            $deliveryWarehouses = collect($stockBreakdown['delivery_warehouses'])
                ->map(function ($w) use ($unitCountsByWh) {
                    $w['stock'] = (int) ($unitCountsByWh[(int) $w['warehouse_id']] ?? 0);
                    return $w;
                })
                ->values()
                ->all();

            $poolRes = (int) OnlineStockReservation::active()
                ->whereNull('product_serial_number_id')
                ->where('product_accurate_id', $product->id)
                ->sum('qty');

            $totalPickupStock = (int) collect($pickupWarehouses)->sum('stock');
            $totalDeliveryStock = max(0, (int) collect($deliveryWarehouses)->sum('stock') - $poolRes);
            $totalAvailableStock = max($totalDeliveryStock, $totalPickupStock);
        } else {
            $basePrice = (float) $product->base_price;
            $minPrice = $basePrice;
            $maxPrice = $basePrice;
            $hasVariedPrice = false;
            $pickupWarehouses = $stockBreakdown['pickup_warehouses'];
            $deliveryWarehouses = $stockBreakdown['delivery_warehouses'];
            $totalPickupStock = (int) $stockBreakdown['total_pickup_stock'];
            $totalDeliveryStock = (int) $stockBreakdown['total_delivery_stock'];
            $totalAvailableStock = (int) $stockBreakdown['total_available_stock'];
        }

        $displayPrice = $flashPrice ?? $basePrice;
        $priceLabel = ($hasVariedPrice && $flashPrice === null)
            ? 'Mulai dari Rp ' . number_format($minPrice, 0, ',', '.')
            : 'Rp ' . number_format($displayPrice, 0, ',', '.');

        // Rincian stok per gudang (backward-compatible)
        $legacyStockBreakdown = collect($pickupWarehouses)
            ->merge($deliveryWarehouses)
            ->unique('warehouse_id')
            ->map(fn($w) => [
                'warehouse_id' => $w['warehouse_id'],
                'warehouse_name' => $w['warehouse_name'],
                'stock' => (int) $w['stock'],
            ])
            ->values();

        $specsPayload = $this->formatProductSpecsPayload($product);

        return response()->json([
            'success' => true,
            'message' => 'Detail produk berhasil dimuat.',
            'data' => [
                'id' => $product->id,
                'slug' => $this->makeProductSlug($product),
                'item_no' => $product->item_no,
                'name' => $product->name,
                'category' => $product->categoryName,
                'brand' => $product->brandName,
                'proyek' => $product->proyek,
                'os' => $product->os,
                'condition' => $isSecond ? 'second' : 'new',
                'is_addon' => (bool) $product->is_addon,
                'price' => $basePrice,
                'formatted_price' => 'Rp ' . number_format($basePrice, 0, ',', '.'),
                'min_price' => $minPrice,
                'max_price' => $maxPrice,
                'formatted_min_price' => 'Rp ' . number_format($minPrice, 0, ',', '.'),
                'formatted_max_price' => 'Rp ' . number_format($maxPrice, 0, ',', '.'),
                'has_varied_price' => $hasVariedPrice,
                'price_label' => $priceLabel,
                'is_flash_sale' => $flashInfo !== null,
                'flash_sale_price' => $flashPrice,
                'formatted_flash_sale_price' => $flashPrice !== null ? 'Rp ' . number_format($flashPrice, 0, ',', '.') : null,
                'flash_sale_title' => $flashInfo['flash_sale_title'] ?? null,
                'flash_sale_end_time' => $flashInfo['flash_sale_end_time'] ?? null,
                'flash_sale_seconds_remaining' => $flashInfo['flash_sale_seconds_remaining'] ?? null,
                'flash_sale_available_stock' => $flashInfo['available_quota'] ?? null,
                'flash_sale_stock_percentage' => $flashInfo['stock_percentage'] ?? null,
                'original_price' => $flashInfo ? (float) $flashInfo['original_price'] : $basePrice,
                'discount_percent' => $flashInfo ? (int) $flashInfo['discount_percent'] : 0,
                'stock' => $totalAvailableStock,
                'total_delivery_stock' => $totalDeliveryStock,
                'total_pickup_stock' => $totalPickupStock,
                'stock_source' => $isSecondSerialized ? 'per_imei_priced' : $stockBreakdown['stock_source'],
                'has_sn' => (bool) $product->has_sn,
                'is_in_stock' => $totalAvailableStock > 0,
                'is_second_unit' => $isSecond,
                'requires_unit_selection' => $isSecondSerialized,
                'supports_unit_selection' => $isSecond && count($secondUnits) > 0,
                'units_with_qc_count' => $unitsWithQcCount,
                'available_units_preview' => array_slice($secondUnits, 0, 6),
                'images' => $images,
                'qc_photos' => $skuQcPhotos,
                'qc_photo_items' => $skuQcPhotoItems,
                'description' => $specsPayload['description'],
                'specifications' => $specsPayload['specifications'],
                'specification_items' => $specsPayload['specification_items'],
                'business_unit' => $this->formatBusinessUnit($product->businessUnit),
                'pickup_warehouses' => $pickupWarehouses,
                'delivery_warehouses' => $deliveryWarehouses,
                'stock_per_warehouse' => $legacyStockBreakdown,
            ],
        ]);
    }

    /**
     * Mengambil daftar kategori produk yang tersedia di online store (Multi-Warehouse).
     * Backward-compatible: default mengembalikan array string terurut abjad.
     * Tambahan: mendukung seluruh cross-filter (brand, warehouse_id, city, dll.) + ?with_count=1.
     */
    public function categories(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $ctx = $this->resolveWarehouseContext($filters);
        $withCount = $this->parseBool($request->query('with_count'), false);

        if ($filters['in_stock_only'] && empty($ctx['filter_warehouse_ids'])) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $facets = $this->aggregateStringFacet(
            $this->buildCatalogQuery($ctx, $filters, ['category']),
            'categoryName'
        );

        return response()->json([
            'success' => true,
            'data' => $withCount ? $facets : array_column($facets, 'name'),
        ]);
    }

    /**
     * Mengambil daftar merek produk yang tersedia di online store (Multi-Warehouse).
     * Backward-compatible: default mengembalikan array string terurut abjad & deduplikasi case-insensitive.
     * Tambahan: mendukung seluruh cross-filter (category, warehouse_id, city, dll.) + ?with_count=1.
     */
    public function brands(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $ctx = $this->resolveWarehouseContext($filters);
        $withCount = $this->parseBool($request->query('with_count'), false);

        if ($filters['in_stock_only'] && empty($ctx['filter_warehouse_ids'])) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $facets = $this->aggregateStringFacet(
            $this->buildCatalogQuery($ctx, $filters, ['brand']),
            'brandName'
        );
        $facets = CatalogMerchandisingHelper::sortBrandFacetsByPriority(
            $facets,
            CatalogMerchandisingHelper::getBrandPriorityForBu($filters['business_unit_ids'][0] ?? null)
        );

        return response()->json([
            'success' => true,
            'data' => $withCount ? $facets : array_column($facets, 'name'),
        ]);
    }

    /**
     * Endpoint daftar unit fisik & transparansi kondisi QC (`device_inspections`) untuk GSK Second.
     * Query params opsional:
     *   - warehouse_id       : int atau CSV ("1,3")
     *   - city               : string atau CSV ("Banjarmasin")
     *   - has_qc_report      : boolean (1/true)
     *   - min_battery_health : int (contoh: 85 -> hanya unit dengan BH >= 85%)
     *   - qc_status          : string atau CSV (contoh: "passed")
     *   - sort               : warehouse | battery_desc | battery_asc | newest
     */
    public function serialNumbers(Request $request, string $id): JsonResponse
    {
        $product = $this->resolveProductByIdentifier($id, ['businessUnit']);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        if ($this->catalogExclusionService->isProductExcluded($product)) {
            return response()->json([
                'success' => false,
                'message' => 'Produk ini tidak tersedia untuk e-commerce.',
            ], 404);
        }

        $isSecond = $this->secondUnitService->isSecondProduct($product);

        if (!$product->has_sn || !$isSecond) {
            return response()->json([
                'success' => true,
                'message' => $isSecond
                    ? 'Produk ini tidak menggunakan pelacakan nomor seri / IMEI.'
                    : 'Produk baru bersegel identik; IMEI akan ditentukan & dipindai otomatis oleh tim gudang saat pengiriman/pengambilan.',
                'is_second_unit' => $isSecond,
                'requires_unit_selection' => false,
                'supports_unit_selection' => false,
                'data' => [],
            ]);
        }

        $warehouseIds = $this->parseIntList($request->query('warehouse_id'));
        $cities = array_map('mb_strtolower', $this->parseCsvList($request->query('city')));
        $hasQcReport = $request->query('has_qc_report') !== null
            ? $this->parseBool($request->query('has_qc_report'), false)
            : null;
        $minBatteryHealth = is_numeric($request->query('min_battery_health'))
            ? (int) $request->query('min_battery_health')
            : null;
        $qcStatuses = array_map('mb_strtolower', $this->parseCsvList($request->query('qc_status')));
        $minPrice = is_numeric($request->query('min_price')) ? (float) $request->query('min_price') : null;
        $maxPrice = is_numeric($request->query('max_price')) ? (float) $request->query('max_price') : null;
        $sort = strtolower(trim((string) $request->query('sort', 'warehouse')));

        // Jika hanya 1 warehouse_id, push filter ke SQL langsung
        $singleWhId = count($warehouseIds) === 1 ? $warehouseIds[0] : null;
        $units = collect($this->secondUnitService->getAvailableUnitsForProduct($product, $singleWhId));

        if (count($warehouseIds) > 1) {
            $units = $units->filter(fn($u) => in_array((int) ($u['warehouse_id'] ?? 0), $warehouseIds, true));
        }

        if ($minPrice !== null) {
            $units = $units->filter(fn($u) => (float) ($u['price'] ?? 0) >= $minPrice);
        }

        if ($maxPrice !== null) {
            $units = $units->filter(fn($u) => (float) ($u['price'] ?? 0) <= $maxPrice);
        }

        if (!empty($cities)) {
            $units = $units->filter(function ($u) use ($cities) {
                $whCity = mb_strtolower(trim((string) ($u['warehouse_city'] ?? '')));
                return $whCity !== '' && in_array($whCity, $cities, true);
            });
        }

        if ($hasQcReport !== null) {
            $units = $units->filter(fn($u) => (bool) ($u['has_qc_report'] ?? false) === $hasQcReport);
        }

        if ($minBatteryHealth !== null) {
            $units = $units->filter(function ($u) use ($minBatteryHealth) {
                $bh = $this->parseBatteryHealthNumber($u['battery_health'] ?? null);
                return $bh !== null && $bh >= $minBatteryHealth;
            });
        }

        if (!empty($qcStatuses)) {
            $units = $units->filter(function ($u) use ($qcStatuses) {
                $status = mb_strtolower(trim((string) ($u['qc_status'] ?? '')));
                $verdict = mb_strtolower(trim((string) ($u['qc_verdict'] ?? '')));
                return in_array($status, $qcStatuses, true) || in_array($verdict, $qcStatuses, true);
            });
        }

        $units = match ($sort) {
            'price_asc' => $units->sortBy(fn($u) => (float) ($u['price'] ?? 0)),
            'price_desc' => $units->sortByDesc(fn($u) => (float) ($u['price'] ?? 0)),
            'battery_desc' => $units->sortByDesc(fn($u) => $this->parseBatteryHealthNumber($u['battery_health'] ?? null) ?? -1),
            'battery_asc' => $units->sortBy(fn($u) => $this->parseBatteryHealthNumber($u['battery_health'] ?? null) ?? 999),
            'newest' => $units->sortByDesc(fn($u) => $u['inspected_at'] ?? ($u['receipt_date'] ?? '')),
            default => $units,
        };

        $finalUnits = $this->applyFlashSaleToUnitArrays($units->values()->all(), (int) $product->id);

        return response()->json([
            'success' => true,
            'message' => 'Daftar unit fisik & kondisi QC GSK Second berhasil dimuat.',
            'is_second_unit' => true,
            'requires_unit_selection' => count($finalUnits) > 0,
            'supports_unit_selection' => count($finalUnits) > 0,
            'total_units' => count($finalUnits),
            'data' => $finalUnits,
        ]);
    }

    /**
     * Mode 2 API E-Commerce: Katalog Unit Second Flat per-IMEI (1 Item = 1 Unit Fisik).
     * Hanya menayangkan unit dengan status Available, belum ter-reserve, dan sell_price > 0.
     */
    public function secondUnits(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $filters['condition'] = 'second';
        $ctx = $this->resolveWarehouseContext($filters);
        $perPage = max(1, min((int) ($request->query('per_page', $request->query('limit', 20))), 50));

        $rawSort = strtolower(trim((string) $request->query('sort', 'recommended')));
        $sortAliases = [
            'price_low' => 'price_asc',
            'price_high' => 'price_desc',
            'featured' => 'recommended',
            'unggulan' => 'recommended',
        ];
        $unitSort = $sortAliases[$rawSort] ?? $rawSort;
        $allowedUnitSorts = ['recommended', 'latest', 'newest', 'price_asc', 'price_desc', 'battery_desc', 'battery_asc', 'name_asc', 'name_desc'];
        if (!in_array($unitSort, $allowedUnitSorts, true)) {
            $unitSort = 'recommended';
        }

        $minBatteryHealth = is_numeric($request->query('min_battery_health'))
            ? (int) $request->query('min_battery_health')
            : null;
        $qcStatuses = array_map('mb_strtolower', $this->parseCsvList($request->query('qc_status')));

        if (empty($ctx['filter_warehouse_ids'])) {
            return response()->json([
                'success' => true,
                'message' => 'Tidak ada gudang online store yang aktif untuk filter ini.',
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'applied_filters' => $this->formatAppliedFilters($filters),
                ],
            ]);
        }

        // 1. Ambil master SKU Second yang lolos kurasi kategori/brand, BU aktif, dan filter katalog non-harga
        $productMatchQuery = $this->buildCatalogQuery(
            $ctx,
            $filters,
            ['min_price', 'max_price', 'has_qc_report', 'search', 'in_stock_only']
        )->where('product_accurates.has_sn', true)
            ->with([
                'businessUnit.media',
                'media',
                'mediaSource.media',
                'mediaSource.product.media',
                'product.media',
                'productVariants.media',
                'secondProductVariants.media',
            ]);

        $matchedProducts = $productMatchQuery->get();
        if ($matchedProducts->isEmpty()) {
            return response()->json([
                'success' => true,
                'message' => 'Daftar unit second per IMEI berhasil dimuat.',
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'applied_filters' => $this->formatAppliedFilters($filters),
                ],
            ]);
        }

        $productsById = $matchedProducts->keyBy('id');
        $skuBuToProduct = [];
        $matchedItemNos = [];
        foreach ($matchedProducts as $mp) {
            if (!empty($mp->item_no)) {
                $matchedItemNos[] = $mp->item_no;
                $skuBuToProduct[$mp->item_no . '|' . ($mp->business_unit_id ?? 0)] = $mp;
            }
        }
        $matchedProductIds = $productsById->keys()->all();
        $matchedItemNos = array_values(array_unique($matchedItemNos));
        $matchedBuIds = $matchedProducts->pluck('business_unit_id')->filter()->unique()->values()->all();

        $nowStr = now()->toDateTimeString();
        $whIds = $ctx['filter_warehouse_ids'];

        $snQuery = ProductSerialNumber::query()
            ->with('warehouse')
            ->leftJoin('product_accurates as pa_direct', 'pa_direct.id', '=', 'product_serial_numbers.product_accurate_id')
            ->select('product_serial_numbers.*')
            ->where('product_serial_numbers.status', 'Available')
            ->whereNotNull('product_serial_numbers.sell_price')
            ->where('product_serial_numbers.sell_price', '>', 0)
            ->whereIn('product_serial_numbers.warehouse_id', $whIds)
            ->where(function ($q) use ($matchedProductIds, $matchedItemNos, $matchedBuIds) {
                $q->whereIn('product_serial_numbers.product_accurate_id', $matchedProductIds);
                if (!empty($matchedItemNos)) {
                    $q->orWhere(function ($fallback) use ($matchedItemNos, $matchedBuIds) {
                        $fallback->whereNull('product_serial_numbers.product_accurate_id')
                            ->whereIn('product_serial_numbers.item_no', $matchedItemNos);
                        if (!empty($matchedBuIds)) {
                            $fallback->where(function ($buSub) use ($matchedBuIds) {
                                $buSub->whereIn('product_serial_numbers.business_unit_id', $matchedBuIds)
                                    ->orWhereNull('product_serial_numbers.business_unit_id');
                            });
                        }
                    });
                }
            })
            ->whereRaw(
                "NOT EXISTS (SELECT 1 FROM online_stock_reservations osr WHERE osr.product_serial_number_id = product_serial_numbers.id AND UPPER(osr.status) = 'ACTIVE' AND (osr.expires_at IS NULL OR osr.expires_at > ?))",
                [$nowStr]
            );

        if ($filters['min_price'] !== null) {
            $snQuery->where('product_serial_numbers.sell_price', '>=', $filters['min_price']);
        }
        if ($filters['max_price'] !== null) {
            $snQuery->where('product_serial_numbers.sell_price', '<=', $filters['max_price']);
        }

        if ($filters['search'] !== '') {
            $tokens = array_slice(
                array_values(array_filter(preg_split('/\s+/', $filters['search']) ?: [])),
                0,
                8
            );
            foreach ($tokens as $token) {
                $like = '%' . mb_strtolower($token) . '%';
                $matchingTokenProductIds = $matchedProducts->filter(function ($p) use ($token) {
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $p->name,
                        $p->item_no,
                        $p->brandName,
                        $p->categoryName,
                        $p->proyek,
                    ])));
                    return str_contains($haystack, mb_strtolower($token));
                })->pluck('id')->all();

                $matchingTokenItemNos = $matchedProducts
                    ->whereIn('id', $matchingTokenProductIds)
                    ->pluck('item_no')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $snQuery->where(function ($q) use ($like, $matchingTokenProductIds, $matchingTokenItemNos, $matchedBuIds) {
                    $q->whereRaw('LOWER(product_serial_numbers.serial_number) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_serial_numbers.price_notes, '')) LIKE ?", [$like]);

                    if (!empty($matchingTokenProductIds)) {
                        $q->orWhereIn('product_serial_numbers.product_accurate_id', $matchingTokenProductIds);
                    }
                    if (!empty($matchingTokenItemNos)) {
                        $q->orWhere(function ($fb) use ($matchingTokenItemNos, $matchedBuIds) {
                            $fb->whereNull('product_serial_numbers.product_accurate_id')
                                ->whereIn('product_serial_numbers.item_no', $matchingTokenItemNos);
                            if (!empty($matchedBuIds)) {
                                $fb->where(function ($buSub) use ($matchedBuIds) {
                                    $buSub->whereIn('product_serial_numbers.business_unit_id', $matchedBuIds)
                                        ->orWhereNull('product_serial_numbers.business_unit_id');
                                });
                            }
                        });
                    }
                });
            }
        }

        if ($filters['has_qc_report']) {
            $snQuery->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('device_inspections as di')
                    ->whereColumn('di.imei', 'product_serial_numbers.serial_number');
            });
        }

        if ($unitSort === 'recommended') {
            $this->applySecondUnitRecommendedSort($snQuery, $filters['business_unit_ids'][0] ?? 2);
        } else {
            match ($unitSort) {
                'price_asc' => $snQuery->orderBy('product_serial_numbers.sell_price', 'asc')->orderByDesc('product_serial_numbers.id'),
                'price_desc' => $snQuery->orderBy('product_serial_numbers.sell_price', 'desc')->orderByDesc('product_serial_numbers.id'),
                'name_asc' => $snQuery->orderBy('pa_direct.name', 'asc')->orderByDesc('product_serial_numbers.id'),
                'name_desc' => $snQuery->orderBy('pa_direct.name', 'desc')->orderByDesc('product_serial_numbers.id'),
                default => $snQuery->orderByDesc('product_serial_numbers.id'),
            };
        }

        $needsCollectionSortOrFilter = $minBatteryHealth !== null
            || !empty($qcStatuses)
            || in_array($unitSort, ['battery_desc', 'battery_asc', 'newest'], true);

        if ($needsCollectionSortOrFilter) {
            $allSns = $snQuery->get();
            $hydratedAll = $this->hydrateSecondUnitCards($allSns, $productsById, $skuBuToProduct);

            if ($minBatteryHealth !== null) {
                $hydratedAll = $hydratedAll->filter(function ($u) use ($minBatteryHealth) {
                    $bh = $this->parseBatteryHealthNumber($u['qc']['battery_health'] ?? null);
                    return $bh !== null && $bh >= $minBatteryHealth;
                });
            }
            if (!empty($qcStatuses)) {
                $hydratedAll = $hydratedAll->filter(function ($u) use ($qcStatuses) {
                    $status = mb_strtolower(trim((string) ($u['qc']['qc_status'] ?? '')));
                    $verdict = mb_strtolower(trim((string) ($u['qc']['qc_verdict'] ?? '')));
                    return in_array($status, $qcStatuses, true) || in_array($verdict, $qcStatuses, true);
                });
            }

            $hydratedAll = match ($unitSort) {
                'battery_desc' => $hydratedAll->sortByDesc(fn($u) => $this->parseBatteryHealthNumber($u['qc']['battery_health'] ?? null) ?? -1),
                'battery_asc' => $hydratedAll->sortBy(fn($u) => $this->parseBatteryHealthNumber($u['qc']['battery_health'] ?? null) ?? 999),
                'newest' => $hydratedAll->sortByDesc(fn($u) => $u['qc']['inspected_at'] ?? ($u['receipt_date'] ?? '')),
                default => $hydratedAll,
            };

            $sortedValues = $hydratedAll->values();
            $currentPage = max(1, (int) $request->query('page', 1));
            $paginated = new LengthAwarePaginator(
                $sortedValues->forPage($currentPage, $perPage)->values(),
                $sortedValues->count(),
                $perPage,
                $currentPage,
                ['path' => $request->url(), 'query' => $request->query()]
            );
            $items = $paginated->getCollection()->values();
        } else {
            $paginated = $snQuery->paginate($perPage);
            $items = $this->hydrateSecondUnitCards($paginated->getCollection(), $productsById, $skuBuToProduct)->values();
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar unit second per IMEI berhasil dimuat.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'applied_filters' => $this->formatAppliedFilters($filters),
            ],
        ]);
    }

    /**
     * Mode 2 API E-Commerce: Detail lengkap 1 unit fisik Second berdasarkan unit_id (atau UNIT-{id}).
     */
    public function showSecondUnit(string $unitId): JsonResponse
    {
        $cleanId = trim($unitId);
        if (str_starts_with(strtoupper($cleanId), 'UNIT-')) {
            $cleanId = substr($cleanId, 5);
        }

        if (!ctype_digit($cleanId)) {
            return response()->json([
                'success' => false,
                'message' => 'Unit tidak ditemukan.',
            ], 404);
        }

        $sn = ProductSerialNumber::with(['warehouse', 'productAccurate.businessUnit.media', 'productAccurate.media', 'productAccurate.product.media', 'productAccurate.productVariants.media', 'productAccurate.secondProductVariants.media'])
            ->find((int) $cleanId);

        if (!$sn || $sn->status !== 'Available' || !$sn->hasCustomSellPrice()) {
            return response()->json([
                'success' => false,
                'message' => 'Unit tidak tersedia atau harga belum ditetapkan.',
            ], 404);
        }

        $isReserved = OnlineStockReservation::active()
            ->where('product_serial_number_id', $sn->id)
            ->exists();

        if ($isReserved) {
            return response()->json([
                'success' => false,
                'message' => 'Unit sedang dalam proses pemesanan pelanggan lain.',
            ], 404);
        }

        $warehouse = $sn->warehouse;
        $isOnlineWh = $warehouse && ($warehouse->is_online_store || $warehouse->allow_online_delivery || $warehouse->allow_store_pickup);
        if (!$isOnlineWh) {
            return response()->json([
                'success' => false,
                'message' => 'Unit tidak berada di gudang online store aktif.',
            ], 404);
        }

        $product = $sn->productAccurate;
        if (!$product && !empty($sn->item_no)) {
            $buIdFallback = $sn->business_unit_id ?? $warehouse->business_unit_id;
            $product = ProductAccurate::with(['businessUnit.media', 'media', 'mediaSource.media', 'mediaSource.product.media', 'product.media', 'productVariants.media', 'secondProductVariants.media'])
                ->where('item_no', $sn->item_no)
                ->when($buIdFallback, fn($q) => $q->where('business_unit_id', $buIdFallback))
                ->first();
        }

        if (!$product || !$product->has_sn || !$this->secondUnitService->isSecondProduct($product)) {
            return response()->json([
                'success' => false,
                'message' => 'Unit bukan bagian dari katalog produk second.',
            ], 404);
        }

        if ($this->catalogExclusionService->isProductExcluded($product)) {
            return response()->json([
                'success' => false,
                'message' => 'Unit ini tidak tersedia untuk e-commerce.',
            ], 404);
        }

        if ($product->businessUnit && (!$product->businessUnit->is_active || !$product->businessUnit->is_visible_mobile)) {
            return response()->json([
                'success' => false,
                'message' => 'Unit ini tidak tersedia untuk e-commerce.',
            ], 404);
        }

        if ($product->business_unit_id) {
            $cats = $this->getActiveCategoriesForBu($product->business_unit_id);
            if ($cats !== null && !$this->inArrayCaseInsensitive((string) $product->categoryName, $cats)) {
                return response()->json(['success' => false, 'message' => 'Unit ini tidak tersedia untuk e-commerce.'], 404);
            }
            $brands = $this->getActiveBrandsForBu($product->business_unit_id);
            if ($brands !== null && !$this->inArrayCaseInsensitive((string) $product->brandName, $brands)) {
                return response()->json(['success' => false, 'message' => 'Unit ini tidak tersedia untuk e-commerce.'], 404);
            }
        }

        $productsById = collect([$product->id => $product]);
        $card = $this->hydrateSecondUnitCards(collect([$sn]), $productsById, [])->first();
        if (!$card) {
            return response()->json(['success' => false, 'message' => 'Unit tidak ditemukan.'], 404);
        }

        $productImages = $this->collectAllImages($product);
        $qcPhotos = $card['qc']['qc_photos'] ?? [];
        $qcPhotoItems = $card['qc']['qc_photo_items'] ?? [];
        $allImages = array_values(array_unique(array_merge($qcPhotos, $productImages)));

        $specsPayload = $this->formatProductSpecsPayload($product);

        $card['images'] = $allImages;
        $card['qc_photos'] = $qcPhotos;
        $card['qc_photo_items'] = $qcPhotoItems;
        $card['description'] = $specsPayload['description'];
        $card['specifications'] = $specsPayload['specifications'];
        $card['specification_items'] = $specsPayload['specification_items'];
        $card['checkout_payload'] = [
            'product_accurate_id' => $product->id,
            'unit_id' => $sn->id,
            'qty' => 1,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Detail unit second berhasil dimuat.',
            'data' => $card,
        ]);
    }

    /**
     * Format deskripsi & spesifikasi produk untuk response detail produk / detail unit.
     *
     * @return array{description: ?string, specifications: ?array<string, string>, specification_items: array<int, array{key: string, value: string}>}
     */
    protected function formatProductSpecsPayload(ProductAccurate $product): array
    {
        $specs = $product->getEffectiveSpecifications();
        $specItems = [];
        foreach ($specs as $k => $v) {
            $specItems[] = [
                'key' => $k,
                'value' => $v,
            ];
        }

        return [
            'description' => $product->getEffectiveDescription(),
            'specifications' => !empty($specs) ? $specs : null,
            'specification_items' => $specItems,
        ];
    }

    // =========================================================================
    // INTERNAL FILTER, FACET & QUERY HELPERS
    // =========================================================================

    protected function extractFilters(Request $request): array
    {
        $fulfillmentType = strtolower(trim((string) $request->query('fulfillment_type', 'any')));
        if (!in_array($fulfillmentType, ['delivery', 'pickup', 'any'], true)) {
            $fulfillmentType = 'any';
        }

        $condition = strtolower(trim((string) $request->query('condition', '')));
        if (!in_array($condition, ['new', 'second'], true)) {
            $condition = null;
        }

        $rawSort = strtolower(trim((string) $request->query('sort', 'recommended')));
        // Alias backward-compatible untuk build Mobile App lama
        $sortAliases = [
            'price_low' => 'price_asc',
            'price_high' => 'price_desc',
            'popular' => 'best_seller',
            'featured' => 'recommended',
            'unggulan' => 'recommended',
        ];
        $sort = $sortAliases[$rawSort] ?? $rawSort;
        $allowedSorts = ['recommended', 'latest', 'price_asc', 'price_desc', 'name_asc', 'name_desc', 'stock_desc', 'best_seller'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'recommended';
        }

        return [
            'business_unit_ids' => $this->parseIntList($request->query('business_unit_id')),
            'fulfillment_type' => $fulfillmentType,
            'warehouse_ids' => $this->parseIntList($request->query('warehouse_id')),
            'cities' => $this->parseCsvList($request->query('city')),
            'search' => trim((string) $request->query('search', '')),
            'categories' => $this->parseCsvList($request->query('category')),
            'brands' => $this->parseCsvList($request->query('brand')),
            'proyeks' => $this->parseCsvList($request->query('proyek')),
            'os_list' => $this->parseCsvList($request->query('os')),
            'condition' => $condition,
            'min_price' => is_numeric($request->query('min_price')) ? (float) $request->query('min_price') : null,
            'max_price' => is_numeric($request->query('max_price')) ? (float) $request->query('max_price') : null,
            'on_flash_sale' => $this->parseBool($request->query('on_flash_sale'), false),
            'has_qc_report' => $this->parseBool($request->query('has_qc_report'), false),
            'in_stock_only' => $this->parseBool($request->query('in_stock_only'), true),
            'exclude_addon' => $this->parseBool($request->query('exclude_addon'), true),
            'sort' => $sort,
        ];
    }

    /**
     * Resolusi daftar gudang aktif untuk delivery, pickup, dan target filter berdasarkan BU, fulfillment_type, warehouse_id, dan city.
     */
    protected function resolveWarehouseContext(array $filters): array
    {
        $buArg = !empty($filters['business_unit_ids']) ? $filters['business_unit_ids'] : null;
        $cityArg = !empty($filters['cities']) ? $filters['cities'] : null;

        $deliveryWarehouses = $this->onlineStockService->getOnlineWarehouses($buArg, 'delivery', $cityArg);
        $pickupWarehouses = $this->onlineStockService->getOnlineWarehouses($buArg, 'pickup', $cityArg);

        $deliveryWarehouseIds = $deliveryWarehouses->pluck('id')->map(fn($id) => (int) $id)->all();
        $pickupWarehouseIds = $pickupWarehouses->pluck('id')->map(fn($id) => (int) $id)->all();
        $allOnlineIds = array_values(array_unique(array_merge($deliveryWarehouseIds, $pickupWarehouseIds)));

        $fulfillmentType = $filters['fulfillment_type'];
        if ($fulfillmentType === 'delivery') {
            $modeWarehouses = $deliveryWarehouses;
            $baseModeIds = $deliveryWarehouseIds;
        } elseif ($fulfillmentType === 'pickup') {
            $modeWarehouses = $pickupWarehouses;
            $baseModeIds = $pickupWarehouseIds;
        } else {
            $modeWarehouses = $deliveryWarehouses->merge($pickupWarehouses)->unique('id')->values();
            $baseModeIds = $allOnlineIds;
        }

        if (!empty($filters['warehouse_ids'])) {
            $filterWarehouseIds = array_values(array_intersect($baseModeIds, $filters['warehouse_ids']));
        } else {
            $filterWarehouseIds = $baseModeIds;
        }

        return [
            'delivery_warehouse_ids' => $deliveryWarehouseIds,
            'pickup_warehouse_ids' => $pickupWarehouseIds,
            'all_online_warehouse_ids' => $allOnlineIds,
            'filter_warehouse_ids' => $filterWarehouseIds,
            'mode_warehouses' => $modeWarehouses,
        ];
    }

    /**
     * Bangun Eloquent query katalog yang konsisten untuk index(), filters(), categories(), dan brands().
     * Parameter $excludeKeys memungkinkan cross-faceted counting (misal: hitung brand tanpa memotong dengan filter brand aktif).
     */
    protected function buildCatalogQuery(array $ctx, array $filters, array $excludeKeys = []): Builder
    {
        $query = ProductAccurate::query();

        $secondSerSql = $this->getSecondSerializedSqlCondition('product_accurates');
        $inStockActive = $filters['in_stock_only'] && !in_array('in_stock_only', $excludeKeys, true);
        $secondWhIds = $inStockActive ? $ctx['filter_warehouse_ids'] : $ctx['all_online_warehouse_ids'];

        // 1. Produk reguler wajib base_price > 0 (+ ATP jika in_stock_only);
        //    Produk Second ber-SN wajib punya minimal 1 IMEI Available dengan sell_price > 0 di gudang online (ditahan jika belum diisi)
        $query->where(function ($root) use ($secondSerSql, $secondWhIds, $inStockActive, $ctx, $filters) {
            $root->where(function ($reg) use ($secondSerSql, $inStockActive, $ctx, $filters) {
                $reg->whereRaw("NOT ({$secondSerSql})")
                    ->where('product_accurates.base_price', '>', 0);

                if ($inStockActive) {
                    $this->applyAtpInStockFilter($reg, $ctx['filter_warehouse_ids'], $filters['fulfillment_type']);
                }
            })->orWhere(function ($sec) use ($secondSerSql, $secondWhIds) {
                $sec->whereRaw($secondSerSql);
                $this->applyPricedSecondSnFilter($sec, $secondWhIds);
            });
        });

        // 2. Kecualikan Add-On secara default agar tidak bocor ke katalog utama
        if ($filters['exclude_addon'] && !in_array('exclude_addon', $excludeKeys, true)) {
            $query->where(function ($q) {
                $q->whereNull('product_accurates.is_addon')
                    ->orWhere('product_accurates.is_addon', false)
                    ->orWhere('product_accurates.is_addon', 0);
            });
        }

        // 3. Filter Business Unit & Visibilitas Mobile/Web
        if (!empty($filters['business_unit_ids'])) {
            $query->whereIn('product_accurates.business_unit_id', $filters['business_unit_ids']);
        } else {
            $query->whereHas('businessUnit', function ($buQuery) {
                $buQuery->where('is_active', true)->where('is_visible_mobile', true);
            });
        }

        // 4. Kurasi Kategori & Merek Aktif per Unit Usaha
        $this->applyCurationFilters($query, $filters['business_unit_ids']);

        // 4.1 Pengecualian Katalog E-Commerce (SKU spesifik & keyword, mis. BUNDLING)
        $this->catalogExclusionService->applyToProductQuery($query, 'product_accurates');

        // 5. Tokenized Multi-Word Search (misal: "iphone 13 128" cocok ke "HP 2ND IPHONE 13 - 128GB - MIDNIGHT")
        if ($filters['search'] !== '' && !in_array('search', $excludeKeys, true)) {
            $tokens = array_slice(
                array_values(array_filter(preg_split('/\s+/', $filters['search']) ?: [])),
                0,
                8
            );

            foreach ($tokens as $token) {
                $like = '%' . mb_strtolower($token) . '%';
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(product_accurates.name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(product_accurates.item_no) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(product_accurates.brandName, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(product_accurates.categoryName, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(product_accurates.proyek, \'\')) LIKE ?', [$like]);
                });
            }
        }

        // 6. Multi-Select Category (Case-insensitive exact match)
        if (!empty($filters['categories']) && !in_array('category', $excludeKeys, true)) {
            $this->applyCaseInsensitiveIn($query, 'product_accurates.categoryName', $filters['categories']);
        }

        // 7. Multi-Select Brand (Case-insensitive exact match -> menyatukan APPLE & Apple)
        if (!empty($filters['brands']) && !in_array('brand', $excludeKeys, true)) {
            $this->applyCaseInsensitiveIn($query, 'product_accurates.brandName', $filters['brands']);
        }

        // 8. Multi-Select Proyek / Garansi (RESMI, INTER, ACCESSORIES, SAB, SJU, dll.)
        if (!empty($filters['proyeks']) && !in_array('proyek', $excludeKeys, true)) {
            $this->applyCaseInsensitiveIn($query, 'product_accurates.proyek', $filters['proyeks']);
        }

        // 9. Multi-Select OS (IOS, ANDROID, NON)
        if (!empty($filters['os_list']) && !in_array('os', $excludeKeys, true)) {
            $this->applyCaseInsensitiveIn($query, 'product_accurates.os', $filters['os_list']);
        }

        // 10. Filter Kondisi (new | second)
        if ($filters['condition'] !== null && !in_array('condition', $excludeKeys, true)) {
            $this->applyConditionFilter($query, $filters['condition']);
        }

        // 11. Filter Rentang Harga (untuk Second ber-SN cocokkan harga efektif per IMEI; untuk reguler pakai base_price)
        if (($filters['min_price'] !== null && !in_array('min_price', $excludeKeys, true))
            || ($filters['max_price'] !== null && !in_array('max_price', $excludeKeys, true))) {
            $minP = !in_array('min_price', $excludeKeys, true) ? $filters['min_price'] : null;
            $maxP = !in_array('max_price', $excludeKeys, true) ? $filters['max_price'] : null;
            $secondSerSql = $this->getSecondSerializedSqlCondition('product_accurates');
            $priceWhIds = !empty($ctx['filter_warehouse_ids']) ? $ctx['filter_warehouse_ids'] : $ctx['all_online_warehouse_ids'];

            $query->where(function ($priceQ) use ($secondSerSql, $priceWhIds, $minP, $maxP) {
                $priceQ->where(function ($regQ) use ($secondSerSql, $minP, $maxP) {
                    $regQ->whereRaw("NOT ({$secondSerSql})");
                    if ($minP !== null) {
                        $regQ->where('product_accurates.base_price', '>=', $minP);
                    }
                    if ($maxP !== null) {
                        $regQ->where('product_accurates.base_price', '<=', $maxP);
                    }
                })->orWhere(function ($secQ) use ($secondSerSql, $priceWhIds, $minP, $maxP) {
                    $secQ->whereRaw($secondSerSql);
                    $this->applyPricedSecondSnFilter($secQ, $priceWhIds, $minP, $maxP);
                });
            });
        }

        // 12. Filter Sedang Flash Sale Aktif
        if ($filters['on_flash_sale'] && !in_array('on_flash_sale', $excludeKeys, true)) {
            if ($this->hasFlashSaleTables()) {
                $now = now()->toDateTimeString();
                $query->whereExists(function ($sub) use ($now) {
                    $sub->select(DB::raw(1))
                        ->from('ecommerce_flash_sale_items as fsi')
                        ->join('ecommerce_flash_sales as fs', 'fs.id', '=', 'fsi.flash_sale_id')
                        ->whereColumn('fsi.product_accurate_id', 'product_accurates.id')
                        ->where('fsi.is_active', true)
                        ->whereColumn('fsi.quota_stock', '>', 'fsi.sold_stock')
                        ->where('fs.is_active', true)
                        ->where('fs.start_time', '<=', $now)
                        ->where('fs.end_time', '>=', $now);
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // 13. Filter Khusus Unit yang Sudah Memiliki Laporan QC (device_inspections)
        if ($filters['has_qc_report'] && !in_array('has_qc_report', $excludeKeys, true)) {
            $whIds = $ctx['filter_warehouse_ids'];
            if (empty($whIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $nowStr = now()->toDateTimeString();
                $query->whereExists(function ($sub) use ($whIds, $nowStr) {
                    $sub->select(DB::raw(1))
                        ->from('product_serial_numbers as psn')
                        ->join('device_inspections as di', 'di.imei', '=', 'psn.serial_number')
                        ->where('psn.status', 'Available')
                        ->whereNotNull('psn.sell_price')
                        ->where('psn.sell_price', '>', 0)
                        ->whereIn('psn.warehouse_id', $whIds)
                        ->where(function ($matchQ) {
                            $matchQ->whereColumn('psn.product_accurate_id', 'product_accurates.id')
                                ->orWhere(function ($skuQ) {
                                    $skuQ->whereNull('psn.product_accurate_id')
                                        ->whereColumn('psn.item_no', 'product_accurates.item_no')
                                        ->where(function ($buMatch) {
                                            $buMatch->whereColumn('psn.business_unit_id', 'product_accurates.business_unit_id')
                                                ->orWhereNull('psn.business_unit_id');
                                        });
                                });
                        })
                        ->whereRaw(
                            "NOT EXISTS (SELECT 1 FROM online_stock_reservations osr WHERE osr.product_serial_number_id = psn.id AND UPPER(osr.status) = 'ACTIVE' AND (osr.expires_at IS NULL OR osr.expires_at > ?))",
                            [$nowStr]
                        );
                });
            }
        }

        return $query;
    }

    /**
     * Filter SQL ATP > 0: (Total Stok Fisik di Gudang Terpilih - Total Reservasi Online Aktif) > 0.
     * Menjamin produk yang stoknya habis karena sedang di-booking tidak tampil dengan stock: 0 di pagination.
     */
    protected function applyAtpInStockFilter(Builder $query, array $warehouseIds, string $fulfillmentType): void
    {
        if (empty($warehouseIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $whPlaceholders = implode(',', array_fill(0, count($warehouseIds), '?'));
        $vtPlaceholders = implode(',', array_fill(0, count(self::VARIANT_TYPES), '?'));
        $nowStr = now()->toDateTimeString();

        // Pada mode delivery, reservasi pool (warehouse_id IS NULL) ikut mengurangi kuota delivery
        $reservationWhClause = $fulfillmentType === 'delivery'
            ? "(osr.warehouse_id IS NULL OR osr.warehouse_id IN ({$whPlaceholders}))"
            : "osr.warehouse_id IN ({$whPlaceholders})";

        $sql = "(
            COALESCE((
                SELECT SUM(ws.stock)
                FROM warehouse_stocks ws
                WHERE ws.variant_id = product_accurates.id
                  AND ws.variant_type IN ({$vtPlaceholders})
                  AND ws.warehouse_id IN ({$whPlaceholders})
                  AND ws.stock > 0
            ), 0)
            -
            COALESCE((
                SELECT SUM(osr.qty)
                FROM online_stock_reservations osr
                WHERE osr.product_accurate_id = product_accurates.id
                  AND UPPER(osr.status) = 'ACTIVE'
                  AND (osr.expires_at IS NULL OR osr.expires_at > ?)
                  AND {$reservationWhClause}
            ), 0)
        ) > 0";

        $bindings = array_merge(
            self::VARIANT_TYPES,
            $warehouseIds,
            [$nowStr],
            $warehouseIds
        );

        $query->whereRaw($sql, $bindings);
    }

    /**
     * Filter SQL agar produk Second ber-SN hanya tampil jika memiliki >= 1 unit IMEI Available
     * yang sudah diisi sell_price > 0 dan belum terkunci reservasi online aktif.
     */
    protected function applyPricedSecondSnFilter(
        Builder $query,
        array $warehouseIds,
        ?float $minPrice = null,
        ?float $maxPrice = null
    ): void {
        if (empty($warehouseIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $whPlaceholders = implode(',', array_fill(0, count($warehouseIds), '?'));
        $nowStr = now()->toDateTimeString();

        $priceBoundsSql = '';
        $priceBindings = [];
        if ($minPrice !== null) {
            $priceBoundsSql .= ' AND psn_chk.sell_price >= ?';
            $priceBindings[] = $minPrice;
        }
        if ($maxPrice !== null) {
            $priceBoundsSql .= ' AND psn_chk.sell_price <= ?';
            $priceBindings[] = $maxPrice;
        }

        $sql = "EXISTS (
            SELECT 1
            FROM product_serial_numbers psn_chk
            WHERE psn_chk.status = 'Available'
              AND psn_chk.sell_price IS NOT NULL
              AND psn_chk.sell_price > 0
              AND psn_chk.warehouse_id IN ({$whPlaceholders})
              AND (
                  psn_chk.product_accurate_id = product_accurates.id
                  OR (
                      psn_chk.product_accurate_id IS NULL
                      AND psn_chk.item_no = product_accurates.item_no
                      AND (psn_chk.business_unit_id = product_accurates.business_unit_id OR psn_chk.business_unit_id IS NULL)
                  )
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM online_stock_reservations osr_chk
                  WHERE osr_chk.product_serial_number_id = psn_chk.id
                    AND UPPER(osr_chk.status) = 'ACTIVE'
                    AND (osr_chk.expires_at IS NULL OR osr_chk.expires_at > ?)
              )
              {$priceBoundsSql}
        )";

        $bindings = array_merge($warehouseIds, [$nowStr], $priceBindings);
        $query->whereRaw($sql, $bindings);
    }

    protected function getSecondSerializedSqlCondition(string $paAlias = 'product_accurates'): string
    {
        return "({$paAlias}.has_sn = 1 AND (
            {$paAlias}.business_unit_id = 2
            OR UPPER(COALESCE({$paAlias}.name, '')) LIKE '%HP 2ND%'
            OR UPPER(COALESCE({$paAlias}.name, '')) LIKE '%SECOND%'
            OR UPPER(COALESCE({$paAlias}.categoryName, '')) LIKE '%SECOND%'
            OR EXISTS (
                SELECT 1 FROM business_units bu_sec
                WHERE bu_sec.id = {$paAlias}.business_unit_id
                  AND (
                      UPPER(COALESCE(bu_sec.mobile_category, '')) = 'SECOND'
                      OR UPPER(COALESCE(bu_sec.code, '')) = 'SECOND'
                      OR UPPER(COALESCE(bu_sec.name, '')) LIKE '%SECOND%'
                  )
            )
        ))";
    }

    protected function isSecondSerializedProduct(ProductAccurate $product): bool
    {
        return (bool) $product->has_sn && $this->secondUnitService->isSecondProduct($product);
    }

    /**
     * Hydrate koleksi ProductSerialNumber menjadi payload kartu unit Second siap pakai untuk Mode 2 API.
     */
    protected function hydrateSecondUnitCards(Collection $serialNumbers, Collection $productsById, array $skuBuToProduct): Collection
    {
        if ($serialNumbers->isEmpty()) {
            return collect();
        }

        $imeis = $serialNumbers->pluck('serial_number')
            ->map(fn($s) => trim((string) $s))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $inspectionsGroupedByImei = DeviceInspection::with([
            'media',
            'inspectable' => fn($morphTo) => $morphTo->morphWith([
                SellPhone::class => ['media'],
                \App\Models\TradeIn::class => ['media'],
            ]),
        ])
            ->whereIn('imei', $imeis)
            ->orderByDesc('inspected_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn($row) => strtoupper(trim((string) $row->imei)));

        $sellPhonesByImei = SellPhone::with('media')
            ->whereIn('imei', $imeis)
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->get()
            ->groupBy(fn($row) => strtoupper(trim((string) $row->imei)))
            ->map(fn($group) => $group->first());

        $flashUnitRows = [];
        foreach ($serialNumbers as $snItem) {
            /** @var ProductAccurate|null $resolvedProd */
            $resolvedProd = $snItem->product_accurate_id ? $productsById->get((int) $snItem->product_accurate_id) : null;
            if (!$resolvedProd && !empty($snItem->item_no)) {
                $buKey = $snItem->business_unit_id ?? ($snItem->warehouse?->business_unit_id ?? 0);
                $resolvedProd = $skuBuToProduct[$snItem->item_no . '|' . $buKey]
                    ?? $skuBuToProduct[$snItem->item_no . '|0']
                    ?? null;
            }
            if ($resolvedProd && (float) $snItem->sell_price > 0) {
                $flashUnitRows[] = [
                    'unit_id' => (int) $snItem->id,
                    'product_accurate_id' => (int) $resolvedProd->id,
                    'normal_price' => (float) $snItem->sell_price,
                ];
            }
        }
        $flashByUnitId = app(FlashSalePricingService::class)->resolveForSecondUnits($flashUnitRows);

        return $serialNumbers->map(function (ProductSerialNumber $sn) use ($productsById, $skuBuToProduct, $inspectionsGroupedByImei, $sellPhonesByImei, $flashByUnitId) {
            /** @var ProductAccurate|null $product */
            $product = $sn->product_accurate_id ? $productsById->get((int) $sn->product_accurate_id) : null;
            if (!$product && !empty($sn->item_no)) {
                $buKey = $sn->business_unit_id ?? ($sn->warehouse?->business_unit_id ?? 0);
                $product = $skuBuToProduct[$sn->item_no . '|' . $buKey]
                    ?? $skuBuToProduct[$sn->item_no . '|0']
                    ?? null;
            }
            if (!$product) {
                return null;
            }

            $normImei = strtoupper(trim((string) $sn->serial_number));
            /** @var \Illuminate\Support\Collection<int, DeviceInspection>|null $inspectionGroup */
            $inspectionGroup = $inspectionsGroupedByImei->get($normImei);
            /** @var DeviceInspection|null $inspection */
            $inspection = $inspectionGroup?->first();
            /** @var SellPhone|null $sellPhone */
            $sellPhone = $sellPhonesByImei->get($normImei);
            $qcProfile = $this->secondUnitService->formatInspectionForCustomer($inspection, $inspectionGroup, true, $sellPhone);
            $unitPrice = (float) $sn->sell_price;
            $primaryImage = !empty($qcProfile['qc_photos']) ? $qcProfile['qc_photos'][0] : $this->resolvePrimaryImage($product);
            $flashInfo = $flashByUnitId[(int) $sn->id] ?? null;
            $flashPrice = $flashInfo ? (float) $flashInfo['flash_sale_price'] : null;

            return [
                'unit_id' => $sn->id,
                'unit_code' => 'UNIT-' . $sn->id,
                'masked_imei' => $this->secondUnitService->maskImei((string) $sn->serial_number),
                'product_id' => $product->id,
                'slug' => $this->makeProductSlug($product),
                'item_no' => $product->item_no,
                'name' => $product->name,
                'brand' => $product->brandName,
                'category' => $product->categoryName,
                'proyek' => $product->proyek,
                'os' => $product->os,
                'condition' => 'second',
                'price' => $unitPrice,
                'formatted_price' => 'Rp ' . number_format($unitPrice, 0, ',', '.'),
                'is_flash_sale' => $flashInfo !== null,
                'is_unit_specific_flash_sale' => (bool) ($flashInfo['is_unit_specific'] ?? false),
                'flash_sale_price' => $flashPrice,
                'formatted_flash_sale_price' => $flashPrice !== null ? 'Rp ' . number_format($flashPrice, 0, ',', '.') : null,
                'flash_sale_title' => $flashInfo['flash_sale_title'] ?? null,
                'flash_sale_end_time' => $flashInfo['flash_sale_end_time'] ?? null,
                'flash_sale_seconds_remaining' => $flashInfo['flash_sale_seconds_remaining'] ?? null,
                'flash_sale_available_stock' => $flashInfo['available_quota'] ?? null,
                'flash_sale_stock_percentage' => $flashInfo['stock_percentage'] ?? null,
                'original_price' => $flashInfo ? (float) $flashInfo['original_price'] : $unitPrice,
                'formatted_original_price' => 'Rp ' . number_format($flashInfo ? (float) $flashInfo['original_price'] : $unitPrice, 0, ',', '.'),
                'discount_percent' => $flashInfo ? (int) $flashInfo['discount_percent'] : 0,
                'sku_base_price' => (float) $product->base_price,
                'price_notes' => $sn->price_notes,
                'receipt_date' => $sn->receipt_date,
                'warehouse' => $sn->warehouse ? [
                    'id' => $sn->warehouse->id,
                    'name' => $sn->warehouse->name,
                    'city' => $sn->warehouse->city,
                    'address' => $sn->warehouse->address,
                    'allow_store_pickup' => (bool) $sn->warehouse->allow_store_pickup,
                    'allow_online_delivery' => (bool) $sn->warehouse->allow_online_delivery,
                ] : null,
                'qc' => array_merge($qcProfile, [
                    'qc_status' => $sn->qc_status,
                    'sell_phone_minus' => $sellPhone?->minus_desc,
                ]),
                'is_featured' => (bool) ($product->is_featured ?? false),
                'featured_order' => $product->featured_order !== null ? (int) $product->featured_order : null,
                'image_url' => $primaryImage,
                'business_unit' => $this->formatBusinessUnit($product->businessUnit),
            ];
        })->filter()->values();
    }

    protected function applyConditionFilter(Builder $query, string $condition): void
    {
        $secondClause = function ($q) {
            $q->where('product_accurates.business_unit_id', 2)
                ->orWhereRaw("UPPER(COALESCE(product_accurates.name, '')) LIKE '%HP 2ND%'")
                ->orWhereRaw("UPPER(COALESCE(product_accurates.name, '')) LIKE '%SECOND%'")
                ->orWhereRaw("UPPER(COALESCE(product_accurates.categoryName, '')) LIKE '%SECOND%'")
                ->orWhereHas('businessUnit', function ($buQ) {
                    $buQ->whereRaw("UPPER(COALESCE(mobile_category, '')) = 'SECOND'")
                        ->orWhereRaw("UPPER(COALESCE(code, '')) = 'SECOND'")
                        ->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%SECOND%'");
                });
        };

        if ($condition === 'second') {
            $query->where($secondClause);
        } else {
            $query->whereNot($secondClause);
        }
    }

    protected function buildEffectivePriceSqlExpression(array $warehouseIds): array
    {
        if (empty($warehouseIds)) {
            return [
                'sql' => 'COALESCE(product_accurates.base_price, 0)',
                'bindings' => [],
            ];
        }

        $whPlaceholders = implode(',', array_fill(0, count($warehouseIds), '?'));
        $secondSerSql = $this->getSecondSerializedSqlCondition('product_accurates');
        $nowStr = now()->toDateTimeString();
        $priceExpr = "CASE
            WHEN {$secondSerSql} THEN COALESCE((
                SELECT MIN(psn_s.sell_price)
                FROM product_serial_numbers psn_s
                WHERE psn_s.status = 'Available'
                  AND psn_s.sell_price IS NOT NULL
                  AND psn_s.sell_price > 0
                  AND psn_s.warehouse_id IN ({$whPlaceholders})
                  AND (
                      psn_s.product_accurate_id = product_accurates.id
                      OR (psn_s.product_accurate_id IS NULL AND psn_s.item_no = product_accurates.item_no AND (psn_s.business_unit_id = product_accurates.business_unit_id OR psn_s.business_unit_id IS NULL))
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM online_stock_reservations osr_s
                      WHERE osr_s.product_serial_number_id = psn_s.id
                        AND UPPER(osr_s.status) = 'ACTIVE'
                        AND (osr_s.expires_at IS NULL OR osr_s.expires_at > ?)
                  )
            ), product_accurates.base_price)
            ELSE product_accurates.base_price
        END";

        return [
            'sql' => $priceExpr,
            'bindings' => array_merge($warehouseIds, [$nowStr]),
        ];
    }

    protected function applySecondUnitRecommendedSort(Builder $snQuery, ?int $primaryBuId = 2): void
    {
        if (Schema::hasTable('product_accurates')) {
            if (Schema::hasColumn('product_accurates', 'is_featured')) {
                $snQuery->orderByRaw('CASE WHEN COALESCE(pa_direct.is_featured, 0) = 1 THEN 0 ELSE 1 END ASC');
            }
            if (Schema::hasColumn('product_accurates', 'featured_order')) {
                $snQuery->orderByRaw('COALESCE(pa_direct.featured_order, 9999) ASC');
            }
        }

        $priorityOrder = CatalogMerchandisingHelper::getBrandPriorityForBu($primaryBuId);
        if (!empty($priorityOrder)) {
            $whenParts = [];
            foreach ($priorityOrder as $idx => $brand) {
                $whenParts[] = "WHEN ? THEN {$idx}";
            }
            $whenSql = implode(' ', $whenParts);
            $snQuery->orderByRaw(
                "CASE UPPER(TRIM(COALESCE(pa_direct.brandName, ''))) {$whenSql} ELSE 999 END ASC",
                $priorityOrder
            );
        }

        $photoConds = [];
        $photoBindings = [];
        if (Schema::hasTable('device_inspections')) {
            $photoConds[] = 'EXISTS (SELECT 1 FROM device_inspections di_ord WHERE di_ord.imei = product_serial_numbers.serial_number)';
        }
        if (Schema::hasTable('media')) {
            $photoConds[] = 'EXISTS (SELECT 1 FROM media m_ord WHERE m_ord.model_id = pa_direct.id AND m_ord.model_type IN (?, ?))';
            $photoBindings[] = ProductAccurate::class;
            $photoBindings[] = 'ProductAccurate';
        }
        if (Schema::hasTable('product_accurates') && Schema::hasColumn('product_accurates', 'media_source_product_id')) {
            $photoConds[] = 'pa_direct.media_source_product_id IS NOT NULL';
        }
        if (!empty($photoConds)) {
            $snQuery->orderByRaw('CASE WHEN (' . implode(' OR ', $photoConds) . ') THEN 0 ELSE 1 END ASC', $photoBindings);
        }

        $snQuery->orderByRaw("CASE
            WHEN UPPER(COALESCE(pa_direct.categoryName, '')) LIKE '%TABLET%'
              OR UPPER(COALESCE(pa_direct.categoryName, '')) LIKE '%TAB%'
              OR UPPER(COALESCE(pa_direct.name, '')) LIKE 'TAB%'
              OR UPPER(COALESCE(pa_direct.name, '')) LIKE 'IPAD%'
            THEN 1 ELSE 0 END ASC");

        $snQuery->orderByDesc('product_serial_numbers.sell_price')
            ->orderByDesc('product_serial_numbers.id');
    }

    protected function applySorting(Builder $query, string $sort, array $warehouseIds, ?int $primaryBuId = null): void
    {
        switch ($sort) {
            case 'recommended':
                $priceSql = $this->buildEffectivePriceSqlExpression($warehouseIds);
                CatalogMerchandisingHelper::applyRecommendedSqlOrder(
                    $query,
                    CatalogMerchandisingHelper::getBrandPriorityForBu($primaryBuId),
                    $priceSql['sql'],
                    $priceSql['bindings'],
                    'product_accurates'
                );
                break;
            case 'price_asc':
            case 'price_desc':
                $dir = $sort === 'price_desc' ? 'DESC' : 'ASC';
                if (!empty($warehouseIds)) {
                    $priceSql = $this->buildEffectivePriceSqlExpression($warehouseIds);
                    $query->orderByRaw("{$priceSql['sql']} {$dir}", $priceSql['bindings'])
                        ->orderByDesc('product_accurates.id');
                } else {
                    $query->orderBy('product_accurates.base_price', $sort === 'price_desc' ? 'desc' : 'asc')
                        ->orderByDesc('product_accurates.id');
                }
                break;
            case 'name_asc':
                $query->orderBy('product_accurates.name', 'asc');
                break;
            case 'name_desc':
                $query->orderBy('product_accurates.name', 'desc');
                break;
            case 'stock_desc':
                if (!empty($warehouseIds)) {
                    $whPlaceholders = implode(',', array_fill(0, count($warehouseIds), '?'));
                    $vtPlaceholders = implode(',', array_fill(0, count(self::VARIANT_TYPES), '?'));
                    $stockSub = "COALESCE((
                        SELECT SUM(ws.stock)
                        FROM warehouse_stocks ws
                        WHERE ws.variant_id = product_accurates.id
                          AND ws.variant_type IN ({$vtPlaceholders})
                          AND ws.warehouse_id IN ({$whPlaceholders})
                          AND ws.stock > 0
                    ), 0)";
                    $query->orderByRaw("{$stockSub} DESC", array_merge(self::VARIANT_TYPES, $warehouseIds))
                        ->orderByDesc('product_accurates.id');
                } else {
                    $query->orderByDesc('product_accurates.stock')
                        ->orderByDesc('product_accurates.id');
                }
                break;
            case 'best_seller':
                $vtPlaceholders = implode(',', array_fill(0, count(self::VARIANT_TYPES), '?'));
                $soldSub = "COALESCE((
                    SELECT SUM(oi.qty)
                    FROM order_items oi
                    INNER JOIN orders o ON o.id = oi.order_id
                    WHERE oi.product_variant_id = product_accurates.id
                      AND oi.product_variant_type IN ({$vtPlaceholders})
                      AND UPPER(COALESCE(o.order_status, '')) IN ('PAID', 'PROCESSING', 'SHIPPED', 'COMPLETED')
                ), 0)";
                $query->orderByRaw("{$soldSub} DESC", self::VARIANT_TYPES)
                    ->orderByDesc('product_accurates.id');
                break;
            case 'latest':
            default:
                $query->orderByDesc('product_accurates.id');
                break;
        }
    }

    /**
     * Agregasi facet teks dengan normalisasi case-insensitive (menggabungkan APPLE & Apple) + count.
     *
     * @return array<int, array{name: string, count: int}>
     */
    protected function aggregateStringFacet(Builder $query, string $column): array
    {
        $rows = $query
            ->whereNotNull("product_accurates.{$column}")
            ->where("product_accurates.{$column}", '!=', '')
            ->selectRaw("TRIM(product_accurates.{$column}) as facet_value, COUNT(*) as total_count")
            ->groupBy(DB::raw("TRIM(product_accurates.{$column})"))
            ->get();

        // Gabungkan label yang hanya berbeda kapitalisasi (pilih ejaan yang populasinya terbanyak)
        $merged = [];
        foreach ($rows as $row) {
            $label = trim((string) $row->facet_value);
            if ($label === '') {
                continue;
            }
            $key = mb_strtolower($label);
            $cnt = (int) $row->total_count;

            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'name' => $label,
                    'dominant_count' => $cnt,
                    'count' => $cnt,
                ];
            } else {
                $merged[$key]['count'] += $cnt;
                if ($cnt > $merged[$key]['dominant_count']) {
                    $merged[$key]['name'] = $label;
                    $merged[$key]['dominant_count'] = $cnt;
                }
            }
        }

        uasort($merged, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        return array_values(array_map(fn($entry) => [
            'name' => $entry['name'],
            'count' => $entry['count'],
        ], $merged));
    }

    /**
     * Ambil peta harga Flash Sale aktif secara batch untuk array ID produk (0 N+1).
     */
    protected function getActiveFlashSaleMap(array $productIds, array $normalPriceByProductId = []): array
    {
        return app(FlashSalePricingService::class)->resolveForProducts($productIds, $normalPriceByProductId);
    }

    /**
     * Perkaya array unit fisik Second (/units & preview di detail) dengan harga Flash Sale aktif (prioritas per-IMEI -> SKU).
     *
     * @param array<int, array<string, mixed>> $units
     * @return array<int, array<string, mixed>>
     */
    protected function applyFlashSaleToUnitArrays(array $units, int $productId): array
    {
        if (empty($units)) {
            return [];
        }

        $rows = [];
        foreach ($units as $u) {
            $uId = (int) ($u['unit_id'] ?? 0);
            $normalPrice = (float) ($u['price'] ?? 0);
            if ($uId > 0 && $normalPrice > 0) {
                $rows[] = [
                    'unit_id' => $uId,
                    'product_accurate_id' => $productId,
                    'normal_price' => $normalPrice,
                ];
            }
        }

        $flashMap = app(FlashSalePricingService::class)->resolveForSecondUnits($rows);

        return array_map(function (array $u) use ($flashMap) {
            $uId = (int) ($u['unit_id'] ?? 0);
            $normalPrice = (float) ($u['price'] ?? 0);
            $flashInfo = $flashMap[$uId] ?? null;
            $flashPrice = $flashInfo ? (float) $flashInfo['flash_sale_price'] : null;

            $u['is_flash_sale'] = $flashInfo !== null;
            $u['is_unit_specific_flash_sale'] = (bool) ($flashInfo['is_unit_specific'] ?? false);
            $u['flash_sale_price'] = $flashPrice;
            $u['formatted_flash_sale_price'] = $flashPrice !== null ? 'Rp ' . number_format($flashPrice, 0, ',', '.') : null;
            $u['flash_sale_title'] = $flashInfo['flash_sale_title'] ?? null;
            $u['flash_sale_end_time'] = $flashInfo['flash_sale_end_time'] ?? null;
            $u['flash_sale_seconds_remaining'] = $flashInfo['flash_sale_seconds_remaining'] ?? null;
            $u['flash_sale_available_stock'] = $flashInfo['available_quota'] ?? null;
            $u['flash_sale_stock_percentage'] = $flashInfo['stock_percentage'] ?? null;
            $u['original_price'] = $flashInfo ? (float) $flashInfo['original_price'] : $normalPrice;
            $u['formatted_original_price'] = 'Rp ' . number_format($u['original_price'], 0, ',', '.');
            $u['discount_percent'] = $flashInfo ? (int) $flashInfo['discount_percent'] : 0;

            return $u;
        }, $units);
    }

    protected function hasFlashSaleTables(): bool
    {
        if (self::$hasFlashSaleTables === null) {
            self::$hasFlashSaleTables = Schema::hasTable('ecommerce_flash_sales')
                && Schema::hasTable('ecommerce_flash_sale_items');
        }
        return self::$hasFlashSaleTables;
    }

    /**
     * Cari produk berdasarkan numeric ID, item_no (SKU), atau Web SEO slug (`iphone-13-128gb-123`).
     */
    protected function resolveProductByIdentifier(string $identifier, array $relations = []): ?ProductAccurate
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        $query = ProductAccurate::with($relations);

        if (ctype_digit($clean)) {
            return $query->find((int) $clean);
        }

        // Cek exact match item_no terlebih dahulu (case-insensitive)
        $bySku = (clone $query)
            ->whereRaw('LOWER(item_no) = ?', [mb_strtolower($clean)])
            ->first();
        if ($bySku) {
            return $bySku;
        }

        // Fallback Web SEO slug berakhiran `-{id}` (contoh: hp-2nd-iphone-13-128gb-452)
        if (preg_match('/-(\d+)$/', $clean, $matches)) {
            return (clone $query)->find((int) $matches[1]);
        }

        return null;
    }

    protected function makeProductSlug(ProductAccurate $product): string
    {
        $base = Str::slug((string) ($product->name ?: $product->item_no ?: 'produk'));
        return ($base !== '' ? $base : 'produk') . '-' . $product->id;
    }

    protected function resolvePrimaryImage(ProductAccurate $product): ?string
    {
        return $product->getEffectiveCoverUrl();
    }

    protected function collectAllImages(ProductAccurate $product): array
    {
        return $product->getEffectiveImageUrls();
    }

    protected function formatBusinessUnit(?BusinessUnit $bu): ?array
    {
        if (!$bu) {
            return null;
        }
        return [
            'id' => $bu->id,
            'name' => $bu->mobile_display_name ?: $bu->name,
            'code' => $bu->code,
            'category' => $bu->mobile_category ?: 'GENERAL',
            'logo_url' => $bu->getFirstMediaUrl('logo') ?: null,
            'brand_color' => $bu->brand_color,
            'warranty_highlight' => $bu->warranty_highlight,
        ];
    }

    protected function formatAppliedFilters(array $filters): array
    {
        return [
            'business_unit_ids' => $filters['business_unit_ids'],
            'fulfillment_type' => $filters['fulfillment_type'],
            'warehouse_ids' => $filters['warehouse_ids'],
            'cities' => $filters['cities'],
            'search' => $filters['search'] !== '' ? $filters['search'] : null,
            'categories' => $filters['categories'],
            'brands' => $filters['brands'],
            'proyeks' => $filters['proyeks'],
            'os' => $filters['os_list'],
            'condition' => $filters['condition'],
            'min_price' => $filters['min_price'],
            'max_price' => $filters['max_price'],
            'on_flash_sale' => $filters['on_flash_sale'],
            'has_qc_report' => $filters['has_qc_report'],
            'in_stock_only' => $filters['in_stock_only'],
            'exclude_addon' => $filters['exclude_addon'],
            'sort' => $filters['sort'],
        ];
    }

    protected function getSortOptions(): array
    {
        return [
            ['value' => 'recommended', 'label' => 'Unggulan'],
            ['value' => 'latest', 'label' => 'Terbaru'],
            ['value' => 'best_seller', 'label' => 'Terlaris'],
            ['value' => 'price_asc', 'label' => 'Harga Terendah'],
            ['value' => 'price_desc', 'label' => 'Harga Tertinggi'],
            ['value' => 'stock_desc', 'label' => 'Stok Terbanyak'],
            ['value' => 'name_asc', 'label' => 'Nama A-Z'],
            ['value' => 'name_desc', 'label' => 'Nama Z-A'],
        ];
    }

    protected function applyCaseInsensitiveIn(Builder $query, string $column, array $values): void
    {
        $lowerValues = array_values(array_unique(array_filter(array_map(
            fn($v) => mb_strtolower(trim((string) $v)),
            $values
        ))));
        if (empty($lowerValues)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($lowerValues), '?'));
        $query->whereRaw("LOWER(TRIM(COALESCE({$column}, ''))) IN ({$placeholders})", $lowerValues);
    }

    protected function inArrayCaseInsensitive(string $needle, array $haystack): bool
    {
        $lowerNeedle = mb_strtolower(trim($needle));
        foreach ($haystack as $item) {
            if (mb_strtolower(trim((string) $item)) === $lowerNeedle) {
                return true;
            }
        }
        return false;
    }

    protected function parseCsvList($value): array
    {
        if (is_array($value)) {
            $raw = $value;
        } elseif (is_string($value) && trim($value) !== '') {
            $raw = explode(',', $value);
        } else {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn($v) => trim((string) $v),
            $raw
        ), fn($v) => $v !== '')));
    }

    protected function parseIntList($value): array
    {
        $items = $this->parseCsvList($value);
        return array_values(array_unique(array_filter(array_map('intval', $items), fn($id) => $id > 0)));
    }

    protected function parseBool($value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $parsed === null ? $default : $parsed;
    }

    protected function parseBatteryHealthNumber(?string $bh): ?int
    {
        if ($bh === null || trim($bh) === '') {
            return null;
        }
        if (preg_match('/(\d+)/', $bh, $matches)) {
            return (int) $matches[1];
        }
        return null;
    }

    protected function getActiveCategoriesForBu(int $buId): ?array
    {
        $settingService = app(SettingService::class);
        $saved = $settingService->get("ecommerce_active_categories_{$buId}");
        if ($saved === null) {
            $saved = $settingService->get("ecommerce_categories_{$buId}");
        }
        if (is_string($saved)) {
            $decoded = json_decode($saved, true);
            return is_array($decoded) ? $decoded : null;
        }
        return is_array($saved) ? $saved : null;
    }

    protected function getActiveBrandsForBu(int $buId): ?array
    {
        $settingService = app(SettingService::class);
        $saved = $settingService->get("ecommerce_active_brands_{$buId}");
        if ($saved === null) {
            $saved = $settingService->get("ecommerce_brands_{$buId}");
        }
        if (is_string($saved)) {
            $decoded = json_decode($saved, true);
            return is_array($decoded) ? $decoded : null;
        }
        return is_array($saved) ? $saved : null;
    }

    /**
     * Terapkan kurasi Kategori & Merek aktif per Business Unit (mendukung 1 atau multi BU).
     *
     * @param Builder $query
     * @param array<int> $businessUnitIds
     */
    protected function applyCurationFilters(Builder $query, array $businessUnitIds): void
    {
        $targetBus = !empty($businessUnitIds)
            ? BusinessUnit::whereIn('id', $businessUnitIds)->get()
            : BusinessUnit::where('is_active', true)->where('is_visible_mobile', true)->get();

        if ($targetBus->isEmpty()) {
            return;
        }

        $query->where(function ($rootQ) use ($targetBus) {
            foreach ($targetBus as $bu) {
                $cats = $this->getActiveCategoriesForBu($bu->id);
                $brands = $this->getActiveBrandsForBu($bu->id);

                $rootQ->orWhere(function ($buQ) use ($bu, $cats, $brands) {
                    $buQ->where('product_accurates.business_unit_id', $bu->id);

                    if ($cats !== null) {
                        $this->applyCaseInsensitiveIn($buQ, 'product_accurates.categoryName', $cats);
                    } else {
                        $buQ->where(function ($q) {
                            $q->whereNull('product_accurates.categoryName')
                                ->orWhere(function ($sub) {
                                    $sub->where('product_accurates.categoryName', 'not like', '%LDU%')
                                        ->where('product_accurates.categoryName', 'not like', '%DEMO%');
                                });
                        });
                    }

                    if ($brands !== null) {
                        $this->applyCaseInsensitiveIn($buQ, 'product_accurates.brandName', $brands);
                    }
                });
            }
        });
    }
}
