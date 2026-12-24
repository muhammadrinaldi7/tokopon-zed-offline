<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Exports\BrandCapitalReportExport;
use App\Models\BrandCapitalGroup;
use App\Models\BusinessUnit;
use App\Services\BrandCapitalMapperService;
use App\Services\BrandCapitalReportService;
use App\Services\BrandCapitalSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class BrandCapitalReport extends Component
{
    use ResolvesWorkspaceLayout;

    public string $cutoffDate = '';
    public string $activeTab = 'capital'; // 'capital' | 'cashflow'

    // Target Modal State
    public bool $showTargetModal = false;
    public ?int $editingGroupId = null;
    public string $editingGroupName = '';
    public string $editingTargetAmount = '0';

    // Mapping Modal State
    public bool $showMappingModal = false;
    public ?int $mappingGroupId = null;
    public string $mappingName = '';
    public int $mappingSortOrder = 1;
    public string $mappingBrands = '';
    public string $mappingCategories = '';
    public string $mappingExcludedBrands = '';
    public string $mappingExcludedCategories = '';
    public string $mappingLduKeywords = '';

    // Drill-down Modal State
    public bool $showDrilldownModal = false;
    public string $drilldownTitle = '';
    public string $drilldownMetric = '';
    public array $drilldownItems = [];

    // Status notification
    public ?string $flashMessage = null;
    public string $flashType = 'success';

    protected int $businessUnitId = 1;
    protected string $proyek = 'SJU';

    public function mount(): void
    {
        $syihab = BusinessUnit::where('code', 'syihab')->first();
        $this->businessUnitId = $syihab?->id ?? 1;
        $this->cutoffDate = Carbon::now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['capital', 'cashflow'], true) ? $tab : 'capital';
    }

    public function setCutoffOffset(int $daysAgo): void
    {
        $this->cutoffDate = Carbon::now()->subDays(max(0, $daysAgo))->toDateString();
    }

    public function updatedCutoffDate(): void
    {
        $today = Carbon::now()->toDateString();
        if (empty($this->cutoffDate) || $this->cutoffDate > $today) {
            $this->cutoffDate = $today;
        }
    }

    public function isSuperadmin(): bool
    {
        return (bool) Auth::user()?->hasRole('superadmin');
    }

    public function canManageTarget(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        return $user->hasRole('superadmin') || $user->can('manage-brand-capital-target');
    }

    public function syncAccurate(BrandCapitalSyncService $syncService, bool $force = false): void
    {
        try {
            $stats = $syncService->sync($this->businessUnitId, 'SJU', $this->cutoffDate, $force);
            $errCount = count($stats['errors']);
            $stockSnapMsg = ($stats['non_sn_stock_synced'] ?? 0) > 0
                ? sprintf(', snapshot stok SAB %d SKU', $stats['non_sn_stock_synced'])
                : '';
            $this->flashType = $errCount > 0 ? 'warning' : 'success';
            $this->flashMessage = sprintf(
                'Sinkron Accurate (Cut-Off %s) selesai: %d faktur piutang & %d faktur hutang (%d detail ditarik, %d faktur lunas diperbarui, %d tidak berubah%s%s).',
                Carbon::parse($stats['cutoff_date'])->format('d M Y'),
                $stats['receivable_count'],
                $stats['payable_count'],
                $stats['details_fetched'],
                $stats['settled_updated'],
                $stats['skipped_unchanged'],
                $stockSnapMsg,
                $errCount > 0 ? ", {$errCount} error" : ''
            );
        } catch (\Throwable $e) {
            $this->flashType = 'error';
            $this->flashMessage = 'Gagal sinkron Accurate: ' . $e->getMessage();
        }
    }

    public function openTargetModal(int $groupId): void
    {
        if (!$this->canManageTarget()) {
            $this->flashType = 'error';
            $this->flashMessage = 'Anda tidak memiliki izin (manage-brand-capital-target) untuk mengubah Target.';
            return;
        }

        $group = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('id', $groupId)
            ->first();

        if (!$group) {
            return;
        }

        $amountInt = (int) round((float) $group->target_amount);
        $this->editingGroupId = $group->id;
        $this->editingGroupName = $group->name;
        $this->editingTargetAmount = $amountInt > 0 ? number_format($amountInt, 0, ',', '.') : '0';
        $this->showTargetModal = true;
    }

    public function saveTarget(): void
    {
        if (!$this->canManageTarget()) {
            $this->showTargetModal = false;
            return;
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', (string) $this->editingTargetAmount);
        $cleanNumeric = $digitsOnly !== '' ? (float) $digitsOnly : 0.0;

        $group = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('id', $this->editingGroupId)
            ->first();

        if ($group) {
            $group->update([
                'target_amount' => max(0, $cleanNumeric),
                'target_updated_by' => Auth::id(),
                'target_updated_at' => now(),
            ]);

            $this->flashType = 'success';
            $this->flashMessage = "Target modal {$group->name} berhasil disimpan: Rp " . number_format($cleanNumeric, 0, ',', '.');
        }

        $this->showTargetModal = false;
    }

    public function openMappingModal(?int $groupId = null): void
    {
        if (!$this->isSuperadmin()) {
            $this->flashType = 'error';
            $this->flashMessage = 'Hanya Superadmin yang diperbolehkan mengubah mapping merek.';
            return;
        }

        if ($groupId) {
            $group = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
                ->where('id', $groupId)
                ->first();

            if (!$group) {
                return;
            }

            $rules = $group->rules ?? [];
            $this->mappingGroupId = $group->id;
            $this->mappingName = $group->name;
            $this->mappingSortOrder = (int) $group->sort_order;
            $this->mappingBrands = implode(', ', $rules['brands'] ?? []);
            $this->mappingCategories = implode(', ', $rules['categories'] ?? []);
            $this->mappingExcludedBrands = implode(', ', $rules['excluded_brands'] ?? []);
            $this->mappingExcludedCategories = implode(', ', $rules['excluded_categories'] ?? []);
            $this->mappingLduKeywords = implode(', ', $rules['ldu_keywords'] ?? []);
        } else {
            $maxOrder = (int) BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
                ->where('proyek', $this->proyek)
                ->max('sort_order');

            $this->mappingGroupId = null;
            $this->mappingName = '';
            $this->mappingSortOrder = $maxOrder + 1;
            $this->mappingBrands = '';
            $this->mappingCategories = '';
            $this->mappingExcludedBrands = '';
            $this->mappingExcludedCategories = '';
            $this->mappingLduKeywords = '';
        }

        $this->showMappingModal = true;
    }

    public function saveMapping(BrandCapitalMapperService $mapperService): void
    {
        if (!$this->isSuperadmin()) {
            $this->showMappingModal = false;
            return;
        }

        $this->validate([
            'mappingName' => 'required|string|max:100',
            'mappingSortOrder' => 'required|integer|min:0',
        ]);

        $parseList = fn (string $raw): array => array_values(array_filter(array_map(
            fn ($v) => strtoupper(trim($v)),
            explode(',', $raw)
        )));

        $rules = [
            'brands' => $parseList($this->mappingBrands),
            'categories' => $parseList($this->mappingCategories),
            'excluded_brands' => $parseList($this->mappingExcludedBrands),
            'excluded_categories' => $parseList($this->mappingExcludedCategories),
            'ldu_keywords' => $parseList($this->mappingLduKeywords),
        ];

        $name = strtoupper(trim($this->mappingName));
        $targetProyek = $this->proyek;

        if ($this->mappingGroupId) {
            $group = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
                ->where('id', $this->mappingGroupId)
                ->first();

            if ($group) {
                $targetProyek = $group->proyek ?: $this->proyek;
                if (!empty($group->rules['match_all'])) {
                    $rules['match_all'] = true;
                }
                $group->update([
                    'name' => $name,
                    'sort_order' => $this->mappingSortOrder,
                    'rules' => $rules,
                ]);
            }
        } else {
            BrandCapitalGroup::create([
                'business_unit_id' => $this->businessUnitId,
                'proyek' => $targetProyek,
                'name' => $name,
                'sort_order' => $this->mappingSortOrder,
                'rules' => $rules,
                'target_amount' => 0,
                'is_active' => true,
            ]);
        }

        $remapped = $mapperService->remapExistingAccurateItems($this->businessUnitId, $targetProyek);

        $this->showMappingModal = false;
        $this->flashType = 'success';
        $this->flashMessage = "Mapping merek {$name} disimpan ({$remapped} item Accurate di-remap ulang).";
    }

    public function openDrilldown(BrandCapitalReportService $reportService, int $groupId, string $metric): void
    {
        $group = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('id', $groupId)
            ->first();

        if (!$group) {
            return;
        }

        $cutoffLabel = Carbon::parse($this->cutoffDate)->format('d M Y');
        $marginLabel = $group->isGrossMarginMode()
            ? "Penyisih Margin Aktual (Penjualan − HPP) ({$cutoffLabel})"
            : "Penyisih Margin dari Penjualan Bersih ({$cutoffLabel})";

        $metricLabels = [
            'stock' => "STOCK per {$cutoffLabel}",
            'ldu' => "LDU per {$cutoffLabel}",
            'saldo' => "Penjualan Tunai Non-Piutang Setelah MDR ({$cutoffLabel})",
            'penjualan_tunai' => "Penjualan Tunai Non-Piutang Setelah MDR ({$cutoffLabel})",
            'pencairan_piutang' => "Pencairan Piutang Accurate ({$cutoffLabel})",
            'pembayaran_utang' => "Pembayaran Utang Accurate ({$cutoffLabel})",
            'pemisahan_margin' => $marginLabel,
            'piutang' => "PIUTANG Accurate per {$cutoffLabel}",
            'hutang' => "HUTANG Accurate per {$cutoffLabel}",
        ];

        $groupProyek = $group->proyek ?: $this->proyek;
        $this->drilldownMetric = $metric;
        $this->drilldownTitle = $group->name . " ({$groupProyek}) — " . ($metricLabels[$metric] ?? strtoupper($metric));
        $this->drilldownItems = $reportService->getDrilldown(
            $this->businessUnitId,
            $groupProyek,
            $groupId,
            $metric,
            $this->cutoffDate
        );
        $this->showDrilldownModal = true;
    }

    public function exportExcel(BrandCapitalReportService $reportService)
    {
        $sjuReport = $reportService->getReport(
            $this->businessUnitId,
            'SJU',
            $this->cutoffDate
        );

        $sabReport = $reportService->getReport(
            $this->businessUnitId,
            'SAB',
            $this->cutoffDate
        );

        $grand = $reportService->computeCombinedTotals($sjuReport, $sabReport);

        $details = $reportService->getCombinedExportDetails(
            $this->businessUnitId,
            ['SJU', 'SAB'],
            $this->cutoffDate
        );

        $filename = 'laporan_modal_persediaan_merek_sju_sab_cutoff_' . $this->cutoffDate . '.xlsx';

        return Excel::download(
            new BrandCapitalReportExport(
                $sjuReport['rows'],
                $sjuReport['totals'],
                "Cut-Off {$this->cutoffDate}",
                $sjuReport['cashflow_rows'] ?? [],
                $sjuReport['cashflow_totals'] ?? [],
                $details,
                $sabReport['rows'],
                $sabReport['totals'],
                $sabReport['cashflow_rows'] ?? [],
                $sabReport['cashflow_totals'] ?? [],
                $grand['totals'],
                $grand['cashflow_totals']
            ),
            $filename
        );
    }

    public function render(BrandCapitalReportService $reportService)
    {
        $sjuReport = $reportService->getReport(
            $this->businessUnitId,
            'SJU',
            $this->cutoffDate
        );

        $sabReport = $reportService->getReport(
            $this->businessUnitId,
            'SAB',
            $this->cutoffDate
        );

        $grand = $reportService->computeCombinedTotals($sjuReport, $sabReport);

        return view('livewire.zoffline.reporting.brand-capital-report', [
            'report' => $sjuReport,
            'sabReport' => $sabReport,
            'grand' => $grand,
            'needsHistoricalSync' => ($sjuReport['needs_historical_sync'] ?? false) || ($sabReport['needs_historical_sync'] ?? false),
            'canManageTarget' => $this->canManageTarget(),
            'isSuperadmin' => $this->isSuperadmin(),
        ])->layout($this->workspaceLayout(), ['title' => 'Modal & Persediaan Merek']);
    }
}
