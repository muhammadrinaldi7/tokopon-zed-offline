<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\DeviceInspection;
use App\Models\EcommerceFlashSaleItem;
use App\Models\OnlineStockReservation;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\ProductVariant;
use App\Models\SellPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChatProductService
{
    public const DEFAULT_PLACEHOLDER_IMAGE = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80';

    protected OnlineStockService $onlineStockService;
    protected SecondUnitShowcaseService $secondUnitService;
    protected static ?bool $hasFlashSaleTables = null;
    protected static ?bool $hasConvSnCol = null;
    protected static ?bool $hasMsgSnCol = null;

    public function __construct(
        OnlineStockService $onlineStockService,
        SecondUnitShowcaseService $secondUnitService
    ) {
        $this->onlineStockService = $onlineStockService;
        $this->secondUnitService = $secondUnitService;
    }

    public function hasConversationSerialColumn(): bool
    {
        if (self::$hasConvSnCol === null) {
            self::$hasConvSnCol = Schema::hasTable('conversations')
                && Schema::hasColumn('conversations', 'product_serial_number_id');
        }
        return self::$hasConvSnCol;
    }

    public function hasMessageSerialColumn(): bool
    {
        if (self::$hasMsgSnCol === null) {
            self::$hasMsgSnCol = Schema::hasTable('messages')
                && Schema::hasColumn('messages', 'product_serial_number_id');
        }
        return self::$hasMsgSnCol;
    }

    public static function productEagerRelations(): array
    {
        return [
            'businessUnit',
            'media',
            'product.media',
            'productVariants.media',
            'secondProductVariants.media',
            'warehouseStocks',
        ];
    }

    public static function unitEagerRelations(): array
    {
        return [
            'warehouse',
            'businessUnit',
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
        ];
    }

    /**
     * Resolve pilihan produk dan/atau unit IMEI dari input request chat secara aman.
     * Memprioritaskan `unit_id` / `product_serial_number_id` agar ID unit Second tidak bertabrakan dengan SKU.
     *
     * @return array{
     *     product: ?ProductAccurate,
     *     unit: ?ProductSerialNumber,
     *     product_accurate_id: ?int,
     *     unit_id: ?int,
     *     requested: bool,
     *     matched: bool
     * }
     */
    public function resolveSelectionFromInput(array $input): array
    {
        $unitId = $this->toPositiveInt($input['unit_id'] ?? $input['product_serial_number_id'] ?? null);
        $unitCode = trim((string) ($input['unit_code'] ?? ''));
        if ($unitId === null && $unitCode !== '' && preg_match('/^UNIT-(\d+)$/i', $unitCode, $m)) {
            $unitId = $this->toPositiveInt($m[1]);
        }

        $imeiInput = trim((string) ($input['imei'] ?? $input['serial_number'] ?? ''));
        $messageText = (string) ($input['message'] ?? '');
        if ($unitId === null && $messageText !== '' && preg_match('/\bUNIT-(\d+)\b/i', $messageText, $m)) {
            $unitId = $this->toPositiveInt($m[1]);
        }

        $explicitPaId = $this->toPositiveInt($input['product_accurate_id'] ?? null);
        $legacyProductId = $this->toPositiveInt($input['product_id'] ?? null);
        $requested = ($unitId !== null || $imeiInput !== '' || $explicitPaId !== null || $legacyProductId !== null);

        $unit = null;
        $product = null;

        if ($unitId !== null) {
            $unit = ProductSerialNumber::with(self::unitEagerRelations())->find($unitId);
            if ($unit) {
                $product = $this->resolveProductForUnit($unit);
            }
        }

        if (!$unit && $imeiInput !== '') {
            $unit = ProductSerialNumber::with(self::unitEagerRelations())
                ->where('serial_number', $imeiInput)
                ->latest('id')
                ->first();
            if ($unit) {
                $product = $this->resolveProductForUnit($unit);
            }
        }

        if (!$product && $explicitPaId !== null) {
            $product = ProductAccurate::with(self::productEagerRelations())->find($explicitPaId);
        }

        if (!$product && $legacyProductId !== null && $unitId === null) {
            $product = ProductAccurate::with(self::productEagerRelations())->find($legacyProductId);
            if (!$product) {
                $variantPaId = ProductVariant::where('product_id', $legacyProductId)
                    ->whereNotNull('product_accurate_id')
                    ->value('product_accurate_id');
                if ($variantPaId) {
                    $product = ProductAccurate::with(self::productEagerRelations())->find((int) $variantPaId);
                }
            }
        }

        return [
            'product' => $product,
            'unit' => $unit,
            'product_accurate_id' => $product?->id,
            'unit_id' => $unit?->id,
            'requested' => $requested,
            'matched' => ($product !== null || $unit !== null),
        ];
    }

    /**
     * Resolve SKU ProductAccurate dari sebuah ProductSerialNumber (baik relasi langsung maupun fallback item_no+BU).
     */
    public function resolveProductForUnit(ProductSerialNumber $unit): ?ProductAccurate
    {
        if ($unit->product_accurate_id) {
            if ($unit->relationLoaded('productAccurate') && $unit->productAccurate) {
                return $unit->productAccurate;
            }
            $direct = ProductAccurate::with(self::productEagerRelations())->find($unit->product_accurate_id);
            if ($direct) {
                return $direct;
            }
        }

        if (empty($unit->item_no)) {
            return null;
        }

        $buId = $unit->business_unit_id ?: $unit->warehouse?->business_unit_id;
        $query = ProductAccurate::with(self::productEagerRelations())
            ->where('item_no', $unit->item_no);

        if ($buId) {
            $exactBu = (clone $query)->where('business_unit_id', $buId)->first();
            if ($exactBu) {
                return $exactBu;
            }
        }

        return $query->first();
    }

    /**
     * Tentukan Business Unit ID yang akurat dari unit atau produk.
     */
    public function resolveBusinessUnitId(?ProductAccurate $product, ?ProductSerialNumber $unit = null): ?int
    {
        $directBuId = $unit?->warehouse?->business_unit_id
            ?: $unit?->business_unit_id
            ?: $product?->business_unit_id;

        if ($directBuId) {
            return (int) $directBuId;
        }

        if (!$product) {
            return null;
        }

        if ($this->secondUnitService->isSecondProduct($product)) {
            $id = BusinessUnit::where('is_active', true)
                ->where(function ($q) {
                    $q->where('mobile_category', 'SECOND')
                        ->orWhereRaw("LOWER(COALESCE(code, '')) IN ('second', 'gsk')")
                        ->orWhere('name', 'like', '%Second%')
                        ->orWhere('name', 'like', '%GSK%');
                })
                ->value('id');

            return $id ? (int) $id : null;
        }

        $id = BusinessUnit::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('mobile_category')
                    ->orWhere('mobile_category', '!=', 'SECOND');
            })
            ->orderBy('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Samakan urutan fallback gambar kartu produk dengan ProductController::resolvePrimaryImage.
     */
    public function resolvePrimaryImage(?ProductAccurate $product, ?string $preferredQcPhoto = null): string
    {
        if (!empty($preferredQcPhoto)) {
            return $preferredQcPhoto;
        }

        if ($product) {
            if ($product->hasMedia('cover')) {
                return $product->getFirstMediaUrl('cover');
            }
            if ($product->product && $product->product->hasMedia('cover')) {
                return $product->product->getFirstMediaUrl('cover');
            }
            if ($product->relationLoaded('productVariants') ? $product->productVariants->isNotEmpty() : $product->productVariants()->exists()) {
                $firstVariant = $product->productVariants->first();
                if ($firstVariant && $firstVariant->hasMedia('variant_image')) {
                    return $firstVariant->getFirstMediaUrl('variant_image');
                }
            }
            if ($product->relationLoaded('secondProductVariants') ? $product->secondProductVariants->isNotEmpty() : $product->secondProductVariants()->exists()) {
                $firstSecondVariant = $product->secondProductVariants->first();
                if ($firstSecondVariant && $firstSecondVariant->hasMedia('variant_image')) {
                    return $firstSecondVariant->getFirstMediaUrl('variant_image');
                }
            }
        }

        return self::DEFAULT_PLACEHOLDER_IMAGE;
    }

    /**
     * Precompute batch metrik harga, flash sale, stok online, dan QC unit untuk mencegah N+1.
     */
    public function buildPrecomputedContext(Collection $products, Collection $units): array
    {
        $productIds = $products->pluck('id')->filter()->map(fn($id) => (int) $id)->unique()->values()->all();
        $flashMap = $this->getActiveFlashSaleMap($productIds);

        $deliveryWhIds = $this->onlineStockService->getOnlineWarehouses(null, 'delivery')
            ->pluck('id')->map(fn($id) => (int) $id)->all();
        $pickupWhIds = $this->onlineStockService->getOnlineWarehouses(null, 'pickup')
            ->pluck('id')->map(fn($id) => (int) $id)->all();

        $secondProductIds = [];
        $regularProductIds = [];
        foreach ($products as $p) {
            if ($p instanceof ProductAccurate) {
                if ($p->has_sn && $this->secondUnitService->isSecondProduct($p)) {
                    $secondProductIds[] = (int) $p->id;
                } else {
                    $regularProductIds[] = (int) $p->id;
                }
            }
        }

        $secondMetrics = !empty($secondProductIds)
            ? $this->secondUnitService->getBatchPricedSecondMetrics($secondProductIds, $deliveryWhIds, $pickupWhIds)
            : [];

        $regularStocks = !empty($regularProductIds)
            ? $this->onlineStockService->getBatchAvailableStock($regularProductIds, $deliveryWhIds, $pickupWhIds)
            : [];

        $imeis = $units->pluck('serial_number')
            ->map(fn($s) => trim((string) $s))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $inspectionsByImei = !empty($imeis)
            ? DeviceInspection::with([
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
                ->groupBy(fn($row) => strtoupper(trim((string) $row->imei)))
            : collect();

        $sellPhonesByImei = !empty($imeis)
            ? SellPhone::with('media')
                ->whereIn('imei', $imeis)
                ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                ->latest('id')
                ->get()
                ->groupBy(fn($row) => strtoupper(trim((string) $row->imei)))
                ->map(fn($group) => $group->first())
            : collect();

        return [
            'flash_map' => $flashMap,
            'delivery_wh_ids' => $deliveryWhIds,
            'pickup_wh_ids' => $pickupWhIds,
            'second_metrics' => $secondMetrics,
            'regular_stocks' => $regularStocks,
            'inspections_by_imei' => $inspectionsByImei,
            'sell_phones_by_imei' => $sellPhonesByImei,
        ];
    }

    /**
     * Format kartu produk chat yang konsisten dengan harga efektif web (per-IMEI, grouped Second, Flash Sale).
     *
     * @param string $audience 'customer' (IMEI selalu disensor) | 'cs' (IMEI penuh ikut dikirim)
     */
    public function formatProductPayload(
        ?ProductAccurate $product,
        ?ProductSerialNumber $unit = null,
        ?array $metadata = null,
        string $audience = 'customer',
        ?array $precomputed = null
    ): ?array {
        $snapshot = is_array($metadata['product_snapshot'] ?? null) ? $metadata['product_snapshot'] : null;

        if (!$product && $unit) {
            $product = $this->resolveProductForUnit($unit);
        }

        if (!$unit && !empty($snapshot['unit_id'])) {
            $unit = ProductSerialNumber::with(['warehouse', 'businessUnit'])->find((int) $snapshot['unit_id']);
            if (!$product && $unit) {
                $product = $this->resolveProductForUnit($unit);
            }
        }

        if (!$product && !$snapshot) {
            return null;
        }

        $pId = $product?->id ?? ($snapshot['id'] ?? null);
        $isSecond = $product
            ? $this->secondUnitService->isSecondProduct($product)
            : (bool) ($snapshot['is_second'] ?? false);
        $isSecondSerialized = $product
            ? ((bool) $product->has_sn && $isSecond)
            : ($isSecond && (!empty($unit) || !empty($snapshot['unit_id'])));

        if ($precomputed === null) {
            $precomputed = $this->buildPrecomputedContext(
                $product ? collect([$product]) : collect(),
                $unit ? collect([$unit]) : collect()
            );
        }

        $unitId = $unit?->id ?? ($snapshot['unit_id'] ?? null);
        $rawImei = trim((string) ($unit?->serial_number ?? ($snapshot['imei'] ?? '')));
        $maskedImei = $rawImei !== ''
            ? $this->secondUnitService->maskImei($rawImei)
            : ($snapshot['masked_imei'] ?? null);

        $qcPhoto = null;
        $batteryHealth = $snapshot['battery_health'] ?? null;
        $qcVerdict = $snapshot['qc_verdict'] ?? null;
        $qcSummary = $snapshot['qc_summary'] ?? null;
        $sellPhoneMinus = $snapshot['sell_phone_minus'] ?? null;
        $warehouseName = $unit?->warehouse?->name ?? ($snapshot['warehouse_name'] ?? null);
        $priceNotes = $unit?->price_notes ?? ($snapshot['price_notes'] ?? null);

        if ($unit && $rawImei !== '') {
            $normImei = strtoupper(trim($rawImei));
            $inspectionGroup = $precomputed['inspections_by_imei']->get($normImei);
            $inspection = $inspectionGroup?->first();
            $sellPhone = $precomputed['sell_phones_by_imei']->get($normImei);
            if ($inspection || $inspectionGroup?->isNotEmpty() || $sellPhone) {
                $qcProfile = $this->secondUnitService->formatInspectionForCustomer($inspection, $inspectionGroup, true, $sellPhone);
                $qcPhoto = $qcProfile['qc_photos'][0] ?? null;
                $batteryHealth = $qcProfile['battery_health'] ?? $batteryHealth;
                $qcVerdict = $qcProfile['honest_verdict_label'] ?? ($qcProfile['qc_verdict'] ?? $qcVerdict);
                $qcSummary = $qcProfile['qc_summary'] ?? $qcSummary;
            }
            $sellPhoneMinus = $sellPhone?->minus_desc ?? $sellPhoneMinus;
        }

        $imageUrl = $this->resolvePrimaryImage($product, $qcPhoto ?: ($snapshot['thumbnail'] ?? null));

        // Hitung harga & stok efektif agar persis sama dengan Web / Mobile Catalog
        $flashInfo = $pId ? ($precomputed['flash_map'][(int) $pId] ?? null) : null;
        $flashPrice = $flashInfo ? (float) $flashInfo['flash_sale_price'] : null;

        $displayPrice = 0.0;
        $minPrice = 0.0;
        $maxPrice = 0.0;
        $hasVariedPrice = false;
        $isFlashSale = false;
        $originalPrice = null;
        $totalStock = 0;

        if ($unitId) {
            // Prioritaskan harga unit spesifik (sell_price per IMEI), lalu snapshot saat chat, lalu fallback SKU
            if ($unit && $unit->hasCustomSellPrice()) {
                $displayPrice = (float) $unit->sell_price;
            } elseif (!empty($snapshot['price']) && (float) $snapshot['price'] > 0) {
                $displayPrice = (float) $snapshot['price'];
            } elseif ($product) {
                $skuPriceInfo = $this->resolveSkuPricingAndStock($product, $isSecondSerialized, $precomputed);
                $displayPrice = $skuPriceInfo['display_price'];
            }
            $minPrice = $displayPrice;
            $maxPrice = $displayPrice;
            $totalStock = ($unit && strcasecmp((string) $unit->status, 'Available') === 0) ? 1 : 0;
        } elseif ($product) {
            $skuPriceInfo = $this->resolveSkuPricingAndStock($product, $isSecondSerialized, $precomputed);
            $basePrice = $skuPriceInfo['base_price'];
            $minPrice = $skuPriceInfo['min_price'];
            $maxPrice = $skuPriceInfo['max_price'];
            $hasVariedPrice = $skuPriceInfo['has_varied_price'];
            $totalStock = $skuPriceInfo['total_stock'];

            if ($flashPrice !== null) {
                $isFlashSale = true;
                $originalPrice = (float) $flashInfo['original_price'];
                $displayPrice = $flashPrice;
                $hasVariedPrice = false;
            } else {
                $displayPrice = $basePrice;
            }
        } elseif ($snapshot) {
            $displayPrice = (float) ($snapshot['price'] ?? 0);
            $minPrice = (float) ($snapshot['min_price'] ?? $displayPrice);
            $maxPrice = (float) ($snapshot['max_price'] ?? $displayPrice);
            $hasVariedPrice = (bool) ($snapshot['has_varied_price'] ?? false);
            $isFlashSale = (bool) ($snapshot['is_flash_sale'] ?? false);
            $originalPrice = isset($snapshot['original_price']) ? (float) $snapshot['original_price'] : null;
        }

        $priceLabel = ($hasVariedPrice && !$isFlashSale && !$unitId)
            ? 'Mulai dari Rp ' . number_format($minPrice, 0, ',', '.')
            : 'Rp ' . number_format($displayPrice, 0, ',', '.');

        $payload = [
            'id' => $pId ? (int) $pId : null,
            'accurate_id' => $pId ? (int) $pId : null,
            'item_no' => $product?->item_no ?? ($snapshot['item_no'] ?? null),
            'name' => $product?->name ?? ($snapshot['name'] ?? 'Produk'),
            'brand' => $product?->brandName ?? ($snapshot['brand'] ?? 'Gadget'),
            'category' => $product?->categoryName ?? ($snapshot['category'] ?? 'Gadget'),
            'condition' => $isSecond ? 'second' : 'new',
            'is_second' => $isSecond,
            'price' => $displayPrice,
            'formatted_price' => $priceLabel,
            'price_label' => $priceLabel,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'has_varied_price' => $hasVariedPrice,
            'is_flash_sale' => $isFlashSale,
            'original_price' => $originalPrice,
            'formatted_original_price' => $originalPrice !== null
                ? 'Rp ' . number_format($originalPrice, 0, ',', '.')
                : null,
            'thumbnail' => $imageUrl,
            'image_url' => $imageUrl,
            'total_stock' => $totalStock,
            'unit_id' => $unitId ? (int) $unitId : null,
            'unit_code' => $unitId ? ('UNIT-' . (int) $unitId) : null,
            'masked_imei' => $maskedImei,
            'warehouse_name' => $warehouseName,
            'battery_health' => $batteryHealth,
            'qc_verdict' => $qcVerdict,
            'qc_summary' => $qcSummary,
            'sell_phone_minus' => $sellPhoneMinus,
        ];

        // Full IMEI dan catatan harga internal HANYA boleh dikirim ke CS CRM, tidak ke API publik/WebSocket
        if ($audience === 'cs') {
            $payload['imei'] = $rawImei !== '' ? $rawImei : null;
            $payload['price_notes'] = $priceNotes;
        }

        return $payload;
    }

    /**
     * Bangun metadata snapshot saat pesan dengan konteks produk/unit dibuat agar histori chat tetap konsisten.
     */
    public function buildMessageProductMetadata(?ProductAccurate $product, ?ProductSerialNumber $unit = null, array $existingMetadata = []): array
    {
        $snapshot = $this->formatProductPayload($product, $unit, null, 'cs');
        if ($snapshot) {
            $existingMetadata['product_snapshot'] = $snapshot;
        }
        return $existingMetadata;
    }

    /**
     * Bersihkan metadata pesan sebelum dikirim ke client customer (hapus IMEI penuh & catatan internal).
     */
    public function sanitizeMetadataForAudience(?array $metadata, string $audience = 'customer'): ?array
    {
        if ($metadata === null) {
            return null;
        }

        if ($audience === 'cs') {
            return $metadata;
        }

        if (isset($metadata['product_snapshot']) && is_array($metadata['product_snapshot'])) {
            unset($metadata['product_snapshot']['imei'], $metadata['product_snapshot']['price_notes']);
        }

        return $metadata;
    }

    /**
     * Format konteks produk di header / sidebar percakapan (untuk CS CRM).
     */
    public function formatConversationProductSummary(
        ?ProductAccurate $product,
        ?ProductSerialNumber $unit = null,
        ?array $precomputed = null,
        ?array $metadata = null
    ): ?array {
        $formatted = $this->formatProductPayload($product, $unit, $metadata, 'cs', $precomputed);
        if (!$formatted) {
            return null;
        }

        return [
            'id' => $formatted['id'],
            'unit_id' => $formatted['unit_id'],
            'unit_code' => $formatted['unit_code'],
            'imei' => $formatted['imei'] ?? null,
            'masked_imei' => $formatted['masked_imei'],
            'name' => $formatted['name'],
            'itemNo' => $formatted['item_no'],
            'brand' => $formatted['brand'],
            'price' => $formatted['formatted_price'],
            'numericPrice' => $formatted['price'],
            'warehouseName' => $formatted['warehouse_name'],
            'batteryHealth' => $formatted['battery_health'],
            'isSecond' => $formatted['is_second'],
            'thumbnail' => $formatted['thumbnail'],
        ];
    }

    /**
     * Pencarian produk & unit Second (per IMEI) untuk Product Picker di CS Chat.
     * Menyamakan kurasi, gudang online, dan harga efektif dengan Katalog Web/Mobile.
     */
    public function searchForCsPicker(string $queryText = '', string $mode = 'sku', ?int $buId = null): array
    {
        $s = trim($queryText);

        if ($mode === 'unit') {
            return $this->searchSecondUnitsForPicker($s, $buId);
        }

        return $this->searchSkuProductsForPicker($s, $buId);
    }

    protected function searchSkuProductsForPicker(string $s, ?int $buId = null): array
    {
        $activeBuIds = BusinessUnit::where('is_active', true)
            ->where('is_visible_mobile', true)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $query = ProductAccurate::with(array_merge(self::productEagerRelations(), ['warehouseStocks.warehouse']))
            ->where(function ($q) use ($activeBuIds, $buId) {
                if ($buId) {
                    $q->where('business_unit_id', $buId);
                } elseif (!empty($activeBuIds)) {
                    $q->whereIn('business_unit_id', $activeBuIds);
                }
            });

        $this->applyBasicCurationFilter($query, $buId ? [$buId] : $activeBuIds);

        if ($s !== '') {
            $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $s) ?: [])), 0, 6);
            foreach ($tokens as $token) {
                $like = '%' . mb_strtolower($token) . '%';
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(product_accurates.name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(product_accurates.item_no) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_accurates.brandName, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_accurates.categoryName, '')) LIKE ?", [$like]);
                });
            }
        }

        // Prioritaskan produk yang punya stok fisik / unit Second siap jual di gudang online
        $onlineWhIds = $this->onlineStockService->getOnlineWarehouses($buId, 'any')
            ->pluck('id')->map(fn($id) => (int) $id)->all();

        if (!empty($onlineWhIds)) {
            $whList = implode(',', $onlineWhIds);
            $query->orderByRaw("(
                CASE WHEN EXISTS (
                    SELECT 1 FROM warehouse_stocks ws
                    WHERE ws.variant_id = product_accurates.id
                      AND ws.warehouse_id IN ({$whList})
                      AND ws.stock > 0
                ) THEN 0 ELSE 1 END
            ) ASC");
        }

        $products = $query->orderByDesc('product_accurates.id')->take(20)->get();
        $precomputed = $this->buildPrecomputedContext($products, collect());

        return $products->map(function (ProductAccurate $p) use ($precomputed, $onlineWhIds) {
            $formatted = $this->formatProductPayload($p, null, null, 'cs', $precomputed);

            $stocks = ($p->warehouseStocks ?? collect())
                ->filter(function ($ws) use ($onlineWhIds) {
                    if ((int) ($ws->stock ?? 0) <= 0) {
                        return false;
                    }
                    return empty($onlineWhIds) || in_array((int) $ws->warehouse_id, $onlineWhIds, true);
                })
                ->sortByDesc('stock')
                ->values();

            $warehouseBreakdown = $stocks->take(4)->map(fn($ws) => [
                'warehouse_name' => $ws->warehouse?->name ?: 'Gudang #' . $ws->warehouse_id,
                'stock' => (int) $ws->stock,
            ])->values()->all();

            return [
                'id' => $p->id,
                'name' => $p->name,
                'item_no' => $p->item_no,
                'brand' => $p->brandName ?? 'Gadget',
                'business_unit_id' => $p->business_unit_id,
                'business_unit_name' => $p->businessUnit?->name,
                'condition' => $formatted['condition'],
                'is_second' => $formatted['is_second'],
                'price' => $formatted['price'],
                'formatted_price' => $formatted['formatted_price'],
                'price_label' => $formatted['price_label'],
                'is_flash_sale' => $formatted['is_flash_sale'],
                'formatted_original_price' => $formatted['formatted_original_price'],
                'thumbnail' => $formatted['thumbnail'],
                'total_stock' => $formatted['total_stock'],
                'warehouse_stocks' => $warehouseBreakdown,
                'unit_id' => null,
                'unit_code' => null,
                'imei' => null,
                'masked_imei' => null,
            ];
        })->values()->all();
    }

    protected function searchSecondUnitsForPicker(string $s, ?int $buId = null): array
    {
        $onlineWhIds = $this->onlineStockService->getOnlineWarehouses($buId, 'any')
            ->pluck('id')->map(fn($id) => (int) $id)->all();

        $nowStr = now()->toDateTimeString();

        $snQuery = ProductSerialNumber::query()
            ->with(self::unitEagerRelations())
            ->leftJoin('product_accurates as pa', 'pa.id', '=', 'product_serial_numbers.product_accurate_id')
            ->select('product_serial_numbers.*')
            ->where('product_serial_numbers.status', 'Available')
            ->whereRaw(
                "NOT EXISTS (SELECT 1 FROM online_stock_reservations osr WHERE osr.product_serial_number_id = product_serial_numbers.id AND UPPER(osr.status) = 'ACTIVE' AND (osr.expires_at IS NULL OR osr.expires_at > ?))",
                [$nowStr]
            );

        if (!empty($onlineWhIds)) {
            $snQuery->whereIn('product_serial_numbers.warehouse_id', $onlineWhIds);
        } elseif ($buId) {
            $snQuery->where(function ($q) use ($buId) {
                $q->where('product_serial_numbers.business_unit_id', $buId)
                    ->orWhere('pa.business_unit_id', $buId);
            });
        }

        // Prioritaskan unit yang sudah di-set harga jual > 0 (tayang di web), kecuali jika CS mencari IMEI spesifik
        if ($s === '') {
            $snQuery->whereNotNull('product_serial_numbers.sell_price')
                ->where('product_serial_numbers.sell_price', '>', 0);
        } else {
            $cleanUnitDigits = null;
            if (preg_match('/^UNIT-(\d+)$/i', $s, $m)) {
                $cleanUnitDigits = (int) $m[1];
            }

            $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $s) ?: [])), 0, 6);
            foreach ($tokens as $token) {
                $like = '%' . mb_strtolower($token) . '%';
                $snQuery->where(function ($q) use ($like, $cleanUnitDigits) {
                    $q->whereRaw('LOWER(product_serial_numbers.serial_number) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_serial_numbers.item_no, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_serial_numbers.price_notes, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(pa.name, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(pa.item_no, '')) LIKE ?", [$like]);
                    if ($cleanUnitDigits !== null) {
                        $q->orWhere('product_serial_numbers.id', $cleanUnitDigits);
                    }
                });
            }
        }

        $units = $snQuery
            ->orderByRaw('CASE WHEN product_serial_numbers.sell_price IS NOT NULL AND product_serial_numbers.sell_price > 0 THEN 0 ELSE 1 END ASC')
            ->orderByDesc('product_serial_numbers.id')
            ->take(25)
            ->get();

        $resolvedProducts = collect();
        foreach ($units as $unit) {
            $p = $this->resolveProductForUnit($unit);
            if ($p) {
                $resolvedProducts->put($p->id, $p);
            }
        }

        $precomputed = $this->buildPrecomputedContext($resolvedProducts->values(), $units);

        return $units->map(function (ProductSerialNumber $unit) use ($precomputed) {
            $p = $this->resolveProductForUnit($unit);
            $formatted = $this->formatProductPayload($p, $unit, null, 'cs', $precomputed);
            if (!$formatted || !$formatted['id']) {
                return null;
            }

            $hasUnitSellPrice = $unit->hasCustomSellPrice();

            return [
                'id' => $formatted['id'],
                'unit_id' => $unit->id,
                'unit_code' => 'UNIT-' . $unit->id,
                'imei' => $unit->serial_number,
                'masked_imei' => $formatted['masked_imei'],
                'name' => $formatted['name'],
                'item_no' => $formatted['item_no'],
                'brand' => $formatted['brand'],
                'business_unit_id' => $p?->business_unit_id ?? $unit->business_unit_id,
                'business_unit_name' => $p?->businessUnit?->name ?? $unit->businessUnit?->name,
                'condition' => 'second',
                'is_second' => true,
                'has_unit_sell_price' => $hasUnitSellPrice,
                'price' => $formatted['price'],
                'formatted_price' => $hasUnitSellPrice ? $formatted['formatted_price'] : ($formatted['formatted_price'] . ' (Harga SKU)'),
                'price_label' => $formatted['price_label'],
                'thumbnail' => $formatted['thumbnail'],
                'total_stock' => $formatted['total_stock'],
                'warehouse_name' => $formatted['warehouse_name'],
                'battery_health' => $formatted['battery_health'],
                'qc_verdict' => $formatted['qc_verdict'],
                'price_notes' => $unit->price_notes,
                'warehouse_stocks' => $formatted['warehouse_name'] ? [[
                    'warehouse_name' => $formatted['warehouse_name'],
                    'stock' => 1,
                ]] : [],
            ];
        })->filter()->values()->all();
    }

    /**
     * Hitung harga & stok efektif untuk sebuah SKU dengan menyamakan logika ProductController.
     *
     * @return array{base_price: float, min_price: float, max_price: float, has_varied_price: bool, display_price: float, total_stock: int}
     */
    protected function resolveSkuPricingAndStock(ProductAccurate $product, bool $isSecondSerialized, array $precomputed): array
    {
        $pId = (int) $product->id;

        if ($isSecondSerialized) {
            $metrics = $precomputed['second_metrics'][$pId] ?? null;
            if ($metrics && (float) ($metrics['min_price'] ?? 0) > 0) {
                $minPrice = (float) $metrics['min_price'];
                $maxPrice = (float) $metrics['max_price'];
                $hasVaried = (bool) ($metrics['has_varied_price'] ?? false);
                $stock = max((int) ($metrics['delivery_stock'] ?? 0), (int) ($metrics['pickup_stock_total'] ?? 0));

                return [
                    'base_price' => $minPrice,
                    'min_price' => $minPrice,
                    'max_price' => $maxPrice,
                    'has_varied_price' => $hasVaried,
                    'display_price' => $minPrice,
                    'total_stock' => $stock,
                ];
            }

            // Fallback: cek unit Available yang punya sell_price > 0 di tabel serial numbers jika belum masuk metrik online
            $fallbackAgg = ProductSerialNumber::query()
                ->where('status', 'Available')
                ->whereNotNull('sell_price')
                ->where('sell_price', '>', 0)
                ->where(function ($q) use ($product) {
                    $q->where('product_accurate_id', $product->id);
                    if (!empty($product->item_no)) {
                        $q->orWhere(function ($sub) use ($product) {
                            $sub->whereNull('product_accurate_id')
                                ->where('item_no', $product->item_no);
                            if ($product->business_unit_id) {
                                $sub->where(function ($buSub) use ($product) {
                                    $buSub->where('business_unit_id', $product->business_unit_id)
                                        ->orWhereNull('business_unit_id');
                                });
                            }
                        });
                    }
                })
                ->selectRaw('MIN(sell_price) as min_p, MAX(sell_price) as max_p, COUNT(*) as cnt')
                ->first();

            if ($fallbackAgg && (float) ($fallbackAgg->min_p ?? 0) > 0) {
                $minPrice = (float) $fallbackAgg->min_p;
                $maxPrice = (float) $fallbackAgg->max_p;
                return [
                    'base_price' => $minPrice,
                    'min_price' => $minPrice,
                    'max_price' => $maxPrice,
                    'has_varied_price' => $maxPrice > $minPrice,
                    'display_price' => $minPrice,
                    'total_stock' => (int) $fallbackAgg->cnt,
                ];
            }
        }

        $basePrice = (float) ($product->base_price ?? 0);
        $stockInfo = $precomputed['regular_stocks'][$pId] ?? null;
        $totalStock = $stockInfo
            ? max((int) ($stockInfo['delivery_stock'] ?? 0), (int) ($stockInfo['pickup_stock_total'] ?? 0))
            : (int) ($product->warehouseStocks?->sum('stock') ?? 0);

        return [
            'base_price' => $basePrice,
            'min_price' => $basePrice,
            'max_price' => $basePrice,
            'has_varied_price' => false,
            'display_price' => $basePrice,
            'total_stock' => $totalStock,
        ];
    }

    protected function applyBasicCurationFilter(Builder $query, array $businessUnitIds): void
    {
        if (empty($businessUnitIds)) {
            return;
        }

        $settingService = app(SettingService::class);
        $targetBus = BusinessUnit::whereIn('id', $businessUnitIds)->get();
        if ($targetBus->isEmpty()) {
            return;
        }

        $query->where(function ($rootQ) use ($targetBus, $settingService) {
            foreach ($targetBus as $bu) {
                $catsRaw = $settingService->get("ecommerce_active_categories_{$bu->id}")
                    ?? $settingService->get("ecommerce_categories_{$bu->id}");
                $brandsRaw = $settingService->get("ecommerce_active_brands_{$bu->id}")
                    ?? $settingService->get("ecommerce_brands_{$bu->id}");

                $cats = is_string($catsRaw) ? json_decode($catsRaw, true) : $catsRaw;
                $brands = is_string($brandsRaw) ? json_decode($brandsRaw, true) : $brandsRaw;

                $rootQ->orWhere(function ($buQ) use ($bu, $cats, $brands) {
                    $buQ->where('product_accurates.business_unit_id', $bu->id);

                    if (is_array($cats) && !empty($cats)) {
                        $lowerCats = array_values(array_unique(array_map(fn($v) => mb_strtolower(trim((string) $v)), $cats)));
                        $ph = implode(',', array_fill(0, count($lowerCats), '?'));
                        $buQ->whereRaw("LOWER(TRIM(COALESCE(product_accurates.categoryName, ''))) IN ({$ph})", $lowerCats);
                    } else {
                        $buQ->where(function ($q) {
                            $q->whereNull('product_accurates.categoryName')
                                ->orWhere(function ($sub) {
                                    $sub->where('product_accurates.categoryName', 'not like', '%LDU%')
                                        ->where('product_accurates.categoryName', 'not like', '%DEMO%');
                                });
                        });
                    }

                    if (is_array($brands) && !empty($brands)) {
                        $lowerBrands = array_values(array_unique(array_map(fn($v) => mb_strtolower(trim((string) $v)), $brands)));
                        $ph = implode(',', array_fill(0, count($lowerBrands), '?'));
                        $buQ->whereRaw("LOWER(TRIM(COALESCE(product_accurates.brandName, ''))) IN ({$ph})", $lowerBrands);
                    }
                });
            }
        });
    }

    public function getActiveFlashSaleMap(array $productIds): array
    {
        if (empty($productIds) || !$this->hasFlashSaleTables()) {
            return [];
        }

        $now = now();
        $items = EcommerceFlashSaleItem::query()
            ->whereIn('product_accurate_id', $productIds)
            ->where('is_active', true)
            ->whereColumn('quota_stock', '>', 'sold_stock')
            ->whereHas('flashSale', function ($q) use ($now) {
                $q->where('is_active', true)
                    ->where('start_time', '<=', $now)
                    ->where('end_time', '>=', $now);
            })
            ->orderBy('flash_sale_price', 'asc')
            ->get();

        $map = [];
        foreach ($items as $item) {
            $pId = (int) $item->product_accurate_id;
            if (isset($map[$pId])) {
                continue;
            }
            $orig = (float) ($item->original_price ?: $item->flash_sale_price);
            $sale = (float) $item->flash_sale_price;
            $discount = $orig > $sale ? (int) round((($orig - $sale) / $orig) * 100) : 0;

            $map[$pId] = [
                'flash_sale_id' => $item->flash_sale_id,
                'flash_sale_price' => $sale,
                'original_price' => $orig,
                'discount_percent' => $discount,
            ];
        }

        return $map;
    }

    protected function hasFlashSaleTables(): bool
    {
        if (self::$hasFlashSaleTables === null) {
            self::$hasFlashSaleTables = Schema::hasTable('ecommerce_flash_sales')
                && Schema::hasTable('ecommerce_flash_sale_items');
        }
        return self::$hasFlashSaleTables;
    }

    protected function toPositiveInt($val): ?int
    {
        if ($val === null || $val === '' || !is_numeric($val)) {
            return null;
        }
        $num = (int) $val;
        return $num > 0 ? $num : null;
    }
}
