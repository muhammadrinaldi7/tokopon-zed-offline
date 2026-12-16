<?php

namespace App\Imports;

use App\Models\ApprovalRequest;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class SecondUnitPricingImport implements ToCollection, WithHeadingRow
{
    public int $updatedCount = 0;
    public int $resetCount = 0;
    public int $skippedCount = 0;
    public int $belowHppCount = 0;
    public int $errorCount = 0;

    /** @var array<int, string> */
    public array $messages = [];

    public function __construct(
        protected int $businessUnitId,
        protected ?int $lockedWarehouseId,
        protected int $updatedByUserId
    ) {
    }

    public function collection(Collection $rows): void
    {
        $validBuWarehouseIds = Warehouse::where('business_unit_id', $this->businessUnitId)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        foreach ($rows as $index => $rawRow) {
            $rowNumber = $index + 2; // Baris Excel (baris 1 adalah header)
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

            $sn = $this->findScopedSerialNumber($imei, $snIdRaw, $validBuWarehouseIds);
            if (!$sn) {
                $this->errorCount++;
                $label = $imei !== '' ? "IMEI {$imei}" : "ID #{$snIdRaw}";
                $this->pushMessage("Baris {$rowNumber} ({$label}): Unit berstatus Available tidak ditemukan di gudang/toko Anda.");
                continue;
            }

            if (!$sn->supportsPerImeiPricing()) {
                $this->errorCount++;
                $this->pushMessage("Baris {$rowNumber} (IMEI {$sn->serial_number}): Unit bukan milik Unit Bisnis Second.");
                continue;
            }

            if ($isExplicitReset) {
                ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
                    ->where('approvable_id', $sn->id)
                    ->where('request_type', 'UNIT_BELOW_HPP_PRICE')
                    ->where('status', 'PENDING')
                    ->update([
                        'status' => 'REJECTED',
                        'reason' => 'Dibatalkan otomatis (harga jual unit dikosongkan via Import Excel)',
                    ]);

                $sn->update([
                    'sell_price' => null,
                    'price_notes' => $hasNotesColumn ? (trim((string) ($rawNotes ?? '')) ?: null) : null,
                    'sell_price_updated_by' => $this->updatedByUserId,
                    'sell_price_updated_at' => now(),
                ]);

                SellPhone::where('imei', $sn->serial_number)
                    ->where('business_unit_id', $this->businessUnitId)
                    ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                    ->latest('id')
                    ->limit(1)
                    ->update(['target_sell_price' => null]);

                $this->resetCount++;
                continue;
            }

            $effectiveHpp = $this->resolveEffectiveHpp($sn);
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

            ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
                ->where('approvable_id', $sn->id)
                ->where('request_type', 'UNIT_BELOW_HPP_PRICE')
                ->where('status', 'PENDING')
                ->update([
                    'status' => 'REJECTED',
                    'reason' => 'Dibatalkan otomatis (harga jual >= HPP telah diperbarui via Import Excel)',
                ]);

            $notesToSave = $hasNotesColumn
                ? (trim((string) ($rawNotes ?? '')) ?: null)
                : $sn->price_notes;

            $sn->update([
                'sell_price' => $price,
                'price_notes' => $notesToSave,
                'sell_price_updated_by' => $this->updatedByUserId,
                'sell_price_updated_at' => now(),
            ]);

            SellPhone::where('imei', $sn->serial_number)
                ->where('business_unit_id', $this->businessUnitId)
                ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                ->latest('id')
                ->limit(1)
                ->update(['target_sell_price' => $price]);

            $this->updatedCount++;
        }
    }

    public function getSummary(): array
    {
        return [
            'updated' => $this->updatedCount,
            'reset' => $this->resetCount,
            'skipped' => $this->skippedCount,
            'below_hpp' => $this->belowHppCount,
            'errors' => $this->errorCount,
            'messages' => $this->messages,
        ];
    }

    protected function findScopedSerialNumber(string $imei, string $snIdRaw, array $validBuWarehouseIds): ?ProductSerialNumber
    {
        $query = ProductSerialNumber::query()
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

        if ($imei !== '') {
            return $query->where('product_serial_numbers.serial_number', $imei)->first();
        }

        if ($snIdRaw !== '' && ctype_digit($snIdRaw)) {
            return $query->where('product_serial_numbers.id', (int) $snIdRaw)->first();
        }

        return null;
    }

    protected function resolveEffectiveHpp(ProductSerialNumber $sn): float
    {
        if ((float) ($sn->hpp ?? 0) > 0) {
            return (float) $sn->hpp;
        }

        $sellPhone = SellPhone::where('imei', $sn->serial_number)
            ->where('business_unit_id', $this->businessUnitId)
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->first();

        return (float) ($sellPhone?->appraised_value ?? 0);
    }

    protected function parsePrice(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            return (float) round((float) $raw);
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return null;
        }

        // Hapus prefix Rp/spasi dan desimal .00 atau ,00 di akhir angka
        $str = preg_replace('/^rp\.?\s*/i', '', $str);
        $str = preg_replace('/[.,]00$/', '', $str);
        $digits = preg_replace('/[^0-9]/', '', (string) $str);

        if ($digits === '' || $digits === null) {
            return null;
        }

        return (float) $digits;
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
