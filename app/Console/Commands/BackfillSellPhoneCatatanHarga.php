<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class BackfillSellPhoneCatatanHarga extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sell-phones:backfill-catatan-harga
        {file : Path ke file Excel (.xlsx/.xls/.csv)}
        {--business-unit=2 : Target business_unit_id yang di-update}
        {--dry-run : Simulasi tanpa menulis ke database}
        {--force : Lewati prompt konfirmasi saat eksekusi live}
        {--no-backup : Lewati pembuatan file backup CSV sebelum update}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mengisi kolom catatan_harga pada sell_phones yang masih NULL dari kolom Deskripsi file Excel.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $filePath = (string) $this->argument('file');
        $buId = (int) $this->option('business-unit');
        $isDryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $noBackup = (bool) $this->option('no-backup');

        if ($buId <= 0) {
            $this->error('Opsi --business-unit harus berupa angka bulat positif.');
            return self::FAILURE;
        }

        if (!is_file($filePath) || !is_readable($filePath)) {
            $this->error("File Excel tidak ditemukan atau tidak dapat dibaca: {$filePath}");
            return self::FAILURE;
        }

        try {
            $parsed = $this->readExcelRows($filePath);
        } catch (Throwable $e) {
            $this->error('Gagal membaca file Excel: ' . $e->getMessage());
            return self::FAILURE;
        }

        if ($parsed === null) {
            return self::FAILURE;
        }

        $excelRows = $parsed['rows'];
        $skippedEmptyDeskripsi = $parsed['skipped_empty_deskripsi'];
        $diagnosticRows = $parsed['diagnostics'];
        $unmatchedEmptyImei = $parsed['unmatched_empty_imei'];

        $dbData = $this->loadSellPhonesIndex($buId);
        $result = $this->matchRows($excelRows, $dbData, $buId);

        $matchedPlans = $result['matched_plans'];
        $pass1Count = $result['pass1'];
        $pass2Count = $result['pass2'];
        $pass3Count = $result['pass3'];
        $skippedAlreadyFilled = $result['skipped_already_filled'];
        $ambiguousCount = $result['ambiguous'];
        $unmatchedCount = $unmatchedEmptyImei + $result['unmatched'];
        $diagnosticRows = array_merge($diagnosticRows, $result['diagnostics']);
        $remainingDbNull = $result['remaining_db_null'];

        $this->renderSummaryTable(
            $isDryRun,
            $buId,
            $parsed['total_non_blank_rows'],
            count($matchedPlans),
            $pass1Count,
            $pass2Count,
            $pass3Count,
            $skippedAlreadyFilled,
            $skippedEmptyDeskripsi,
            $ambiguousCount,
            $unmatchedCount,
            $remainingDbNull
        );

        if ($isDryRun) {
            $this->renderDryRunPreview($matchedPlans, $diagnosticRows);
            $this->newLine();
            $this->info('Mode --dry-run selesai. Tidak ada perubahan pada database.');
            return self::SUCCESS;
        }

        if (empty($matchedPlans)) {
            $this->info('Tidak ada baris yang perlu di-update.');
            $this->writeDiagnosticsIfNeeded($diagnosticRows);
            return self::SUCCESS;
        }

        $updateTotal = count($matchedPlans);
        if (!$force && !$this->confirm("Lanjutkan update {$updateTotal} baris sell_phones (business_unit_id={$buId})?")) {
            $this->warn('Eksekusi dibatalkan oleh user.');
            return self::SUCCESS;
        }

        if (!$noBackup) {
            $backupPath = $this->writeBackupCsv($matchedPlans);
            $this->info("Backup snapshot tersimpan di: {$backupPath}");
        }

        $affectedTotal = $this->applyUpdates($matchedPlans, $buId);

        $this->newLine();
        $this->info("Update selesai. Total baris database ter-update: {$affectedTotal} (rencana: {$updateTotal}).");

        $this->writeDiagnosticsIfNeeded($diagnosticRows);

        return self::SUCCESS;
    }

    /**
     * Read and validate the Excel sheet, returning normalized rows and initial skip counts.
     *
     * @return array{
     *   total_non_blank_rows: int,
     *   rows: array<int, array{row_num: int, imei: string, minus_desc_norm: string, deskripsi: string}>,
     *   skipped_empty_deskripsi: int,
     *   unmatched_empty_imei: int,
     *   diagnostics: array<int, array{row_num: int, imei: string, status: string, reason: string}>
     * }|null
     */
    protected function readExcelRows(string $filePath): ?array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getSheet(0);

        $highestRow = (int) $sheet->getHighestRow();
        $highestCol = (string) $sheet->getHighestColumn();

        if ($highestRow < 1) {
            $this->error('Sheet pertama Excel kosong.');
            return null;
        }

        $headerRow = $sheet->rangeToArray("A1:{$highestCol}1", null, true, true, true)[1] ?? [];
        $colMap = $this->resolveHeaderColumns($headerRow);
        if ($colMap === null) {
            return null;
        }

        $rows = [];
        $totalNonBlank = 0;
        $skippedEmptyDeskripsi = 0;
        $unmatchedEmptyImei = 0;
        $diagnostics = [];

        if ($highestRow >= 2) {
            $rawRows = $sheet->rangeToArray("A2:{$highestCol}{$highestRow}", null, true, true, true);
            foreach ($rawRows as $rowNum => $rawRow) {
                if ($this->isRowCompletelyEmpty($rawRow)) {
                    continue;
                }

                $totalNonBlank++;
                $imei = trim((string) ($rawRow[$colMap['imei']] ?? ''));
                $minusDescNorm = $this->normalizeText($rawRow[$colMap['minus_desc']] ?? '');
                $deskripsi = $this->normalizeText($rawRow[$colMap['deskripsi']] ?? '');

                if ($deskripsi === '') {
                    $skippedEmptyDeskripsi++;
                    continue;
                }

                if ($imei === '') {
                    $unmatchedEmptyImei++;
                    $diagnostics[] = [
                        'row_num' => (int) $rowNum,
                        'imei' => '',
                        'status' => 'unmatched',
                        'reason' => 'Kolom IMEI pada Excel kosong.',
                    ];
                    continue;
                }

                $rows[] = [
                    'row_num' => (int) $rowNum,
                    'imei' => $imei,
                    'minus_desc_norm' => $minusDescNorm,
                    'deskripsi' => $deskripsi,
                ];
            }
        }

        return [
            'total_non_blank_rows' => $totalNonBlank,
            'rows' => $rows,
            'skipped_empty_deskripsi' => $skippedEmptyDeskripsi,
            'unmatched_empty_imei' => $unmatchedEmptyImei,
            'diagnostics' => $diagnostics,
        ];
    }

    /**
     * Resolve required header column letters case-insensitively.
     *
     * @param array<string, mixed> $headerRow
     * @return array{imei: string, minus_desc: string, deskripsi: string}|null
     */
    protected function resolveHeaderColumns(array $headerRow): ?array
    {
        $normalizedHeaders = [];
        foreach ($headerRow as $colLetter => $value) {
            $key = strtolower(trim((string) $value));
            if ($key !== '' && !isset($normalizedHeaders[$key])) {
                $normalizedHeaders[$key] = (string) $colLetter;
            }
        }

        $required = ['imei', 'minus_desc', 'deskripsi'];
        $missing = array_values(array_filter($required, fn(string $col) => !isset($normalizedHeaders[$col])));

        if (!empty($missing)) {
            $this->error('Header wajib tidak ditemukan di baris 1 Excel: ' . implode(', ', $missing));
            $this->line('Header ditemukan: ' . implode(', ', array_keys($normalizedHeaders)));
            return null;
        }

        return [
            'imei' => $normalizedHeaders['imei'],
            'minus_desc' => $normalizedHeaders['minus_desc'],
            'deskripsi' => $normalizedHeaders['deskripsi'],
        ];
    }

    /**
     * Load sell_phones for the target business unit and build in-memory lookup indexes.
     *
     * @return array{
     *   eligible_null: array<int, object>,
     *   null_by_imei: array<string, array<int, object>>,
     *   filled_by_imei: array<string, array<int, object>>,
     *   null_by_pref15: array<string, array<int, object>>,
     *   filled_by_pref15: array<string, array<int, object>>
     * }
     */
    protected function loadSellPhonesIndex(int $buId): array
    {
        $records = DB::table('sell_phones')
            ->where('business_unit_id', $buId)
            ->orderBy('id')
            ->get([
                'id',
                'invoice_number',
                'imei',
                'minus_desc',
                'catatan_harga',
                'business_unit_id',
                'status',
                'created_at',
            ]);

        $eligibleNull = [];
        $nullByImei = [];
        $filledByImei = [];
        $nullByPref15 = [];
        $filledByPref15 = [];

        foreach ($records as $record) {
            $trimImei = trim((string) ($record->imei ?? ''));
            $record->imei_trimmed = $trimImei;
            $record->minus_desc_norm = $this->normalizeText($record->minus_desc ?? '');

            $isNullOrEmpty = $record->catatan_harga === null || trim((string) $record->catatan_harga) === '';

            if ($isNullOrEmpty) {
                $eligibleNull[$record->id] = $record;
                if ($trimImei !== '') {
                    $nullByImei[$trimImei][] = $record;
                    if (strlen($trimImei) > 15) {
                        $nullByPref15[substr($trimImei, 0, 15)][] = $record;
                    }
                }
            } elseif ($trimImei !== '') {
                $filledByImei[$trimImei][] = $record;
                if (strlen($trimImei) > 15) {
                    $filledByPref15[substr($trimImei, 0, 15)][] = $record;
                }
            }
        }

        return [
            'eligible_null' => $eligibleNull,
            'null_by_imei' => $nullByImei,
            'filled_by_imei' => $filledByImei,
            'null_by_pref15' => $nullByPref15,
            'filled_by_pref15' => $filledByPref15,
        ];
    }

    /**
     * Match Excel rows against sell_phones deterministically across 3 passes.
     *
     * @param array<int, array{row_num: int, imei: string, minus_desc_norm: string, deskripsi: string}> $excelRows
     * @param array<string, mixed> $dbData
     * @return array<string, mixed>
     */
    protected function matchRows(array $excelRows, array $dbData, int $buId): array
    {
        $nullByImei = $dbData['null_by_imei'];
        $filledByImei = $dbData['filled_by_imei'];
        $nullByPref15 = $dbData['null_by_pref15'];
        $filledByPref15 = $dbData['filled_by_pref15'];

        $consumedExcel = [];
        $usedDbIds = [];
        $usedFilledIds = [];
        $matchedPlans = [];
        $diagnostics = [];

        $pass1Count = 0;
        $pass2Count = 0;
        $pass3Count = 0;
        $skippedAlreadyFilled = 0;
        $ambiguousCount = 0;
        $unmatchedCount = 0;

        // Pass 1: Exact TRIM(imei) + normalized minus_desc == Excel Col B
        foreach ($excelRows as $idx => $excelRow) {
            $imei = $excelRow['imei'];
            $cand = $this->findFirstUnusedMatch($nullByImei[$imei] ?? [], $usedDbIds, $excelRow['minus_desc_norm']);
            if ($cand !== null) {
                $consumedExcel[$idx] = true;
                $usedDbIds[$cand->id] = true;
                $matchedPlans[] = [
                    'db_row' => $cand,
                    'excel_row_num' => $excelRow['row_num'],
                    'new_value' => $excelRow['deskripsi'],
                    'match_type' => 'exact_imei_minus_desc',
                ];
                $pass1Count++;
                continue;
            }

            $filledCand = $this->findFirstUnusedMatch($filledByImei[$imei] ?? [], $usedFilledIds, $excelRow['minus_desc_norm']);
            if ($filledCand !== null) {
                $consumedExcel[$idx] = true;
                $usedFilledIds[$filledCand->id] = true;
                $skippedAlreadyFilled++;
            }
        }

        // Pass 2: Recover >15-digit IMEIs rounded by Excel (15-digit prefix + normalized minus_desc)
        foreach ($excelRows as $idx => $excelRow) {
            if (isset($consumedExcel[$idx])) {
                continue;
            }

            $imei = $excelRow['imei'];
            if (!ctype_digit($imei) || strlen($imei) <= 15 || !str_ends_with($imei, '0')) {
                continue;
            }

            $pref15 = substr($imei, 0, 15);
            $cand = $this->findFirstUnusedMatch(
                $nullByPref15[$pref15] ?? [],
                $usedDbIds,
                $excelRow['minus_desc_norm'],
                strlen($imei)
            );
            if ($cand !== null) {
                $consumedExcel[$idx] = true;
                $usedDbIds[$cand->id] = true;
                $matchedPlans[] = [
                    'db_row' => $cand,
                    'excel_row_num' => $excelRow['row_num'],
                    'new_value' => $excelRow['deskripsi'],
                    'match_type' => 'prefix15_minus_desc',
                ];
                $pass2Count++;
                continue;
            }

            $filledCand = $this->findFirstUnusedMatch(
                $filledByPref15[$pref15] ?? [],
                $usedFilledIds,
                $excelRow['minus_desc_norm'],
                strlen($imei)
            );
            if ($filledCand !== null) {
                $consumedExcel[$idx] = true;
                $usedFilledIds[$filledCand->id] = true;
                $skippedAlreadyFilled++;
            }
        }

        // Pass 3: Safe 1-to-1 unique IMEI fallback on remaining rows
        $remainingByImei = [];
        foreach ($excelRows as $idx => $excelRow) {
            if (!isset($consumedExcel[$idx])) {
                $remainingByImei[$excelRow['imei']][] = $excelRow;
            }
        }

        foreach ($remainingByImei as $imei => $remExcelRows) {
            $remNullDb = array_values(array_filter(
                $nullByImei[$imei] ?? [],
                fn(object $row) => !isset($usedDbIds[$row->id])
            ));

            if (count($remExcelRows) === 1 && count($remNullDb) === 1) {
                $cand = $remNullDb[0];
                $excelRow = $remExcelRows[0];
                $usedDbIds[$cand->id] = true;
                $matchedPlans[] = [
                    'db_row' => $cand,
                    'excel_row_num' => $excelRow['row_num'],
                    'new_value' => $excelRow['deskripsi'],
                    'match_type' => 'unique_imei_fallback',
                ];
                $pass3Count++;
                continue;
            }

            $hasFilledInDb = !empty($filledByImei[$imei]);
            if (count($remNullDb) === 0 && $hasFilledInDb) {
                $skippedAlreadyFilled += count($remExcelRows);
                continue;
            }

            if (count($remNullDb) > 0) {
                foreach ($remExcelRows as $excelRow) {
                    $ambiguousCount++;
                    $diagnostics[] = [
                        'row_num' => $excelRow['row_num'],
                        'imei' => $imei,
                        'status' => 'ambiguous',
                        'reason' => count($remExcelRows) . ' baris Excel vs ' . count($remNullDb) . ' baris DB NULL tersisa dengan minus_desc tidak cocok persis.',
                    ];
                }
                continue;
            }

            foreach ($remExcelRows as $excelRow) {
                $unmatchedCount++;
                $diagnostics[] = [
                    'row_num' => $excelRow['row_num'],
                    'imei' => $imei,
                    'status' => 'unmatched',
                    'reason' => "IMEI tidak ditemukan di sell_phones (business_unit_id={$buId}).",
                ];
            }
        }

        $remainingDbNull = count($dbData['eligible_null']) - count($usedDbIds);

        return [
            'matched_plans' => $matchedPlans,
            'pass1' => $pass1Count,
            'pass2' => $pass2Count,
            'pass3' => $pass3Count,
            'skipped_already_filled' => $skippedAlreadyFilled,
            'ambiguous' => $ambiguousCount,
            'unmatched' => $unmatchedCount,
            'diagnostics' => $diagnostics,
            'remaining_db_null' => max(0, $remainingDbNull),
        ];
    }

    /**
     * @param array<int, object> $candidates
     * @param array<int, bool> $usedIds
     */
    protected function findFirstUnusedMatch(
        array $candidates,
        array $usedIds,
        string $expectedMinusDescNorm,
        ?int $requiredImeiLength = null
    ): ?object {
        foreach ($candidates as $candidate) {
            if (isset($usedIds[$candidate->id])) {
                continue;
            }
            if ($requiredImeiLength !== null && strlen((string) $candidate->imei_trimmed) !== $requiredImeiLength) {
                continue;
            }
            if ($candidate->minus_desc_norm === $expectedMinusDescNorm) {
                return $candidate;
            }
        }

        return null;
    }

    protected function normalizeText(mixed $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function isRowCompletelyEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }
        return true;
    }

    protected function renderSummaryTable(
        bool $isDryRun,
        int $buId,
        int $totalNonBlankRows,
        int $readyToUpdate,
        int $pass1Count,
        int $pass2Count,
        int $pass3Count,
        int $skippedAlreadyFilled,
        int $skippedEmptyDeskripsi,
        int $ambiguousCount,
        int $unmatchedCount,
        int $remainingDbNull
    ): void {
        $this->newLine();
        $this->info('Ringkasan Backfill sell_phones.catatan_harga');
        $this->table(
            ['Metric', 'Nilai'],
            [
                ['Mode', $isDryRun ? 'DRY-RUN (Simulasi)' : 'LIVE'],
                ['Business Unit ID', (string) $buId],
                ['Total baris data Excel', (string) $totalNonBlankRows],
                ['Siap / Target di-update', (string) $readyToUpdate],
                ['  - Pass 1 (Exact IMEI + minus_desc)', (string) $pass1Count],
                ['  - Pass 2 (Recovery IMEI >15 digit + minus_desc)', (string) $pass2Count],
                ['  - Pass 3 (Unique IMEI fallback)', (string) $pass3Count],
                ['Dilewati: catatan_harga sudah terisi', (string) $skippedAlreadyFilled],
                ['Dilewati: kolom Deskripsi Excel kosong', (string) $skippedEmptyDeskripsi],
                ['Ambigu (tidak di-update)', (string) $ambiguousCount],
                ['Tidak ditemukan di DB BU terkait', (string) $unmatchedCount],
                ['Sisa sell_phones NULL (tidak ada di Excel)', (string) $remainingDbNull],
            ]
        );
    }

    /**
     * @param array<int, array{db_row: object, excel_row_num: int, new_value: string, match_type: string}> $matchedPlans
     * @param array<int, array{row_num: int, imei: string, status: string, reason: string}> $diagnosticRows
     */
    protected function renderDryRunPreview(array $matchedPlans, array $diagnosticRows): void
    {
        if (!empty($matchedPlans)) {
            $this->newLine();
            $this->line('Contoh 5 data yang akan di-update:');
            $previewRows = [];
            foreach (array_slice($matchedPlans, 0, 5) as $plan) {
                $dbRow = $plan['db_row'];
                $previewValue = str_replace("\n", ' | ', $plan['new_value']);
                if (mb_strlen($previewValue) > 80) {
                    $previewValue = mb_substr($previewValue, 0, 77) . '...';
                }
                $previewRows[] = [
                    $dbRow->id,
                    $dbRow->imei_trimmed,
                    $plan['match_type'],
                    $previewValue,
                ];
            }
            $this->table(['ID', 'IMEI', 'Match Type', 'catatan_harga (preview 80 char)'], $previewRows);
        }

        if (!empty($diagnosticRows)) {
            $this->newLine();
            $this->warn('Contoh baris ambigu / unmatched (maks. 5):');
            $issuePreview = array_map(
                fn(array $d) => [$d['row_num'], $d['imei'], $d['status'], $d['reason']],
                array_slice($diagnosticRows, 0, 5)
            );
            $this->table(['Excel Row', 'IMEI', 'Status', 'Alasan'], $issuePreview);
        }
    }

    /**
     * @param array<int, array{db_row: object, excel_row_num: int, new_value: string, match_type: string}> $matchedPlans
     */
    protected function writeBackupCsv(array $matchedPlans): string
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);

        $path = $dir . DIRECTORY_SEPARATOR . 'sell_phones_catatan_harga_backup_' . now()->format('Ymd_His') . '.csv';
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException("Tidak dapat membuat file backup: {$path}");
        }

        try {
            fputcsv($handle, [
                'id',
                'invoice_number',
                'imei',
                'business_unit_id',
                'status',
                'old_catatan_harga',
                'new_catatan_harga',
                'match_type',
            ]);

            foreach ($matchedPlans as $plan) {
                $dbRow = $plan['db_row'];
                fputcsv($handle, [
                    $dbRow->id,
                    $dbRow->invoice_number,
                    $dbRow->imei,
                    $dbRow->business_unit_id,
                    $dbRow->status,
                    $dbRow->catatan_harga,
                    $plan['new_value'],
                    $plan['match_type'],
                ]);
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    /**
     * @param array<int, array{db_row: object, excel_row_num: int, new_value: string, match_type: string}> $matchedPlans
     */
    protected function applyUpdates(array $matchedPlans, int $buId): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $affectedTotal = 0;

        DB::transaction(function () use ($matchedPlans, $buId, $now, &$affectedTotal): void {
            foreach (array_chunk($matchedPlans, 200) as $chunk) {
                $cases = [];
                $caseBindings = [];
                $ids = [];

                foreach ($chunk as $plan) {
                    $id = (int) $plan['db_row']->id;
                    $ids[] = $id;
                    $cases[] = 'WHEN ? THEN ?';
                    $caseBindings[] = $id;
                    $caseBindings[] = $plan['new_value'];
                }

                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $sql = 'UPDATE sell_phones SET '
                    . 'catatan_harga = CASE id ' . implode(' ', $cases) . ' END, '
                    . 'updated_at = ? '
                    . "WHERE id IN ({$placeholders}) "
                    . 'AND business_unit_id = ? '
                    . "AND (catatan_harga IS NULL OR TRIM(catatan_harga) = '')";

                $bindings = array_merge($caseBindings, [$now], $ids, [$buId]);
                $affectedTotal += DB::update($sql, $bindings);
            }
        });

        return $affectedTotal;
    }

    /**
     * @param array<int, array{row_num: int, imei: string, status: string, reason: string}> $diagnosticRows
     */
    protected function writeDiagnosticsIfNeeded(array $diagnosticRows): void
    {
        if (empty($diagnosticRows)) {
            return;
        }

        $dir = storage_path('app/logs');
        File::ensureDirectoryExists($dir);

        $path = $dir . DIRECTORY_SEPARATOR . 'sell_phones_backfill_issues_' . now()->format('Ymd_His') . '.csv';
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            $this->warn("Gagal menulis file diagnostic issues: {$path}");
            return;
        }

        try {
            fputcsv($handle, ['excel_row', 'imei', 'status', 'reason']);
            foreach ($diagnosticRows as $issue) {
                fputcsv($handle, [
                    $issue['row_num'],
                    $issue['imei'],
                    $issue['status'],
                    $issue['reason'],
                ]);
            }
        } finally {
            fclose($handle);
        }

        $this->warn("Daftar baris ambigu/unmatched tersimpan di: {$path}");
    }
}
