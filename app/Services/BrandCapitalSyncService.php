<?php

namespace App\Services;

use App\Models\BrandCapitalAccurateItem;
use App\Models\BrandCapitalAccurateSnapshot;
use App\Models\BrandCapitalNonSnStockSnapshot;
use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BrandCapitalSyncService
{
    public function __construct(
        protected AccurateService $accurateService,
        protected BrandCapitalMapperService $mapperService,
        protected SettingService $settingService
    ) {}

    /**
     * Pull unpaid Sales Invoices (Piutang) & Purchase Invoices (Hutang) from Accurate,
     * plus historical invoices paid after cutoffDate, storing payment_history for As-Of cut-off reporting.
     */
    public function sync(
        int $businessUnitId = 1,
        string $proyek = 'SJU',
        ?string $cutoffDate = null,
        bool $forceRefreshDetails = false
    ): array {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $bu = BusinessUnit::findOrFail($businessUnitId);
        $databaseSource = $bu->code;
        $now = now();
        $today = $now->toDateString();
        $effectiveCutoff = $cutoffDate ?: $today;
        $isHistorical = $effectiveCutoff < $today;
        $daysAgo = Carbon::parse($effectiveCutoff)->diffInDays(Carbon::parse($today), false);
        $isRangeSync = !$isHistorical || $daysAgo <= 45;

        $groupsByProyek = $this->mapperService->loadGroupsByProyek($businessUnitId);
        $allProducts = ProductAccurate::where('business_unit_id', $businessUnitId)
            ->get(['id', 'item_no', 'name', 'brandName', 'categoryName', 'id_brand_accurate', 'id_category_accurate', 'proyek']);

        $productsByItemNo = $allProducts->keyBy('item_no');
        $brandByAccId = $allProducts->whereNotNull('id_brand_accurate')
            ->whereNotNull('brandName')
            ->pluck('brandName', 'id_brand_accurate');
        $categoryByAccId = $allProducts->whereNotNull('id_category_accurate')
            ->whereNotNull('categoryName')
            ->pluck('categoryName', 'id_category_accurate');

        $stats = [
            'business_unit' => $bu->name,
            'cutoff_date' => $effectiveCutoff,
            'receivable_count' => 0,
            'payable_count' => 0,
            'details_fetched' => 0,
            'skipped_unchanged' => 0,
            'settled_updated' => 0,
            'non_sn_stock_synced' => 0,
            'non_sn_stock_skipped' => false,
            'errors' => [],
            'synced_at' => $now->toDateTimeString(),
        ];

        // 1. Receivables (Sales Invoices)
        $receivableMap = [];
        foreach ($this->accurateService->getUnpaidSalesInvoices($databaseSource) as $inv) {
            if (!empty($inv['id'])) {
                $receivableMap[(int) $inv['id']] = $inv;
            }
        }
        if ($isHistorical) {
            foreach ($this->accurateService->getSalesInvoicesPaidAfter($effectiveCutoff, $databaseSource, $isRangeSync) as $inv) {
                if (!empty($inv['id'])) {
                    $receivableMap[(int) $inv['id']] = $inv;
                }
            }
        }
        $receivableInvoices = array_values($receivableMap);
        $stats['receivable_count'] = count($receivableInvoices);

        $this->syncInvoiceBatch(
            $businessUnitId,
            $databaseSource,
            BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE,
            $receivableInvoices,
            $productsByItemNo,
            $brandByAccId,
            $categoryByAccId,
            $groupsByProyek,
            $effectiveCutoff,
            $forceRefreshDetails,
            $now,
            $stats
        );

        // 2. Payables (Purchase Invoices - always pull payments >= effectiveCutoff including today's supplier payments)
        $payableMap = [];
        foreach ($this->accurateService->getUnpaidPurchaseInvoices($databaseSource) as $inv) {
            if (!empty($inv['id'])) {
                $payableMap[(int) $inv['id']] = $inv;
            }
        }
        foreach ($this->accurateService->getPurchaseInvoicesPaidAfter($effectiveCutoff, $databaseSource) as $inv) {
            if (!empty($inv['id'])) {
                $payableMap[(int) $inv['id']] = $inv;
            }
        }
        $payableInvoices = array_values($payableMap);
        $stats['payable_count'] = count($payableInvoices);

        $this->syncInvoiceBatch(
            $businessUnitId,
            $databaseSource,
            BrandCapitalAccurateSnapshot::TYPE_PAYABLE,
            $payableInvoices,
            $productsByItemNo,
            $brandByAccId,
            $categoryByAccId,
            $groupsByProyek,
            $effectiveCutoff,
            $forceRefreshDetails,
            $now,
            $stats
        );

        // Backfill any unmapped SAB invoice items (e.g. if SAB group was newly added)
        $hasUnmappedSab = BrandCapitalAccurateItem::where('business_unit_id', $businessUnitId)
            ->whereRaw('UPPER(proyek) = ?', ['SAB'])
            ->whereNull('brand_group_id')
            ->exists();
        if ($hasUnmappedSab) {
            $this->mapperService->remapExistingAccurateItems($businessUnitId, 'SAB');
        }

        // 3. Historical Non-SN Stock Snapshot (Option 5A) for SAB when cut-off is in the past
        if ($isHistorical) {
            try {
                $stockSyncRes = $this->syncNonSnStockSnapshot($businessUnitId, 'SAB', $effectiveCutoff, $forceRefreshDetails);
                $stats['non_sn_stock_synced'] = $stockSyncRes['synced'];
                $stats['non_sn_stock_skipped'] = $stockSyncRes['skipped'];
            } catch (\Throwable $e) {
                Log::error("BrandCapitalSyncService non-SN stock snapshot error ({$effectiveCutoff}): " . $e->getMessage());
                $stats['errors'][] = "Snapshot Stok SAB ({$effectiveCutoff}): " . $e->getMessage();
            }
        }

        // Track coverage: range syncs (<= 45 days) cover all dates >= min_cutoff;
        // older exact-date syncs only mark that specific date as covered.
        if ($isRangeSync) {
            $minKey = "brand_capital_min_cutoff_bu_{$businessUnitId}";
            $existingMin = $this->settingService->get($minKey);
            if (!$existingMin || $effectiveCutoff < $existingMin) {
                $this->settingService->set($minKey, $effectiveCutoff, 'string');
            }
        } else {
            $exactKey = "brand_capital_exact_cutoffs_bu_{$businessUnitId}";
            $exactDates = $this->settingService->get($exactKey, []);
            if (!is_array($exactDates)) {
                $exactDates = [];
            }
            if (!in_array($effectiveCutoff, $exactDates, true)) {
                $exactDates[] = $effectiveCutoff;
                $this->settingService->set($exactKey, $exactDates, 'json');
            }
        }
        $this->settingService->set("brand_capital_last_sync_bu_{$businessUnitId}", $now->toDateTimeString(), 'string');

        return $stats;
    }

    /**
     * Tarik snapshot stok historis non-SN (mis. SAB) per cutoffDate dari Accurate (/item/list-stock.do),
     * kurangi gudang Retur & Rusak, kalikan base_cost, dan simpan permanen ke brand_capital_non_sn_stock_snapshots.
     *
     * @return array{synced: int, skipped: bool}
     */
    public function syncNonSnStockSnapshot(
        int $businessUnitId,
        string $proyek,
        string $cutoffDate,
        bool $force = false
    ): array {
        $proyekUpper = strtoupper(trim($proyek));
        $settingKey = "brand_capital_non_sn_stock_cutoffs_bu_{$businessUnitId}_{$proyekUpper}";
        $recordedCutoffs = $this->settingService->get($settingKey, []);
        if (!is_array($recordedCutoffs)) {
            $recordedCutoffs = [];
        }

        if (!$force && in_array($cutoffDate, $recordedCutoffs, true)) {
            $hasRows = BrandCapitalNonSnStockSnapshot::where('business_unit_id', $businessUnitId)
                ->where('proyek', $proyekUpper)
                ->whereDate('snapshot_date', $cutoffDate)
                ->exists();
            if ($hasRows) {
                return ['synced' => 0, 'skipped' => true];
            }
        }

        $bu = BusinessUnit::findOrFail($businessUnitId);
        $databaseSource = $bu->code;
        $now = now();

        $nonSnProducts = ProductAccurate::where('business_unit_id', $businessUnitId)
            ->whereRaw('UPPER(proyek) = ?', [$proyekUpper])
            ->where('has_sn', 0)
            ->get(['id', 'item_no', 'name', 'base_cost']);

        if ($nonSnProducts->isEmpty()) {
            return ['synced' => 0, 'skipped' => true];
        }

        $excludedWarehouseNames = DB::table('warehouses')
            ->where('business_unit_id', $businessUnitId)
            ->where(function ($q) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%retur%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%return%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%rusak%']);
            })
            ->pluck('name')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $allQtyMap = $this->accurateService->getItemStockListAsOfDate($cutoffDate, null, $databaseSource);

        $excludedQtyMap = [];
        foreach ($excludedWarehouseNames as $whName) {
            $whMap = $this->accurateService->getItemStockListAsOfDate($cutoffDate, $whName, $databaseSource);
            foreach ($whMap as $itemNo => $qty) {
                $excludedQtyMap[$itemNo] = ($excludedQtyMap[$itemNo] ?? 0.0) + (float) $qty;
            }
        }

        $rowsToInsert = [];
        foreach ($nonSnProducts as $pa) {
            $itemNo = trim((string) $pa->item_no);
            if ($itemNo === '') {
                continue;
            }
            $qtyTotal = (float) ($allQtyMap[$itemNo] ?? 0.0);
            $qtyExcluded = (float) ($excludedQtyMap[$itemNo] ?? 0.0);
            $qtyActive = max(0.0, $qtyTotal - $qtyExcluded);

            if ($qtyTotal <= 0 && $qtyActive <= 0) {
                continue;
            }

            $unitCost = (float) ($pa->base_cost ?? 0.0);
            $rowsToInsert[] = [
                'business_unit_id' => $businessUnitId,
                'proyek' => $proyekUpper,
                'snapshot_date' => $cutoffDate,
                'product_accurate_id' => $pa->id,
                'item_no' => mb_substr($itemNo, 0, 100),
                'item_name' => $pa->name ? mb_substr((string) $pa->name, 0, 255) : null,
                'qty_total' => round($qtyTotal, 4),
                'qty_excluded' => round($qtyExcluded, 4),
                'qty_active' => round($qtyActive, 4),
                'unit_cost' => round($unitCost, 2),
                'total_value' => round($qtyActive * $unitCost, 2),
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($businessUnitId, $proyekUpper, $cutoffDate, $rowsToInsert) {
            BrandCapitalNonSnStockSnapshot::where('business_unit_id', $businessUnitId)
                ->where('proyek', $proyekUpper)
                ->whereDate('snapshot_date', $cutoffDate)
                ->delete();

            foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                BrandCapitalNonSnStockSnapshot::insert($chunk);
            }
        });

        if (!in_array($cutoffDate, $recordedCutoffs, true)) {
            $recordedCutoffs[] = $cutoffDate;
            $this->settingService->set($settingKey, $recordedCutoffs, 'json');
        }

        return ['synced' => count($rowsToInsert), 'skipped' => false];
    }

    protected function syncInvoiceBatch(
        int $businessUnitId,
        string $databaseSource,
        string $type,
        array $invoices,
        Collection $productsByItemNo,
        Collection $brandByAccId,
        Collection $categoryByAccId,
        array $groupsByProyek,
        string $effectiveCutoff,
        bool $forceRefreshDetails,
        Carbon $syncedAt,
        array &$stats
    ): void {
        $fetchedIds = collect($invoices)
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $existingByAccId = BrandCapitalAccurateSnapshot::withCount('items')
            ->where('business_unit_id', $businessUnitId)
            ->where('type', $type)
            ->get()
            ->keyBy('accurate_id');

        // Refresh previously-unpaid snapshots that are now paid off (disappeared from unpaid list)
        foreach ($existingByAccId as $accId => $existingSnap) {
            if ((float) $existingSnap->prime_owing > 0 && !in_array((int) $accId, $fetchedIds, true)) {
                $this->refreshSettledSnapshot($existingSnap, $databaseSource, $type, $effectiveCutoff, $syncedAt, $stats);
            }
        }

        foreach ($invoices as $row) {
            $accurateId = (int) ($row['id'] ?? 0);
            if ($accurateId <= 0) {
                continue;
            }

            $docNumber = (string) ($row['number'] ?? ('DOC-' . $accurateId));
            $totalAmount = (float) ($row['totalAmount'] ?? 0);
            $primeOwing = (float) ($row['primeOwing'] ?? 0);
            $statusName = $row['statusName'] ?? null;
            $transDate = $this->parseAccurateDate($row['transDate'] ?? null);
            $lastPaymentDate = $this->parseAccurateDate($row['lastPaymentDate'] ?? null);
            $counterpartyName = $type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                ? ($row['customer']['name'] ?? ($row['customerName'] ?? null))
                : ($row['vendor']['name'] ?? ($row['vendorName'] ?? null));

            $existing = $existingByAccId->get($accurateId);

            if (
                !$forceRefreshDetails
                && $existing
                && $existing->items_count > 0
                && $existing->payment_history !== null
                && abs((float) $existing->prime_owing - $primeOwing) < 0.01
                && abs((float) $existing->total_amount - $totalAmount) < 0.01
                && ($existing->last_payment_date?->format('Y-m-d') === $lastPaymentDate)
            ) {
                $existing->update([
                    'status_name' => $statusName,
                    'counterparty_name' => $counterpartyName ?? $existing->counterparty_name,
                    'synced_at' => $syncedAt,
                    'synced_cutoff_date' => $this->minDate($existing->synced_cutoff_date?->format('Y-m-d'), $effectiveCutoff),
                ]);
                $stats['skipped_unchanged']++;
                continue;
            }

            try {
                usleep(100000);
                $detail = $type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                    ? $this->accurateService->getSalesInvoiceDetail($accurateId, $databaseSource)
                    : $this->accurateService->getPurchaseInvoiceDetail($accurateId, $databaseSource);

                if (!is_array($detail)) {
                    $stats['errors'][] = "{$docNumber}: gagal menarik detail dari Accurate.";
                    continue;
                }

                $stats['details_fetched']++;

                if (!$counterpartyName) {
                    $counterpartyName = $type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                        ? ($detail['customer']['name'] ?? null)
                        : ($detail['vendor']['name'] ?? null);
                }

                $paymentHistory = $this->extractPaymentHistory($detail, $type);
                $detailLastPay = $this->parseAccurateDate($detail['lastPaymentDate'] ?? null) ?? $lastPaymentDate;
                if (!$detailLastPay && !empty($paymentHistory)) {
                    $detailLastPay = collect($paymentHistory)->pluck('date')->filter()->max();
                }

                $detailItems = $detail['detailItem'] ?? [];
                $preparedItems = $this->prepareDetailItems(
                    $detailItems,
                    $primeOwing,
                    $businessUnitId,
                    $productsByItemNo,
                    $brandByAccId,
                    $categoryByAccId,
                    $groupsByProyek
                );

                DB::transaction(function () use (
                    $businessUnitId,
                    $type,
                    $accurateId,
                    $docNumber,
                    $transDate,
                    $detailLastPay,
                    $counterpartyName,
                    $totalAmount,
                    $primeOwing,
                    $statusName,
                    $paymentHistory,
                    $syncedAt,
                    $effectiveCutoff,
                    $existing,
                    $preparedItems
                ) {
                    $snapshot = BrandCapitalAccurateSnapshot::updateOrCreate(
                        [
                            'business_unit_id' => $businessUnitId,
                            'type' => $type,
                            'accurate_id' => $accurateId,
                        ],
                        [
                            'doc_number' => $docNumber,
                            'trans_date' => $transDate,
                            'last_payment_date' => $detailLastPay,
                            'counterparty_name' => $counterpartyName,
                            'total_amount' => $totalAmount,
                            'prime_owing' => $primeOwing,
                            'status_name' => $statusName,
                            'payment_history' => $paymentHistory,
                            'synced_at' => $syncedAt,
                            'synced_cutoff_date' => $this->minDate($existing?->synced_cutoff_date?->format('Y-m-d'), $effectiveCutoff),
                        ]
                    );

                    BrandCapitalAccurateItem::where('snapshot_id', $snapshot->id)->delete();

                    if (!empty($preparedItems)) {
                        $rowsToInsert = array_map(function ($item) use ($snapshot, $syncedAt) {
                            $item['snapshot_id'] = $snapshot->id;
                            $item['created_at'] = $syncedAt;
                            $item['updated_at'] = $syncedAt;
                            return $item;
                        }, $preparedItems);

                        BrandCapitalAccurateItem::insert($rowsToInsert);
                    }
                });
            } catch (\Throwable $e) {
                Log::error("BrandCapitalSyncService error on {$type} {$docNumber}: " . $e->getMessage());
                $stats['errors'][] = "{$docNumber}: " . $e->getMessage();
            }
        }
    }

    protected function refreshSettledSnapshot(
        BrandCapitalAccurateSnapshot $snapshot,
        string $databaseSource,
        string $type,
        string $effectiveCutoff,
        Carbon $syncedAt,
        array &$stats
    ): void {
        try {
            usleep(100000);
            $detail = $type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
                ? $this->accurateService->getSalesInvoiceDetail($snapshot->accurate_id, $databaseSource)
                : $this->accurateService->getPurchaseInvoiceDetail($snapshot->accurate_id, $databaseSource);

            if (!is_array($detail)) {
                return;
            }

            $paymentHistory = $this->extractPaymentHistory($detail, $type);
            $lastPay = $this->parseAccurateDate($detail['lastPaymentDate'] ?? null);
            if (!$lastPay && !empty($paymentHistory)) {
                $lastPay = collect($paymentHistory)->pluck('date')->filter()->max();
            }

            $snapshot->update([
                'prime_owing' => (float) ($detail['primeOwing'] ?? 0),
                'status_name' => $detail['statusName'] ?? 'Lunas',
                'last_payment_date' => $lastPay,
                'payment_history' => $paymentHistory,
                'synced_at' => $syncedAt,
                'synced_cutoff_date' => $this->minDate($snapshot->synced_cutoff_date?->format('Y-m-d'), $effectiveCutoff),
            ]);
            $stats['settled_updated']++;
            $stats['details_fetched']++;
        } catch (\Throwable $e) {
            Log::warning("Gagal refresh faktur lunas {$snapshot->doc_number}: " . $e->getMessage());
        }
    }

    protected function extractPaymentHistory(array $detail, string $type): array
    {
        $entries = [];

        $payList = $type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE
            ? ($detail['receiptHistory'] ?? [])
            : ($detail['paymentHistory'] ?? []);

        foreach ($payList as $h) {
            if (!empty($h['historyIsVoidReceipt'])) {
                continue;
            }
            $date = $this->parseAccurateDate($h['historyDate'] ?? null);
            $amount = (float) ($h['historyAmount'] ?? 0);
            if ($date && $amount > 0) {
                $entries[] = [
                    'date' => $date,
                    'amount' => $amount,
                    'number' => $h['historyNumber'] ?? null,
                    'source' => $type === BrandCapitalAccurateSnapshot::TYPE_RECEIVABLE ? 'receipt' : 'payment',
                ];
            }
        }

        foreach ($detail['returnHistory'] ?? [] as $r) {
            $date = $this->parseAccurateDate($r['historyDate'] ?? null);
            $amount = (float) ($r['historyAmount'] ?? 0);
            if ($date && $amount > 0) {
                $entries[] = [
                    'date' => $date,
                    'amount' => $amount,
                    'number' => $r['historyNumber'] ?? null,
                    'source' => 'return',
                ];
            }
        }

        return $entries;
    }

    protected function prepareDetailItems(
        array $detailItems,
        float $primeOwing,
        int $businessUnitId,
        Collection $productsByItemNo,
        Collection $brandByAccId,
        Collection $categoryByAccId,
        array $groupsByProyek
    ): array {
        if (empty($detailItems)) {
            return [];
        }

        $parsedLines = [];
        $positiveTotalSum = 0.0;
        $lastPositiveIndex = null;

        foreach ($detailItems as $idx => $line) {
            $qty = (float) ($line['quantity'] ?? 0);
            $unitPrice = (float) ($line['unitPrice'] ?? 0);
            $lineTotal = (float) ($line['totalPrice'] ?? ($line['amount'] ?? ($qty * $unitPrice)));

            if ($lineTotal > 0) {
                $positiveTotalSum += $lineTotal;
                $lastPositiveIndex = $idx;
            }

            $itemObj = $line['item'] ?? [];
            $itemNo = isset($itemObj['no']) ? trim((string) $itemObj['no']) : (isset($line['itemNo']) ? trim((string) $line['itemNo']) : null);
            $itemName = $line['detailName'] ?? ($itemObj['name'] ?? null);

            $pa = $itemNo ? $productsByItemNo->get($itemNo) : null;
            $proyek = $pa?->proyek ?? ($line['project']['name'] ?? ($itemObj['charField2'] ?? null));
            $proyekUpper = $proyek ? strtoupper(trim((string) $proyek)) : null;
            $brandName = $pa?->brandName
                ?? ($itemObj['itemBrand']['name'] ?? null)
                ?? (isset($itemObj['itemBrandId']) ? $brandByAccId->get($itemObj['itemBrandId']) : null);
            $categoryName = $pa?->categoryName
                ?? ($itemObj['itemCategory']['name'] ?? null)
                ?? (isset($itemObj['itemCategoryId']) ? $categoryByAccId->get($itemObj['itemCategoryId']) : null);
            $resolveName = $pa?->name ?? $itemName;

            $proyekGroups = $proyekUpper ? ($groupsByProyek[$proyekUpper] ?? collect()) : collect();
            $resolved = $this->mapperService->resolve($brandName, $categoryName, $resolveName, $proyekGroups);

            $parsedLines[$idx] = [
                'business_unit_id' => $businessUnitId,
                'item_no' => $itemNo,
                'item_name' => $itemName ? mb_substr((string) $itemName, 0, 255) : null,
                'product_accurate_id' => $pa?->id,
                'proyek' => $proyekUpper,
                'brand_group_id' => $resolved['group_id'],
                'is_ldu' => $resolved['is_ldu'],
                'quantity' => $qty,
                'item_total_price' => round($lineTotal, 2),
                'allocated_owing' => 0.0,
            ];
        }

        if ($positiveTotalSum > 0 && $primeOwing > 0) {
            $allocatedSum = 0.0;
            foreach ($parsedLines as $idx => &$line) {
                if ($line['item_total_price'] <= 0) {
                    continue;
                }

                if ($idx === $lastPositiveIndex) {
                    $line['allocated_owing'] = round(max(0.0, $primeOwing - $allocatedSum), 2);
                } else {
                    $portion = round($primeOwing * ($line['item_total_price'] / $positiveTotalSum), 2);
                    $line['allocated_owing'] = $portion;
                    $allocatedSum += $portion;
                }
            }
            unset($line);
        }

        return array_values($parsedLines);
    }

    protected function parseAccurateDate(?string $dateStr): ?string
    {
        if (empty($dateStr)) {
            return null;
        }

        try {
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim($dateStr))) {
                return Carbon::createFromFormat('d/m/Y', trim($dateStr))->format('Y-m-d');
            }
            return Carbon::parse($dateStr)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function minDate(?string $a, ?string $b): ?string
    {
        if (!$a) {
            return $b;
        }
        if (!$b) {
            return $a;
        }
        return $a < $b ? $a : $b;
    }
}
