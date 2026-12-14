<?php

namespace App\Services;

use App\Models\DeviceInspection;
use App\Models\OnlineStockReservation;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;

class SecondUnitShowcaseService
{
    protected OnlineStockService $onlineStockService;

    public function __construct(OnlineStockService $onlineStockService)
    {
        $this->onlineStockService = $onlineStockService;
    }

    /**
     * Cek apakah produk termasuk unit bekas / GSK Second.
     */
    public function isSecondProduct(ProductAccurate $product): bool
    {
        $bu = $product->businessUnit;
        if ($bu) {
            if (strtoupper((string) $bu->mobile_category) === 'SECOND') {
                return true;
            }
            if (str_contains(strtoupper((string) $bu->name), 'SECOND') || strtoupper((string) $bu->code) === 'SECOND') {
                return true;
            }
        }

        if ((int) $product->business_unit_id === 2) {
            return true;
        }

        $upperName = strtoupper((string) ($product->name ?? ''));
        $upperCat = strtoupper((string) ($product->categoryName ?? ''));
        return str_contains($upperName, 'HP 2ND')
            || str_contains($upperName, 'SECOND')
            || str_contains($upperCat, 'SECOND');
    }

    /**
     * Ambil daftar unit fisik tersedia untuk produk GSK Second lengkap dengan
     * profil QC dari tabel `device_inspections` dan foto `qc_photos`.
     * IMEI disamarkan menjadi 4 digit terakhir demi keamanan publik.
     */
    public function getAvailableUnitsForProduct(ProductAccurate $product, ?int $warehouseId = null): array
    {
        if (!$product->has_sn) {
            return [];
        }

        $buId = $product->business_unit_id ? (int) $product->business_unit_id : null;
        $onlineWarehouseIds = $this->onlineStockService
            ->getOnlineWarehouses($buId, 'any')
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (empty($onlineWarehouseIds)) {
            return [];
        }

        // Ambil semua SN yang sedang terkunci di reservasi aktif agar tidak ditawarkan ke customer lain
        $reservedSnIds = OnlineStockReservation::query()
            ->active()
            ->whereNotNull('product_serial_number_id')
            ->pluck('product_serial_number_id')
            ->map(fn($id) => (int) $id)
            ->all();

        // Hanya unit yang sudah diisi sell_price > 0 yang siap tayang online
        $snQuery = ProductSerialNumber::with('warehouse')
            ->where('status', 'Available')
            ->whereNotNull('sell_price')
            ->where('sell_price', '>', 0)
            ->where(function ($q) use ($product) {
                $q->where('product_accurate_id', $product->id);
                if (!empty($product->item_no)) {
                    $q->orWhere(function ($sub) use ($product) {
                        $sub->where('item_no', $product->item_no);
                        if ($product->business_unit_id) {
                            $sub->where('business_unit_id', $product->business_unit_id);
                        }
                    });
                }
            });

        if ($warehouseId) {
            if (!in_array($warehouseId, $onlineWarehouseIds, true)) {
                return [];
            }
            $snQuery->where('warehouse_id', $warehouseId);
        } else {
            $snQuery->whereIn('warehouse_id', $onlineWarehouseIds);
        }

        if (!empty($reservedSnIds)) {
            $snQuery->whereNotIn('id', $reservedSnIds);
        }

        $serialNumbers = $snQuery->orderBy('warehouse_id')->orderBy('id')->get();
        if ($serialNumbers->isEmpty()) {
            return [];
        }

        // Batch query seluruh riwayat DeviceInspection berdasarkan IMEI (1 query, tanpa N+1)
        $imeis = $serialNumbers->pluck('serial_number')->filter()->unique()->values()->all();
        $inspectionsGroupedByImei = DeviceInspection::with('media')
            ->whereIn('imei', $imeis)
            ->orderByDesc('inspected_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('imei');

        $sellPhonesByImei = SellPhone::whereIn('imei', $imeis)
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->get()
            ->groupBy('imei')
            ->map(fn($group) => $group->first());

        $skuBasePrice = (float) ($product->base_price ?? 0);

        return $serialNumbers->map(function (ProductSerialNumber $sn) use ($inspectionsGroupedByImei, $sellPhonesByImei, $skuBasePrice) {
            /** @var \Illuminate\Support\Collection<int, DeviceInspection>|null $inspectionGroup */
            $inspectionGroup = $inspectionsGroupedByImei->get($sn->serial_number);
            /** @var DeviceInspection|null $inspection */
            $inspection = $inspectionGroup?->first();
            /** @var SellPhone|null $sellPhone */
            $sellPhone = $sellPhonesByImei->get($sn->serial_number);
            $qcProfile = $this->formatInspectionForCustomer($inspection, $inspectionGroup);
            $unitPrice = (float) $sn->sell_price;

            return [
                'unit_id' => $sn->id,
                'unit_code' => 'UNIT-' . $sn->id,
                'masked_imei' => $this->maskImei((string) $sn->serial_number),
                'warehouse_id' => $sn->warehouse_id,
                'warehouse_name' => $sn->warehouse?->name ?? 'Gudang Online',
                'warehouse_city' => $sn->warehouse?->city,
                'allow_store_pickup' => (bool) ($sn->warehouse?->allow_store_pickup ?? false),
                'allow_online_delivery' => (bool) ($sn->warehouse?->allow_online_delivery ?? false),
                'price' => $unitPrice,
                'formatted_price' => 'Rp ' . number_format($unitPrice, 0, ',', '.'),
                'sku_base_price' => $skuBasePrice,
                'price_notes' => $sn->price_notes,
                'qc_status' => $sn->qc_status,
                'receipt_date' => $sn->receipt_date,
                'has_qc_report' => $qcProfile['has_qc_report'],
                'battery_health' => $qcProfile['battery_health'],
                'qc_verdict' => $qcProfile['qc_verdict'],
                'qc_summary' => $qcProfile['qc_summary'],
                'passed_count' => $qcProfile['passed_count'],
                'failed_count' => $qcProfile['failed_count'],
                'total_items' => $qcProfile['total_items'],
                'noted_issues' => $qcProfile['noted_issues'],
                'inspector_notes' => $qcProfile['inspector_notes'],
                'sell_phone_minus' => $sellPhone?->minus_desc,
                'inspected_at' => $qcProfile['inspected_at'],
                'qc_photos' => $qcProfile['qc_photos'],
                'honest_verdict_label' => $qcProfile['honest_verdict_label'],
                'honest_verdict_tone' => $qcProfile['honest_verdict_tone'],
                'honest_notes' => $qcProfile['honest_notes'],
                'qc_checklist_groups' => $qcProfile['qc_checklist_groups'],
                'qc_history' => $qcProfile['qc_history'],
                'qc_sessions_count' => $qcProfile['qc_sessions_count'],
            ];
        })->values()->all();
    }

    /**
     * Hitung metrik harga (min/max) dan stok ATP unit second yang sudah siap jual (sell_price > 0)
     * secara batch untuk listing katalog produk per-SKU tanpa N+1 query.
     *
     * @param array<int> $secondProductIds
     * @param array<int> $deliveryWarehouseIds
     * @param array<int> $pickupWarehouseIds
     * @return array<int, array{min_price: float, max_price: float, has_varied_price: bool, delivery_stock: int, pickup_stock_total: int, available_warehouse_count: int, per_warehouse: array<int, int>}>
     */
    public function getBatchPricedSecondMetrics(
        array $secondProductIds,
        array $deliveryWarehouseIds,
        array $pickupWarehouseIds
    ): array {
        if (empty($secondProductIds)) {
            return [];
        }

        $allWarehouseIds = array_values(array_unique(array_merge($deliveryWarehouseIds, $pickupWarehouseIds)));
        if (empty($allWarehouseIds)) {
            return [];
        }

        $products = ProductAccurate::whereIn('id', $secondProductIds)
            ->get(['id', 'item_no', 'business_unit_id', 'base_price'])
            ->keyBy('id');

        if ($products->isEmpty()) {
            return [];
        }

        $itemNos = $products->pluck('item_no')->filter()->unique()->values()->all();
        $reservedSnIds = OnlineStockReservation::query()
            ->active()
            ->whereNotNull('product_serial_number_id')
            ->pluck('product_serial_number_id')
            ->map(fn($id) => (int) $id)
            ->all();

        $snRows = ProductSerialNumber::query()
            ->where('status', 'Available')
            ->whereNotNull('sell_price')
            ->where('sell_price', '>', 0)
            ->whereIn('warehouse_id', $allWarehouseIds)
            ->when(!empty($reservedSnIds), fn($q) => $q->whereNotIn('id', $reservedSnIds))
            ->where(function ($q) use ($secondProductIds, $itemNos) {
                $q->whereIn('product_accurate_id', $secondProductIds);
                if (!empty($itemNos)) {
                    $q->orWhereIn('item_no', $itemNos);
                }
            })
            ->get(['id', 'product_accurate_id', 'item_no', 'business_unit_id', 'warehouse_id', 'sell_price']);

        // Lookup cepat SKU+BU -> product_accurate_id untuk SN lama yang product_accurate_id-nya masih null
        $skuBuMap = [];
        foreach ($products as $p) {
            if (!empty($p->item_no)) {
                $skuBuMap[$p->item_no . '|' . ($p->business_unit_id ?? 0)] = (int) $p->id;
            }
        }

        $grouped = [];
        foreach ($snRows as $sn) {
            $pId = $sn->product_accurate_id && $products->has((int) $sn->product_accurate_id)
                ? (int) $sn->product_accurate_id
                : ($skuBuMap[$sn->item_no . '|' . ($sn->business_unit_id ?? 0)] ?? null);

            if (!$pId) {
                continue;
            }
            $grouped[$pId][] = $sn;
        }

        // Hitung juga reservasi pool-level jika ada
        $poolReservations = OnlineStockReservation::query()
            ->active()
            ->whereNull('product_serial_number_id')
            ->whereIn('product_accurate_id', $secondProductIds)
            ->selectRaw('product_accurate_id, SUM(qty) as total_reserved')
            ->groupBy('product_accurate_id')
            ->pluck('total_reserved', 'product_accurate_id');

        $result = [];
        foreach ($secondProductIds as $pId) {
            $pId = (int) $pId;
            $unitRows = $grouped[$pId] ?? [];
            $perWh = [];
            $prices = [];
            $deliverySum = 0;
            $pickupSum = 0;

            foreach ($unitRows as $sn) {
                $wId = (int) $sn->warehouse_id;
                $perWh[$wId] = ($perWh[$wId] ?? 0) + 1;
                $prices[] = (float) $sn->sell_price;

                if (in_array($wId, $deliveryWarehouseIds, true)) {
                    $deliverySum++;
                }
                if (in_array($wId, $pickupWarehouseIds, true)) {
                    $pickupSum++;
                }
            }

            $poolRes = (int) ($poolReservations[$pId] ?? 0);
            $deliveryStock = max(0, $deliverySum - $poolRes);
            $minPrice = !empty($prices) ? (float) min($prices) : 0.0;
            $maxPrice = !empty($prices) ? (float) max($prices) : 0.0;

            $result[$pId] = [
                'min_price' => $minPrice,
                'max_price' => $maxPrice,
                'has_varied_price' => $maxPrice > $minPrice,
                'delivery_stock' => $deliveryStock,
                'pickup_stock_total' => $pickupSum,
                'available_warehouse_count' => count(array_filter($perWh, fn($cnt) => $cnt > 0)),
                'per_warehouse' => $perWh,
            ];
        }

        return $result;
    }

    /**
     * Ekstrak profil QC ramah customer dari DeviceInspection + riwayat cek (tanpa data internal / PII).
     */
    public function formatInspectionForCustomer(?DeviceInspection $inspection, ?iterable $allInspections = null): array
    {
        if (!$inspection) {
            return [
                'has_qc_report' => false,
                'battery_health' => null,
                'qc_verdict' => null,
                'qc_summary' => null,
                'passed_count' => 0,
                'failed_count' => 0,
                'total_items' => 0,
                'noted_issues' => [],
                'inspector_notes' => 'Siap dicekkan kondisi fisik, foto, & Battery Health oleh CS via Live Chat.',
                'inspected_at' => null,
                'qc_photos' => [],
                'honest_verdict_label' => 'Siap Dicekkan CS',
                'honest_verdict_tone' => 'pending',
                'honest_notes' => 'Siap dicekkan kondisi fisik, foto, & Battery Health oleh CS via Live Chat.',
                'qc_checklist_groups' => [],
                'qc_history' => [],
                'qc_sessions_count' => 0,
            ];
        }

        $checklist = is_array($inspection->checklist_results)
            ? $inspection->checklist_results
            : (is_string($inspection->checklist_results) ? (json_decode($inspection->checklist_results, true) ?: []) : []);
        $batteryHealth = null;
        $notedIssues = [];

        foreach ($checklist as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $type = $item['type'] ?? 'boolean';
            $val = $item['value'] ?? null;

            if ($name !== '' && (str_contains(strtolower($name), 'battery') || str_contains(strtolower($name), 'baterai'))) {
                if ($val !== null && $val !== '' && !is_bool($val)) {
                    $strVal = trim((string) $val);
                    $batteryHealth = str_ends_with($strVal, '%') ? $strVal : ($strVal . '%');
                }
            }

            if ($type === 'boolean' && ($val === false || $val === 0 || $val === '0' || $val === 'false') && $name !== '') {
                $notedIssues[] = $name;
            }
        }

        $photos = $inspection->getMedia('qc_photos')
            ->map(fn($media) => $media->getFullUrl())
            ->values()
            ->all();

        $passedCount = (int) ($inspection->passed_count ?? 0);
        $failedCount = (int) ($inspection->failed_count ?? 0);
        $totalItems = (int) ($inspection->total_items ?? 0);
        $verdictMeta = $this->translateVerdictForCustomer($inspection->verdict, $failedCount);
        $honestNotes = $this->sanitizeInspectorNotesForCustomer($inspection->inspector_notes);
        $checklistGroups = $this->buildChecklistGroups($checklist);

        $historySource = $allInspections !== null ? collect($allInspections) : collect([$inspection]);
        $qcHistory = $this->formatInspectionHistoryForCustomer($historySource);

        return [
            'has_qc_report' => true,
            'battery_health' => $batteryHealth,
            'qc_verdict' => $inspection->verdict,
            'qc_summary' => $inspection->summary_label,
            'passed_count' => $passedCount,
            'failed_count' => $failedCount,
            'total_items' => $totalItems,
            'noted_issues' => $notedIssues,
            'inspector_notes' => $inspection->inspector_notes,
            'inspected_at' => $inspection->inspected_at?->toIso8601String(),
            'qc_photos' => $photos,
            'honest_verdict_label' => $verdictMeta['label'],
            'honest_verdict_tone' => $verdictMeta['tone'],
            'honest_notes' => $honestNotes,
            'qc_checklist_groups' => $checklistGroups,
            'qc_history' => $qcHistory,
            'qc_sessions_count' => count($qcHistory),
        ];
    }

    /**
     * Ubah catatan teknisi internal menjadi bahasa jujur yang ramah pembeli (tanpa bobot/FATAL internal).
     */
    public function sanitizeInspectorNotesForCustomer(?string $notes): ?string
    {
        if ($notes === null || trim($notes) === '') {
            return null;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($notes)) ?: [];
        $cleaned = [];

        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '') {
                continue;
            }
            $t = preg_replace('/\s*\(Bobot:\s*[\d.]+\)/i', '', $t) ?? $t;
            $t = preg_replace('/^-\s*FATAL:\s*/i', '- Perlu perhatian: ', $t) ?? $t;
            $t = preg_replace('/\bFATAL:\s*/i', 'Perlu perhatian: ', $t) ?? $t;
            $t = str_ireplace('rusak/bermasalah', 'ada catatan / minus', $t);
            $t = trim($t);
            if ($t !== '') {
                $cleaned[] = $t;
            }
        }

