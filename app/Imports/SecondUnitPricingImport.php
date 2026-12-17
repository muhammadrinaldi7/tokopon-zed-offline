<?php

namespace App\Imports;

use App\Models\ApprovalRequest;
use App\Models\BusinessUnit;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class SecondUnitPricingImport implements ToCollection, WithHeadingRow, WithChunkReading
{
    public int $updatedCount = 0;
    public int $resetCount = 0;
    public int $skippedCount = 0;
    public int $unchangedCount = 0;
    public int $belowHppCount = 0;
    public int $missingHppCount = 0;
    public int $errorCount = 0;

    /** @var array<int, string> */
    public array $messages = [];

    /** @var array<int, int>|null */
    protected ?array $validBuWarehouseIds = null;

    /** @var array<int, int>|null */
    protected ?array $secondUnitBuIds = null;

    protected int $processedRowsOffset = 1; // Baris 1 adalah header Excel

    public function __construct(
        protected int $businessUnitId,
        protected ?int $lockedWarehouseId,
        protected int $updatedByUserId,
        protected bool $rejectMissingHpp = true
    ) {
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function collection(Collection $rows): void
    {
        $this->initContext();

        $parsedRows = [];
        $lookupImeis = [];
        $lookupIds = [];

        // Pass 1: Parsing & validasi awal seluruh baris dalam chunk di memori (0 query)
        foreach ($rows as $rawRow) {
            $rowNumber = ++$this->processedRowsOffset;
            $row = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;

            $imei = trim((string) $this->extractValue($row, ['imei_sn', 'imei', 'serial_number', 'sn'], ''));
            $snIdRaw = trim((string) $this->extractValue($row, ['id_sn', 'id'], ''));
            $rawSellPrice = $this->extractValue($row, ['harga_jual_imei', 'harga_jual', 'sell_price'], null);
            $hasNotesColumn = $this->hasAnyKey($row, ['catatan_harga', 'price_notes', 'catatan']);
            $rawNotes = $this->extractValue($row, ['catatan_harga', 'price_notes', 'catatan'], null);

            if ($imei === '' && $snIdRaw === '' && ($rawSellPrice === null || trim((string) $rawSellPrice) === '')) {
                continue;
            }

            // Kosong pada kolom Harga Jual IMEI berarti dilewati (tidak mengubah harga eksisting)
            if ($rawSellPrice === null || trim((string) $rawSellPrice) === '') {
                $this->skippedCount++;
                continue;
            }

            if ($imei === '' && $snIdRaw === '') {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber}: Kolom IMEI / SN kosong.");
                continue;
            }

            $rawUpper = strtoupper(trim((string) $rawSellPrice));
            $isExplicitReset = in_array($rawUpper, ['RESET', 'CLEAR', 'KOSONG', 'HAPUS', 'TAHAN', 'NULL'], true);

            if (!$isExplicitReset) {
                $price = $this->parsePrice($rawSellPrice);
                if ($price === null || $price <= 0) {
                    $this->errorCount++;
                    $label = $imei !== '' ? "IMEI {$imei}" : "ID #{$snIdRaw}";
                    $this->pushMessage("Baris {$rowNumber} ({$label}): Nominal harga jual tidak valid.");
                    continue;
                }
            } else {
                $price = null;
            }

            if ($imei !== '') {
                $lookupImeis[$imei] = $imei;
            } elseif (ctype_digit($snIdRaw)) {
                $idInt = (int) $snIdRaw;
                $lookupIds[$idInt] = $idInt;
            }

            $parsedRows[] = [
                'rowNumber' => $rowNumber,
                'imei' => $imei,
                'snIdRaw' => $snIdRaw,
                'isExplicitReset' => $isExplicitReset,
                'price' => $price,
                'hasNotesColumn' => $hasNotesColumn,
                'rawNotes' => $rawNotes,
            ];
        }

        if (empty($parsedRows)) {
            return;
        }

        // Batch preload SN sesuai scope tenant & gudang (1 query per chunk)
        [$snByImei, $snById] = $this->preloadScopedSerialNumbers(
            array_values($lookupImeis),
            array_values($lookupIds)
        );

        // Batch preload record SellPhone terbaru per IMEI milik BU aktif (1 query per chunk)
        $foundImeis = array_keys($snByImei);
        foreach ($snById as $snModel) {
            if (!empty($snModel->serial_number)) {
                $foundImeis[] = $snModel->serial_number;
            }
        }
        $latestSellPhoneByImei = $this->preloadLatestSellPhones(array_values(array_unique($foundImeis)));

        // Pass 2: Validasi guardrail HPP, skip harga yang sama, dan kumpulkan batch write
        $snUpdates = [];
        $sellPhoneUpdates = [];
        $cancelApprovalResetSnIds = [];
        $cancelApprovalPricedSnIds = [];

        foreach ($parsedRows as $item) {
            $rowNumber = $item['rowNumber'];
            $imei = $item['imei'];
            $snIdRaw = $item['snIdRaw'];
            $isExplicitReset = $item['isExplicitReset'];
            $price = $item['price'];
            $hasNotesColumn = $item['hasNotesColumn'];
            $rawNotes = $item['rawNotes'];

            $sn = null;
            if ($imei !== '') {
                $sn = $snByImei[$imei] ?? null;
            } elseif ($snIdRaw !== '' && ctype_digit($snIdRaw)) {
                $sn = $snById[(int) $snIdRaw] ?? null;
            }

            if (!$sn) {
                $this->errorCount++;
                $label = $imei !== '' ? "IMEI {$imei}" : "ID #{$snIdRaw}";
                $this->pushMessage("Baris {$rowNumber} ({$label}): Unit berstatus Available tidak ditemukan di gudang/toko Anda.");
                continue;
            }

            $resolvedBuId = (int) ($sn->business_unit_id ?: ($sn->productAccurate?->business_unit_id ?? 0));
            if ($resolvedBuId <= 0 || !in_array($resolvedBuId, $this->secondUnitBuIds, true)) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} (IMEI {$sn->serial_number}): Unit bukan milik Unit Bisnis Second.");
                continue;
            }

            $sellPhone = $latestSellPhoneByImei[$sn->serial_number] ?? null;

            if ($isExplicitReset) {
                $notesToSave = $hasNotesColumn ? (trim((string) ($rawNotes ?? '')) ?: null) : null;

                $snUpdates[$sn->id] = [
                    'sell_price' => null,
                    'price_notes' => $notesToSave,
                ];
                $sn->sell_price = null;
                $sn->price_notes = $notesToSave;

                $cancelApprovalResetSnIds[$sn->id] = $sn->id;
                unset($cancelApprovalPricedSnIds[$sn->id]);

                if ($sellPhone) {
                    $sellPhoneUpdates[$sellPhone->id] = null;
                }

                $this->resetCount++;
                continue;
            }

            $effectiveHpp = (float) ($sn->hpp ?? 0) > 0
                ? (float) $sn->hpp
                : (float) ($sellPhone?->appraised_value ?? 0);

            if ($this->rejectMissingHpp && $effectiveHpp <= 0) {
                $this->belowHppCount++;
                $this->missingHppCount++;
                $this->pushMessage(
                    "Baris {$rowNumber} (IMEI {$sn->serial_number}): Ditolak karena HPP/Modal unit masih Rp 0 (belum tersinkron). Sinkronkan HPP terlebih dahulu atau set manual via tombol Set Harga."
                );
                continue;
            }

            if ($effectiveHpp > 0 && $price < $effectiveHpp) {
                $this->belowHppCount++;
                $this->pushMessage(
                    "Baris {$rowNumber} (IMEI {$sn->serial_number}): Ditolak karena Rp "
                    . number_format($price, 0, ',', '.')
                    . ' di bawah HPP (Rp ' . number_format($effectiveHpp, 0, ',', '.')
                    . '). Ajukan Approval langsung melalui tombol Ubah Harga.'
                );
                continue;
            }

            $notesToSave = $hasNotesColumn
                ? (trim((string) ($rawNotes ?? '')) ?: null)
                : (trim((string) ($sn->price_notes ?? '')) ?: null);

            $currentPrice = $sn->sell_price !== null ? (float) $sn->sell_price : null;
            $currentNotes = trim((string) ($sn->price_notes ?? '')) ?: null;

            // Lewati update DB bila harga jual & catatan identik agar proses cepat & histori user lama terjaga
            if (
                $currentPrice !== null
                && $currentPrice > 0
                && (int) round($currentPrice) === (int) round((float) $price)
                && $currentNotes === $notesToSave
            ) {
                $this->skippedCount++;
                $this->unchangedCount++;
                continue;
            }

            $snUpdates[$sn->id] = [
                'sell_price' => $price,
                'price_notes' => $notesToSave,
            ];
            $sn->sell_price = $price;
            $sn->price_notes = $notesToSave;

            $cancelApprovalPricedSnIds[$sn->id] = $sn->id;
            unset($cancelApprovalResetSnIds[$sn->id]);

            if ($sellPhone) {
                $sellPhoneUpdates[$sellPhone->id] = $price;
            }

            $this->updatedCount++;
        }

        if (
            empty($snUpdates)
            && empty($sellPhoneUpdates)
            && empty($cancelApprovalResetSnIds)
            && empty($cancelApprovalPricedSnIds)
        ) {
            return;
        }

        $this->flushChunkWrites(
            $snUpdates,
            $sellPhoneUpdates,
            array_values($cancelApprovalResetSnIds),
            array_values($cancelApprovalPricedSnIds)
        );
    }

    public function getSummary(): array
    {
        return [
            'updated' => $this->updatedCount,
            'reset' => $this->resetCount,
            'skipped' => $this->skippedCount,
            'unchanged' => $this->unchangedCount,
            'below_hpp' => $this->belowHppCount,
            'missing_hpp' => $this->missingHppCount,
            'errors' => $this->errorCount,
            'messages' => $this->messages,
        ];
    }

    protected function initContext(): void
    {
        if ($this->validBuWarehouseIds === null) {
            $this->validBuWarehouseIds = Warehouse::where('business_unit_id', $this->businessUnitId)
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();
        }

        if ($this->secondUnitBuIds === null) {
            $this->secondUnitBuIds = BusinessUnit::whereIn('code', ['second', 'gsk'])
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();
        }
    }

    /**
     * @param array<int, string> $imeis
     * @param array<int, int> $ids
     * @return array{0: array<string, ProductSerialNumber>, 1: array<int, ProductSerialNumber>}
     */
    protected function preloadScopedSerialNumbers(array $imeis, array $ids): array
    {
        if (empty($imeis) && empty($ids)) {
            return [[], []];
        }

        $validBuWarehouseIds = $this->validBuWarehouseIds ?? [];

        $query = ProductSerialNumber::query()
            ->with(['productAccurate:id,business_unit_id'])
            ->where('product_serial_numbers.status', 'Available')
            ->where(function ($q) use ($validBuWarehouseIds) {
                $q->where('product_serial_numbers.business_unit_id', $this->businessUnitId);
                if (!empty($validBuWarehouseIds)) {
                    $q->orWhere(function ($legacy) use ($validBuWarehouseIds) {
                        $legacy->whereNull('product_serial_numbers.business_unit_id')
                            ->whereIn('product_serial_numbers.warehouse_id', $validBuWarehouseIds);
                    });
                }
            });

        if ($this->lockedWarehouseId !== null) {
            $query->where('product_serial_numbers.warehouse_id', $this->lockedWarehouseId);
        }

        $query->where(function ($q) use ($imeis, $ids) {
            if (!empty($imeis)) {
                $q->whereIn('product_serial_numbers.serial_number', $imeis);
            }
            if (!empty($ids)) {
                if (!empty($imeis)) {
                    $q->orWhereIn('product_serial_numbers.id', $ids);
                } else {
                    $q->whereIn('product_serial_numbers.id', $ids);
                }
            }
        });

        $records = $query->get();

        $byImei = [];
        $byId = [];
        foreach ($records as $record) {
            if (!empty($record->serial_number)) {
                $byImei[(string) $record->serial_number] = $record;
            }
            $byId[(int) $record->id] = $record;
        }

        return [$byImei, $byId];
    }

    /**
     * @param array<int, string> $imeis
     * @return array<string, SellPhone>
     */
    protected function preloadLatestSellPhones(array $imeis): array
    {
        if (empty($imeis)) {
            return [];
        }

        $records = SellPhone::query()
            ->select(['id', 'imei', 'appraised_value', 'target_sell_price'])
            ->where('business_unit_id', $this->businessUnitId)
            ->whereIn('imei', $imeis)
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->orderByDesc('id')
            ->get();

        $latestByImei = [];
        foreach ($records as $record) {
            $imei = (string) $record->imei;
            if ($imei !== '' && !isset($latestByImei[$imei])) {
                $latestByImei[$imei] = $record;
            }
        }

        return $latestByImei;
    }

    /**
     * @param array<int, array{sell_price: float|null, price_notes: string|null}> $snUpdates
     * @param array<int, float|null> $sellPhoneUpdates
     * @param array<int, int> $cancelApprovalResetSnIds
     * @param array<int, int> $cancelApprovalPricedSnIds
     */
    protected function flushChunkWrites(
        array $snUpdates,
        array $sellPhoneUpdates,
        array $cancelApprovalResetSnIds,
        array $cancelApprovalPricedSnIds
    ): void {
        $now = now()->format('Y-m-d H:i:s');
        $updatedBy = $this->updatedByUserId > 0 ? $this->updatedByUserId : null;

        DB::transaction(function () use (
            $snUpdates,
            $sellPhoneUpdates,
            $cancelApprovalResetSnIds,
            $cancelApprovalPricedSnIds,
            $now,
            $updatedBy
        ) {
            foreach (array_chunk($cancelApprovalResetSnIds, 500) as $idBatch) {
                ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
                    ->whereIn('approvable_id', $idBatch)
                    ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
                    ->where('status', 'PENDING')
                    ->update([
                        'status' => 'REJECTED',
                        'reason' => 'Dibatalkan otomatis (harga jual unit dikosongkan via Import Excel)',
                    ]);
            }

            foreach (array_chunk($cancelApprovalPricedSnIds, 500) as $idBatch) {
                ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
                    ->whereIn('approvable_id', $idBatch)
                    ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
                    ->where('status', 'PENDING')
                    ->update([
                        'status' => 'REJECTED',
                        'reason' => 'Dibatalkan otomatis (harga jual >= HPP telah diperbarui via Import Excel)',
                    ]);
            }

            foreach (array_chunk($snUpdates, 200, true) as $batch) {
                $this->bulkUpdateSerialNumbers($batch, $updatedBy, $now);
            }

            foreach (array_chunk($sellPhoneUpdates, 200, true) as $batch) {
                $this->bulkUpdateSellPhones($batch, $now);
            }
        });
    }

    /**
     * @param array<int, array{sell_price: float|null, price_notes: string|null}> $batch
     */
    protected function bulkUpdateSerialNumbers(array $batch, ?int $updatedBy, string $now): void
    {
        if (empty($batch)) {
            return;
        }

        $sellPriceCases = [];
        $sellPriceBindings = [];
        $notesCases = [];
        $notesBindings = [];
        $ids = [];

        foreach ($batch as $id => $data) {
            $ids[] = (int) $id;
            $sellPriceCases[] = 'WHEN ? THEN ?';
            $sellPriceBindings[] = (int) $id;
            $sellPriceBindings[] = $data['sell_price'];

            $notesCases[] = 'WHEN ? THEN ?';
            $notesBindings[] = (int) $id;
            $notesBindings[] = $data['price_notes'];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = 'UPDATE product_serial_numbers SET '
            . 'sell_price = CASE id ' . implode(' ', $sellPriceCases) . ' END, '
            . 'price_notes = CASE id ' . implode(' ', $notesCases) . ' END, '
            . 'sell_price_updated_by = ?, '
            . 'sell_price_updated_at = ?, '
            . 'updated_at = ? '
            . "WHERE id IN ({$placeholders})";

        $bindings = array_merge(
            $sellPriceBindings,
            $notesBindings,
            [$updatedBy, $now, $now],
            $ids
        );

        DB::update($sql, $bindings);
    }

    /**
     * @param array<int, float|null> $batch
     */
    protected function bulkUpdateSellPhones(array $batch, string $now): void
    {
        if (empty($batch)) {
            return;
        }

        $cases = [];
        $caseBindings = [];
        $ids = [];

        foreach ($batch as $id => $targetPrice) {
            $ids[] = (int) $id;
            $cases[] = 'WHEN ? THEN ?';
            $caseBindings[] = (int) $id;
            $caseBindings[] = $targetPrice;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = 'UPDATE sell_phones SET '
            . 'target_sell_price = CASE id ' . implode(' ', $cases) . ' END, '
            . 'updated_at = ? '
            . "WHERE id IN ({$placeholders}) AND business_unit_id = ?";

        $bindings = array_merge(
            $caseBindings,
            [$now],
            $ids,
            [$this->businessUnitId]
        );

        DB::update($sql, $bindings);
    }

    protected function parsePrice(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            $val = (float) $raw;
            return $val > 0 ? (float) round($val) : null;
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return null;
        }

        // Hapus awalan Rp / IDR lalu cek tanda negatif sebelum sanitasi
        $str = trim((string) preg_replace('/^(rp\.?|idr)\s*/i', '', $str));
        if ($str === '' || str_starts_with($str, '-')) {
            return null;
        }

        // Tangani angka numerik standar PHP (termasuk desimal titik atau notasi ilmiah dari Excel, misal "11450000.50")
        // Kecuali pola ribuan bertitik Indonesia (misal "11.450.000" atau "10.000")
        if (is_numeric($str) && !preg_match('/^\d{1,3}(\.\d{3})+$/', $str)) {
            $val = (float) $str;
            return $val > 0 ? (float) round($val) : null;
        }

        // Tangani koma/titik desimal di akhir nominal berformat ribuan (misal "11.400.000,50" atau "11,400,000.5")
        if (preg_match('/^([0-9.,\s]+)([.,])(\d{1,2})$/', $str, $matches)) {
            $intPart = $matches[1];
            $sep = $matches[2];
            $frac = $matches[3];
            $isIndonesianDecimal = ($sep === ',' && str_contains($intPart, '.'))
                || ($sep === '.' && str_contains($intPart, ','))
                || strlen($frac) !== 3;

            if ($isIndonesianDecimal) {
                $digitsInt = preg_replace('/[^0-9]/', '', $intPart);
                if ($digitsInt === '' || $digitsInt === null) {
                    return null;
                }
                $val = (float) ($digitsInt . '.' . $frac);
                return $val > 0 ? (float) round($val) : null;
            }
        }

        // Tolak string yang mengandung huruf/karakter tidak valid (misal "12jt" atau "11500abc")
        if (!preg_match('/^[0-9.,\s]+$/', $str)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $str);
        if ($digits === '' || $digits === null) {
            return null;
        }

        $val = (float) $digits;
        return $val > 0 ? $val : null;
    }

    protected function extractValue(array $row, array $keys, mixed $default = null): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row)) {
                return $row[$key];
            }
        }
        return $default;
    }

    protected function hasAnyKey(array $row, array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row)) {
                return true;
            }
        }
        return false;
    }

    protected function pushMessage(string $message): void
    {
        if (count($this->messages) < 30) {
            $this->messages[] = $message;
        }
    }
}
