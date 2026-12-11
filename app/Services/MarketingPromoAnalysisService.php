<?php

namespace App\Services;

use App\Models\MarketingPromo;
use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\Promo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MarketingPromoAnalysisService
{
    public const CATEGORIES = [
        'HANDPHONE',
        'HP NEW',
        'HP SECOND',
        'TABLET',
        'TABLET NEW',
        'TABLET SECOND',
        'LAPTOP',
        'LAPTOP SECOND',
    ];

    public function __construct(
        private readonly SalesNetAmountService $netAmountService
    ) {}

    /**
     * Tentukan periode promo dan periode pembanding dengan jumlah hari yang sama.
     *
     * @return array<string, mixed>
     */
    public function periods(MarketingPromo $promo, ?Carbon $referenceToday = null): array
    {
        $today = ($referenceToday ? $referenceToday->copy() : now())->startOfDay();
        $promoStart = ($promo->start_date ?? $promo->posted_at)?->copy()->startOfDay();
        $endDate = $promo->end_date->copy()->startOfDay();
        $postedAt = $promo->posted_at?->copy()->startOfDay();

        if (! $promoStart) {
            return [
                'status' => 'INVALID',
                'error' => 'Tanggal mulai dan tanggal posting sama-sama kosong.',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'is_custom' => false,
                'before' => null,
                'promo' => null,
                'official' => null,
                'posted_at' => null,
            ];
        }

        $official = ['start' => $promoStart->copy(), 'end' => $endDate->copy()];

        if ($today->lt($promoStart)) {
            return [
                'status' => 'BELUM MULAI',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'is_custom' => false,
                'before' => null,
                'promo' => null,
                'official' => $official,
                'posted_at' => $postedAt,
            ];
        }

        if ($endDate->lt($today)) {
            $status = 'PROMO SELESAI';
            $promoEnd = $endDate->copy();
        } else {
            $status = 'PROMO BERJALAN';
            $yesterday = $today->copy()->subDay();
            $promoEnd = $endDate->lt($yesterday) ? $endDate->copy() : $yesterday;
        }

        if ($promoEnd->lt($promoStart)) {
            return [
                'status' => 'BELUM ADA DATA',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'is_custom' => false,
                'before' => null,
                'promo' => null,
                'official' => $official,
                'posted_at' => $postedAt,
            ];
        }

        $days = (int) $promoStart->diffInDays($promoEnd) + 1;
        $beforeEnd = $promoStart->copy()->subDay();
        $beforeStart = $beforeEnd->copy()->subDays($days - 1);

        return [
            'status' => $status,
            'days' => $days,
            'before_days' => $days,
            'promo_days' => $days,
            'is_custom' => false,
            'before' => ['start' => $beforeStart, 'end' => $beforeEnd],
            'promo' => ['start' => $promoStart->copy(), 'end' => $promoEnd],
            'official' => $official,
            'posted_at' => $postedAt,
        ];
    }

    /**
     * Tentukan periode default untuk Promo Riil POS (App\Models\Promo).
     *
     * @return array<string, mixed>
     */
    public function realPromoPeriods(Promo $promo, ?Carbon $referenceToday = null): array
    {
        $today = ($referenceToday ? $referenceToday->copy() : now())->startOfDay();
        $promoStart = $promo->start_date?->copy()->startOfDay();
        $endDate = $promo->end_date?->copy()->startOfDay();

        if (! $promoStart) {
            return [
                'status' => $promo->is_active ? 'TANPA JADWAL' : 'NON-AKTIF',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'is_custom' => false,
                'before' => null,
                'promo' => null,
                'official' => null,
                'posted_at' => null,
            ];
        }

        $official = ['start' => $promoStart->copy(), 'end' => $endDate?->copy()];

        if ($today->lt($promoStart)) {
            return [
                'status' => $promo->is_active ? 'BELUM MULAI' : 'NON-AKTIF',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'is_custom' => false,
                'before' => null,
                'promo' => null,
                'official' => $official,
                'posted_at' => null,
            ];
        }

        if ($endDate && $endDate->lt($today)) {
            $status = 'PROMO SELESAI';
            $promoEnd = $endDate->copy();
        } else {
            $status = $promo->is_active ? 'PROMO BERJALAN' : 'NON-AKTIF';
            $yesterday = $today->copy()->subDay();
            $promoEnd = ($endDate && $endDate->lt($yesterday)) ? $endDate->copy() : $yesterday;
        }

        if ($promoEnd->lt($promoStart)) {
            return [
                'status' => 'BELUM ADA DATA',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'is_custom' => false,
                'before' => null,
                'promo' => null,
                'official' => $official,
                'posted_at' => null,
            ];
        }

        $days = (int) $promoStart->diffInDays($promoEnd) + 1;
        $beforeEnd = $promoStart->copy()->subDay();
        $beforeStart = $beforeEnd->copy()->subDays($days - 1);

        return [
            'status' => $status,
            'days' => $days,
            'before_days' => $days,
            'promo_days' => $days,
            'is_custom' => false,
            'before' => ['start' => $beforeStart, 'end' => $beforeEnd],
            'promo' => ['start' => $promoStart->copy(), 'end' => $promoEnd],
            'official' => $official,
            'posted_at' => null,
        ];
    }

    /**
     * Terapkan range perbandingan custom (jika ada) di atas periode default promo.
     *
     * @param  array<string, mixed>  $defaultPeriods
     * @param  array<string, ?string>|null  $customRange
     * @return array<string, mixed>
     */
    public function resolveCustomPeriods(array $defaultPeriods, ?array $customRange = null): array
    {
        $beforeStartRaw = ! empty($customRange['before_start']) ? $customRange['before_start'] : null;
        $beforeEndRaw = ! empty($customRange['before_end']) ? $customRange['before_end'] : null;
        $promoStartRaw = ! empty($customRange['promo_start']) ? $customRange['promo_start'] : null;
        $promoEndRaw = ! empty($customRange['promo_end']) ? $customRange['promo_end'] : null;

        if (! $beforeStartRaw && ! $beforeEndRaw && ! $promoStartRaw && ! $promoEndRaw) {
            return array_merge([
                'before_days' => (int) ($defaultPeriods['days'] ?? 0),
                'promo_days' => (int) ($defaultPeriods['days'] ?? 0),
                'is_custom' => false,
            ], $defaultPeriods);
        }

        $promoStart = $promoStartRaw
            ? Carbon::parse($promoStartRaw)->startOfDay()
            : ($defaultPeriods['promo']['start'] ?? $defaultPeriods['official']['start'] ?? null)?->copy()->startOfDay();

        $promoEnd = $promoEndRaw
            ? Carbon::parse($promoEndRaw)->startOfDay()
            : ($defaultPeriods['promo']['end'] ?? $defaultPeriods['official']['end'] ?? null)?->copy()->startOfDay();

        $beforeStart = $beforeStartRaw
            ? Carbon::parse($beforeStartRaw)->startOfDay()
            : ($defaultPeriods['before']['start'] ?? null)?->copy()->startOfDay();

        $beforeEnd = $beforeEndRaw
            ? Carbon::parse($beforeEndRaw)->startOfDay()
            : ($defaultPeriods['before']['end'] ?? null)?->copy()->startOfDay();

        if (! $beforeStart && ! $beforeEnd && $promoStart && $promoEnd && $promoEnd->gte($promoStart)) {
            $autoDays = (int) $promoStart->diffInDays($promoEnd) + 1;
            $beforeEnd = $promoStart->copy()->subDay();
            $beforeStart = $beforeEnd->copy()->subDays($autoDays - 1);
        }

        if (! $beforeStart || ! $beforeEnd || ! $promoStart || ! $promoEnd) {
            return array_merge($defaultPeriods, [
                'status' => 'CUSTOM_INVALID',
                'error' => 'Lengkapi tanggal mulai dan berakhir untuk kedua periode perbandingan.',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'before' => null,
                'promo' => null,
                'is_custom' => true,
            ]);
        }

        if ($beforeEnd->lt($beforeStart)) {
            return array_merge($defaultPeriods, [
                'status' => 'CUSTOM_INVALID',
                'error' => 'Tanggal akhir periode pembanding tidak boleh lebih awal dari tanggal mulainya.',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'before' => null,
                'promo' => null,
                'is_custom' => true,
            ]);
        }

        if ($promoEnd->lt($promoStart)) {
            return array_merge($defaultPeriods, [
                'status' => 'CUSTOM_INVALID',
                'error' => 'Tanggal akhir periode promo tidak boleh lebih awal dari tanggal mulainya.',
                'days' => 0,
                'before_days' => 0,
                'promo_days' => 0,
                'before' => null,
                'promo' => null,
                'is_custom' => true,
            ]);
        }

        $beforeDays = (int) $beforeStart->diffInDays($beforeEnd) + 1;
        $promoDays = (int) $promoStart->diffInDays($promoEnd) + 1;

        $status = $defaultPeriods['status'] ?? 'CUSTOM RANGE';
        if (in_array($status, ['BELUM MULAI', 'BELUM ADA DATA', 'TANPA JADWAL', 'INVALID'], true)) {
            $status = 'CUSTOM RANGE';
        }

        return array_merge($defaultPeriods, [
            'status' => $status,
            'error' => null,
            'days' => $promoDays,
            'before_days' => $beforeDays,
            'promo_days' => $promoDays,
            'is_custom' => true,
            'before' => ['start' => $beforeStart, 'end' => $beforeEnd],
            'promo' => ['start' => $promoStart, 'end' => $promoEnd],
        ]);
    }

    /**
     * Pisahkan nama varian (tanpa warna) dan nama warna dari nama SKU.
     *
     * @return array{variant: string, color: string}
     */
    public function splitVariantAndColor(string $name): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(' - ', $name)), fn ($p) => $p !== ''));
        $count = count($parts);

        if ($count >= 3) {
            $color = array_pop($parts);

            return ['variant' => implode(' - ', $parts), 'color' => $color];
        }

        if ($count === 2 && ! preg_match('/\d+\s*\/\s*\d+|\d+\s*(GB|TB)/i', $parts[1])) {
            return ['variant' => $parts[0], 'color' => $parts[1]];
        }

        return ['variant' => implode(' - ', $parts) ?: $name, 'color' => '-'];
    }

    public function variantKey(string $name): string
    {
        return $this->splitVariantAndColor($name)['variant'];
    }

    public function colorOf(string $name): string
    {
        return $this->splitVariantAndColor($name)['color'];
    }

    /**
     * Jalankan analisis perbandingan sebelum vs selama promo untuk satu promo IG.
     *
     * @param  array<string, ?string>|null  $customRange
     * @return array<string, mixed>
     */
    public function analyze(MarketingPromo $promo, ?string $branch = null, ?Carbon $referenceToday = null, ?array $customRange = null): array
    {
        $periods = $this->resolveCustomPeriods($this->periods($promo, $referenceToday), $customRange);

        if ($periods['days'] <= 0 || ! $periods['before'] || ! $periods['promo']) {
            return [
                'periods' => $periods,
                'rows' => [],
                'totals' => $this->buildMetricSummary(0, 0, 0.0, 0.0),
                'promo_type' => 'ig',
                'branch' => $branch,
            ];
        }

        $promo->loadMissing('skus');
        $scope = $promo->scope ?: 'sku';
        $skuIds = $scope === 'sku'
            ? $promo->skus->pluck('product_accurate_id')->map(fn ($id) => (int) $id)->all()
            : [];
        $skuIdLookup = array_flip($skuIds);
        $targetBrand = strtoupper(trim((string) $promo->brand_name));

        $variants = [];

        // Pada scope sku, semua produk yang dipromosikan wajib tampil meski QTY 0.
        if ($scope === 'sku' && ! empty($skuIds)) {
            $chosenProducts = ProductAccurate::whereIn('id', $skuIds)->get();
            foreach ($chosenProducts as $product) {
                if (! $this->isIncludedCategory($product->categoryName)) {
                    continue;
                }
                $this->ensureBucket($variants, $product);
            }
        }

        $beforeStart = $periods['before']['start']->copy()->startOfDay();
        $beforeEnd = $periods['before']['end']->copy()->endOfDay();
        $promoStart = $periods['promo']['start']->copy()->startOfDay();
        $promoEnd = $periods['promo']['end']->copy()->endOfDay();

        $ordersQuery = Order::with(['items.promos', 'items.variant'])
            ->whereIn('orders.order_status', ['COMPLETED', 'completed', 'PIUTANG', 'piutang'])
            ->when($promo->business_unit_id, fn ($q) => $q->where('orders.business_unit_id', $promo->business_unit_id))
            ->when($branch, fn ($q) => $q->where('orders.shipping_address_snapshot->store', $branch));

        $this->applyDateRangeFilter($ordersQuery, $beforeStart, $beforeEnd, $promoStart, $promoEnd);

        $rawCheckQtyBefore = 0;
        $rawCheckQtyPromo = 0;
        $rawCheckAmtBefore = 0.0;
        $rawCheckAmtPromo = 0.0;

        $ordersQuery->chunkById(200, function (Collection $orders) use (
            &$variants,
            &$rawCheckQtyBefore,
            &$rawCheckQtyPromo,
            &$rawCheckAmtBefore,
            &$rawCheckAmtPromo,
            $beforeStart,
            $beforeEnd,
            $promoStart,
            $promoEnd,
            $scope,
            $skuIdLookup,
            $targetBrand
        ) {
            foreach ($orders as $order) {
                $orderDate = $order->order_date
                    ? $order->order_date->copy()->startOfDay()
                    : $order->created_at?->copy()->startOfDay();

                if (! $orderDate) {
                    continue;
                }

                $inBefore = $orderDate->betweenIncluded($beforeStart, $beforeEnd);
                $inPromo = $orderDate->betweenIncluded($promoStart, $promoEnd);

                if (! $inBefore && ! $inPromo) {
                    continue;
                }

                $itemAmounts = $this->netAmountService->itemNetAmounts($order);

                foreach ($order->items as $item) {
                    if ($item->product_variant_type !== ProductAccurate::class) {
                        continue;
                    }

                    $variant = $item->variant;
                    if (! $variant instanceof ProductAccurate) {
                        continue;
                    }

                    if (! $this->isIncludedCategory($variant->categoryName)) {
                        continue;
                    }

                    if ($scope === 'sku') {
                        if (! isset($skuIdLookup[(int) $variant->id])) {
                            continue;
                        }
                    } else {
                        if ($targetBrand === '' || strtoupper(trim((string) $variant->brandName)) !== $targetBrand) {
                            continue;
                        }
                    }

                    $qty = (int) $item->qty;
                    $amount = (float) ($itemAmounts[$item->id] ?? 0.0);

                    [$vKey, $skuId] = $this->ensureBucket($variants, $variant);

                    if ($inBefore) {
                        $variants[$vKey]['qty_before'] += $qty;
                        $variants[$vKey]['amount_before'] += $amount;
                        $variants[$vKey]['colors'][$skuId]['qty_before'] += $qty;
                        $variants[$vKey]['colors'][$skuId]['amount_before'] += $amount;
                        $rawCheckQtyBefore += $qty;
                        $rawCheckAmtBefore += $amount;
                    }

                    if ($inPromo) {
                        $variants[$vKey]['qty_promo'] += $qty;
                        $variants[$vKey]['amount_promo'] += $amount;
                        $variants[$vKey]['colors'][$skuId]['qty_promo'] += $qty;
                        $variants[$vKey]['colors'][$skuId]['amount_promo'] += $amount;
                        $rawCheckQtyPromo += $qty;
                        $rawCheckAmtPromo += $amount;
                    }
                }
            }
        });

        ksort($variants, SORT_NATURAL | SORT_FLAG_CASE);

        [$rows, $totalQtyBefore, $totalQtyPromo, $totalAmtBefore, $totalAmtPromo] = $this->finalizeVariantRows($variants);

        // Pastikan total baris sama persis dengan penjumlahan transaksi mentah.
        if (
            $totalQtyBefore !== $rawCheckQtyBefore
            || $totalQtyPromo !== $rawCheckQtyPromo
            || round($totalAmtBefore - $rawCheckAmtBefore, 2) != 0.0
            || round($totalAmtPromo - $rawCheckAmtPromo, 2) != 0.0
        ) {
            throw new \RuntimeException('Ketidakcocokan total analisis promo terhadap data mentah.');
        }

        return [
            'periods' => $periods,
            'rows' => $rows,
            'totals' => $this->buildMetricSummary($totalQtyBefore, $totalQtyPromo, $totalAmtBefore, $totalAmtPromo),
            'promo_type' => 'ig',
            'branch' => $branch,
        ];
    }

    /**
     * Jalankan analisis perbandingan sebelum vs selama untuk Promo Riil POS (/admin/promos).
     *
     * @param  array<string, ?string>|null  $customRange
     * @return array<string, mixed>
     */
    public function analyzeRealPromo(Promo $promo, ?string $branch = null, ?Carbon $referenceToday = null, ?array $customRange = null): array
    {
        $periods = $this->resolveCustomPeriods($this->realPromoPeriods($promo, $referenceToday), $customRange);
        $promo->loadMissing(['skus', 'bundleSkus', 'branches', 'brand', 'businessUnit']);

        $promoBranchNames = $promo->branches->pluck('name')->filter()->values()->all();
        $emptyUsage = [
            'orders_count' => 0,
            'claimed_qty' => 0,
            'total_discount' => 0.0,
            'claimed_amount' => 0.0,
        ];

        if ($periods['days'] <= 0 || ! $periods['before'] || ! $periods['promo']) {
            return [
                'periods' => $periods,
                'rows' => [],
                'totals' => $this->buildMetricSummary(0, 0, 0.0, 0.0),
                'promo_usage' => $emptyUsage,
                'promo_type' => 'real',
                'branch' => $branch,
                'promo_branches' => $promoBranchNames,
            ];
        }

        $applyToAll = (bool) $promo->apply_to_all_items;
        $mainSkus = $promo->skus
            ->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique()
            ->values()
            ->all();
        $bundleSkus = $promo->is_bundle
            ? $promo->bundleSkus
                ->pluck('sku')
                ->map(fn ($s) => trim((string) $s))
                ->filter(fn ($s) => $s !== '')
                ->unique()
                ->values()
                ->all()
            : [];
        $targetSkuList = array_values(array_unique(array_merge($mainSkus, $bundleSkus)));
        $targetSkuLookup = array_flip($targetSkuList);

        $variants = [];

        if (! $applyToAll && ! empty($targetSkuList)) {
            $chosenProducts = ProductAccurate::query()
                ->whereIn('item_no', $targetSkuList)
                ->when($promo->business_unit_id, fn ($q) => $q->where('business_unit_id', $promo->business_unit_id))
                ->get();

            foreach ($chosenProducts as $product) {
                $this->ensureBucket($variants, $product);
            }
        }

        $beforeStart = $periods['before']['start']->copy()->startOfDay();
        $beforeEnd = $periods['before']['end']->copy()->endOfDay();
        $promoStart = $periods['promo']['start']->copy()->startOfDay();
        $promoEnd = $periods['promo']['end']->copy()->endOfDay();

        $ordersQuery = Order::with(['items.promos', 'items.variant', 'promos'])
            ->whereIn('orders.order_status', ['COMPLETED', 'completed', 'PIUTANG', 'piutang'])
            ->when($promo->business_unit_id, fn ($q) => $q->where('orders.business_unit_id', $promo->business_unit_id));

        if ($branch) {
            $ordersQuery->where('orders.shipping_address_snapshot->store', $branch);
        } elseif (! empty($promoBranchNames)) {
            $ordersQuery->whereIn('orders.shipping_address_snapshot->store', $promoBranchNames);
        }

        $this->applyDateRangeFilter($ordersQuery, $beforeStart, $beforeEnd, $promoStart, $promoEnd);

        $rawCheckQtyBefore = 0;
        $rawCheckQtyPromo = 0;
        $rawCheckAmtBefore = 0.0;
        $rawCheckAmtPromo = 0.0;
        $promoUsage = $emptyUsage;

        $ordersQuery->chunkById(200, function (Collection $orders) use (
            &$variants,
            &$promoUsage,
            &$rawCheckQtyBefore,
            &$rawCheckQtyPromo,
            &$rawCheckAmtBefore,
            &$rawCheckAmtPromo,
            $beforeStart,
            $beforeEnd,
            $promoStart,
            $promoEnd,
            $applyToAll,
            $targetSkuLookup,
            $promo
        ) {
            foreach ($orders as $order) {
                $orderDate = $order->order_date
                    ? $order->order_date->copy()->startOfDay()
                    : $order->created_at?->copy()->startOfDay();

                if (! $orderDate) {
                    continue;
                }

                $inBefore = $orderDate->betweenIncluded($beforeStart, $beforeEnd);
                $inPromo = $orderDate->betweenIncluded($promoStart, $promoEnd);

                if (! $inBefore && ! $inPromo) {
                    continue;
                }

                $itemAmounts = $this->netAmountService->itemNetAmounts($order);
                $orderUsedPromo = false;

                foreach ($order->items as $item) {
                    if ($item->product_variant_type !== ProductAccurate::class) {
                        continue;
                    }

                    $variant = $item->variant;
                    if (! $variant instanceof ProductAccurate) {
                        continue;
                    }

                    $itemSku = trim((string) $variant->item_no);
                    if (! $applyToAll && ($itemSku === '' || ! isset($targetSkuLookup[$itemSku]))) {
                        continue;
                    }

                    $qty = (int) $item->qty;
                    $amount = (float) ($itemAmounts[$item->id] ?? 0.0);

                    [$vKey, $skuId] = $this->ensureBucket($variants, $variant);

                    if ($inBefore) {
                        $variants[$vKey]['qty_before'] += $qty;
                        $variants[$vKey]['amount_before'] += $amount;
                        $variants[$vKey]['colors'][$skuId]['qty_before'] += $qty;
                        $variants[$vKey]['colors'][$skuId]['amount_before'] += $amount;
                        $rawCheckQtyBefore += $qty;
                        $rawCheckAmtBefore += $amount;
                    }

                    if ($inPromo) {
                        $variants[$vKey]['qty_promo'] += $qty;
                        $variants[$vKey]['amount_promo'] += $amount;
                        $variants[$vKey]['colors'][$skuId]['qty_promo'] += $qty;
                        $variants[$vKey]['colors'][$skuId]['amount_promo'] += $amount;
                        $rawCheckQtyPromo += $qty;
                        $rawCheckAmtPromo += $amount;

                        $itemPromoDiscount = (float) $item->promos->where('id', $promo->id)->sum('pivot.discount_amount');
                        if ($itemPromoDiscount > 0) {
                            $orderUsedPromo = true;
                            $promoUsage['claimed_qty'] += $qty;
                            $promoUsage['total_discount'] += $itemPromoDiscount;
                            $promoUsage['claimed_amount'] += $amount;

                            $variants[$vKey]['promo_used_qty'] += $qty;
                            $variants[$vKey]['promo_discount'] += $itemPromoDiscount;
                            $variants[$vKey]['colors'][$skuId]['promo_used_qty'] += $qty;
                            $variants[$vKey]['colors'][$skuId]['promo_discount'] += $itemPromoDiscount;
                        }
                    }
                }

                if ($inPromo) {
                    if (! $orderUsedPromo && $order->promos->contains('id', $promo->id)) {
                        $orderUsedPromo = true;
                        $orderLevelDiscount = (float) $order->promos->where('id', $promo->id)->sum('pivot.discount_applied');
                        if ($orderLevelDiscount > 0) {
                            $promoUsage['total_discount'] += $orderLevelDiscount;
                        }
                    }

                    if ($orderUsedPromo) {
                        $promoUsage['orders_count']++;
                    }
                }
            }
        });

        ksort($variants, SORT_NATURAL | SORT_FLAG_CASE);

        [$rows, $totalQtyBefore, $totalQtyPromo, $totalAmtBefore, $totalAmtPromo] = $this->finalizeVariantRows($variants);

        if (
            $totalQtyBefore !== $rawCheckQtyBefore
            || $totalQtyPromo !== $rawCheckQtyPromo
            || round($totalAmtBefore - $rawCheckAmtBefore, 2) != 0.0
            || round($totalAmtPromo - $rawCheckAmtPromo, 2) != 0.0
        ) {
            throw new \RuntimeException('Ketidakcocokan total analisis promo riil terhadap data mentah.');
        }

        return [
            'periods' => $periods,
            'rows' => $rows,
            'totals' => $this->buildMetricSummary($totalQtyBefore, $totalQtyPromo, $totalAmtBefore, $totalAmtPromo),
            'promo_usage' => $promoUsage,
            'promo_type' => 'real',
            'branch' => $branch,
            'promo_branches' => $promoBranchNames,
        ];
    }

    private function applyDateRangeFilter(
        Builder $query,
        Carbon $beforeStart,
        Carbon $beforeEnd,
        Carbon $promoStart,
        Carbon $promoEnd
    ): void {
        $query->where(function (Builder $q) use ($beforeStart, $beforeEnd, $promoStart, $promoEnd) {
            $q->whereBetween('orders.order_date', [$beforeStart, $beforeEnd])
                ->orWhereBetween('orders.order_date', [$promoStart, $promoEnd])
                ->orWhere(function (Builder $sub) use ($beforeStart, $beforeEnd, $promoStart, $promoEnd) {
                    $sub->whereNull('orders.order_date')
                        ->where(function (Builder $c) use ($beforeStart, $beforeEnd, $promoStart, $promoEnd) {
                            $c->whereBetween('orders.created_at', [$beforeStart, $beforeEnd])
                                ->orWhereBetween('orders.created_at', [$promoStart, $promoEnd]);
                        });
                });
        });
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: int, 3: float, 4: float}
     */
    private function finalizeVariantRows(array $variants): array
    {
        $rows = [];
        $totalQtyBefore = 0;
        $totalQtyPromo = 0;
        $totalAmtBefore = 0.0;
        $totalAmtPromo = 0.0;

        foreach ($variants as $vData) {
            $colorRows = [];
            $colors = $vData['colors'];
            uasort($colors, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

            foreach ($colors as $c) {
                $colorRows[] = array_merge([
                    'sku_id' => $c['sku_id'],
                    'item_no' => $c['item_no'],
                    'name' => $c['name'],
                    'color' => $c['color'],
                    'promo_used_qty' => $c['promo_used_qty'],
                    'promo_discount' => $c['promo_discount'],
                ], $this->buildMetricSummary(
                    $c['qty_before'],
                    $c['qty_promo'],
                    $c['amount_before'],
                    $c['amount_promo']
                ));
            }

            $rows[] = array_merge([
                'name' => $vData['name'],
                'category' => $vData['category'],
                'promo_used_qty' => $vData['promo_used_qty'],
                'promo_discount' => $vData['promo_discount'],
                'colors' => $colorRows,
            ], $this->buildMetricSummary(
                $vData['qty_before'],
                $vData['qty_promo'],
                $vData['amount_before'],
                $vData['amount_promo']
            ));

            $totalQtyBefore += $vData['qty_before'];
            $totalQtyPromo += $vData['qty_promo'];
            $totalAmtBefore += $vData['amount_before'];
            $totalAmtPromo += $vData['amount_promo'];
        }

        return [$rows, $totalQtyBefore, $totalQtyPromo, $totalAmtBefore, $totalAmtPromo];
    }

    private function isIncludedCategory(?string $category): bool
    {
        if (! $category) {
            return false;
        }

        return in_array(strtoupper(trim($category)), self::CATEGORIES, true);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function ensureBucket(array &$variants, ProductAccurate $product): array
    {
        $split = $this->splitVariantAndColor((string) $product->name);
        $vKey = $split['variant'];
        $skuId = (int) $product->id;

        if (! isset($variants[$vKey])) {
            $variants[$vKey] = [
                'name' => $vKey,
                'category' => $product->categoryName ?? '-',
                'qty_before' => 0,
                'qty_promo' => 0,
                'amount_before' => 0.0,
                'amount_promo' => 0.0,
                'promo_used_qty' => 0,
                'promo_discount' => 0.0,
                'colors' => [],
            ];
        }

        if (! isset($variants[$vKey]['colors'][$skuId])) {
            $variants[$vKey]['colors'][$skuId] = [
                'sku_id' => $skuId,
                'item_no' => $product->item_no ?? '-',
                'name' => $product->name,
                'color' => $split['color'],
                'qty_before' => 0,
                'qty_promo' => 0,
                'amount_before' => 0.0,
                'amount_promo' => 0.0,
                'promo_used_qty' => 0,
                'promo_discount' => 0.0,
            ];
        }

        return [$vKey, $skuId];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMetricSummary(int $qtyBefore, int $qtyPromo, float $amtBefore, float $amtPromo): array
    {
        return [
            'qty_before' => $qtyBefore,
            'qty_promo' => $qtyPromo,
            'qty_diff' => $qtyPromo - $qtyBefore,
            'qty_pct' => $this->percentChange((float) $qtyBefore, (float) $qtyPromo),
            'amount_before' => $amtBefore,
            'amount_promo' => $amtPromo,
            'amount_diff' => $amtPromo - $amtBefore,
            'amount_pct' => $this->percentChange($amtBefore, $amtPromo),
        ];
    }

    private function percentChange(float $before, float $promo): ?float
    {
        if ($before == 0.0) {
            return null;
        }

        return round((($promo - $before) / abs($before)) * 100, 2);
    }
}
