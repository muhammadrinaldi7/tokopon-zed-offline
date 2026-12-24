<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ImportUsersCcCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:import-cc
        {file? : Path ke file CSV (default: database/seeders/csv/buat_user_cc.csv)}
        {--role= : Nama role Spatie yang akan diberikan (bisa dipisah koma untuk multi-role; jika kosong akan diminta secara interaktif)}
        {--create-role : Buat role otomatis pada guard web jika belum ada di database}
        {--password=password123 : Password default untuk user baru (minimal 8 karakter)}
        {--business-unit= : Optional business_unit_id (contoh: 1=Syihab, 2=GSK Second)}
        {--branch= : Optional branch_id}
        {--warehouse= : Optional warehouse_id}
        {--update-existing : Jika email sudah terdaftar, tambahkan role dan lengkapi/perbarui profil tanpa mengubah password}
        {--dry-run : Simulasi tanpa menulis ke database}
        {--force : Lewati prompt konfirmasi saat eksekusi live}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menambahkan akun user Call Center dari file CSV dengan role Spatie yang ditentukan.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $filePath = $this->argument('file') ?: database_path('seeders/csv/buat_user_cc.csv');
        if (!is_file($filePath) || !is_readable($filePath)) {
            $this->error("File CSV tidak ditemukan atau tidak dapat dibaca: {$filePath}");
            return self::FAILURE;
        }

        $password = (string) $this->option('password');
        if ($password === '' || strlen($password) < 8) {
            $this->error('Opsi --password wajib diisi dan minimal 8 karakter.');
            return self::FAILURE;
        }

        $buId = $this->resolveOptionalIdOption('business-unit', 'business_units', true);
        if ($buId === false) {
            return self::FAILURE;
        }

        $branchId = $this->resolveOptionalIdOption('branch', 'branches');
        if ($branchId === false) {
            return self::FAILURE;
        }

        $warehouseId = $this->resolveOptionalIdOption('warehouse', 'warehouses');
        if ($warehouseId === false) {
            return self::FAILURE;
        }

        $createRole = (bool) $this->option('create-role');
        $updateExisting = (bool) $this->option('update-existing');
        $isDryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $roleResolution = $this->resolveRoles($createRole);
        if ($roleResolution === null) {
            return self::FAILURE;
        }

        $roleNames = $roleResolution['roles'];
        $missingRoles = $roleResolution['missing'];

        $parsed = $this->parseCsv($filePath);
        if ($parsed === null) {
            return self::FAILURE;
        }

        $validRows = $parsed['valid'];
        $invalidRows = $parsed['invalid'];
        $duplicateCsvRows = $parsed['duplicates'];

        $plan = $this->buildExecutionPlan($validRows, $updateExisting);
        $items = $plan['items'];
        $createCount = $plan['create_count'];
        $updateCount = $plan['update_count'];
        $skipCount = $plan['skip_count'];

        $this->renderTables(
            $isDryRun,
            $filePath,
            $roleNames,
            $missingRoles,
            $createRole,
            $buId,
            $branchId,
            $warehouseId,
            $items,
            $createCount,
            $updateCount,
            $skipCount,
            $duplicateCsvRows,
            $invalidRows
        );

        if ($isDryRun) {
            $this->newLine();
            $this->info('Mode --dry-run selesai. Tidak ada perubahan pada database.');
            return self::SUCCESS;
        }

        if ($createCount === 0 && $updateCount === 0) {
            $this->newLine();
            $this->info('Tidak ada user baru untuk dibuat atau diperbarui.');
            return self::SUCCESS;
        }

        $confirmMessage = sprintf(
            'Lanjutkan import user CC (buat: %d, update: %d, lewati: %d) dengan role [%s]?',
            $createCount,
            $updateCount,
            $skipCount,
            implode(', ', $roleNames)
        );
        if (!$force && !$this->confirm($confirmMessage)) {
            $this->warn('Eksekusi dibatalkan oleh user.');
            return self::SUCCESS;
        }

        $result = $this->executePlan(
            $items,
            $roleNames,
            $missingRoles,
            $createRole,
            $password,
            $buId,
            $branchId,
            $warehouseId
        );

        $this->newLine();
        $this->info(sprintf(
            'Import selesai. Dibuat: %d, Di-update: %d, Dilewati: %d.',
            $result['created'],
            $result['updated'],
            $result['skipped']
        ));

        if ($result['created'] > 0) {
            $this->line("Password default untuk {$result['created']} user baru: {$password}");
        }

        return self::SUCCESS;
    }

    /**
     * Validate optional integer ID option against the given table.
     *
     * @return int|null|false
     */
    protected function resolveOptionalIdOption(string $optionName, string $table, bool $listBusinessUnitsOnError = false): int|null|false
    {
        $raw = $this->option($optionName);
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        $value = trim((string) $raw);
        if (!ctype_digit($value) || (int) $value <= 0) {
            $this->error("Opsi --{$optionName} harus berupa angka bulat positif.");
            return false;
        }

        $id = (int) $value;
        $exists = DB::table($table)->where('id', $id)->exists();
        if (!$exists) {
            $this->error("Data dengan ID {$id} tidak ditemukan di tabel {$table} (opsi --{$optionName}).");
            if ($listBusinessUnitsOnError) {
                $units = DB::table('business_units')->orderBy('id')->get(['id', 'name', 'code']);
                if ($units->isNotEmpty()) {
                    $this->line('Daftar business_units tersedia:');
                    foreach ($units as $unit) {
                        $this->line("  - {$unit->id}: {$unit->name} ({$unit->code})");
                    }
                }
            }
            return false;
        }

        return $id;
    }

    /**
     * Resolve and validate Spatie web roles from option or interactive prompt.
     *
     * @return array{roles: array<int, string>, missing: array<int, string>}|null
     */
    protected function resolveRoles(bool $createRole): ?array
    {
        $rawRole = (string) ($this->option('role') ?? '');
        $roleNames = $this->parseRoleList($rawRole);

        $availableRoles = Role::where('guard_name', 'web')
            ->orderBy('name')
            ->pluck('name')
            ->all();

        if (empty($roleNames) && $this->input->isInteractive()) {
            $this->line('Role tersedia (guard web): ' . (empty($availableRoles) ? '(belum ada)' : implode(', ', $availableRoles)));
            $answer = (string) $this->ask('Masukkan nama role yang akan diberikan (pisahkan dengan koma jika lebih dari satu)');
            $roleNames = $this->parseRoleList($answer);
        }

        if (empty($roleNames)) {
            $this->error('Role wajib ditentukan. Contoh: php artisan users:import-cc --role=cs --dry-run');
            return null;
        }

        $existingRoles = Role::where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->pluck('name')
            ->all();

        $missingRoles = array_values(array_diff($roleNames, $existingRoles));

        if (!empty($missingRoles) && !$createRole) {
            $this->error('Role berikut belum terdaftar di database (guard web): ' . implode(', ', $missingRoles));
            $this->line('Role tersedia: ' . (empty($availableRoles) ? '(belum ada)' : implode(', ', $availableRoles)));
            $this->line('Gunakan opsi --create-role jika ingin membuat role baru secara otomatis.');
            return null;
        }

        return [
            'roles' => $roleNames,
            'missing' => $missingRoles,
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function parseRoleList(string $raw): array
    {
        $parts = array_map('trim', explode(',', $raw));
        $filtered = array_filter($parts, fn(string $role) => $role !== '');

        return array_values(array_unique($filtered));
    }

    /**
     * Parse and normalize CSV rows.
     *
     * @return array{
     *   valid: array<int, array{row_num: int, name: string, email: string, phone: string}>,
     *   invalid: array<int, array{row_num: int, name: string, email: string, reason: string}>,
     *   duplicates: array<int, array{row_num: int, name: string, email: string, reason: string}>
     * }|null
     */
    protected function parseCsv(string $filePath): ?array
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            $this->error("Gagal membuka file CSV: {$filePath}");
            return null;
        }

        try {
            $delimiter = $this->detectDelimiter($handle);
            rewind($handle);

            $headerRow = fgetcsv($handle, 0, $delimiter, '"', '');
            if ($headerRow === false || empty($headerRow)) {
                $this->error('File CSV kosong atau tidak memiliki header.');
                return null;
            }

            // Strip UTF-8 BOM from first header cell if present
            if (isset($headerRow[0])) {
                $headerRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headerRow[0]) ?? (string) $headerRow[0];
            }

            $colMap = $this->resolveHeaderMap($headerRow);
            if ($colMap === null) {
                return null;
            }

            $valid = [];
            $invalid = [];
            $duplicates = [];
            $seenEmails = [];
            $rowNum = 1;

            while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $rowNum++;

                if ($this->isRowEmpty($row)) {
                    continue;
                }

                $rawName = (string) ($row[$colMap['name']] ?? '');
                $rawEmail = (string) ($row[$colMap['email']] ?? '');
                $rawPhone = $colMap['phone'] !== null ? (string) ($row[$colMap['phone']] ?? '') : '';

                $name = preg_replace('/\s+/', ' ', trim($rawName)) ?? trim($rawName);
                $email = $this->normalizeEmail($rawEmail);
                $phone = $this->normalizePhone($rawPhone);

                if ($name === '') {
                    $invalid[] = [
                        'row_num' => $rowNum,
                        'name' => $rawName,
                        'email' => $email,
                        'reason' => 'Nama lengkap kosong.',
                    ];
                    continue;
                }

                if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $invalid[] = [
                        'row_num' => $rowNum,
                        'name' => $name,
                        'email' => $rawEmail,
                        'reason' => 'Format email tidak valid.',
                    ];
                    continue;
                }

                if (isset($seenEmails[$email])) {
                    $duplicates[] = [
                        'row_num' => $rowNum,
                        'name' => $name,
                        'email' => $email,
                        'reason' => "Email duplikat di CSV (sudah muncul di baris {$seenEmails[$email]}).",
                    ];
                    continue;
                }

                $seenEmails[$email] = $rowNum;
                $valid[] = [
                    'row_num' => $rowNum,
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                ];
            }

            return [
                'valid' => $valid,
                'invalid' => $invalid,
                'duplicates' => $duplicates,
            ];
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     */
    protected function detectDelimiter($handle): string
    {
        while (($line = fgets($handle)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            if (str_contains($line, ';') && !str_contains($line, ',')) {
                return ';';
            }
            break;
        }

        return ',';
    }

    /**
     * @param array<int, string|null> $headerRow
     * @return array{name: int, email: int, phone: int|null}|null
     */
    protected function resolveHeaderMap(array $headerRow): ?array
    {
        $normalized = [];
        foreach ($headerRow as $index => $label) {
            $key = strtolower(trim((string) $label));
            if ($key !== '' && !isset($normalized[$key])) {
                $normalized[$key] = (int) $index;
            }
        }

        $nameIndex = $this->findFirstHeaderIndex($normalized, ['nama lengkap', 'nama', 'name', 'full_name']);
        $emailIndex = $this->findFirstHeaderIndex($normalized, ['email', 'e-mail']);
        $phoneIndex = $this->findFirstHeaderIndex($normalized, ['no hp', 'no_hp', 'phone', 'phone_number', 'no telp', 'hp', 'whatsapp']);

        $missing = [];
        if ($nameIndex === null) {
            $missing[] = 'NAMA LENGKAP / nama';
        }
        if ($emailIndex === null) {
            $missing[] = 'EMAIL';
        }

        if (!empty($missing)) {
            $this->error('Header wajib tidak ditemukan di CSV: ' . implode(', ', $missing));
            $this->line('Header ditemukan: ' . implode(', ', array_keys($normalized)));
            return null;
        }

        return [
            'name' => $nameIndex,
            'email' => $emailIndex,
            'phone' => $phoneIndex,
        ];
    }

    /**
     * @param array<string, int> $headers
     * @param array<int, string> $candidates
     */
    protected function findFirstHeaderIndex(array $headers, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            if (isset($headers[$candidate])) {
                return $headers[$candidate];
            }
        }

        return null;
    }

    /**
     * @param array<int, string|null> $row
     */
    protected function isRowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    protected function normalizeEmail(string $rawEmail): string
    {
        $email = trim($rawEmail);
        if (!str_contains($email, '@') && str_contains(strtolower($email), '.gmail.com')) {
            $email = preg_replace('/\.gmail\.com$/i', '@gmail.com', $email) ?? $email;
        }

        return strtolower($email);
    }

    protected function normalizePhone(string $rawPhone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $rawPhone) ?? '';
        if ($digits === '') {
            return '';
        }

        if (Str::startsWith($digits, '628')) {
            return '0' . substr($digits, 2);
        }

        if (Str::startsWith($digits, '8')) {
            return '0' . $digits;
        }

        return $digits;
    }

    /**
     * @param array<int, array{row_num: int, name: string, email: string, phone: string}> $validRows
     * @return array{
     *   items: array<int, array{row_num: int, name: string, email: string, phone: string, action: string, existing_user: User|null}>,
     *   create_count: int,
     *   update_count: int,
     *   skip_count: int
     * }
     */
    protected function buildExecutionPlan(array $validRows, bool $updateExisting): array
    {
        $existingUsers = collect();
        $emails = array_column($validRows, 'email');

        if (!empty($emails)) {
            $placeholders = implode(',', array_fill(0, count($emails), '?'));
            $existingUsers = User::with(['roles', 'profile'])
                ->whereRaw("LOWER(email) IN ({$placeholders})", $emails)
                ->get()
                ->keyBy(fn(User $user) => strtolower($user->email));
        }

        $items = [];
        $createCount = 0;
        $updateCount = 0;
        $skipCount = 0;

        foreach ($validRows as $row) {
            /** @var User|null $existing */
            $existing = $existingUsers->get($row['email']);

            if ($existing === null) {
                $action = 'create';
                $createCount++;
            } elseif ($updateExisting) {
                $action = 'update';
                $updateCount++;
            } else {
                $action = 'skip';
                $skipCount++;
            }

            $items[] = [
                'row_num' => $row['row_num'],
                'name' => $row['name'],
                'email' => $row['email'],
                'phone' => $row['phone'],
                'action' => $action,
                'existing_user' => $existing,
            ];
        }

        return [
            'items' => $items,
            'create_count' => $createCount,
            'update_count' => $updateCount,
            'skip_count' => $skipCount,
        ];
    }

    /**
     * @param array<int, string> $roleNames
     * @param array<int, string> $missingRoles
     * @param array<int, array{row_num: int, name: string, email: string, phone: string, action: string, existing_user: User|null}> $items
     * @param array<int, array{row_num: int, name: string, email: string, reason: string}> $duplicateCsvRows
     * @param array<int, array{row_num: int, name: string, email: string, reason: string}> $invalidRows
     */
    protected function renderTables(
        bool $isDryRun,
        string $filePath,
        array $roleNames,
        array $missingRoles,
        bool $createRole,
        ?int $buId,
        ?int $branchId,
        ?int $warehouseId,
        array $items,
        int $createCount,
        int $updateCount,
        int $skipCount,
        array $duplicateCsvRows,
        array $invalidRows
    ): void {
        $roleLabel = implode(', ', $roleNames);

        if (!empty($items)) {
            $this->newLine();
            $this->info('Preview Data Import User CC:');
            $previewRows = array_map(
                fn(array $item) => [
                    $item['row_num'],
                    $item['name'],
                    $item['email'],
                    $item['phone'] !== '' ? $item['phone'] : '-',
                    strtoupper($item['action']),
                    $roleLabel,
                ],
                $items
            );
            $this->table(['Baris', 'Nama', 'Email', 'No HP', 'Aksi', 'Role'], $previewRows);
        }

        $summaryRows = [
            ['Mode', $isDryRun ? 'DRY-RUN (Simulasi)' : 'LIVE'],
            ['File CSV', $filePath],
            ['Role', $roleLabel],
        ];

        if ($createRole && !empty($missingRoles)) {
            $summaryRows[] = ['Role baru (create-role)', implode(', ', $missingRoles)];
        }

        $summaryRows = array_merge($summaryRows, [
            ['Business Unit ID', $buId !== null ? (string) $buId : '-'],
            ['Branch ID', $branchId !== null ? (string) $branchId : '-'],
            ['Warehouse ID', $warehouseId !== null ? (string) $warehouseId : '-'],
            ['Total valid', (string) count($items)],
            ['Akan dibuat', (string) $createCount],
            ['Akan di-update', (string) $updateCount],
            ['Dilewati (sudah ada)', (string) $skipCount],
            ['Duplikat di CSV', (string) count($duplicateCsvRows)],
            ['Tidak valid', (string) count($invalidRows)],
        ]);

        $this->newLine();
        $this->info('Ringkasan Import User CC:');
        $this->table(['Metric', 'Nilai'], $summaryRows);

        $warnings = array_merge($duplicateCsvRows, $invalidRows);
        if (!empty($warnings)) {
            $this->newLine();
            $this->warn('Baris duplikat / tidak valid di CSV:');
            $warningRows = array_map(
                fn(array $w) => [$w['row_num'], $w['name'], $w['email'], $w['reason']],
                $warnings
            );
            $this->table(['Baris', 'Nama', 'Email', 'Alasan'], $warningRows);
        }
    }

    /**
     * @param array<int, array{row_num: int, name: string, email: string, phone: string, action: string, existing_user: User|null}> $items
     * @param array<int, string> $roleNames
     * @param array<int, string> $missingRoles
     * @return array{created: int, updated: int, skipped: int}
     */
    protected function executePlan(
        array $items,
        array $roleNames,
        array $missingRoles,
        bool $createRole,
        string $password,
        ?int $buId,
        ?int $branchId,
        ?int $warehouseId
    ): array {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $items,
            $roleNames,
            $missingRoles,
            $createRole,
            $password,
            $buId,
            $branchId,
            $warehouseId,
            &$created,
            &$updated,
            &$skipped
        ): void {
            if ($createRole && !empty($missingRoles)) {
                foreach ($missingRoles as $roleName) {
                    Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
                }
            }

            $hashedPassword = Hash::make($password);

            foreach ($items as $item) {
                if ($item['action'] === 'skip') {
                    $skipped++;
                    continue;
                }

                if ($item['action'] === 'create') {
                    $user = User::create([
                        'name' => $item['name'],
                        'email' => $item['email'],
                        'password' => $hashedPassword,
                        'business_unit_id' => $buId,
                        'branch_id' => $branchId,
                        'warehouse_id' => $warehouseId,
                    ]);

                    $user->assignRole($roleNames);

                    UserProfile::create([
                        'user_id' => $user->id,
                        'full_name' => $item['name'],
                        'phone_number' => $item['phone'],
                    ]);

                    $created++;
                    continue;
                }

                /** @var User $existing */
                $existing = $item['existing_user'];
                $updates = [];
                if ($buId !== null) {
                    $updates['business_unit_id'] = $buId;
                }
                if ($branchId !== null) {
                    $updates['branch_id'] = $branchId;
                }
                if ($warehouseId !== null) {
                    $updates['warehouse_id'] = $warehouseId;
                }

                if (!empty($updates)) {
                    $existing->update($updates);
                }

                $existing->assignRole($roleNames);

                if ($existing->profile !== null) {
                    $profileUpdates = [];
                    if (trim((string) ($existing->profile->full_name ?? '')) === '') {
                        $profileUpdates['full_name'] = $item['name'];
                    }
                    if ($item['phone'] !== '') {
                        $profileUpdates['phone_number'] = $item['phone'];
                    }
                    if (!empty($profileUpdates)) {
                        $existing->profile->update($profileUpdates);
                    }
                } else {
                    UserProfile::create([
                        'user_id' => $existing->id,
                        'full_name' => $item['name'],
                        'phone_number' => $item['phone'],
                    ]);
                }

                $updated++;
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }
}
