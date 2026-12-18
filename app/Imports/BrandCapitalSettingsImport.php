<?php

namespace App\Imports;

use App\Models\BrandCapitalGroup;
use App\Models\BrandCapitalOpeningBalance;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class BrandCapitalSettingsImport implements ToArray, WithHeadingRow
{
    public function array(array $array): array
    {
        return $array;
    }

    /**
     * Process parsed sheet rows and apply margin % + opening balances.
     *
     * @return array{updated_margins: int, updated_balances: int, skipped: array<int, string>, errors: array<int, string>}
     */
    public function process(
        array $rows,
        int $businessUnitId,
        string $proyek,
        bool $isSuperadmin,
        ?int $userId
    ): array {
        $groupsByName = BrandCapitalGroup::where('business_unit_id', $businessUnitId)
            ->where('proyek', $proyek)
            ->where('is_active', true)
            ->get()
            ->keyBy(fn ($g) => strtoupper(trim($g->name)));

        $stats = [
            'updated_margins' => 0,
            'updated_balances' => 0,
            'skipped' => [],
            'errors' => [],
        ];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 2;
            $rawName = strtoupper(trim((string) ($row['merek'] ?? '')));
            if ($rawName === '') {
                continue;
            }

            /** @var BrandCapitalGroup|null $group */
            $group = $groupsByName->get($rawName);
            if (!$group) {
                $stats['errors'][] = "Baris {$rowNum}: Merek '{$rawName}' tidak ditemukan.";
                continue;
            }

            // 1. Margin % (lewati jika grup menggunakan mode margin aktual, mis. SAB)
            if (!$group->isGrossMarginMode() && array_key_exists('margin_split_persen', $row) && $row['margin_split_persen'] !== null && $row['margin_split_persen'] !== '') {
                $pct = (float) str_replace(['%', ',', ' '], ['', '.', ''], (string) $row['margin_split_persen']);
                if ($pct < 0 || $pct > 100) {
                    $stats['errors'][] = "Baris {$rowNum} ({$rawName}): Persentase margin harus antara 0 - 100.";
                } else {
                    $group->update(['margin_split_percentage' => round($pct, 2)]);
                    $stats['updated_margins']++;
                }
            }

            // 2. Opening Balance (optional)
            $rawDate = $row['tanggal_saldo_awal'] ?? null;
            $rawBal = $row['saldo_bank_awal'] ?? null;

            if ($rawDate !== null && $rawDate !== '' && $rawBal !== null && $rawBal !== '') {
                $parsedDate = $this->parseDate($rawDate);
                if (!$parsedDate) {
                    $stats['errors'][] = "Baris {$rowNum} ({$rawName}): Format tanggal '{$rawDate}' tidak valid (gunakan YYYY-MM-DD).";
                    continue;
                }

                $balanceAmount = is_numeric($rawBal)
                    ? (float) $rawBal
                    : (float) preg_replace('/[^0-9.-]/', '', (string) $rawBal);
                $notes = trim((string) ($row['catatan'] ?? 'Import Excel')) ?: 'Import Excel';

                $hasExistingAny = BrandCapitalOpeningBalance::where('business_unit_id', $businessUnitId)
                    ->where('brand_group_id', $group->id)
                    ->exists();

                if (!$hasExistingAny) {
                    BrandCapitalOpeningBalance::create([
                        'business_unit_id' => $businessUnitId,
                        'brand_group_id' => $group->id,
                        'effective_date' => $parsedDate,
                        'opening_balance' => $balanceAmount,
                        'is_correction' => false,
                        'notes' => $notes,
                        'created_by' => $userId,
                    ]);
                    $stats['updated_balances']++;
                } elseif ($isSuperadmin) {
                    $sameDateExists = BrandCapitalOpeningBalance::where('business_unit_id', $businessUnitId)
                        ->where('brand_group_id', $group->id)
                        ->whereDate('effective_date', $parsedDate)
                        ->first();

                    BrandCapitalOpeningBalance::updateOrCreate(
                        [
                            'business_unit_id' => $businessUnitId,
                            'brand_group_id' => $group->id,
                            'effective_date' => $parsedDate,
                        ],
                        [
                            'opening_balance' => $balanceAmount,
                            'is_correction' => $sameDateExists ? $sameDateExists->is_correction : true,
                            'notes' => $notes,
                            'created_by' => $userId,
                        ]
                    );
                    $stats['updated_balances']++;
                } else {
                    $stats['skipped'][] = "Saldo awal {$rawName} sudah pernah diisi; hanya Superadmin yang dapat mengoreksi saldo awal.";
                }
            }
        }

        return $stats;
    }

    protected function parseDate(mixed $val): ?string
    {
        try {
            if (is_numeric($val)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $val))->format('Y-m-d');
            }
            $str = trim((string) $val);
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $str)) {
                return Carbon::createFromFormat('d/m/Y', $str)->format('Y-m-d');
            }
            return Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
