<?php

namespace App\Services;

use App\Models\EcommerceFlashSaleItem;
use App\Models\OnlineStockReservation;
use App\Models\ProductSerialNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class FlashSalePricingService
{
    public function hasTables(): bool
    {
        return Schema::hasTable('ecommerce_flash_sales')
            && Schema::hasTable('ecommerce_flash_sale_items');
    }

    public function hasEnhancedColumns(): bool
    {
        return Schema::hasTable('ecommerce_flash_sale_items')
            && Schema::hasColumn('ecommerce_flash_sale_items', 'product_serial_number_id')
            && Schema::hasColumn('ecommerce_flash_sale_items', 'pricing_type');
    }

    public function hasBatchGroupColumn(): bool
    {
        return Schema::hasTable('ecommerce_flash_sale_items')
            && Schema::hasColumn('ecommerce_flash_sale_items', 'batch_group_key');
    }

    public function hasCountdownCycleColumn(): bool
    {
        return Schema::hasTable('ecommerce_flash_sales')
            && Schema::hasColumn('ecommerce_flash_sales', 'countdown_cycle_hours');
    }

    public static function computePromoPrice(float $normalPrice, string $pricingType, float $pricingValue): float
    {
        if ($pricingType === EcommerceFlashSaleItem::PRICING_DISCOUNT_AMOUNT) {
            return max(0.0, round($normalPrice - $pricingValue, 0));
        }

        if ($pricingType === EcommerceFlashSaleItem::PRICING_DISCOUNT_PERCENT) {
            $pct = min(99.0, max(0.0, $pricingValue));
            return max(0.0, round($normalPrice * (1 - ($pct / 100)), 0));
        }

        return max(0.0, round($pricingValue, 0));
    }

    /**
     * Ambil peta harga Flash Sale aktif di level SKU (product_serial_number_id IS NULL)
     * secara batch untuk array ID produk (0 N+1).
     *
     * @param array<int> $productIds
     * @param array<int, float> $normalPriceByProductId Opsional: harga normal SKU untuk kalkulasi mode potongan.
     * @return array<int, array<string, mixed>>
     */
    public function resolveForProducts(array $productIds, array $normalPriceByProductId = []): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (empty($cleanIds) || !$this->hasTables()) {
            return [];
        }

        $now = now();
        $hasEnhanced = $this->hasEnhancedColumns();

        $query = EcommerceFlashSaleItem::query()
            ->whereIn('product_accurate_id', $cleanIds)
            ->where('is_active', true)
            ->whereColumn('quota_stock', '>', 'sold_stock')
            ->whereHas('flashSale', function ($q) use ($now) {
                $q->where('is_active', true)
                    ->where('start_time', '<=', $now)
                    ->where('end_time', '>=', $now);
            });

        if ($hasEnhanced) {
            $query->whereNull('product_serial_number_id');
        }

        $items = $query->with('flashSale')->orderBy('flash_sale_price', 'asc')->get();

        $map = [];
        foreach ($items as $item) {
            $pId = (int) $item->product_accurate_id;
            $normalPrice = isset($normalPriceByProductId[$pId])
                ? (float) $normalPriceByProductId[$pId]
                : (float) ($item->original_price ?: 0);

            $resolved = $item->resolveEffectivePrice($normalPrice);
            if (!$resolved['applied']) {
                continue;
            }

            $flashSale = $item->flashSale;
            $secondsRemaining = $flashSale ? $flashSale->resolveSecondsRemaining($now) : null;
            $effectiveEnd = $flashSale?->resolveEffectiveEndTime($now);

            if (isset($map[$pId])) {
                $existingPrice = (float) $map[$pId]['flash_sale_price'];
                $existingRemaining = $map[$pId]['flash_sale_seconds_remaining'];
                if ($resolved['flash_sale_price'] > $existingPrice) {
                    continue;
                }
                if (
                    $resolved['flash_sale_price'] === $existingPrice
                    && ($secondsRemaining === null || ($existingRemaining !== null && $secondsRemaining >= $existingRemaining))
                ) {
                    continue;
                }
            }

            $quota = (int) $item->quota_stock;
            $sold = (int) $item->sold_stock;
            $stockPct = $quota > 0 ? (int) round(($sold / $quota) * 100) : 0;

            $map[$pId] = [
                'flash_sale_id' => (int) $item->flash_sale_id,
                'flash_sale_item_id' => (int) $item->id,
                'flash_sale_title' => $flashSale?->title,
                'flash_sale_end_time' => $effectiveEnd?->toIso8601String(),
                'flash_sale_real_end_time' => $flashSale?->end_time?->toIso8601String(),
                'flash_sale_seconds_remaining' => $secondsRemaining,
                'pricing_type' => $resolved['pricing_type'],
                'discount_value' => $resolved['discount_value'],
                'flash_sale_price' => $resolved['flash_sale_price'],
                'original_price' => $resolved['original_price'],
                'discount_percent' => $resolved['discount_percent'],
                'quota_stock' => $quota,
                'sold_stock' => $sold,
                'available_quota' => max(0, $quota - $sold),
                'stock_percentage' => $stockPct,
            ];
        }

        return $map;
    }

    /**
     * Resolve harga Flash Sale aktif untuk daftar unit Second (per-IMEI).
     * Prioritas #1: item spesifik unit (`product_serial_number_id`),
     * Prioritas #2: item level SKU (`product_serial_number_id IS NULL`) tanpa menaikkan harga unit yang lebih murah.
     *
     * @param array<int, array{unit_id: int, product_accurate_id: int, normal_price: float}> $unitRows
     * @return array<int, array<string, mixed>> Keyed by unit_id
     */
    public function resolveForSecondUnits(array $unitRows): array
    {
        if (empty($unitRows) || !$this->hasTables()) {
            return [];
        }

        $normalized = [];
        $unitIds = [];
        $productIds = [];

        foreach ($unitRows as $row) {
            $unitId = (int) ($row['unit_id'] ?? 0);
            $productId = (int) ($row['product_accurate_id'] ?? 0);
            $normalPrice = (float) ($row['normal_price'] ?? 0);

            if ($unitId <= 0 || $normalPrice <= 0) {
                continue;
            }

            $normalized[$unitId] = [
                'unit_id' => $unitId,
                'product_accurate_id' => $productId,
                'normal_price' => $normalPrice,
            ];
            $unitIds[] = $unitId;
            if ($productId > 0) {
                $productIds[] = $productId;
            }
        }

        $unitIds = array_values(array_unique($unitIds));
        $productIds = array_values(array_unique($productIds));

        if (empty($unitIds)) {
            return [];
        }

        $now = now();
        $hasEnhanced = $this->hasEnhancedColumns();

        $query = EcommerceFlashSaleItem::query()
            ->where('is_active', true)
            ->whereColumn('quota_stock', '>', 'sold_stock')
            ->whereHas('flashSale', function ($q) use ($now) {
                $q->where('is_active', true)
                    ->where('start_time', '<=', $now)
                    ->where('end_time', '>=', $now);
            })
            ->where(function ($q) use ($unitIds, $productIds, $hasEnhanced) {
                if ($hasEnhanced) {
                    $q->whereIn('product_serial_number_id', $unitIds);
                    if (!empty($productIds)) {
                        $q->orWhere(function ($skuQ) use ($productIds) {
                            $skuQ->whereNull('product_serial_number_id')
                                ->whereIn('product_accurate_id', $productIds);
                        });
                    }
                } else {
                    if (!empty($productIds)) {
                        $q->whereIn('product_accurate_id', $productIds);
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                }
            });

        /** @var Collection<int, EcommerceFlashSaleItem> $items */
        $items = $query->with('flashSale')->get();
        if ($items->isEmpty()) {
            return [];
        }

        // Validasi status Available & tidak ter-reserve untuk item per-IMEI
        $perUnitItemsBySnId = [];
        $skuItemsByProductId = [];
        $candidateSnIds = [];

        foreach ($items as $item) {
            if ($hasEnhanced && !empty($item->product_serial_number_id)) {
                $snId = (int) $item->product_serial_number_id;
                $candidateSnIds[] = $snId;
                $perUnitItemsBySnId[$snId][] = $item;
            } else {
                $pId = (int) $item->product_accurate_id;
                $skuItemsByProductId[$pId][] = $item;
            }
        }

        $unavailableSnIds = [];
        if (!empty($candidateSnIds)) {
            $candidateSnIds = array_values(array_unique($candidateSnIds));
            $availableSnIds = ProductSerialNumber::query()
                ->whereIn('id', $candidateSnIds)
                ->where('status', 'Available')
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();

            $reservedSnIds = Schema::hasTable('online_stock_reservations')
                ? OnlineStockReservation::query()
                    ->active()
                    ->whereIn('product_serial_number_id', $candidateSnIds)
                    ->pluck('product_serial_number_id')
                    ->map(fn($id) => (int) $id)
                    ->all()
                : [];

            $validSet = array_diff($availableSnIds, $reservedSnIds);
            $unavailableSnIds = array_fill_keys(array_diff($candidateSnIds, $validSet), true);
        }

        $result = [];

        foreach ($normalized as $unitId => $meta) {
            $normalPrice = $meta['normal_price'];
            $productId = $meta['product_accurate_id'];
            $bestUnitMatch = null;

            // Priority #1: Per-IMEI specific promo
            if (!isset($unavailableSnIds[$unitId]) && !empty($perUnitItemsBySnId[$unitId])) {
                foreach ($perUnitItemsBySnId[$unitId] as $item) {
                    $resolved = $item->resolveEffectivePrice($normalPrice);
                    if (!$resolved['applied']) {
                        continue;
                    }
                    $flashSale = $item->flashSale;
                    $secondsRemaining = $flashSale ? $flashSale->resolveSecondsRemaining($now) : null;
                    $effectiveEnd = $flashSale?->resolveEffectiveEndTime($now);
                    $isBetter = $bestUnitMatch === null
                        || $resolved['flash_sale_price'] < $bestUnitMatch['flash_sale_price']
                        || (
                            $resolved['flash_sale_price'] === $bestUnitMatch['flash_sale_price']
                            && $secondsRemaining !== null
                            && ($bestUnitMatch['flash_sale_seconds_remaining'] === null || $secondsRemaining < $bestUnitMatch['flash_sale_seconds_remaining'])
                        );
                    if ($isBetter) {
                        $quota = (int) $item->quota_stock;
                        $sold = (int) $item->sold_stock;
                        $bestUnitMatch = [
                            'flash_sale_id' => (int) $item->flash_sale_id,
                            'flash_sale_item_id' => (int) $item->id,
                            'flash_sale_title' => $flashSale?->title,
                            'flash_sale_end_time' => $effectiveEnd?->toIso8601String(),
                            'flash_sale_real_end_time' => $flashSale?->end_time?->toIso8601String(),
                            'flash_sale_seconds_remaining' => $secondsRemaining,
                            'is_unit_specific' => true,
                            'pricing_type' => $resolved['pricing_type'],
                            'discount_value' => $resolved['discount_value'],
                            'flash_sale_price' => $resolved['flash_sale_price'],
                            'original_price' => $resolved['original_price'],
                            'discount_percent' => $resolved['discount_percent'],
                            'quota_stock' => $quota,
                            'sold_stock' => $sold,
                            'available_quota' => max(0, $quota - $sold),
                            'stock_percentage' => $quota > 0 ? (int) round(($sold / $quota) * 100) : 0,
                        ];
                    }
                }
            }

            if ($bestUnitMatch !== null) {
                $result[$unitId] = $bestUnitMatch;
                continue;
            }

            // Priority #2: SKU-level fallback (never raises cheaper unit's price)
            $bestSkuMatch = null;
            if ($productId > 0 && !empty($skuItemsByProductId[$productId])) {
                foreach ($skuItemsByProductId[$productId] as $item) {
                    $resolved = $item->resolveEffectivePrice($normalPrice);
                    if (!$resolved['applied']) {
                        continue;
                    }
                    $flashSale = $item->flashSale;
                    $secondsRemaining = $flashSale ? $flashSale->resolveSecondsRemaining($now) : null;
                    $effectiveEnd = $flashSale?->resolveEffectiveEndTime($now);
                    $isBetter = $bestSkuMatch === null
                        || $resolved['flash_sale_price'] < $bestSkuMatch['flash_sale_price']
                        || (
                            $resolved['flash_sale_price'] === $bestSkuMatch['flash_sale_price']
                            && $secondsRemaining !== null
                            && ($bestSkuMatch['flash_sale_seconds_remaining'] === null || $secondsRemaining < $bestSkuMatch['flash_sale_seconds_remaining'])
                        );
                    if ($isBetter) {
                        $quota = (int) $item->quota_stock;
                        $sold = (int) $item->sold_stock;
                        $bestSkuMatch = [
                            'flash_sale_id' => (int) $item->flash_sale_id,
                            'flash_sale_item_id' => (int) $item->id,
                            'flash_sale_title' => $flashSale?->title,
                            'flash_sale_end_time' => $effectiveEnd?->toIso8601String(),
                            'flash_sale_real_end_time' => $flashSale?->end_time?->toIso8601String(),
                            'flash_sale_seconds_remaining' => $secondsRemaining,
                            'is_unit_specific' => false,
                            'pricing_type' => $resolved['pricing_type'],
                            'discount_value' => $resolved['discount_value'],
                            'flash_sale_price' => $resolved['flash_sale_price'],
                            'original_price' => $resolved['original_price'],
                            'discount_percent' => $resolved['discount_percent'],
                            'quota_stock' => $quota,
                            'sold_stock' => $sold,
                            'available_quota' => max(0, $quota - $sold),
                            'stock_percentage' => $quota > 0 ? (int) round(($sold / $quota) * 100) : 0,
                        ];
                    }
                }
            }

            if ($bestSkuMatch !== null) {
                $result[$unitId] = $bestSkuMatch;
            }
        }

        return $result;
    }

    /**
     * Ambil daftar ID serial number yang sedang tidak tersedia (sudah terjual/dipesan/ter-reserve).
     *
     * @param array<int> $snIds
     * @return array<int, bool>
     */
    public function getUnavailableSerialNumberMap(array $snIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $snIds))));
        if (empty($cleanIds)) {
            return [];
        }

        $availableSnIds = ProductSerialNumber::query()
            ->whereIn('id', $cleanIds)
            ->where('status', 'Available')
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $reservedSnIds = Schema::hasTable('online_stock_reservations')
            ? OnlineStockReservation::query()
                ->active()
                ->whereIn('product_serial_number_id', $cleanIds)
                ->pluck('product_serial_number_id')
                ->map(fn($id) => (int) $id)
                ->all()
            : [];

        $validSet = array_diff($availableSnIds, $reservedSnIds);
        return array_fill_keys(array_diff($cleanIds, $validSet), true);
    }
}
