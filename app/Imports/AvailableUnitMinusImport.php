<?php

namespace App\Imports;

use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\SellPhoneMinusDescLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class AvailableUnitMinusImport implements ToCollection, WithHeadingRow, WithChunkReading
{
    public int $updatedCount = 0;
    public int $unchangedCount = 0;
    public int $skippedCount = 0;
    public int $errorCount = 0;

    /** @var array<int, string> */
    public array $messages = [];

    protected int $processedRowsOffset = 1; // Baris 1 adalah header Excel

    protected bool $hasLogTable = false;

    /**
     * @param int|null $scopedBusinessUnitId null untuk superadmin (lintas BU), int untuk admin (dikunci ke BU aktif)
     */
    public function __construct(
        protected ?int $scopedBusinessUnitId,
        protected int $changedByUserId,
        protected ?string $importNotes = null
    ) {
        $this->hasLogTable = Schema::hasTable('sell_phone_minus_desc_logs');
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function collection(Collection $rows): void
    {
        $parsedRows = [];
        $lookupSellPhoneIds = [];
        $lookupImeis = [];

        foreach ($rows as $rawRow) {
            $rowNumber = ++$this->processedRowsOffset;
            $row = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;

            $rawSpId = $this->extractValue($row, ['sellphone_id', 'sell_phone_id', 'id_sellphone', 'id_sell_phone', 'id'], '');
            $rawImei = $this->extractValue($row, ['imei_sn', 'imei', 'serial_number', 'sn'], '');
            $hasMinusColumn = $this->hasAnyKey($row, ['minus_desc', 'catatan_minus', 'minus', 'deskripsi']);
            $rawMinus = $this->extractValue($row, ['minus_desc', 'catatan_minus', 'minus', 'deskripsi'], null);

            $sellPhoneIdStr = $this->cleanSellPhoneId($rawSpId);
            $imei = trim((string) ($rawImei ?? ''));
            $minusStr = $rawMinus === null ? '' : (string) $rawMinus;

            // Lewati baris kosong total
            if ($sellPhoneIdStr === '' && $imei === '' && trim($minusStr) === '') {
                continue;
            }

            if (!$hasMinusColumn) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber}: Kolom 'Minus Desc' tidak ditemukan pada file Excel.");
                continue;
            }

            // Kosong pada kolom Minus Desc berarti dilewati (tidak menimpa nilai lama)
            if (trim($minusStr) === '') {
                $this->skippedCount++;
                continue;
            }

            if ($sellPhoneIdStr === '' && $imei === '') {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber}: SellPhone ID dan IMEI / SN sama-sama kosong.");
                continue;
            }

            if ($sellPhoneIdStr !== '' && !ctype_digit($sellPhoneIdStr)) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber}: Format SellPhone ID '{$sellPhoneIdStr}' tidak valid.");
                continue;
            }

            $newMinusDesc = $this->normalizeTargetMinusDesc($minusStr);

            if ($sellPhoneIdStr !== '') {
                $idInt = (int) $sellPhoneIdStr;
                $lookupSellPhoneIds[$idInt] = $idInt;
            } else {
                $lookupImeis[$imei] = $imei;
            }

            $parsedRows[] = [
                'rowNumber' => $rowNumber,
                'sellPhoneId' => $sellPhoneIdStr !== '' ? (int) $sellPhoneIdStr : null,
                'imei' => $imei,
                'newMinusDesc' => $newMinusDesc,
            ];
        }

        if (empty($parsedRows)) {
            return;
        }

        // Batch preload SellPhone berdasarkan ID yang diberikan
        $spById = !empty($lookupSellPhoneIds)
            ? SellPhone::whereIn('id', array_values($lookupSellPhoneIds))->get()->keyBy('id')
            : collect();

        // Batch preload SellPhone terbaru berstatus COMPLETED berdasarkan fallback IMEI
        $latestSpByImei = collect();
        if (!empty($lookupImeis)) {
            $fallbackQuery = SellPhone::query()
                ->where('status', 'COMPLETED')
                ->whereIn('imei', array_values($lookupImeis))
                ->orderByDesc('id');

            if ($this->scopedBusinessUnitId !== null) {
                $fallbackQuery->where('business_unit_id', $this->scopedBusinessUnitId);
            }

            $latestSpByImei = $fallbackQuery->get()->groupBy('imei')->map(fn (Collection $group) => $group->first());
        }

        // Kumpulkan semua IMEI dari kandidat SellPhone untuk validasi Available & latest COMPLETED ID
        $candidateImeis = $spById->pluck('imei')
            ->merge($latestSpByImei->pluck('imei'))
            ->filter(fn ($v) => $v !== null && trim((string) $v) !== '')
            ->map(fn ($v) => trim((string) $v))
            ->unique()
            ->values()
            ->all();

        $availableImeis = [];
        $latestCompletedIdByImei = [];

        if (!empty($candidateImeis)) {
            $availableImeis = ProductSerialNumber::where('status', 'Available')
                ->whereIn('serial_number', $candidateImeis)
                ->pluck('serial_number')
                ->map(fn ($v) => (string) $v)
                ->flip()
                ->all();

            $latestCompletedIdByImei = SellPhone::query()
                ->where('status', 'COMPLETED')
                ->whereIn('imei', $candidateImeis)
                ->selectRaw('imei, MAX(id) as max_id')
                ->groupBy('imei')
                ->pluck('max_id', 'imei')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        // Track current normalized value within this chunk so repeated rows behave accurately
        $currentRawValues = [];
        $pendingUpdates = [];
        $pendingLogs = [];
        $noteText = trim((string) ($this->importNotes ?? '')) !== ''
            ? trim((string) $this->importNotes)
            : 'Import Excel Koreksi Minus Desc';

        foreach ($parsedRows as $item) {
            $rowNumber = $item['rowNumber'];
            $sellPhoneId = $item['sellPhoneId'];
            $imeiInput = $item['imei'];
            $newMinusDesc = $item['newMinusDesc'];

            /** @var SellPhone|null $sp */
            $sp = null;
            if ($sellPhoneId !== null) {
                $sp = $spById->get($sellPhoneId);
                if (!$sp) {
                    $this->errorCount++;
                    $this->pushMessage("Baris {$rowNumber}: SellPhone ID #{$sellPhoneId} tidak ditemukan.");
                    continue;
                }
            } else {
                $sp = $latestSpByImei->get($imeiInput);
                if (!$sp) {
                    $this->errorCount++;
                    $this->pushMessage("Baris {$rowNumber} (IMEI {$imeiInput}): Transaksi SellPhone COMPLETED tidak ditemukan" . ($this->scopedBusinessUnitId !== null ? ' pada Unit Bisnis Anda.' : '.'));
                    continue;
                }
            }

            $spImei = trim((string) ($sp->imei ?? ''));
            $rowLabel = "#SPL-{$sp->id}" . ($spImei !== '' ? " (IMEI {$spImei})" : '');

            if ($this->scopedBusinessUnitId !== null && (int) $sp->business_unit_id !== $this->scopedBusinessUnitId) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} ({$rowLabel}): Unit bukan milik Unit Bisnis aktif Anda.");
                continue;
            }

            if ($sp->status !== 'COMPLETED') {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} ({$rowLabel}): Status transaksi bukan COMPLETED (status: {$sp->status}).");
                continue;
            }

            if ($spImei === '') {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} ({$rowLabel}): Transaksi tidak memiliki IMEI.");
                continue;
            }

            if (!isset($availableImeis[$spImei])) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} ({$rowLabel}): SN / IMEI tidak lagi berstatus Available.");
                continue;
            }

            $latestId = $latestCompletedIdByImei[$spImei] ?? null;
            if ($latestId !== null && (int) $sp->id !== (int) $latestId) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} ({$rowLabel}): Bukan transaksi COMPLETED terbaru untuk IMEI ini. Gunakan SellPhone ID #{$latestId}.");
                continue;
            }

            $previousRaw = array_key_exists($sp->id, $currentRawValues)
                ? $currentRawValues[$sp->id]
                : $sp->minus_desc;
            $previousNorm = $this->normalizeComparableMinusDesc($previousRaw);

            if ($previousNorm === $newMinusDesc) {
                $this->unchangedCount++;
                continue;
            }

            $currentRawValues[$sp->id] = $newMinusDesc;
            $pendingUpdates[] = [
                'id' => (int) $sp->id,
                'minus_desc' => $newMinusDesc,
            ];
            $pendingLogs[] = [
                'sell_phone_id' => (int) $sp->id,
                'imei' => $spImei,
                'previous_minus_desc' => $previousNorm,
                'new_minus_desc' => $newMinusDesc,
                'changed_by' => $this->changedByUserId ?: null,
                'source' => 'IMPORT',
                'notes' => $noteText,
            ];
        }

        if (empty($pendingUpdates)) {
            return;
        }

        DB::transaction(function () use ($pendingUpdates, $pendingLogs) {
            $now = now();
            foreach ($pendingUpdates as $upd) {
                SellPhone::whereKey($upd['id'])->update([
                    'minus_desc' => $upd['minus_desc'],
                    'updated_at' => $now,
                ]);
                $this->updatedCount++;
            }

            if ($this->hasLogTable && !empty($pendingLogs)) {
                foreach ($pendingLogs as &$log) {
                    $log['created_at'] = $now;
                    $log['updated_at'] = $now;
                }
                unset($log);

                SellPhoneMinusDescLog::insert($pendingLogs);
            }
        });
    }

    protected function cleanSellPhoneId(mixed $value): string
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return '';
        }

        return trim((string) preg_replace('/^#?SPL-/i', '', $str));
    }

    protected function normalizeTargetMinusDesc(string $value): ?string
    {
        $normalized = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ($normalized === '') {
            return null;
        }

        if (in_array(strtoupper($normalized), ['CLEAR', 'HAPUS', 'KOSONG', 'NULL'], true)) {
            return null;
        }

        return $normalized;
    }

    protected function normalizeComparableMinusDesc(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
        return $normalized === '' ? null : $normalized;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string> $keys
     */
    protected function hasAnyKey(array $row, array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string> $keys
     */
    protected function extractValue(array $row, array $keys, mixed $default = null): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row)) {
                return $row[$key];
            }
        }

        return $default;
    }

    protected function pushMessage(string $message): void
    {
        if (count($this->messages) < 50) {
            $this->messages[] = $message;
        }
    }
}
