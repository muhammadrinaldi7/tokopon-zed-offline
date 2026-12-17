<?php

namespace App\Services;

use App\Models\BrandCapitalAccurateSnapshot;
use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\ProductVariant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BrandCapitalReportService
{
    public function __construct(
        protected BrandCapitalMapperService $mapperService,
        protected SalesNetAmountService $salesNetAmountService,
        protected SettingService $settingService
    ) {}

    /**
     * Build the full Brand Capital report matrix as of end-of-day cutoffDate (YYYY-MM-DD).
     */
    public function getReport(int $businessUnitId, string $proyek, string $cutoffDate): array
    {
        $groups = $this->mapperService->loadGroups($businessUnitId, $proyek);
        $excludedWarehouseIds = $this->getExcludedWarehouseIds($businessUnitId);
        $proyekUpper = strtoupper(trim($proyek));
        $today = now()->toDateString();
        $isHistorical = $cutoffDate < $today;

        $rows = [];
        foreach ($groups as $group) {
            $rows[$group->id] = [
                'group_id' => $group->id,
                'name' => $group->name,
                'sort_order' => $group->sort_order,
                'rules' => $group->rules ?? [],
                'stock' => 0.0,
                'piutang' => 0.0,
                'saldo' => 0.0,
                'ldu' => 0.0,
                'total_persediaan' => 0.0,
                'hutang' => 0.0,
                'modal' => 0.0,
                'target' => (float) $group->target_amount,
                'selisih' => 0.0,
                'target_updated_at' => $group->target_updated_at,
                'target_updated_by_name' => $group->targetUpdatedBy?->name,
            ];
        }

        $unmapped = [
            'stock' => 0.0,
            'ldu' => 0.0,
            'saldo' => 0.0,
            'piutang' => 0.0,
            'hutang' => 0.0,
        ];

        // 1. STOCK & LDU from Serial Numbers as of cutoffDate (excluding Retur & Rusak warehouses)
        $snStocks = $this->baseSerialStockQuery($businessUnitId, $proyek, $cutoffDate, $excludedWarehouseIds)
            ->select([
                'pa.id',
                'pa.name',
                'pa.brandName',
                'pa.categoryName',
                DB::raw('SUM(psn.hpp) as total_hpp'),
            ])
            ->groupBy('pa.id', 'pa.name', 'pa.brandName', 'pa.categoryName')
            ->get();

        foreach ($snStocks as $row) {
            $val = (float) $row->total_hpp;
            $resolved = $this->mapperService->resolve($row->brandName, $row->categoryName, $row->name, $groups);
            $gid = $resolved['group_id'];
            $col = $resolved['is_ldu'] ? 'ldu' : 'stock';

            if ($gid && isset($rows[$gid])) {
                $rows[$gid][$col] += $val;
            } else {
                $unmapped[$col] += $val;
            }
        }

        // 2. Non-SN fallback stock from warehouse_stocks * base_cost (excluding Retur & Rusak)
        $nonSnStocks = DB::table('warehouse_stocks as ws')
            ->join('product_accurates as pa', 'pa.id', '=', 'ws.variant_id')
            ->join('warehouses as w', 'w.id', '=', 'ws.warehouse_id')
            ->whereIn('ws.variant_type', [ProductAccurate::class, 'ProductAccurate'])
            ->where('ws.stock', '>', 0)
            ->where('w.business_unit_id', $businessUnitId)
            ->where('pa.business_unit_id', $businessUnitId)
            ->where('pa.proyek', $proyek)
            ->where('pa.has_sn', 0)
            ->when(!empty($excludedWarehouseIds), fn ($q) => $q->whereNotIn('ws.warehouse_id', $excludedWarehouseIds))
            ->select([
                'pa.id',
                'pa.name',
                'pa.brandName',
                'pa.categoryName',
                DB::raw('SUM(ws.stock * COALESCE(pa.base_cost, 0)) as total_val'),
            ])
            ->groupBy('pa.id', 'pa.name', 'pa.brandName', 'pa.categoryName')
            ->get();

        foreach ($nonSnStocks as $row) {
            $val = (float) $row->total_val;
            if ($val <= 0) {
                continue;
            }
            $resolved = $this->mapperService->resolve($row->brandName, $row->categoryName, $row->name, $groups);
            $gid = $resolved['group_id'];
            $col = $resolved['is_ldu'] ? 'ldu' : 'stock';

            if ($gid && isset($rows[$gid])) {
                $rows[$gid][$col] += $val;
            } else {
                $unmapped[$col] += $val;
            }
        }

        // 3. SALDO: Penjualan Bersih from COMPLETED orders on cutoffDate only (Option 1A)
        $orders = $this->getCompletedOrdersOnDateQuery($businessUnitId, $cutoffDate)
            ->with(['items.promos'])
            ->get();

        $paLookup = $this->preloadOrderItemProducts($orders);

        foreach ($orders as $order) {
            $netAmounts = $this->salesNetAmountService->itemNetAmounts($order);

            foreach ($order->items as $item) {
                $pa = $this->resolveProductAccurateForOrderItem($item, $paLookup);
                if (!$pa || strtoupper(trim((string) $pa->proyek)) !== $proyekUpper) {
                    continue;
                }

                $netVal = (float) ($netAmounts[$item->id] ?? 0);
                $resolved = $this->mapperService->resolve($pa->brandName, $pa->categoryName, $pa->name, $groups);
                $gid = $resolved['group_id'];

                if ($gid && isset($rows[$gid])) {
                    $rows[$gid]['saldo'] += $netVal;
                } else {
                    $unmapped['saldo'] += $netVal;
                }
            }
        }

        // 4. PIUTANG & HUTANG as of cutoffDate (Option 3B: unpaid OR paid strictly after cutoffDate)
        $snapshots = BrandCapitalAccurateSnapshot::with('items')
            ->where('business_unit_id', $businessUnitId)
            ->whereDate('trans_date', '<=', $cutoffDate)
            ->where(function ($q) use ($cutoffDate) {
                $q->where('prime_owing', '>', 0)
                    ->orWhereDate('last_payment_date', '>', $cutoffDate);
            })
            ->get();

        foreach ($snapshots as $snapshot) {
            $col = $snapshot->type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE ? 'piutang' : 'hutang';

            foreach ($this->allocateSnapshotOwingToItems($snapshot, $cutoffDate) as $alloc) {
                $item = $alloc['item'];
                if (strtoupper(trim((string) $item->proyek)) !== $proyekUpper) {
                    continue;
                }

                $gid = $item->brand_group_id;
                if ($gid && isset($rows[$gid])) {
                    $rows[$gid][$col] += $alloc['allocated'];
                } else {
                    $unmapped[$col] += $alloc['allocated'];
                }
            }
        }

        // 5. Derived columns & totals
        $totals = [
            'stock' => 0.0,
            'piutang' => 0.0,
            'saldo' => 0.0,
            'ldu' => 0.0,
            'total_persediaan' => 0.0,
            'hutang' => 0.0,
            'modal' => 0.0,
            'target' => 0.0,
            'selisih' => 0.0,
        ];

        foreach ($rows as &$r) {
            $r['stock'] = round($r['stock']);
            $r['piutang'] = round($r['piutang']);
            $r['saldo'] = round($r['saldo']);
            $r['ldu'] = round($r['ldu']);
            $r['total_persediaan'] = $r['stock'] + $r['piutang'] + $r['saldo'] + $r['ldu'];
            $r['hutang'] = round($r['hutang']);
            $r['modal'] = $r['total_persediaan'] - $r['hutang'];
            $r['target'] = round($r['target']);
            $r['selisih'] = $r['modal'] - $r['target'];

            foreach ($totals as $key => &$sum) {
                $sum += $r[$key];
            }
            unset($sum);
        }
        unset($r);

        $lastSyncedAt = $this->settingService->get("brand_capital_last_sync_bu_{$businessUnitId}")
            ?? BrandCapitalAccurateSnapshot::where('business_unit_id', $businessUnitId)->max('synced_at');

        $minSyncedCutoff = $this->settingService->get("brand_capital_min_cutoff_bu_{$businessUnitId}")
            ?? BrandCapitalAccurateSnapshot::where('business_unit_id', $businessUnitId)->min('synced_cutoff_date');

        $needsHistoricalSync = $isHistorical && (!$minSyncedCutoff || $cutoffDate < $minSyncedCutoff);

        return [
            'cutoff_date' => $cutoffDate,
            'is_historical' => $isHistorical,
            'rows' => array_values($rows),
            'totals' => $totals,
            'unmapped' => array_map('round', $unmapped),
            'has_unmapped' => collect($unmapped)->sum() > 0,
            'last_synced_at' => $lastSyncedAt,
            'min_synced_cutoff_date' => $minSyncedCutoff,
            'needs_historical_sync' => $needsHistoricalSync,
        ];
    }

    /**
     * Drill-down breakdown items for a specific Brand Group and Metric column as of cutoffDate.
     */
    public function getDrilldown(
        int $businessUnitId,
        string $proyek,
        int $groupId,
        string $metric,
        string $cutoffDate
    ): array {
        $groups = $this->mapperService->loadGroups($businessUnitId, $proyek);
        $excludedWarehouseIds = $this->getExcludedWarehouseIds($businessUnitId);
        $proyekUpper = strtoupper(trim($proyek));

        if (in_array($metric, ['stock', 'ldu'], true)) {
            $wantLdu = ($metric === 'ldu');
            $snItems = $this->baseSerialStockQuery($businessUnitId, $proyek, $cutoffDate, $excludedWarehouseIds)
                ->join('warehouses as w', 'w.id', '=', 'psn.warehouse_id')
                ->select([
                    'pa.item_no',
                    'pa.name',
                    'pa.brandName',
                    'pa.categoryName',
                    'w.name as warehouse_name',
                    DB::raw('COUNT(*) as qty'),
                    DB::raw('SUM(psn.hpp) as amount'),
                ])
                ->groupBy('pa.item_no', 'pa.name', 'pa.brandName', 'pa.categoryName', 'w.name')
                ->orderByDesc('amount')
                ->get();

            $result = [];
            foreach ($snItems as $item) {
                $resolved = $this->mapperService->resolve($item->brandName, $item->categoryName, $item->name, $groups);
                if ($resolved['group_id'] === $groupId && $resolved['is_ldu'] === $wantLdu) {
                    $result[] = [
                        'col1' => $item->item_no,
                        'col2' => $item->name,
                        'col3' => $item->warehouse_name,
                        'qty' => (float) $item->qty,
                        'amount' => round((float) $item->amount),
                    ];
                }
            }
            return $result;
        }

        if ($metric === 'saldo') {
            $orders = $this->getCompletedOrdersOnDateQuery($businessUnitId, $cutoffDate)
                ->with(['items.promos', 'branch'])
                ->orderByDesc('order_date')
                ->get();

            $paLookup = $this->preloadOrderItemProducts($orders);
            $result = [];

            foreach ($orders as $order) {
                $netAmounts = $this->salesNetAmountService->itemNetAmounts($order);
                foreach ($order->items as $item) {
                    $pa = $this->resolveProductAccurateForOrderItem($item, $paLookup);
                    if (!$pa || strtoupper(trim((string) $pa->proyek)) !== $proyekUpper) {
                        continue;
                    }
                    $resolved = $this->mapperService->resolve($pa->brandName, $pa->categoryName, $pa->name, $groups);
                    if ($resolved['group_id'] === $groupId) {
                        $result[] = [
                            'col1' => $order->order_number,
                            'col2' => $pa->name,
                            'col3' => ($order->order_date ? $order->order_date->format('Y-m-d') : $order->created_at->format('Y-m-d'))
                                . ' · ' . ($order->branch?->name ?? ($order->shipping_address_snapshot['store'] ?? '-')),
                            'qty' => (float) $item->qty,
                            'amount' => round((float) ($netAmounts[$item->id] ?? 0)),
                        ];
                    }
                }
            }
            return $result;
        }

        if (in_array($metric, ['piutang', 'hutang'], true)) {
            $type = $metric === 'piutang'
                ? BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                : BrandCapitalAccurateSnapshot::TYPE_PAYABLE;

            $snapshots = BrandCapitalAccurateSnapshot::with('items')
                ->where('business_unit_id', $businessUnitId)
                ->where('type', $type)
                ->whereDate('trans_date', '<=', $cutoffDate)
                ->where(function ($q) use ($cutoffDate) {
                    $q->where('prime_owing', '>', 0)
                        ->orWhereDate('last_payment_date', '>', $cutoffDate);
                })
                ->orderByDesc('trans_date')
                ->get();

            $result = [];
            foreach ($snapshots as $snapshot) {
                foreach ($this->allocateSnapshotOwingToItems($snapshot, $cutoffDate) as $alloc) {
                    $item = $alloc['item'];
                    if (
                        strtoupper(trim((string) $item->proyek)) === $proyekUpper
                        && (int) $item->brand_group_id === $groupId
                    ) {
                        $result[] = [
                            'col1' => $snapshot->doc_number,
                            'col2' => $item->item_name ?: '-',
                            'col3' => ($snapshot->trans_date?->format('Y-m-d') ?? '-') . ' · ' . ($snapshot->counterparty_name ?? '-'),
                            'qty' => (float) $item->quantity,
                            'amount' => round($alloc['allocated']),
                        ];
                    }
                }
            }

            usort($result, fn ($a, $b) => $b['amount'] <=> $a['amount']);
            return $result;
        }

        return [];
    }

    /**
     * Shared query for Serial Number stock as of cutoffDate (today = Available; past = received <= T and not sold <= T).
     */
    protected function baseSerialStockQuery(
        int $businessUnitId,
        string $proyek,
        string $cutoffDate,
        array $excludedWarehouseIds
    ): Builder {
        $isHistorical = $cutoffDate < now()->toDateString();

        $query = DB::table('product_serial_numbers as psn')
            ->join('product_accurates as pa', 'pa.id', '=', 'psn.product_accurate_id')
            ->where('psn.business_unit_id', $businessUnitId)
            ->where('pa.business_unit_id', $businessUnitId)
            ->where('pa.proyek', $proyek)
            ->when(!empty($excludedWarehouseIds), fn ($q) => $q->whereNotIn('psn.warehouse_id', $excludedWarehouseIds));

        if (!$isHistorical) {
            return $query->where('psn.status', 'Available');
        }

        return $query
            ->whereRaw('COALESCE(psn.receipt_date, DATE(psn.created_at)) <= ?', [$cutoffDate])
            ->where(function ($q) use ($businessUnitId, $cutoffDate) {
                $q->where('psn.status', 'Available')
                    ->orWhereExists(function ($sub) use ($businessUnitId, $cutoffDate) {
                        $sub->select(DB::raw(1))
                            ->from('order_item_serial_numbers as oisn')
                            ->join('order_items as oi', 'oi.id', '=', 'oisn.order_item_id')
                            ->join('orders as o', 'o.id', '=', 'oi.order_id')
                            ->whereColumn('oisn.serial_number', 'psn.serial_number')
                            ->where('o.business_unit_id', $businessUnitId)
                            ->whereNotIn('o.order_status', ['CANCELLED', 'DELETED', 'DRAFT'])
                            ->whereRaw('COALESCE(o.order_date, DATE(o.created_at)) > ?', [$cutoffDate]);
                    });
            });
    }

    /**
     * Proportionally allocate a snapshot's owingAsOf(cutoffDate) across its line items.
     *
     * @return array<int, array{item: \App\Models\BrandCapitalAccurateItem, allocated: float}>
     */
    protected function allocateSnapshotOwingToItems(BrandCapitalAccurateSnapshot $snapshot, string $cutoffDate): array
    {
        $owing = $snapshot->owingAsOf($cutoffDate);
        if ($owing <= 0 || $snapshot->items->isEmpty()) {
            return [];
        }

        $positiveSum = 0.0;
        $lastPositiveKey = null;

        foreach ($snapshot->items as $k => $item) {
            if ((float) $item->item_total_price > 0) {
                $positiveSum += (float) $item->item_total_price;
                $lastPositiveKey = $k;
            }
        }

        if ($positiveSum <= 0) {
            return [];
        }

        $results = [];
        $allocatedSum = 0.0;

        foreach ($snapshot->items as $k => $item) {
            $linePrice = (float) $item->item_total_price;
            if ($linePrice <= 0) {
                continue;
            }

            if ($k === $lastPositiveKey) {
                $portion = round(max(0.0, $owing - $allocatedSum), 2);
            } else {
                $portion = round($owing * ($linePrice / $positiveSum), 2);
                $allocatedSum += $portion;
            }

            $results[] = [
                'item' => $item,
                'allocated' => $portion,
            ];
        }

        return $results;
    }

    protected function getExcludedWarehouseIds(int $businessUnitId): array
    {
        return DB::table('warehouses')
            ->where('business_unit_id', $businessUnitId)
            ->where(function ($q) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%retur%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%return%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%rusak%']);
            })
            ->pluck('id')
            ->all();
    }

    protected function getCompletedOrdersOnDateQuery(int $businessUnitId, string $cutoffDate)
    {
        return Order::query()
            ->where('business_unit_id', $businessUnitId)
            ->where('order_status', 'COMPLETED')
            ->where(function ($q) use ($cutoffDate) {
                $q->whereDate('order_date', $cutoffDate)
                    ->orWhere(function ($sub) use ($cutoffDate) {
                        $sub->whereNull('order_date')
                            ->whereBetween('created_at', [$cutoffDate . ' 00:00:00', $cutoffDate . ' 23:59:59']);
                    });
            });
    }

    protected function preloadOrderItemProducts(Collection $orders): array
    {
        $paIds = [];
        $variantIds = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if (!$item->product_variant_id) {
                    continue;
                }
                if ($item->product_variant_type === ProductAccurate::class) {
                    $paIds[] = $item->product_variant_id;
                } else {
                    $variantIds[] = $item->product_variant_id;
                }
            }
        }

        $paMap = !empty($paIds)
            ? ProductAccurate::whereIn('id', array_unique($paIds))
                ->get(['id', 'item_no', 'name', 'brandName', 'categoryName', 'proyek'])
                ->keyBy('id')
            : collect();

        $variantMap = !empty($variantIds)
            ? ProductVariant::with('accurateData:id,item_no,name,brandName,categoryName,proyek')
                ->whereIn('id', array_unique($variantIds))
                ->get(['id', 'product_accurate_id'])
                ->keyBy('id')
            : collect();

        return [
            'pa' => $paMap,
            'variant' => $variantMap,
        ];
    }

    protected function resolveProductAccurateForOrderItem($item, array $lookup): ?ProductAccurate
    {
        if (!$item->product_variant_id) {
            return null;
        }

        if ($item->product_variant_type === ProductAccurate::class) {
            return $lookup['pa']->get($item->product_variant_id);
        }

        $variant = $lookup['variant']->get($item->product_variant_id);
        return $variant?->accurateData;
    }
}
