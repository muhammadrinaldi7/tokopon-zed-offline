<?php

namespace App\Livewire\Admin\Settings\ApprovalRule;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;
use App\Models\ApprovalRule;
use App\Models\Branch;
use App\Models\BusinessUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Index extends Component
{
    use ResolvesWorkspaceLayout;

    public $roles = [];
    public $businessUnits = [];

    // Filter daftar master aturan
    public string $search = '';
    public string $filterScope = 'all'; // all | global | bu:{id}

    // Modal Buat / Edit / Duplikat Aturan
    public bool $isModalOpen = false;
    public bool $isEditingExisting = false;
    public bool $isDuplicating = false;
    public bool $useCustomModule = false;
    public string $formModule = 'ORDER_CANCELLATION';
    public string $customModuleCode = '';
    public string $formBusinessUnitId = ''; // '' = Global Default (NULL)
    public array $formRules = [];
    public bool $existingScopeDetected = false;
    public bool $canCopyGlobal = false;

    public array $builtInModules = [
        'ORDER_CANCELLATION'                    => 'Pembatalan Transaksi POS',
        'SELL_PHONE_APPROVAL'                   => 'Pembelian Handphone (Buyback)',
        'CUSTOM_CASHBACK'                       => 'Persetujuan Cashback (PC)',
        'purchase_order'                        => 'Persetujuan Pembelian (PO)',
        'UNIT_SELL_PRICE'                       => 'Penetapan Harga Jual Unit (IMEI)',
        'UNIT_BELOW_HPP_PRICE'                  => 'Penetapan Harga Jual Unit di Bawah HPP',
        'STOCK_ADJUSTMENT'                      => 'Penyesuaian Stok Persediaan',
        'STOCK_OPNAME_REPORT'                   => 'Laporan Stock Opname',
        'WARRANTY_REPLACEMENT'                  => 'Ganti Unit Garansi',
        'WARRANTY_REPLACEMENT_ROLLBACK'         => 'Rollback / Batal Ganti Unit Garansi',
        'WARRANTY_REPLACEMENT_PRICE_CORRECTION' => 'Koreksi Harga Ganti Unit Garansi',
        'WARRANTY_EXTENSION'                    => 'Perpanjangan Garansi',
        'WARRANTY_EXTRA_CLAIM'                  => 'Toleransi Klaim Tambahan (Ganti Unit Ulang)',
        'SWITCH_WARRANTY'                       => 'Alihkan / Migrasi Garansi ke Order Baru',
    ];

    public function mount(): void
    {
        $this->roles = Role::whereNotIn('name', ['user', 'customer'])
            ->orderBy('name')
            ->get();
        $this->businessUnits = BusinessUnit::orderBy('name')->get();
    }

    public function moduleLabel(string $code): string
    {
        return $this->builtInModules[$code] ?? $code;
    }

    public function allModuleOptions(): array
    {
        $options = $this->builtInModules;

        $dbModules = ApprovalRule::query()
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->all();

        foreach ($dbModules as $mod) {
            if ($mod && !array_key_exists($mod, $options)) {
                $options[$mod] = $mod . ' (Kustom)';
            }
        }

        return $options;
    }

    protected function resolvedTargetModule(): string
    {
        if ($this->useCustomModule) {
            $raw = trim($this->customModuleCode);
            return (string) preg_replace('/\s+/', '_', $raw);
        }

        return trim($this->formModule);
    }

    protected function resolvedTargetBuId(): ?int
    {
        return $this->formBusinessUnitId !== '' ? (int) $this->formBusinessUnitId : null;
    }

    protected function emptyLevelRow(int $level = 1): array
    {
        return [
            'level'      => $level,
            'role_id'    => '',
            'branch_id'  => '',
            'min_amount' => 0,
            'max_amount' => '',
        ];
    }

    protected function mapDbRulesToFormRows($dbRules, bool $keepBranch = true): array
    {
        $rows = [];
        foreach ($dbRules as $idx => $rule) {
            $minVal = $rule->min_amount !== null ? (float) $rule->min_amount : 0;
            $maxVal = $rule->max_amount !== null ? (float) $rule->max_amount : null;

            $rows[] = [
                'level'      => $idx + 1,
                'role_id'    => (string) $rule->role_id,
                'branch_id'  => ($keepBranch && $rule->branch_id) ? (string) $rule->branch_id : '',
                'min_amount' => $minVal == (int) $minVal ? (string) (int) $minVal : (string) $minVal,
                'max_amount' => $maxVal !== null
                    ? ($maxVal == (int) $maxVal ? (string) (int) $maxVal : (string) $maxVal)
                    : '',
            ];
        }

        return $rows;
    }

    protected function refreshScopeHints(): void
    {
        $targetModule = $this->resolvedTargetModule();
        $targetBuId = $this->resolvedTargetBuId();

        if ($targetModule === '') {
            $this->existingScopeDetected = false;
            $this->canCopyGlobal = false;
            return;
        }

        $this->existingScopeDetected = ApprovalRule::where('module', $targetModule)
            ->when(
                $targetBuId !== null,
                fn ($q) => $q->where('business_unit_id', $targetBuId),
                fn ($q) => $q->whereNull('business_unit_id')
            )
            ->exists();

        if ($targetBuId !== null) {
            $this->canCopyGlobal = ApprovalRule::where('module', $targetModule)
                ->whereNull('business_unit_id')
                ->exists();
        } else {
            $this->canCopyGlobal = false;
        }
    }

    protected function syncFormWithSelectedScope(): void
    {
        $targetModule = $this->resolvedTargetModule();
        $targetBuId = $this->resolvedTargetBuId();

        $this->resetValidation();
        $this->refreshScopeHints();

        if ($targetModule === '') {
            $this->formRules = [$this->emptyLevelRow(1)];
            return;
        }

        $existing = ApprovalRule::where('module', $targetModule)
            ->when(
                $targetBuId !== null,
                fn ($q) => $q->where('business_unit_id', $targetBuId),
                fn ($q) => $q->whereNull('business_unit_id')
            )
            ->orderBy('level')
            ->get();

        if ($existing->isNotEmpty()) {
            $this->formRules = $this->mapDbRulesToFormRows($existing, true);
        } elseif (empty($this->formRules)) {
            $this->formRules = [$this->emptyLevelRow(1)];
        }
    }

    public function updatedUseCustomModule(): void
    {
        $this->resetValidation();
        $this->refreshScopeHints();
    }

    public function updatedCustomModuleCode(): void
    {
        $this->refreshScopeHints();
    }

    public function updatedFormModule(): void
    {
        if (!$this->isDuplicating && !$this->isEditingExisting) {
            $this->syncFormWithSelectedScope();
        } else {
            $this->refreshScopeHints();
        }
    }

    public function updatedFormBusinessUnitId(): void
    {
        // Bersihkan branch_id agar cabang dari unit lama tidak tersimpan ke unit baru
        foreach ($this->formRules as &$row) {
            $row['branch_id'] = '';
        }
        unset($row);

        if (!$this->isDuplicating && !$this->isEditingExisting) {
            $this->syncFormWithSelectedScope();
        } else {
            $this->refreshScopeHints();
        }
    }

    public function openCreateModal(?string $presetModule = null, ?int $presetBuId = null): void
    {
        $this->resetValidation();
        $this->isEditingExisting = false;
        $this->isDuplicating = false;

        $allOptions = $this->allModuleOptions();
        if ($presetModule !== null && !array_key_exists($presetModule, $allOptions)) {
            $this->useCustomModule = true;
            $this->customModuleCode = $presetModule;
            $this->formModule = array_key_first($this->builtInModules) ?? 'ORDER_CANCELLATION';
        } else {
            $this->useCustomModule = false;
            $this->customModuleCode = '';
            $this->formModule = $presetModule ?: (array_key_first($this->builtInModules) ?? 'ORDER_CANCELLATION');
        }

        $this->formBusinessUnitId = $presetBuId ? (string) $presetBuId : '';
        $this->formRules = [];
        $this->syncFormWithSelectedScope();

        if (empty($this->formRules)) {
            $this->formRules = [$this->emptyLevelRow(1)];
        }

        $this->isModalOpen = true;
    }

    public function editRuleGroup(string $module, ?int $buId = null): void
    {
        $this->resetValidation();
        $this->isEditingExisting = true;
        $this->isDuplicating = false;

        $allOptions = $this->allModuleOptions();
        if (!array_key_exists($module, $allOptions)) {
            $this->useCustomModule = true;
            $this->customModuleCode = $module;
        } else {
            $this->useCustomModule = false;
            $this->customModuleCode = '';
            $this->formModule = $module;
        }

        $this->formBusinessUnitId = $buId ? (string) $buId : '';

        $existing = ApprovalRule::where('module', $module)
            ->when(
                $buId !== null,
                fn ($q) => $q->where('business_unit_id', $buId),
                fn ($q) => $q->whereNull('business_unit_id')
            )
            ->orderBy('level')
            ->get();

        $this->formRules = $existing->isNotEmpty()
            ? $this->mapDbRulesToFormRows($existing, true)
            : [$this->emptyLevelRow(1)];

        $this->refreshScopeHints();
        $this->isModalOpen = true;
    }

    public function duplicateRuleGroup(string $module, ?int $buId = null): void
    {
        $this->resetValidation();
        $this->isEditingExisting = false;
        $this->isDuplicating = true;

        $allOptions = $this->allModuleOptions();
        if (!array_key_exists($module, $allOptions)) {
            $this->useCustomModule = true;
            $this->customModuleCode = $module;
        } else {
            $this->useCustomModule = false;
            $this->customModuleCode = '';
            $this->formModule = $module;
        }

        $source = ApprovalRule::where('module', $module)
            ->when(
                $buId !== null,
                fn ($q) => $q->where('business_unit_id', $buId),
                fn ($q) => $q->whereNull('business_unit_id')
            )
            ->orderBy('level')
            ->get();

        $this->formRules = $source->isNotEmpty()
            ? $this->mapDbRulesToFormRows($source, false)
            : [$this->emptyLevelRow(1)];

        // Pilih target unit bisnis berbeda secara default jika tersedia
        $otherBu = collect($this->businessUnits)->first(fn ($bu) => (int) $bu->id !== (int) ($buId ?? 0));
        $this->formBusinessUnitId = $otherBu ? (string) $otherBu->id : '';

        $this->refreshScopeHints();
        $this->isModalOpen = true;
    }

    public function closeModal(): void
    {
        $this->isModalOpen = false;
        $this->isEditingExisting = false;
        $this->isDuplicating = false;
        $this->resetValidation();
    }

    public function copyFromGlobal(): void
    {
        $targetModule = $this->resolvedTargetModule();
        if ($targetModule === '') {
            return;
        }

        $globalRules = ApprovalRule::where('module', $targetModule)
            ->whereNull('business_unit_id')
            ->orderBy('level')
            ->get();

        if ($globalRules->isEmpty()) {
            $this->dispatch('toast', title: 'Info', message: 'Belum ada aturan Global Default untuk modul ini.', type: 'info');
            return;
        }

        $this->formRules = $this->mapDbRulesToFormRows($globalRules, false);
        $this->dispatch('toast', title: 'Berhasil Disalin', message: 'Jenjang level dari Global Default berhasil dimuat.', type: 'info');
    }

    public function addFormLevel(): void
    {
        $this->formRules[] = $this->emptyLevelRow(count($this->formRules) + 1);
    }

    public function removeFormLevel(int $index): void
    {
        if (!isset($this->formRules[$index])) {
            return;
        }

        unset($this->formRules[$index]);
        $this->formRules = array_values($this->formRules);

        foreach ($this->formRules as $idx => &$row) {
            $row['level'] = $idx + 1;
        }
        unset($row);
    }

    public function moveLevelUp(int $index): void
    {
        if ($index <= 0 || !isset($this->formRules[$index], $this->formRules[$index - 1])) {
            return;
        }

        $tmp = $this->formRules[$index - 1];
        $this->formRules[$index - 1] = $this->formRules[$index];
        $this->formRules[$index] = $tmp;

        foreach ($this->formRules as $idx => &$row) {
            $row['level'] = $idx + 1;
        }
        unset($row);
    }

    public function moveLevelDown(int $index): void
    {
        if (!isset($this->formRules[$index], $this->formRules[$index + 1])) {
            return;
        }

        $tmp = $this->formRules[$index + 1];
        $this->formRules[$index + 1] = $this->formRules[$index];
        $this->formRules[$index] = $tmp;

        foreach ($this->formRules as $idx => &$row) {
            $row['level'] = $idx + 1;
        }
        unset($row);
    }

    public function saveRuleGroup(): void
    {
        $this->resetValidation();

        $targetModule = $this->resolvedTargetModule();
        $targetBuId = $this->resolvedTargetBuId();

        if ($targetModule === '' || strlen($targetModule) > 100 || !preg_match('/^[A-Za-z0-9_-]+$/', $targetModule)) {
            $errorField = $this->useCustomModule ? 'customModuleCode' : 'formModule';
            $this->addError($errorField, 'Kode modul wajib diisi (hanya huruf, angka, garis bawah _, atau tanda hubung -).');
            return;
        }

        $this->validate([
            'formRules'              => 'required|array|min:1',
            'formRules.*.role_id'    => 'required|exists:roles,id',
            'formRules.*.branch_id'  => 'nullable|exists:branches,id',
            'formRules.*.min_amount' => 'nullable|numeric|min:0',
            'formRules.*.max_amount' => 'nullable|numeric|min:0',
        ], [
            'formRules.min'                  => 'Minimal harus ada 1 level persetujuan.',
            'formRules.*.role_id.required'   => 'Role penyetuju wajib dipilih.',
            'formRules.*.role_id.exists'     => 'Role tidak ditemukan.',
            'formRules.*.branch_id.exists'   => 'Cabang tidak ditemukan.',
            'formRules.*.min_amount.numeric' => 'Min. nominal harus berupa angka.',
            'formRules.*.max_amount.numeric' => 'Maks. nominal harus berupa angka.',
        ]);

        $hasRangeError = false;
        foreach ($this->formRules as $idx => $row) {
            $min = ($row['min_amount'] !== null && $row['min_amount'] !== '') ? (float) $row['min_amount'] : 0.0;
            $max = ($row['max_amount'] !== null && $row['max_amount'] !== '') ? (float) $row['max_amount'] : null;

            if ($max !== null && $max < $min) {
                $this->addError("formRules.{$idx}.max_amount", 'Maks. nominal harus ≥ Min. nominal.');
                $hasRangeError = true;
            }
        }

        if ($hasRangeError) {
            return;
        }

        DB::transaction(function () use ($targetModule, $targetBuId) {
            ApprovalRule::where('module', $targetModule)
                ->when(
                    $targetBuId !== null,
                    fn ($q) => $q->where('business_unit_id', $targetBuId),
                    fn ($q) => $q->whereNull('business_unit_id')
                )
                ->delete();

            foreach (array_values($this->formRules) as $idx => $row) {
                $min = ($row['min_amount'] !== null && $row['min_amount'] !== '') ? (float) $row['min_amount'] : 0.0;
                $max = ($row['max_amount'] !== null && $row['max_amount'] !== '') ? (float) $row['max_amount'] : null;

                ApprovalRule::create([
                    'business_unit_id' => $targetBuId,
                    'branch_id'        => !empty($row['branch_id']) ? (int) $row['branch_id'] : null,
                    'module'           => $targetModule,
                    'level'            => $idx + 1,
                    'role_id'          => (int) $row['role_id'],
                    'min_amount'       => $min,
                    'max_amount'       => $max,
                ]);
            }
        });

        $this->closeModal();
        $this->dispatch(
            'toast',
            title: 'Berhasil',
            message: 'Aturan persetujuan untuk "' . $this->moduleLabel($targetModule) . '" berhasil disimpan.',
            type: 'success'
        );
    }

    public function deleteRuleGroup(string $module, ?int $buId = null): void
    {
        $deleted = ApprovalRule::where('module', $module)
            ->when(
                $buId !== null,
                fn ($q) => $q->where('business_unit_id', $buId),
                fn ($q) => $q->whereNull('business_unit_id')
            )
            ->delete();

        if ($deleted > 0) {
            $this->dispatch(
                'toast',
                title: 'Aturan Dihapus',
                message: "Seluruh level aturan untuk modul \"{$this->moduleLabel($module)}\" telah dihapus.",
                type: 'success'
            );
        }
    }

    public function render()
    {
        $allRules = ApprovalRule::with(['role', 'businessUnit', 'branch'])
            ->orderBy('module')
            ->orderByRaw('CASE WHEN business_unit_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('business_unit_id')
            ->orderBy('level')
            ->get();

        // Kelompokkan per (module + scope BU)
        $grouped = [];
        $configuredModuleSet = [];

        foreach ($allRules as $rule) {
            $configuredModuleSet[$rule->module] = true;
            $scopeKey = $rule->business_unit_id ? (string) $rule->business_unit_id : 'global';
            $groupKey = $rule->module . '|' . $scopeKey;

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'key'                => $groupKey,
                    'module'             => $rule->module,
                    'module_label'       => $this->moduleLabel($rule->module),
                    'is_custom'          => !array_key_exists($rule->module, $this->builtInModules),
                    'business_unit_id'   => $rule->business_unit_id ? (int) $rule->business_unit_id : null,
                    'business_unit_name' => $rule->businessUnit?->name,
                    'levels'             => [],
                ];
            }

            $grouped[$groupKey]['levels'][] = [
                'id'          => $rule->id,
                'level'       => (int) $rule->level,
                'role_name'   => $rule->role?->name ?? 'Role #' . $rule->role_id,
                'branch_name' => $rule->branch?->name,
                'min_amount'  => (float) ($rule->min_amount ?? 0),
                'max_amount'  => $rule->max_amount !== null ? (float) $rule->max_amount : null,
            ];
        }

        $allGroups = array_values($grouped);

        // Terapkan filter cakupan & pencarian
        $searchTerm = mb_strtolower(trim($this->search));
        $filteredGroups = array_values(array_filter($allGroups, function (array $g) use ($searchTerm) {
            if ($this->filterScope === 'global' && $g['business_unit_id'] !== null) {
                return false;
            }
            if (str_starts_with($this->filterScope, 'bu:')) {
                $filterBuId = (int) substr($this->filterScope, 3);
                if ((int) ($g['business_unit_id'] ?? 0) !== $filterBuId) {
                    return false;
                }
            }

            if ($searchTerm !== '') {
                $roleNames = implode(' ', array_column($g['levels'], 'role_name'));
                $haystack = mb_strtolower(implode(' ', [
                    $g['module'],
                    $g['module_label'],
                    $g['business_unit_name'] ?? 'global default',
                    $roleNames,
                ]));
                if (!str_contains($haystack, $searchTerm)) {
                    return false;
                }
            }

            return true;
        }));

        $unconfiguredModules = [];
        foreach ($this->builtInModules as $code => $label) {
            if (!isset($configuredModuleSet[$code])) {
                $unconfiguredModules[$code] = $label;
            }
        }

        $formBuId = $this->resolvedTargetBuId();
        $hasBranchBuCol = Schema::hasColumn('branches', 'business_unit_id');
        $availableBranches = Branch::query()
            ->when($formBuId && $hasBranchBuCol, function ($q) use ($formBuId) {
                $q->where(function ($sq) use ($formBuId) {
                    $sq->where('business_unit_id', $formBuId)
                        ->orWhereNull('business_unit_id');
                });
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.admin.settings.approval-rule.index', [
            'ruleGroups'          => $filteredGroups,
            'unconfiguredModules' => $unconfiguredModules,
            'moduleOptions'       => $this->allModuleOptions(),
            'availableBranches'   => $availableBranches,
            'stats'               => [
                'totalGroups'            => count($allGroups),
                'totalLevels'            => $allRules->count(),
                'configuredModulesCount' => count(array_intersect_key($this->builtInModules, $configuredModuleSet)),
                'totalKnownModulesCount' => count($this->builtInModules),
            ],
        ])->layout($this->workspaceLayout(), ['title' => 'Aturan Persetujuan']);
    }
}
