<?php

namespace App\Livewire\Admin\Finance;

use App\Exports\BrandCapitalSettingsTemplateExport;
use App\Imports\BrandCapitalSettingsImport;
use App\Models\BrandCapitalGroup;
use App\Models\BrandCapitalOpeningBalance;
use App\Models\BusinessUnit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;

#[Layout('layouts.admin', ['title' => 'Setting Margin & Saldo Bank Merek'])]
class BrandCapitalSettings extends Component
{
    use WithFileUploads;

    public int $businessUnitId = 1;
    public string $proyek = 'SJU';

    /** @var array<int, string|float> */
    public array $margins = [];

    public string $initialDate = '';
    /** @var array<int, string|float> */
    public array $initialBalances = [];
    public string $initialNotes = 'Saldo Awal Pertama Kali';

    public $importFile = null;

    // Superadmin correction form
    public string $correctionGroupId = '';
    public string $correctionDate = '';
    public string $correctionAmount = '';
    public string $correctionNotes = 'Koreksi Saldo Bank';

    public ?string $flashMessage = null;
    public string $flashType = 'success';
    public array $importDetails = [];

    public function mount(): void
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('superadmin')) {
            abort(403, 'Hanya Superadmin yang dapat mengakses pengaturan Margin & Saldo Merek.');
        }

        $syihab = BusinessUnit::where('code', 'syihab')->first();
        $this->businessUnitId = $syihab?->id ?? 1;
        $this->initialDate = now()->toDateString();
        $this->correctionDate = now()->toDateString();

        $this->loadFormData();
    }

    public function isSuperadmin(): bool
    {
        return (bool) Auth::user()?->hasRole('superadmin');
    }

    public function setProyek(string $proyek): void
    {
        $proyekUpper = strtoupper(trim($proyek));
        if (!in_array($proyekUpper, ['SJU', 'SAB'], true)) {
            return;
        }

        $this->proyek = $proyekUpper;
        $this->correctionGroupId = '';
        $this->importFile = null;
        $this->importDetails = [];
        $this->flashMessage = null;
        $this->loadFormData();
    }

    protected function loadFormData(): void
    {
        $groups = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('proyek', $this->proyek)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $latestBalances = BrandCapitalOpeningBalance::where('business_unit_id', $this->businessUnitId)
            ->orderByDesc('effective_date')
            ->get()
            ->groupBy('brand_group_id')
            ->map(fn ($list) => $list->first());

        $this->margins = [];
        $this->initialBalances = [];

        foreach ($groups as $g) {
            $this->margins[$g->id] = (string) ((float) $g->margin_split_percentage);
            $existing = $latestBalances->get($g->id);
            $this->initialBalances[$g->id] = $existing ? (string) ((int) round((float) $existing->opening_balance)) : '0';
        }
    }

    public function saveMargins(): void
    {
        if (!$this->isSuperadmin()) {
            abort(403);
        }

        $groups = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('proyek', $this->proyek)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $updated = 0;
        foreach ($this->margins as $groupId => $rawPct) {
            $group = $groups->get((int) $groupId);
            if (!$group || $group->isGrossMarginMode()) {
                continue;
            }
            $pct = max(0.0, min(100.0, (float) str_replace(',', '.', (string) $rawPct)));
            $group->update(['margin_split_percentage' => round($pct, 2)]);
            $updated++;
        }

        $this->loadFormData();
        $this->flashType = 'success';
        $this->flashMessage = "Persentase pemisahan margin untuk {$updated} merek berhasil disimpan.";
    }

    public function saveInitialBalances(): void
    {
        if (!$this->isSuperadmin()) {
            abort(403);
        }

        $this->validate([
            'initialDate' => 'required|date',
        ]);

        $isSuperadmin = $this->isSuperadmin();
        $saved = 0;
        $skipped = [];

        $groups = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('proyek', $this->proyek)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        foreach ($this->initialBalances as $groupId => $rawAmount) {
            $group = $groups->get((int) $groupId);
            if (!$group) {
                continue;
            }

            $amount = (float) preg_replace('/[^0-9.-]/', '', (string) $rawAmount);

            $hasExisting = BrandCapitalOpeningBalance::where('business_unit_id', $this->businessUnitId)
                ->where('brand_group_id', $group->id)
                ->exists();

            if ($hasExisting && !$isSuperadmin) {
                $skipped[] = $group->name;
                continue;
            }

            $existingOnDate = BrandCapitalOpeningBalance::where('business_unit_id', $this->businessUnitId)
                ->where('brand_group_id', $group->id)
                ->whereDate('effective_date', $this->initialDate)
                ->first();

            BrandCapitalOpeningBalance::updateOrCreate(
                [
                    'business_unit_id' => $this->businessUnitId,
                    'brand_group_id' => $group->id,
                    'effective_date' => $this->initialDate,
                ],
                [
                    'opening_balance' => $amount,
                    'is_correction' => $existingOnDate ? $existingOnDate->is_correction : ($hasExisting ? true : false),
                    'notes' => trim($this->initialNotes) ?: 'Saldo Awal Pertama Kali',
                    'created_by' => Auth::id(),
                ]
            );
            $saved++;
        }

        $this->loadFormData();
        $this->importDetails = [];

        if (!empty($skipped)) {
            $this->flashType = 'warning';
            $this->flashMessage = "Saldo awal disimpan untuk {$saved} merek. Dilewati (sudah pernah diset, hanya Superadmin yang bisa koreksi): " . implode(', ', $skipped);
        } else {
            $this->flashType = 'success';
            $this->flashMessage = "Saldo bank awal untuk {$saved} merek (tanggal {$this->initialDate}) berhasil disimpan.";
        }
    }

    public function saveCorrection(): void
    {
        if (!$this->isSuperadmin()) {
            $this->flashType = 'error';
            $this->flashMessage = 'Hanya Superadmin yang diperbolehkan melakukan koreksi Saldo Bank Awal.';
            return;
        }

        $this->validate([
            'correctionGroupId' => 'required|integer',
            'correctionDate' => 'required|date',
            'correctionAmount' => 'required',
        ]);

        $group = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('id', (int) $this->correctionGroupId)
            ->first();

        if (!$group) {
            return;
        }

        $amount = (float) preg_replace('/[^0-9.-]/', '', (string) $this->correctionAmount);

        BrandCapitalOpeningBalance::updateOrCreate(
            [
                'business_unit_id' => $this->businessUnitId,
                'brand_group_id' => $group->id,
                'effective_date' => $this->correctionDate,
            ],
            [
                'opening_balance' => $amount,
                'is_correction' => true,
                'notes' => trim($this->correctionNotes) ?: 'Koreksi Saldo Bank',
                'created_by' => Auth::id(),
            ]
        );

        $this->correctionAmount = '';
        $this->loadFormData();
        $this->flashType = 'success';
        $this->flashMessage = "Koreksi saldo bank {$group->name} per {$this->correctionDate} berhasil disimpan.";
    }

    public function deleteCorrection(int $id): void
    {
        if (!$this->isSuperadmin()) {
            return;
        }

        BrandCapitalOpeningBalance::where('business_unit_id', $this->businessUnitId)
            ->where('id', $id)
            ->delete();

        $this->loadFormData();
        $this->flashType = 'success';
        $this->flashMessage = 'Entri saldo bank awal/koreksi berhasil dihapus.';
    }

    public function downloadTemplate()
    {
        if (!$this->isSuperadmin()) {
            abort(403);
        }

        $proyekSlug = strtolower($this->proyek);

        return Excel::download(
            new BrandCapitalSettingsTemplateExport($this->businessUnitId, $this->proyek),
            "template_setting_margin_saldo_merek_{$proyekSlug}.xlsx"
        );
    }

    public function importExcel(): void
    {
        if (!$this->isSuperadmin()) {
            abort(403);
        }

        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        try {
            $importer = new BrandCapitalSettingsImport();
            $sheets = Excel::toArray($importer, $this->importFile);
            $firstSheetRows = $sheets[0] ?? [];

            $result = $importer->process(
                $firstSheetRows,
                $this->businessUnitId,
                $this->proyek,
                $this->isSuperadmin(),
                Auth::id()
            );

            $this->importFile = null;
            $this->loadFormData();

            $this->importDetails = array_merge($result['skipped'], $result['errors']);
            $this->flashType = !empty($result['errors']) ? 'error' : (!empty($result['skipped']) ? 'warning' : 'success');
            $this->flashMessage = sprintf(
                'Import Excel selesai: %d margin merek diperbarui, %d saldo awal disimpan%s.',
                $result['updated_margins'],
                $result['updated_balances'],
                count($this->importDetails) > 0 ? ' (' . count($this->importDetails) . ' catatan)' : ''
            );
        } catch (\Throwable $e) {
            $this->flashType = 'error';
            $this->flashMessage = 'Gagal membaca file Excel: ' . $e->getMessage();
        }
    }

    public function render()
    {
        $groups = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('proyek', $this->proyek)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $groupIds = $groups->pluck('id')->all();

        $balanceCounts = !empty($groupIds)
            ? BrandCapitalOpeningBalance::where('business_unit_id', $this->businessUnitId)
                ->whereIn('brand_group_id', $groupIds)
                ->selectRaw('brand_group_id, COUNT(*) as cnt')
                ->groupBy('brand_group_id')
                ->pluck('cnt', 'brand_group_id')
            : collect();

        $historyBalances = !empty($groupIds)
            ? BrandCapitalOpeningBalance::with(['brandGroup', 'createdBy'])
                ->where('business_unit_id', $this->businessUnitId)
                ->whereIn('brand_group_id', $groupIds)
                ->orderByDesc('effective_date')
                ->orderBy('brand_group_id')
                ->get()
            : collect();

        $allGrossMarginMode = $groups->isNotEmpty() && $groups->every(fn ($g) => $g->isGrossMarginMode());

        return view('livewire.admin.finance.brand-capital-settings', [
            'groups' => $groups,
            'balanceCounts' => $balanceCounts,
            'historyBalances' => $historyBalances,
            'isSuperadmin' => $this->isSuperadmin(),
            'allGrossMarginMode' => $allGrossMarginMode,
        ]);
    }
}