        return empty($cleaned) ? null : implode("\n", $cleaned);
    }

    /**
     * Terjemahkan verdict QC internal menjadi label positif & transparan bagi pembeli.
     *
     * @return array{label: string, tone: string}
     */
    public function translateVerdictForCustomer(?string $verdict, int $failedCount = 0): array
    {
        $v = strtolower(trim((string) $verdict));

        return match ($v) {
            'pass' => $failedCount === 0
                ? ['label' => 'Lulus Cek Penuh', 'tone' => 'excellent']
                : ['label' => 'Lulus Cek Teknisi', 'tone' => 'good'],
            'conditional' => ['label' => 'Lulus Cek dengan Catatan', 'tone' => 'noted'],
            'fail' => ['label' => 'Ada Catatan Khusus', 'tone' => 'noted'],
            default => ['label' => 'Siap Dicekkan CS', 'tone' => 'pending'],
        };
    }

    /**
     * Label tahapan pemeriksaan QC yang mudah dipahami pembeli tanpa membocorkan nama kelas internal.
     */
    public function translateStageLabelForCustomer(DeviceInspection $inspection): string
    {
        $label = strtolower(trim((string) ($inspection->label ?? '')));
        if ($label !== '') {
            if (str_contains($label, 'inbound') || str_contains($label, 'masuk') || str_contains($label, 'buyback') || str_contains($label, 'sell')) {
                return 'Cek Awal Masuk Unit';
            }
            if (str_contains($label, 'outbound') || str_contains($label, 'ready') || str_contains($label, 'siap') || str_contains($label, 'showcase') || str_contains($label, 'jual')) {
                return 'Cek Ulang Siap Jual';
            }
            if (str_contains($label, 'warranty') || str_contains($label, 'garansi')) {
                return 'Cek Verifikasi Garansi';
            }
        }

        $type = strtolower((string) ($inspection->inspectable_type ?? ''));
        if (str_contains($type, 'sellphone') || str_contains($type, 'tradein')) {
            return 'Cek Awal Masuk Unit';
        }
        if (str_contains($type, 'productserialnumber')) {
            return 'Cek Kelayakan Siap Jual';
        }
        if (str_contains($type, 'orderitem') || str_contains($type, 'warranty')) {
            return 'Cek Verifikasi Unit';
        }

        return 'Pemeriksaan QC Teknisi';
    }

    /**
     * Kelompokkan hasil checklist QC berdasarkan kategori dengan bahasa awam & tanpa atribut internal.
     */
    public function buildChecklistGroups(array $checklist): array
    {
        $groups = [];

        foreach ($checklist as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $category = trim((string) ($item['category'] ?? '')) ?: 'Pengecekan Umum';
            $type = $item['type'] ?? 'boolean';
            $val = $item['value'] ?? null;

            if (!isset($groups[$category])) {
                $groups[$category] = [
                    'category' => $category,
                    'passed_count' => 0,
                    'issue_count' => 0,
                    'total_count' => 0,
                    'items' => [],
                ];
            }

            if ($type === 'boolean') {
                $isOk = ($val === true || $val === 1 || $val === '1' || $val === 'true');
                $groups[$category]['total_count']++;
                if ($isOk) {
                    $groups[$category]['passed_count']++;
                } else {
                    $groups[$category]['issue_count']++;
                }
                $groups[$category]['items'][] = [
                    'name' => $name,
                    'type' => 'boolean',
                    'status' => $isOk ? 'ok' : 'issue',
                    'status_label' => $isOk ? 'Normal' : 'Ada Catatan',
                    'value_text' => null,
                ];
            } else {
                $strVal = trim((string) ($val ?? ''));
                if ($strVal === '') {
                    continue;
                }
                if ((str_contains(strtolower($name), 'battery') || str_contains(strtolower($name), 'baterai')) && !str_ends_with($strVal, '%')) {
                    $strVal .= '%';
                }
                $groups[$category]['total_count']++;
                $groups[$category]['passed_count']++;
                $groups[$category]['items'][] = [
                    'name' => $name,
                    'type' => 'text',
                    'status' => 'info',
                    'status_label' => $strVal,
                    'value_text' => $strVal,
                ];
            }
        }

        return array_values($groups);
    }

    /**
     * Susun timeline riwayat QC unit per-IMEI (maks. 10 sesi terbaru, bebas PII & harga buyback).
     */
    public function formatInspectionHistoryForCustomer(iterable $inspections): array
    {
        $history = [];

        foreach ($inspections as $ins) {
            if (!$ins instanceof DeviceInspection) {
                continue;
            }
            if (count($history) >= 10) {
                break;
            }

            $checklist = is_array($ins->checklist_results)
                ? $ins->checklist_results
                : (is_string($ins->checklist_results) ? (json_decode($ins->checklist_results, true) ?: []) : []);
            $batteryHealth = null;
            $notedIssues = [];

            foreach ($checklist as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                $type = $item['type'] ?? 'boolean';
                $val = $item['value'] ?? null;

                if ($name !== '' && (str_contains(strtolower($name), 'battery') || str_contains(strtolower($name), 'baterai'))) {
                    if ($val !== null && $val !== '' && !is_bool($val)) {
                        $strVal = trim((string) $val);
                        $batteryHealth = str_ends_with($strVal, '%') ? $strVal : ($strVal . '%');
                    }
                }
                if ($type === 'boolean' && ($val === false || $val === 0 || $val === '0' || $val === 'false') && $name !== '') {
                    $notedIssues[] = $name;
                }
            }

            $failedCount = (int) ($ins->failed_count ?? count($notedIssues));
            $verdictMeta = $this->translateVerdictForCustomer($ins->verdict, $failedCount);

            $history[] = [
                'inspection_id' => $ins->id,
                'stage_label' => $this->translateStageLabelForCustomer($ins),
                'verdict' => $ins->verdict,
                'verdict_label' => $verdictMeta['label'],
                'verdict_tone' => $verdictMeta['tone'],
                'summary' => $ins->summary_label,
                'passed_count' => (int) ($ins->passed_count ?? 0),
                'failed_count' => $failedCount,
                'total_items' => (int) ($ins->total_items ?? 0),
                'battery_health' => $batteryHealth,
                'noted_issues' => $notedIssues,
                'honest_notes' => $this->sanitizeInspectorNotesForCustomer($ins->inspector_notes),
                'inspected_at' => ($ins->inspected_at ?? $ins->created_at)?->toIso8601String(),
                'photo_count' => $ins->getMedia('qc_photos')->count(),
            ];
        }

        return $history;
    }

    /**
     * Samarkan IMEI menjadi 4 digit terakhir (contoh: ****8841).
     */
    public function maskImei(string $imei): string
    {
        $clean = trim($imei);
        if (strlen($clean) <= 4) {
            return '****' . $clean;
        }
        return '****' . substr($clean, -4);
    }
}
