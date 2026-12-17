<?php

namespace App\Services;

use App\Models\BrandCapitalAccurateItem;
use App\Models\BrandCapitalAccurateSnapshot;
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

        $groups = $this->mapperService->loadGroups($businessUnitId, $proyek);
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
            foreach ($this->accurateService->getSalesInvoicesPaidAfter($effectiveCutoff, $databaseSource) as $inv) {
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
            $groups,
            $effectiveCutoff,
            $forceRefreshDetails,
            $now,
            $stats
        );

        // 2. Payables (Purchase Invoices)
        $payableMap = [];
        foreach ($this->accurateService->getUnpaidPurchaseInvoices($databaseSource) as $inv) {
            if (!empty($inv['id'])) {
                $payableMap[(int) $inv['id']] = $inv;
            }
        }
        if ($isHistorical) {
            foreach ($this->accurateService->getPurchaseInvoicesPaidAfter($effectiveCutoff, $databaseSource) as $inv) {
                if (!empty($inv['id'])) {
                    $payableMap[(int) $inv['id']] = $inv;
                }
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
            $groups,
            $effectiveCutoff,
            $forceRefreshDetails,
            $now,
            $stats
        );

        // Track earliest cut-off covered for historical warning banner
        $minKey = "brand_capital_min_cutoff_bu_{$businessUnitId}";
        $existingMin = $this->settingService->get($minKey);
        if (!$existingMin || $effectiveCutoff < $existingMin) {
            $this->settingService->set($minKey, $effectiveCutoff, 'string');
        }
        $this->settingService->set("brand_capital_last_sync_bu_{$businessUnitId}", $now->toDateTimeString(), 'string');

        return $stats;
    }

    protected function syncInvoiceBatch(
        int $businessUnitId,
        string $databaseSource,
        string $type,
        array $invoices,
        Collection $productsByItemNo,
        Collection $brandByAccId,
        Collection $categoryByAccId,
        Collection $groups,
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
                    $groups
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
        Collection $groups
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
            $brandName = $pa?->brandName
                ?? ($itemObj['itemBrand']['name'] ?? null)
                ?? (isset($itemObj['itemBrandId']) ? $brandByAccId->get($itemObj['itemBrandId']) : null);
            $categoryName = $pa?->categoryName
                ?? ($itemObj['itemCategory']['name'] ?? null)
                ?? (isset($itemObj['itemCategoryId']) ? $categoryByAccId->get($itemObj['itemCategoryId']) : null);
            $resolveName = $pa?->name ?? $itemName;

            $resolved = $this->mapperService->resolve($brandName, $categoryName, $resolveName, $groups);

            $parsedLines[$idx] = [
                'business_unit_id' => $businessUnitId,
                'item_no' => $itemNo,
                'item_name' => $itemName ? mb_substr((string) $itemName, 0, 255) : null,
                'product_accurate_id' => $pa?->id,
                'proyek' => $proyek ? strtoupper(trim((string) $proyek)) : null,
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
