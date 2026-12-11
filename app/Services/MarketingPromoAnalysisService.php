<?php

namespace App\Services;

use App\Models\MarketingPromo;
use App\Models\Order;
use App\Models\ProductAccurate;
use Carbon\Carbon;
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
            'before' => ['start' => $beforeStart, 'end' => $beforeEnd],
            'promo' => ['start' => $promoStart->copy(), 'end' => $promoEnd],
            'official' => $official,
            'posted_at' => $postedAt,
        ];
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
     * Jalankan analisis perbandingan sebelum vs selama promo untuk satu promo.
     *
     * @return array<string, mixed>
     */
    public function analyze(MarketingPromo $promo, ?string $branch = null, ?Carbon $referenceToday = null): array
    {
        $periods = $this->periods($promo, $referenceToday);

        if ($periods['days'] <= 0 || ! $periods['before'] || ! $periods['promo']) {
            return [
                'periods' => $periods,
                'rows' => [],
                'totals' => $this->buildMetricSummary(0, 0, 0.0, 0.0),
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
            ->whereBetween('orders.order_date', [$beforeStart, $promoEnd])
            ->whereIn('orders.order_status', ['COMPLETED', 'piutang'])
            ->when($promo->business_unit_id, fn ($q) => $q->where('orders.business_unit_id', $promo->business_unit_id))
            ->when($branch, fn ($q) => $q->where('orders.shipping_address_snapshot->store', $branch));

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

                $bucketPeriod = null;
                if ($orderDate->betweenIncluded($beforeStart, $beforeEnd)) {
                    $bucketPeriod = 'before';
                } elseif ($orderDate->betweenIncluded($promoStart, $promoEnd)) {
                    $bucketPeriod = 'promo';
                }

                if (! $bucketPeriod) {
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

                    if ($bucketPeriod === 'before') {
                        $variants[$vKey]['qty_before'] += $qty;
                        $variants[$vKey]['amount_before'] += $amount;
                        $variants[$vKey]['colors'][$skuId]['qty_before'] += $qty;
                        $variants[$vKey]['colors'][$skuId]['amount_before'] += $amount;
                        $rawCheckQtyBefore += $qty;
                        $rawCheckAmtBefore += $amount;
                    } else {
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
            'branch' => $branch,
        ];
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
