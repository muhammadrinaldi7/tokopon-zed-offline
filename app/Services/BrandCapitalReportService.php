<?php

namespace App\Services;

use App\Models\BrandCapitalAccurateSnapshot;
use App\Models\BrandCapitalNonSnStockSnapshot;
use App\Models\BrandCapitalOpeningBalance;
use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\ProductVariant;
use Carbon\CarbonPeriod;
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
     * Build the full Brand Capital + Daily Cashflow Balance report as of end-of-day cutoffDate (YYYY-MM-DD).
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

        // 2. Non-SN stock (live warehouse_stocks * base_cost for today, or cached Accurate snapshot for past dates)
        $nonSnMeta = $this->getNonSnStockRows($businessUnitId, $proyek, $cutoffDate, $excludedWarehouseIds, false);

        foreach ($nonSnMeta['rows'] as $row) {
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

        // 3. SALDO: Cash/Bank Rollforward Balance per brand as of cutoffDate (Option 1B)
        $cashflow = $this->computeCashflowAsOf($businessUnitId, $proyek, $cutoffDate, $groups);
        foreach ($cashflow['rows_by_id'] as $gid => $cfRow) {
            if (isset($rows[$gid])) {
                $rows[$gid]['saldo'] = $cfRow['saldo_akhir'];
            }
        }
        $unmapped['saldo'] = $cashflow['unmapped_cash_sales'];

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

        $minSyncedCutoff = $this->settingService->get("brand_capital_min_cutoff_bu_{$businessUnitId}");
        $exactCutoffs = $this->settingService->get("brand_capital_exact_cutoffs_bu_{$businessUnitId}", []);
        if (!is_array($exactCutoffs)) {
            $exactCutoffs = [];
        }

        $coveredByRange = $minSyncedCutoff && $cutoffDate >= $minSyncedCutoff;
        $coveredByExact = in_array($cutoffDate, $exactCutoffs, true);
        $needsHistoricalArApSync = $isHistorical && !$coveredByRange && !$coveredByExact;
        $needsHistoricalSync = $needsHistoricalArApSync || $nonSnMeta['needs_snapshot_sync'];

        return [
            'proyek' => $proyekUpper,
            'cutoff_date' => $cutoffDate,
            'is_historical' => $isHistorical,
            'rows' => array_values($rows),
            'totals' => $totals,
            'cashflow_rows' => $cashflow['rows'],
            'cashflow_totals' => $cashflow['totals'],
            'has_any_opening_balance' => $cashflow['has_any_opening_balance'],
            'unmapped' => array_map('round', $unmapped),
            'has_unmapped' => collect($unmapped)->sum() > 0,
            'last_synced_at' => $lastSyncedAt,
            'min_synced_cutoff_date' => $minSyncedCutoff,
            'non_sn_stock_source' => $nonSnMeta['source'],
            'needs_historical_non_sn_stock_sync' => $nonSnMeta['needs_snapshot_sync'],
            'needs_historical_sync' => $needsHistoricalSync,
        ];
    }

    /**
     * Compute Daily Cashflow Rollforward per Brand up to cutoffDate:
     * Saldo Akhir(d) = Saldo Bank Awal(d) + Pencairan Piutang(d) + Penjualan Tunai(d) - Pembayaran Utang(d) - Pemisahan Margin(d)
     */
    public function computeCashflowAsOf(
        int $businessUnitId,
        string $proyek,
        string $cutoffDate,
        ?Collection $groups = null
    ): array {
        $groups = $groups ?? $this->mapperService->loadGroups($businessUnitId, $proyek);
        $proyekUpper = strtoupper(trim($proyek));
        $groupIds = $groups->pluck('id')->all();

        $openingRecords = !empty($groupIds)
            ? BrandCapitalOpeningBalance::where('business_unit_id', $businessUnitId)
                ->whereIn('brand_group_id', $groupIds)
                ->whereDate('effective_date', '<=', $cutoffDate)
                ->orderBy('effective_date')
                ->get()
            : collect();

        $anchorsByGroup = [];
        $latestAnchorByGroup = [];

        foreach ($openingRecords as $rec) {
            $gid = (int) $rec->brand_group_id;
            $dStr = $rec->effective_date->format('Y-m-d');
            $anchorsByGroup[$gid][$dStr] = (float) $rec->opening_balance;
            $latestAnchorByGroup[$gid] = $dStr;
        }

        // Start batch query from earliest active anchor date (or earliest date in anchors, or cutoffDate)
        $minStartDate = $cutoffDate;
        foreach ($openingRecords as $rec) {
            $dStr = $rec->effective_date->format('Y-m-d');
            if ($dStr < $minStartDate) {
                $minStartDate = $dStr;
            }
        }

        $dailyCashSales = [];
        $dailyNetSales = [];
        $dailyHpp = [];
        $unmappedCashSales = 0.0;
        $hasGrossMarginGroup = $groups->contains(fn ($g) => $g->isGrossMarginMode());

        // Batch Query 1: COMPLETED orders in [$minStartDate .. $cutoffDate]
        $orders = $this->getCompletedOrdersBetweenQuery($businessUnitId, $minStartDate, $cutoffDate)
            ->with(['items.promos', 'payments.paymentMethod', 'payments.paymentMethodRate'])
            ->get();

        $paLookup = $this->preloadOrderItemProducts($orders);
        $snHppMap = $hasGrossMarginGroup ? $this->preloadFallbackSnHpps($orders) : [];

        foreach ($orders as $order) {
            $orderDate = $order->order_date
                ? $order->order_date->format('Y-m-d')
                : $order->created_at->format('Y-m-d');

            $saldoAllocations = $this->computeOrderSaldoItemAllocations($order);
            $netAmounts = $this->salesNetAmountService->itemNetAmounts($order);

            foreach ($order->items as $item) {
                $pa = $this->resolveProductAccurateForOrderItem($item, $paLookup);
                if (!$pa || strtoupper(trim((string) $pa->proyek)) !== $proyekUpper) {
                    continue;
                }

                $resolved = $this->mapperService->resolve($pa->brandName, $pa->categoryName, $pa->name, $groups);
                $gid = $resolved['group_id'];
                $cashVal = (float) ($saldoAllocations[$item->id] ?? 0);
                $netVal = (float) ($netAmounts[$item->id] ?? 0);
                $hppVal = $hasGrossMarginGroup ? $this->resolveOrderItemHpp($item, $pa, $snHppMap) : 0.0;

                if ($gid) {
                    $dailyCashSales[$orderDate][$gid] = ($dailyCashSales[$orderDate][$gid] ?? 0.0) + $cashVal;
                    $dailyNetSales[$orderDate][$gid] = ($dailyNetSales[$orderDate][$gid] ?? 0.0) + $netVal;
                    if ($hasGrossMarginGroup) {
                        $dailyHpp[$orderDate][$gid] = ($dailyHpp[$orderDate][$gid] ?? 0.0) + $hppVal;
                    }
                } elseif ($orderDate === $cutoffDate) {
                    $unmappedCashSales += $cashVal;
                }
            }
        }

        // Batch Query 2: Accurate payment_history entries in [$minStartDate .. $cutoffDate]
        $dailyArCollection = [];
        $dailyApPayment = [];

        $snapshots = BrandCapitalAccurateSnapshot::with('items')
            ->where('business_unit_id', $businessUnitId)
            ->whereNotNull('payment_history')
            ->get();

        foreach ($snapshots as $snapshot) {
            $history = $snapshot->payment_history ?? [];
            if (empty($history) || $snapshot->items->isEmpty()) {
                continue;
            }

            $transDateStr = $snapshot->trans_date?->format('Y-m-d');

            foreach ($history as $entry) {
                $pDate = $entry['date'] ?? null;
                $pAmount = (float) ($entry['amount'] ?? 0);
                $pSource = $entry['source'] ?? null;

                if (!$pDate || $pDate < $minStartDate || $pDate > $cutoffDate || $pAmount <= 0) {
                    continue;
                }

                if (
                    $snapshot->type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                    && $pSource === 'receipt'
                    && $transDateStr
                    && $transDateStr < $pDate
                ) {
                    foreach ($this->allocateAmountToItems($snapshot->items, $pAmount) as $alloc) {
                        $item = $alloc['item'];
                        if (strtoupper(trim((string) $item->proyek)) === $proyekUpper && $item->brand_group_id) {
                            $gid = (int) $item->brand_group_id;
                            $dailyArCollection[$pDate][$gid] = ($dailyArCollection[$pDate][$gid] ?? 0.0) + $alloc['allocated'];
                        }
                    }
                } elseif (
                    $snapshot->type === BrandCapitalAccurateSnapshot::TYPE_PAYABLE
                    && $pSource === 'payment'
                ) {
                    foreach ($this->allocateAmountToItems($snapshot->items, $pAmount) as $alloc) {
                        $item = $alloc['item'];
                        if (strtoupper(trim((string) $item->proyek)) === $proyekUpper && $item->brand_group_id) {
                            $gid = (int) $item->brand_group_id;
                            $dailyApPayment[$pDate][$gid] = ($dailyApPayment[$pDate][$gid] ?? 0.0) + $alloc['allocated'];
                        }
                    }
                }
            }
        }

        // Rollforward per group from its earliest anchor <= cutoffDate (or cutoffDate with 0 if no anchor)
        $rowsById = [];
        $totals = [
            'saldo_awal' => 0.0,
            'pencairan_piutang' => 0.0,
            'penjualan_tunai' => 0.0,
            'pembayaran_utang' => 0.0,
            'penjualan_bersih' => 0.0,
            'pemisahan_margin' => 0.0,
            'saldo_akhir' => 0.0,
        ];

        $hasAnyOpeningBalance = $openingRecords->isNotEmpty();

        foreach ($groups as $group) {
            $gid = $group->id;
            $marginPct = (float) $group->margin_split_percentage;
            $groupAnchors = $anchorsByGroup[$gid] ?? [];

            $startDate = !empty($groupAnchors)
                ? array_key_first($groupAnchors)
                : $cutoffDate;

            $runningBalance = 0.0;
            $finalOpening = 0.0;
            $finalAr = 0.0;
            $finalCashSales = 0.0;
            $finalAp = 0.0;
            $finalNetSales = 0.0;
            $finalMarginSplit = 0.0;
            $finalClosing = 0.0;

            foreach (CarbonPeriod::create($startDate, $cutoffDate) as $dt) {
                $d = $dt->format('Y-m-d');

                if (isset($groupAnchors[$d])) {
                    $opening = $groupAnchors[$d];
                } else {
                    $opening = $runningBalance;
                }

                $ar = (float) ($dailyArCollection[$d][$gid] ?? 0.0);
                $cashSales = (float) ($dailyCashSales[$d][$gid] ?? 0.0);
                $ap = (float) ($dailyApPayment[$d][$gid] ?? 0.0);
                $netSales = (float) ($dailyNetSales[$d][$gid] ?? 0.0);

                if ($group->isGrossMarginMode()) {
                    $hpp = (float) ($dailyHpp[$d][$gid] ?? 0.0);
                    $grossProfit = $netSales - $hpp;
                    $marginSplit = $grossProfit > 0 ? round($grossProfit, 2) : 0.0;
                } else {
                    $marginSplit = ($netSales > 0 && $marginPct > 0)
                        ? round($netSales * ($marginPct / 100), 2)
                        : 0.0;
                }

                $closing = $opening + $ar + $cashSales - $ap - $marginSplit;
                $runningBalance = $closing;

                if ($d === $cutoffDate) {
                    $finalOpening = $opening;
                    $finalAr = $ar;
                    $finalCashSales = $cashSales;
                    $finalAp = $ap;
                    $finalNetSales = $netSales;
                    $finalMarginSplit = $marginSplit;
                    $finalClosing = $closing;
                }
            }

            $rowData = [
                'group_id' => $gid,
                'name' => $group->name,
                'has_opening_balance' => !empty($groupAnchors),
                'anchor_date' => $latestAnchorByGroup[$gid] ?? null,
                'saldo_awal' => round($finalOpening),
                'pencairan_piutang' => round($finalAr),
                'penjualan_tunai' => round($finalCashSales),
                'pembayaran_utang' => round($finalAp),
                'penjualan_bersih' => round($finalNetSales),
                'margin_pct' => $marginPct,
                'margin_split_mode' => $group->margin_split_mode ?? 'percentage_sales',
                'pemisahan_margin' => round($finalMarginSplit),
                'saldo_akhir' => round($finalClosing),
            ];

            $rowsById[$gid] = $rowData;

            foreach ($totals as $k => &$sum) {
                $sum += $rowData[$k];
            }
            unset($sum);
        }

        return [
            'rows_by_id' => $rowsById,
            'rows' => array_values($rowsById),
            'totals' => $totals,
            'has_any_opening_balance' => $hasAnyOpeningBalance,
            'unmapped_cash_sales' => round($unmappedCashSales),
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

            $nonSnMeta = $this->getNonSnStockRows($businessUnitId, $proyek, $cutoffDate, $excludedWarehouseIds, true);
            foreach ($nonSnMeta['rows'] as $item) {
                $val = (float) $item->total_val;
                if ($val <= 0) {
                    continue;
                }
                $resolved = $this->mapperService->resolve($item->brandName, $item->categoryName, $item->name, $groups);
                if ($resolved['group_id'] === $groupId && $resolved['is_ldu'] === $wantLdu) {
                    $result[] = [
                        'col1' => $item->item_no,
                        'col2' => $item->name,
                        'col3' => $item->warehouse_name,
                        'qty' => (float) $item->qty,
                        'amount' => round($val),
                    ];
                }
            }

            usort($result, fn ($a, $b) => $b['amount'] <=> $a['amount']);
            return $result;
        }

        if (in_array($metric, ['saldo', 'penjualan_tunai'], true)) {
            $orders = $this->getCompletedOrdersBetweenQuery($businessUnitId, $cutoffDate, $cutoffDate)
                ->with(['items.promos', 'payments.paymentMethod', 'payments.paymentMethodRate', 'branch'])
                ->orderByDesc('order_date')
                ->get();

            $paLookup = $this->preloadOrderItemProducts($orders);
            $result = [];

            foreach ($orders as $order) {
                $paymentLabels = [];
                $saldoAllocations = $this->computeOrderSaldoItemAllocations($order, $paymentLabels);
                if (empty($saldoAllocations)) {
                    continue;
                }

                $pmHint = !empty($paymentLabels) ? ' · ' . implode(' + ', array_unique($paymentLabels)) : '';

                foreach ($order->items as $item) {
                    $saldoVal = (float) ($saldoAllocations[$item->id] ?? 0);
                    if ($saldoVal <= 0) {
                        continue;
                    }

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
                                . ' · ' . ($order->branch?->name ?? ($order->shipping_address_snapshot['store'] ?? '-'))
                                . $pmHint,
                            'qty' => (float) $item->qty,
                            'amount' => round($saldoVal),
                        ];
                    }
                }
            }
            return $result;
        }

        if ($metric === 'pemisahan_margin') {
            $group = $groups->firstWhere('id', $groupId);
            $marginPct = (float) ($group?->margin_split_percentage ?? 0);
            $isGrossMode = (bool) $group?->isGrossMarginMode();

            $orders = $this->getCompletedOrdersBetweenQuery($businessUnitId, $cutoffDate, $cutoffDate)
                ->with(['items.promos', 'branch'])
                ->orderByDesc('order_date')
                ->get();

            $paLookup = $this->preloadOrderItemProducts($orders);
            $snHppMap = $isGrossMode ? $this->preloadFallbackSnHpps($orders) : [];
            $result = [];

            foreach ($orders as $order) {
                $netAmounts = $this->salesNetAmountService->itemNetAmounts($order);
                $dateStr = $order->order_date ? $order->order_date->format('Y-m-d') : $order->created_at->format('Y-m-d');

                foreach ($order->items as $item) {
                    $pa = $this->resolveProductAccurateForOrderItem($item, $paLookup);
                    if (!$pa || strtoupper(trim((string) $pa->proyek)) !== $proyekUpper) {
                        continue;
                    }

                    $resolved = $this->mapperService->resolve($pa->brandName, $pa->categoryName, $pa->name, $groups);
                    if ($resolved['group_id'] === $groupId) {
                        $netVal = (float) ($netAmounts[$item->id] ?? 0);
                        if ($isGrossMode) {
                            $hppVal = $this->resolveOrderItemHpp($item, $pa, $snHppMap);
                            $marginAmount = round($netVal - $hppVal, 2);
                            $infoText = $dateStr
                                . ' · Penjualan Bersih: Rp ' . number_format($netVal, 0, '.', ',')
                                . ' · HPP: Rp ' . number_format($hppVal, 0, '.', ',');
                        } else {
                            $marginAmount = $marginPct > 0
                                ? round($netVal * ($marginPct / 100), 2)
                                : 0.0;
                            $infoText = $dateStr . ' · Penjualan Bersih: Rp ' . number_format($netVal, 0, '.', ',');
                        }

                        $result[] = [
                            'col1' => $order->order_number,
                            'col2' => $pa->name,
                            'col3' => $infoText,
                            'qty' => (float) $item->qty,
                            'amount' => round($marginAmount),
                        ];
                    }
                }
            }
            return $result;
        }

        if (in_array($metric, ['pencairan_piutang', 'pembayaran_utang'], true)) {
            $wantType = $metric === 'pencairan_piutang'
                ? BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                : BrandCapitalAccurateSnapshot::TYPE_PAYABLE;
            $wantSource = $metric === 'pencairan_piutang' ? 'receipt' : 'payment';

            $snapshots = BrandCapitalAccurateSnapshot::with('items')
                ->where('business_unit_id', $businessUnitId)
                ->where('type', $wantType)
                ->whereNotNull('payment_history')
                ->get();

            $result = [];
            foreach ($snapshots as $snapshot) {
                $transDateStr = $snapshot->trans_date?->format('Y-m-d');

                foreach ($snapshot->payment_history ?? [] as $entry) {
                    $pDate = $entry['date'] ?? null;
                    $pAmount = (float) ($entry['amount'] ?? 0);
                    $pSource = $entry['source'] ?? null;

                    if ($pDate !== $cutoffDate || $pSource !== $wantSource || $pAmount <= 0) {
                        continue;
                    }
                    if ($wantType === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE && (!$transDateStr || $transDateStr >= $pDate)) {
                        continue;
                    }

                    foreach ($this->allocateAmountToItems($snapshot->items, $pAmount) as $alloc) {
                        $item = $alloc['item'];
                        if (strtoupper(trim((string) $item->proyek)) === $proyekUpper && (int) $item->brand_group_id === $groupId) {
                            $result[] = [
                                'col1' => $snapshot->doc_number . (!empty($entry['number']) ? ' (' . $entry['number'] . ')' : ''),
                                'col2' => $item->item_name ?: '-',
                                'col3' => 'Faktur: ' . ($transDateStr ?? '-') . ' · Bayar: ' . $pDate . ' · ' . ($snapshot->counterparty_name ?? '-'),
                                'qty' => (float) $item->quantity,
                                'amount' => round($alloc['allocated']),
                            ];
                        }
                    }
                }
            }

            usort($result, fn ($a, $b) => $b['amount'] <=> $a['amount']);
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
     * Build all 8 itemized detail datasets in 4 batch queries for the 10-sheet Excel export.
     *
     * @return array<string, array<int, array<int, mixed>>>
     */
    public function getAllExportDetails(int $businessUnitId, string $proyek, string $cutoffDate): array
    {
        $groups = $this->mapperService->loadGroups($businessUnitId, $proyek);
        $groupsById = $groups->keyBy('id');
        $sortOrderById = $groups->pluck('sort_order', 'id')->all();
        $excludedWarehouseIds = $this->getExcludedWarehouseIds($businessUnitId);
        $proyekUpper = strtoupper(trim($proyek));

        $details = [
            'stock' => [],
            'ldu' => [],
            'piutang' => [],
            'hutang' => [],
            'pencairan_piutang' => [],
            'penjualan_tunai' => [],
            'pembayaran_utang' => [],
            'pemisahan_margin' => [],
        ];

        $sortTracker = [];
        $pushRow = function (string $bucket, int $groupId, float $sortMetric, array $row) use (&$details, &$sortTracker, $sortOrderById) {
            $idx = count($details[$bucket]);
            $details[$bucket][$idx] = $row;
            $sortTracker[$bucket][$idx] = [
                'order' => (int) ($sortOrderById[$groupId] ?? 9999),
                'metric' => $sortMetric,
            ];
        };

        // 1. Batch Stock & LDU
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
            ->get();

        foreach ($snItems as $item) {
            $resolved = $this->mapperService->resolve($item->brandName, $item->categoryName, $item->name, $groups);
            $gid = $resolved['group_id'];
            if (!$gid || !$groupsById->has($gid)) {
                continue;
            }
            $bucket = $resolved['is_ldu'] ? 'ldu' : 'stock';
            $amt = (float) $item->amount;
            $pushRow($bucket, $gid, -$amt, [
                $groupsById->get($gid)->name,
                $item->item_no,
                $item->name,
                $item->warehouse_name,
                (float) $item->qty,
                $amt,
            ]);
        }

        // 1b. Batch Non-SN Stock & LDU
        $nonSnMeta = $this->getNonSnStockRows($businessUnitId, $proyek, $cutoffDate, $excludedWarehouseIds, true);
        foreach ($nonSnMeta['rows'] as $item) {
            $amt = (float) $item->total_val;
            if ($amt <= 0) {
                continue;
            }
            $resolved = $this->mapperService->resolve($item->brandName, $item->categoryName, $item->name, $groups);
            $gid = $resolved['group_id'];
            if (!$gid || !$groupsById->has($gid)) {
                continue;
            }
            $bucket = $resolved['is_ldu'] ? 'ldu' : 'stock';
            $pushRow($bucket, $gid, -$amt, [
                $groupsById->get($gid)->name,
                $item->item_no,
                $item->name,
                $item->warehouse_name,
                (float) $item->qty,
                $amt,
            ]);
        }

        // 2. Batch Piutang & Hutang as of cutoffDate
        $arApSnapshots = BrandCapitalAccurateSnapshot::with('items')
            ->where('business_unit_id', $businessUnitId)
            ->whereDate('trans_date', '<=', $cutoffDate)
            ->where(function ($q) use ($cutoffDate) {
                $q->where('prime_owing', '>', 0)
                    ->orWhereDate('last_payment_date', '>', $cutoffDate);
            })
            ->get();

        foreach ($arApSnapshots as $snapshot) {
            $bucket = $snapshot->type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE ? 'piutang' : 'hutang';
            $transDateStr = $snapshot->trans_date?->format('Y-m-d') ?? '-';

            foreach ($this->allocateSnapshotOwingToItems($snapshot, $cutoffDate) as $alloc) {
                $item = $alloc['item'];
                $gid = (int) $item->brand_group_id;
                if (strtoupper(trim((string) $item->proyek)) !== $proyekUpper || !$gid || !$groupsById->has($gid)) {
                    continue;
                }
                $amt = (float) $alloc['allocated'];
                $pushRow($bucket, $gid, -$amt, [
                    $groupsById->get($gid)->name,
                    $snapshot->doc_number,
                    $transDateStr,
                    $snapshot->counterparty_name ?? '-',
                    $item->item_no ?: '-',
                    $item->item_name ?: '-',
                    (float) $item->quantity,
                    $amt,
                ]);
            }
        }

        // 3. Batch Pencairan Piutang & Pembayaran Utang on cutoffDate
        $paymentSnapshots = BrandCapitalAccurateSnapshot::with('items')
            ->where('business_unit_id', $businessUnitId)
            ->whereNotNull('payment_history')
            ->get();

        foreach ($paymentSnapshots as $snapshot) {
            $transDateStr = $snapshot->trans_date?->format('Y-m-d') ?? '-';

            foreach ($snapshot->payment_history ?? [] as $entry) {
                $pDate = $entry['date'] ?? null;
                $pAmount = (float) ($entry['amount'] ?? 0);
                $pSource = $entry['source'] ?? null;

                if ($pDate !== $cutoffDate || $pAmount <= 0) {
                    continue;
                }

                $isArReceipt = $snapshot->type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                    && $pSource === 'receipt'
                    && $transDateStr !== '-'
                    && $transDateStr < $pDate;

                $isApPayment = $snapshot->type === BrandCapitalAccurateSnapshot::TYPE_PAYABLE
                    && $pSource === 'payment';

                if (!$isArReceipt && !$isApPayment) {
                    continue;
                }

                $bucket = $isArReceipt ? 'pencairan_piutang' : 'pembayaran_utang';

                foreach ($this->allocateAmountToItems($snapshot->items, $pAmount) as $alloc) {
                    $item = $alloc['item'];
                    $gid = (int) $item->brand_group_id;
                    if (strtoupper(trim((string) $item->proyek)) !== $proyekUpper || !$gid || !$groupsById->has($gid)) {
                        continue;
                    }
                    $amt = (float) $alloc['allocated'];
                    $pushRow($bucket, $gid, -$amt, [
                        $groupsById->get($gid)->name,
                        $snapshot->doc_number,
                        $entry['number'] ?? '-',
                        $transDateStr,
                        $pDate,
                        $snapshot->counterparty_name ?? '-',
                        $item->item_name ?: '-',
                        (float) $item->quantity,
                        $amt,
                    ]);
                }
            }
        }

        // 4. Batch Penjualan Tunai & Pemisahan Margin on cutoffDate
        $orders = $this->getCompletedOrdersBetweenQuery($businessUnitId, $cutoffDate, $cutoffDate)
            ->with(['items.promos', 'payments.paymentMethod', 'payments.paymentMethodRate', 'branch'])
            ->orderBy('order_number')
            ->get();

        $paLookup = $this->preloadOrderItemProducts($orders);
        $hasGrossMarginGroup = $groups->contains(fn ($g) => $g->isGrossMarginMode());
        $snHppMap = $hasGrossMarginGroup ? $this->preloadFallbackSnHpps($orders) : [];

        foreach ($orders as $order) {
            $paymentLabels = [];
            $saldoAllocations = $this->computeOrderSaldoItemAllocations($order, $paymentLabels);
            $netAmounts = $this->salesNetAmountService->itemNetAmounts($order);

            $orderDateStr = $order->order_date ? $order->order_date->format('Y-m-d') : $order->created_at->format('Y-m-d');
            $branchName = $order->branch?->name ?? ($order->shipping_address_snapshot['store'] ?? '-');
            $pmLabelStr = !empty($paymentLabels) ? implode(' + ', array_unique($paymentLabels)) : '-';

            foreach ($order->items as $item) {
                $pa = $this->resolveProductAccurateForOrderItem($item, $paLookup);
                if (!$pa || strtoupper(trim((string) $pa->proyek)) !== $proyekUpper) {
                    continue;
                }

                $resolved = $this->mapperService->resolve($pa->brandName, $pa->categoryName, $pa->name, $groups);
                $gid = $resolved['group_id'];
                if (!$gid || !$groupsById->has($gid)) {
                    continue;
                }

                $group = $groupsById->get($gid);
                $saldoVal = (float) ($saldoAllocations[$item->id] ?? 0);

                if ($saldoVal > 0) {
                    $pushRow('penjualan_tunai', $gid, -$saldoVal, [
                        $group->name,
                        $order->order_number,
                        $orderDateStr,
                        $branchName,
                        $pmLabelStr,
                        $pa->name,
                        (float) $item->qty,
                        $saldoVal,
                    ]);
                }

                $netVal = (float) ($netAmounts[$item->id] ?? 0);
                if ($group->isGrossMarginMode()) {
                    $hppVal = $this->resolveOrderItemHpp($item, $pa, $snHppMap);
                    $marginAmount = round($netVal - $hppVal, 2);
                } else {
                    $marginPct = (float) $group->margin_split_percentage;
                    $marginAmount = $marginPct > 0 ? round($netVal * ($marginPct / 100), 2) : 0.0;
                }

                $pushRow('pemisahan_margin', $gid, -$marginAmount, [
                    $group->name,
                    $order->order_number,
                    $orderDateStr,
                    $pa->name,
                    (float) $item->qty,
                    $netVal,
                    $marginAmount,
                ]);
            }
        }

        // Sort each bucket by group sort_order ascending, then metric descending
        foreach ($details as $bucket => &$rows) {
            if (empty($rows)) {
                continue;
            }
            $keys = array_keys($rows);
            $tracker = $sortTracker[$bucket];
            usort($keys, function ($a, $b) use ($tracker) {
                if ($tracker[$a]['order'] !== $tracker[$b]['order']) {
                    return $tracker[$a]['order'] <=> $tracker[$b]['order'];
                }
                return $tracker[$a]['metric'] <=> $tracker[$b]['metric'];
            });
            $rows = array_map(fn ($k) => $rows[$k], $keys);
        }
        unset($rows);

        return $details;
    }

    /**
     * Compute Grand Total (SJU + SAB) across both Tab 1 (capital) & Tab 2 (cashflow) metrics.
     *
     * @return array{totals: array<string, float>, cashflow_totals: array<string, float>}
     */
    public function computeCombinedTotals(array ...$reports): array
    {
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

        $cashflowTotals = [
            'saldo_awal' => 0.0,
            'pencairan_piutang' => 0.0,
            'penjualan_tunai' => 0.0,
            'pembayaran_utang' => 0.0,
            'penjualan_bersih' => 0.0,
            'pemisahan_margin' => 0.0,
            'saldo_akhir' => 0.0,
        ];

        foreach ($reports as $rep) {
            foreach ($totals as $k => &$sum) {
                $sum += (float) ($rep['totals'][$k] ?? 0);
            }
            unset($sum);

            foreach ($cashflowTotals as $k => &$sum) {
                $sum += (float) ($rep['cashflow_totals'][$k] ?? 0);
            }
            unset($sum);
        }

        $totals['total_persediaan'] = $totals['stock'] + $totals['piutang'] + $totals['saldo'] + $totals['ldu'];
        $totals['modal'] = $totals['total_persediaan'] - $totals['hutang'];
        $totals['selisih'] = $totals['modal'] - $totals['target'];

        return [
            'totals' => $totals,
            'cashflow_totals' => $cashflowTotals,
        ];
    }

    /**
     * Combine itemized Excel export details across multiple proyeks, prepending PROYEK column.
     *
     * @return array<string, array<int, array<int, mixed>>>
     */
    public function getCombinedExportDetails(int $businessUnitId, array $proyeks, string $cutoffDate): array
    {
        $combined = [
            'stock' => [],
            'ldu' => [],
            'piutang' => [],
            'hutang' => [],
            'pencairan_piutang' => [],
            'penjualan_tunai' => [],
            'pembayaran_utang' => [],
            'pemisahan_margin' => [],
        ];

        foreach ($proyeks as $proyek) {
            $proyekUpper = strtoupper(trim((string) $proyek));
            $details = $this->getAllExportDetails($businessUnitId, $proyekUpper, $cutoffDate);

            foreach ($combined as $bucket => &$rows) {
                foreach ($details[$bucket] ?? [] as $row) {
                    $rows[] = array_merge([$proyekUpper], $row);
                }
            }
            unset($rows);
        }

        return $combined;
    }

    /**
     * Fetch non-SN stock rows (live warehouse_stocks for today, or cached Accurate snapshot for past dates).
     *
     * @return array{rows: Collection, source: string, needs_snapshot_sync: bool}
     */
    protected function getNonSnStockRows(
        int $businessUnitId,
        string $proyek,
        string $cutoffDate,
        array $excludedWarehouseIds,
        bool $groupByWarehouse = false
    ): array {
        $proyekUpper = strtoupper(trim($proyek));
        $isHistorical = $cutoffDate < now()->toDateString();

        if ($isHistorical) {
            $recordedCutoffs = $this->settingService->get("brand_capital_non_sn_stock_cutoffs_bu_{$businessUnitId}_{$proyekUpper}", []);
            if (!is_array($recordedCutoffs)) {
                $recordedCutoffs = [];
            }

            $hasSnapshot = in_array($cutoffDate, $recordedCutoffs, true)
                || BrandCapitalNonSnStockSnapshot::where('business_unit_id', $businessUnitId)
                    ->where('proyek', $proyekUpper)
                    ->whereDate('snapshot_date', $cutoffDate)
                    ->exists();

            if ($hasSnapshot) {
                $rows = DB::table('brand_capital_non_sn_stock_snapshots as snap')
                    ->join('product_accurates as pa', 'pa.id', '=', 'snap.product_accurate_id')
                    ->where('snap.business_unit_id', $businessUnitId)
                    ->where('snap.proyek', $proyekUpper)
                    ->whereDate('snap.snapshot_date', $cutoffDate)
                    ->where('snap.qty_active', '>', 0)
                    ->select([
                        'pa.id',
                        'pa.item_no',
                        'pa.name',
                        'pa.brandName',
                        'pa.categoryName',
                        DB::raw("CONCAT('Snapshot Accurate (', DATE(snap.snapshot_date), ')') as warehouse_name"),
                        'snap.qty_active as qty',
                        'snap.total_value as total_val',
                    ])
                    ->get();

                return [
                    'rows' => $rows,
                    'source' => 'accurate_snapshot',
                    'needs_snapshot_sync' => false,
                ];
            }
        }

        $query = DB::table('warehouse_stocks as ws')
            ->join('product_accurates as pa', 'pa.id', '=', 'ws.variant_id')
            ->join('warehouses as w', 'w.id', '=', 'ws.warehouse_id')
            ->whereIn('ws.variant_type', [ProductAccurate::class, 'ProductAccurate'])
            ->where('ws.stock', '>', 0)
            ->where('w.business_unit_id', $businessUnitId)
            ->where('pa.business_unit_id', $businessUnitId)
            ->whereRaw('UPPER(pa.proyek) = ?', [$proyekUpper])
            ->where('pa.has_sn', 0)
            ->when(!empty($excludedWarehouseIds), fn ($q) => $q->whereNotIn('ws.warehouse_id', $excludedWarehouseIds));

        if ($groupByWarehouse) {
            $query->select([
                'pa.id',
                'pa.item_no',
                'pa.name',
                'pa.brandName',
                'pa.categoryName',
                'w.name as warehouse_name',
                DB::raw('SUM(ws.stock) as qty'),
                DB::raw('SUM(ws.stock * COALESCE(pa.base_cost, 0)) as total_val'),
            ])->groupBy('pa.id', 'pa.item_no', 'pa.name', 'pa.brandName', 'pa.categoryName', 'w.name');
        } else {
            $query->select([
                'pa.id',
                'pa.item_no',
                'pa.name',
                'pa.brandName',
                'pa.categoryName',
                DB::raw("'Live Gudang' as warehouse_name"),
                DB::raw('SUM(ws.stock) as qty'),
                DB::raw('SUM(ws.stock * COALESCE(pa.base_cost, 0)) as total_val'),
            ])->groupBy('pa.id', 'pa.item_no', 'pa.name', 'pa.brandName', 'pa.categoryName');
        }

        $rows = $query->get();

        if ($isHistorical) {
            return [
                'rows' => $rows,
                'source' => 'live_fallback',
                'needs_snapshot_sync' => $rows->isNotEmpty(),
            ];
        }

        return [
            'rows' => $rows,
            'source' => 'live',
            'needs_snapshot_sync' => false,
        ];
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
        $proyekUpper = strtoupper(trim($proyek));

        $query = DB::table('product_serial_numbers as psn')
            ->join('product_accurates as pa', 'pa.id', '=', 'psn.product_accurate_id')
            ->where('psn.business_unit_id', $businessUnitId)
            ->where('pa.business_unit_id', $businessUnitId)
            ->whereRaw('UPPER(pa.proyek) = ?', [$proyekUpper])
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
        return $this->allocateAmountToItems($snapshot->items, $snapshot->owingAsOf($cutoffDate));
    }

    /**
     * Proportionally allocate any invoice-level amount across positive line items.
     *
     * @return array<int, array{item: \App\Models\BrandCapitalAccurateItem, allocated: float}>
     */
    protected function allocateAmountToItems(Collection $items, float $amount): array
    {
        if ($amount <= 0 || $items->isEmpty()) {
            return [];
        }

        $positiveSum = 0.0;
        $lastPositiveKey = null;

        foreach ($items as $k => $item) {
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

        foreach ($items as $k => $item) {
            $linePrice = (float) $item->item_total_price;
            if ($linePrice <= 0) {
                continue;
            }

            if ($k === $lastPositiveKey) {
                $portion = round(max(0.0, $amount - $allocatedSum), 2);
            } else {
                $portion = round($amount * ($linePrice / $positiveSum), 2);
                $allocatedSum += $portion;
            }

            $results[] = [
                'item' => $item,
                'allocated' => $portion,
            ];
        }

        return $results;
    }

    /**
     * Compute per-item SALDO allocation for an order:
     * - Includes Tunai & Bank Transfer/QRIS/EDC payments after MDR
     * - Excludes Finance/Kartu Kredit (accurate_customer_no != empty or bank_name == FINANCE) & Tukar Tambah
     * - Allocates proportionally across positive order items (handles split payments cleanly)
     *
     * @return array<int, float>
     */
    protected function computeOrderSaldoItemAllocations(Order $order, array &$paymentLabels = []): array
    {
        $orderSaldoTotal = 0.0;

        foreach ($order->payments as $payment) {
            $amount = (float) $payment->amount;
            if ($amount <= 0) {
                continue;
            }

            $pm = $payment->paymentMethod;
            if (!$pm) {
                continue;
            }

            if (
                !empty(trim((string) $pm->accurate_customer_no))
                || strtoupper(trim((string) $pm->bank_name)) === 'FINANCE'
            ) {
                continue;
            }

            if (
                stripos((string) $pm->name, 'tukar tambah') !== false
                || stripos((string) $payment->payment_method, 'tukar tambah') !== false
            ) {
                continue;
            }

            $pct = $payment->paymentMethodRate
                ? (float) $payment->paymentMethodRate->mdr_percentage
                : (float) ($pm->mdr_percentage ?? 0);
            $mdr = $pct > 0 ? round($amount * $pct / 100) : 0.0;

            $netPayment = max(0.0, $amount - $mdr);
            if ($netPayment > 0) {
                $orderSaldoTotal += $netPayment;
                $label = trim($pm->name . ($pm->bank_name && stripos($pm->bank_name, 'tunai') === false ? ' ' . $pm->bank_name : ''));
                $paymentLabels[] = $label;
            }
        }

        if ($orderSaldoTotal <= 0 || $order->items->isEmpty()) {
            return [];
        }

        $netAmounts = $this->salesNetAmountService->itemNetAmounts($order);
        $positiveItemSum = 0.0;
        $lastPositiveItemId = null;

        foreach ($order->items as $item) {
            $itemNet = (float) ($netAmounts[$item->id] ?? 0);
            if ($itemNet > 0) {
                $positiveItemSum += $itemNet;
                $lastPositiveItemId = $item->id;
            }
        }

        if ($positiveItemSum <= 0) {
            return [];
        }

        $results = [];
        $allocatedSoFar = 0.0;

        foreach ($order->items as $item) {
            $itemNet = (float) ($netAmounts[$item->id] ?? 0);
            if ($itemNet <= 0) {
                continue;
            }

            if ($item->id === $lastPositiveItemId) {
                $results[$item->id] = round(max(0.0, $orderSaldoTotal - $allocatedSoFar), 2);
            } else {
                $alloc = round($orderSaldoTotal * ($itemNet / $positiveItemSum), 2);
                $results[$item->id] = $alloc;
                $allocatedSoFar += $alloc;
            }
        }

        return $results;
    }

    protected function preloadFallbackSnHpps(Collection $orders): array
    {
        $sns = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ((float) ($item->total_hpp ?? 0) <= 0 && !empty($item->serial_number)) {
                    foreach (array_filter(array_map('trim', explode(',', $item->serial_number))) as $sn) {
                        $sns[] = $sn;
                    }
                }
            }
        }

        if (empty($sns)) {
            return [];
        }

        return ProductSerialNumber::whereIn('serial_number', array_unique($sns))
            ->pluck('hpp', 'serial_number')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    protected function resolveOrderItemHpp($item, ?ProductAccurate $pa, array $snHppMap): float
    {
        $isReturn = ((float) $item->qty < 0) || ((float) ($item->subtotal ?? 0) < 0);
        $stored = (float) ($item->total_hpp ?? 0);

        if ($stored > 0) {
            return $isReturn ? -abs($stored) : $stored;
        }

        $fallbackCost = (float) ($pa?->base_cost ?? 0);
        $sns = array_filter(array_map('trim', explode(',', (string) ($item->serial_number ?? ''))));

        if (!empty($sns)) {
            $sum = 0.0;
            foreach ($sns as $sn) {
                $cost = (float) ($snHppMap[$sn] ?? 0);
                $sum += $cost > 0 ? $cost : $fallbackCost;
            }
            return $isReturn ? -abs($sum) : $sum;
        }

        $calc = $fallbackCost * abs((float) $item->qty);
        return $isReturn ? -abs($calc) : $calc;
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

    protected function getCompletedOrdersBetweenQuery(int $businessUnitId, string $startDate, string $endDate)
    {
        return Order::query()
            ->where('business_unit_id', $businessUnitId)
            ->where('order_status', 'COMPLETED')
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('order_date', [$startDate, $endDate])
                    ->orWhere(function ($sub) use ($startDate, $endDate) {
                        $sub->whereNull('order_date')
                            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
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
                ->get(['id', 'item_no', 'name', 'brandName', 'categoryName', 'proyek', 'base_cost'])
                ->keyBy('id')
            : collect();

        $variantMap = !empty($variantIds)
            ? ProductVariant::with('accurateData:id,item_no,name,brandName,categoryName,proyek,base_cost')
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
