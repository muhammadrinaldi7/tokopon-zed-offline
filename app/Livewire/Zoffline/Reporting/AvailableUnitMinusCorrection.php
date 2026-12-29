<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Exports\AvailableUnitMinusExport;
use App\Imports\AvailableUnitMinusImport;
use App\Livewire\Concerns\ResolvesWorkspaceLayout;
use App\Models\BusinessUnit;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\SellPhoneMinusDescLog;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class AvailableUnitMinusCorrection extends Component
{
    use ResolvesWorkspaceLayout, WithPagination, WithFileUploads;

    // Filters
    public string $search = '';
    public string $filterBuId = '';
    public string $filterWarehouseId = '';
    public string $filterStartDate = '';
    public string $filterEndDate = '';
    public string $filterMinusStatus = ''; // '' | 'filled' | 'empty' | 'edited'

    // Modal Edit Catatan Minus & Riwayat
    public bool $showEditModal = false;
    public ?int $editingSellPhoneId = null;
    public string $editMinusDesc = '';
    public string $editNotes = '';

    // Modal Import Excel
    public bool $showImportModal = false;
    public $importFile = null;
    public string $importNotes = '';
    public ?array $importSummary = null;

    protected bool $hasLogTable = false;

    public function boot(): void
    {
        $this->hasLogTable = Schema::hasTable('sell_phone_minus_desc_logs');
    }

    public function mount(): void
    {
        if (!$this->canAccess()) {
            abort(403, 'Hanya Admin atau Superadmin yang dapat mengakses halaman ini.');
        }

        if (!$this->isSuperadmin()) {
            $buId = $this->resolveEffectiveBuId();
            $this->filterBuId = $buId ? (string) $buId : '';
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterBuId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterBuId(): void
    {
        if (!$this->isSuperadmin()) {
            $buId = $this->resolveEffectiveBuId();
            $this->filterBuId = $buId ? (string) $buId : '';
            return;
        }

        $this->filterWarehouseId = '';
        $this->resetPage();
    }

    public function updatingFilterWarehouseId(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStartDate(): void
    {
        $this->resetPage();
    }

    public function updatingFilterEndDate(): void
    {
        $this->resetPage();
    }

    public function updatingFilterMinusStatus(): void
    {
        $this->resetPage();
    }

    public function setMinusStatusFilter(string $status): void
    {
        $allowed = ['', 'filled', 'empty', 'edited'];
        $this->filterMinusStatus = in_array($status, $allowed, true) ? $status : '';
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->filterWarehouseId = '';
        $this->filterStartDate = '';
        $this->filterEndDate = '';
        $this->filterMinusStatus = '';

        if ($this->isSuperadmin()) {
            $this->filterBuId = '';
        }

        $this->resetPage();
    }

    public function back()
    {
        return $this->redirectRoute($this->reportingHubRouteName(), navigate: true);
    }

    protected function canAccess(): bool
    {
        $user = Auth::user();
        return (bool) ($user && $user->hasRole(['admin', 'superadmin']));
    }

    protected function isSuperadmin(): bool
    {
        return (bool) Auth::user()?->hasRole('superadmin');
    }

    protected function resolveEffectiveBuId(): ?int
    {
        if ($this->isSuperadmin()) {
            return $this->filterBuId !== '' && ctype_digit((string) $this->filterBuId)
                ? (int) $this->filterBuId
                : null;
        }

        $user = Auth::user();
        $activeBuId = $user?->getActiveBusinessUnitId();
        return $activeBuId ? (int) $activeBuId : null;
    }

    protected function buildBaseQuery(bool $applyMinusStatusFilter = true): Builder
    {
        $latestCompletedSub = DB::table('sell_phones')
            ->selectRaw('MAX(id) as max_id')
            ->where('status', 'COMPLETED')
            ->whereNotNull('imei')
            ->where('imei', '!=', '')
            ->groupBy('imei');

        $query = SellPhone::query()
            ->select([
                'sell_phones.*',
                'psn.id as sn_id',
                'psn.item_no as sn_item_no',
                'psn.warehouse_id as sn_warehouse_id',
                'psn.receipt_date as sn_receipt_date',
                'psn.hpp as sn_hpp',
                'psn.status as sn_status',
                'w.name as sn_warehouse_name',
            ])
            ->joinSub($latestCompletedSub, 'latest_sp', function ($join) {
                $join->on('sell_phones.id', '=', 'latest_sp.max_id');
            })
            ->join('product_serial_numbers as psn', function ($join) {
                $join->on('psn.serial_number', '=', 'sell_phones.imei')
                    ->where('psn.status', '=', 'Available');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'psn.warehouse_id');

        $effectiveBuId = $this->resolveEffectiveBuId();
        if ($effectiveBuId !== null) {
            $query->where('sell_phones.business_unit_id', $effectiveBuId);
        }

        if ($this->filterWarehouseId !== '' && ctype_digit((string) $this->filterWarehouseId)) {
            $query->where('psn.warehouse_id', (int) $this->filterWarehouseId);
        }

        if ($this->filterStartDate !== '') {
            try {
                $start = Carbon::parse($this->filterStartDate)->startOfDay();
                $query->where('sell_phones.created_at', '>=', $start);
            } catch (\Throwable $e) {
                // Abaikan format tanggal tidak valid
            }
        }

        if ($this->filterEndDate !== '') {
            try {
                $end = Carbon::parse($this->filterEndDate)->endOfDay();
                $query->where('sell_phones.created_at', '<=', $end);
            } catch (\Throwable $e) {
                // Abaikan format tanggal tidak valid
            }
        }

        $keyword = trim($this->search);
        if ($keyword !== '') {
            $cleanId = trim((string) preg_replace('/^#?SPL-/i', '', $keyword));
            $query->where(function (Builder $q) use ($keyword, $cleanId) {
                $q->where('sell_phones.imei', 'like', '%' . $keyword . '%')
                    ->orWhere('sell_phones.phone_brand', 'like', '%' . $keyword . '%')
                    ->orWhere('sell_phones.phone_model', 'like', '%' . $keyword . '%')
                    ->orWhere('psn.item_no', 'like', '%' . $keyword . '%')
                    ->orWhere('sell_phones.minus_desc', 'like', '%' . $keyword . '%');

                if ($cleanId !== '' && ctype_digit($cleanId)) {
                    $q->orWhere('sell_phones.id', (int) $cleanId);
                }
            });
        }

        if ($applyMinusStatusFilter && $this->filterMinusStatus !== '') {
            if ($this->filterMinusStatus === 'filled') {
                $query->whereNotNull('sell_phones.minus_desc')
                    ->whereRaw("TRIM(sell_phones.minus_desc) != ''");
            } elseif ($this->filterMinusStatus === 'empty') {
                $query->where(function (Builder $q) {
                    $q->whereNull('sell_phones.minus_desc')
                        ->orWhereRaw("TRIM(sell_phones.minus_desc) = ''");
                });
            } elseif ($this->filterMinusStatus === 'edited') {
                if ($this->hasLogTable) {
                    $query->whereHas('minusDescLogs');
                } else {
                    $query->whereRaw('1 = 0');
                }
            }
        }

        return $query;
    }

    #[Computed]
    public function editingUnit(): ?SellPhone
    {
        if (!$this->editingSellPhoneId) {
            return null;
        }

        $relations = ['businessUnit', 'branch', 'productAccurate', 'inventoryStatus.warehouse'];
        if ($this->hasLogTable) {
            $relations[] = 'minusDescLogs.changedBy';
        }

        return SellPhone::with($relations)->find($this->editingSellPhoneId);
    }

    protected function validateEditableTarget(int $sellPhoneId): array
    {
        $sp = SellPhone::find($sellPhoneId);
        if (!$sp) {
            return [null, 'Data pembelian tidak ditemukan.'];
        }

        if (!$this->isSuperadmin()) {
            $activeBuId = $this->resolveEffectiveBuId();
            if ($activeBuId === null || (int) $sp->business_unit_id !== $activeBuId) {
                return [null, 'Anda tidak memiliki akses untuk mengubah unit dari Unit Bisnis lain.'];
            }
        }

        if ($sp->status !== 'COMPLETED') {
            return [null, 'Hanya transaksi berstatus COMPLETED yang dapat dikoreksi catatan minusnya.'];
        }

        $imei = trim((string) ($sp->imei ?? ''));
        if ($imei === '') {
            return [null, 'Transaksi ini tidak memiliki nomor IMEI.'];
        }

        $isAvailable = ProductSerialNumber::where('serial_number', $imei)
            ->where('status', 'Available')
            ->exists();

        if (!$isAvailable) {
            return [null, 'Unit dengan IMEI ini sudah tidak berstatus Available.'];
        }

        $latestId = (int) SellPhone::where('status', 'COMPLETED')
            ->where('imei', $imei)
            ->max('id');

        if ((int) $sp->id !== $latestId) {
            return [null, "Data ini bukan transaksi COMPLETED terbaru untuk IMEI {$imei}. Silakan edit #SPL-{$latestId}."];
        }

        return [$sp, null];
    }

    public function openEditModal(int $sellPhoneId): void
    {
        if (!$this->canAccess()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Hanya Admin atau Superadmin yang dapat mengedit catatan minus.', type: 'error');
            return;
        }

        [$sp, $error] = $this->validateEditableTarget($sellPhoneId);
        if ($error !== null || !$sp) {
            $this->dispatch('toast', title: 'Tidak Diizinkan', message: $error ?? 'Data tidak valid.', type: 'error');
            return;
        }

        $this->editingSellPhoneId = (int) $sp->id;
        $this->editMinusDesc = (string) ($sp->minus_desc ?? '');
        $this->editNotes = '';
        $this->resetValidation(['editMinusDesc', 'editNotes']);
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingSellPhoneId = null;
        $this->editMinusDesc = '';
        $this->editNotes = '';
        $this->resetValidation(['editMinusDesc', 'editNotes']);
    }

    public function saveMinusDesc(): void
    {
        if (!$this->canAccess()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Hanya Admin atau Superadmin yang dapat mengedit catatan minus.', type: 'error');
            return;
        }

        if (!$this->editingSellPhoneId) {
            $this->dispatch('toast', title: 'Error', message: 'Unit yang akan diedit tidak ditemukan.', type: 'error');
            return;
        }

        [$sp, $error] = $this->validateEditableTarget($this->editingSellPhoneId);
        if ($error !== null || !$sp) {
            $this->dispatch('toast', title: 'Tidak Diizinkan', message: $error ?? 'Data tidak valid.', type: 'error');
            return;
        }

        $this->validate([
            'editMinusDesc' => 'nullable|string|max:5000',
            'editNotes' => 'nullable|string|max:500',
        ], [
            'editMinusDesc.max' => 'Catatan minus maksimal 5000 karakter.',
            'editNotes.max' => 'Catatan perubahan maksimal 500 karakter.',
        ]);

        $previousNorm = $this->normalizeMinusDesc($sp->minus_desc);
        $newNorm = $this->normalizeMinusDesc($this->editMinusDesc);

        if ($previousNorm === $newNorm) {
            $this->dispatch('toast', title: 'Perhatian', message: 'Catatan minus tidak berubah.', type: 'warning');
            return;
        }

        $notes = trim($this->editNotes) !== '' ? trim($this->editNotes) : null;
        $actorName = Auth::user()?->name ?? 'Sistem';

        try {
            DB::beginTransaction();

            $sp->update([
                'minus_desc' => $newNorm,
            ]);

            if ($this->hasLogTable) {
                SellPhoneMinusDescLog::create([
                    'sell_phone_id' => $sp->id,
                    'imei' => $sp->imei,
                    'previous_minus_desc' => $previousNorm,
                    'new_minus_desc' => $newNorm,
                    'changed_by' => Auth::id(),
                    'source' => 'UI',
                    'notes' => $notes,
                ]);
            }

            Log::channel('sell_phone')->info("Catatan minus_desc #SPL-{$sp->id} (IMEI: {$sp->imei}) diperbarui oleh {$actorName} via UI. Catatan: " . ($notes ?? '-'));

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::channel('sell_phone')->error("Gagal mengubah minus_desc #SPL-{$sp->id}: " . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal menyimpan catatan minus: ' . $e->getMessage(), type: 'error');
            return;
        }

        unset($this->editingUnit);
        $this->closeEditModal();
        $this->dispatch('toast', title: 'Berhasil', message: "Catatan minus untuk #SPL-{$sp->id} berhasil diperbarui.", type: 'success');
    }

    public function exportExcel()
    {
        if (!$this->canAccess()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Hanya Admin atau Superadmin yang dapat mengekspor data.', type: 'error');
            return null;
        }

        $items = $this->buildBaseQuery()
            ->with(['businessUnit', 'productAccurate'])
            ->orderByDesc('sell_phones.id')
            ->get();

        $rows = [];
        foreach ($items as $sp) {
            $sku = $sp->sn_item_no ?: ($sp->productAccurate?->item_no ?? '-');
            $rows[] = [
                (int) $sp->id,
                (int) ($sp->sn_id ?? 0),
                (string) ($sp->imei ?? ''),
                (string) ($sp->businessUnit?->name ?? ($sp->businessUnit?->code ?? '-')),
                (string) ($sp->sn_warehouse_name ?? 'Tanpa Gudang'),
                $sp->created_at ? $sp->created_at->format('Y-m-d') : '-',
                (string) $sku,
                (string) ($sp->phone_brand ?? '-'),
                (string) ($sp->phone_model ?? ($sp->productAccurate?->name ?? '-')),
                (int) round((float) ($sp->appraised_value ?? 0)),
                (string) ($sp->minus_desc ?? ''),
            ];
        }

        $filename = 'koreksi_minus_unit_available_' . date('Ymd_His') . '.xlsx';
        return Excel::download(new AvailableUnitMinusExport($rows), $filename);
    }

    public function openImportModal(): void
    {
        if (!$this->canAccess()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Hanya Admin atau Superadmin yang dapat mengimpor data.', type: 'error');
            return;
        }

        $this->importFile = null;
        $this->importNotes = '';
        $this->importSummary = null;
        $this->resetValidation(['importFile', 'importNotes']);
        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        $this->showImportModal = false;
        $this->importFile = null;
        $this->importNotes = '';
        $this->resetValidation(['importFile', 'importNotes']);
    }

    public function importExcel(): void
    {
        if (!$this->canAccess()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Hanya Admin atau Superadmin yang dapat mengimpor data.', type: 'error');
            return;
        }

        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'importNotes' => 'nullable|string|max:500',
        ], [
            'importFile.required' => 'Pilih file Excel atau CSV terlebih dahulu.',
            'importFile.mimes' => 'Format file harus .xlsx, .xls, atau .csv.',
            'importFile.max' => 'Ukuran file maksimal 10MB.',
            'importNotes.max' => 'Catatan batch maksimal 500 karakter.',
        ]);

        @set_time_limit(180);

        $scopedBuId = $this->isSuperadmin() ? null : $this->resolveEffectiveBuId();
        $importer = new AvailableUnitMinusImport(
            $scopedBuId,
            (int) (Auth::id() ?? 0),
            trim($this->importNotes) !== '' ? trim($this->importNotes) : null
        );

        try {
            Excel::import($importer, $this->importFile);
        } catch (\Throwable $e) {
            Log::channel('sell_phone')->error('Import Koreksi Minus Desc gagal: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Import Gagal', message: 'Gagal membaca file Excel: ' . $e->getMessage(), type: 'error');
            return;
        }

        $this->importSummary = [
            'updated' => $importer->updatedCount,
            'unchanged' => $importer->unchangedCount,
            'skipped' => $importer->skippedCount,
            'errors' => $importer->errorCount,
            'messages' => $importer->messages,
        ];

        $this->importFile = null;
        $this->resetPage();

        if ($importer->updatedCount > 0 && $importer->errorCount === 0) {
            $this->dispatch('toast', title: 'Import Selesai', message: "{$importer->updatedCount} catatan minus berhasil diperbarui.", type: 'success');
        } elseif ($importer->updatedCount > 0) {
            $this->dispatch('toast', title: 'Import Selesai dengan Catatan', message: "{$importer->updatedCount} diperbarui, {$importer->errorCount} baris gagal. Lihat ringkasan di modal.", type: 'warning');
        } elseif ($importer->errorCount > 0) {
            $this->dispatch('toast', title: 'Tidak Ada Data Diperbarui', message: "{$importer->errorCount} baris gagal diproses. Lihat rincian di modal.", type: 'error');
        } else {
            $this->dispatch('toast', title: 'Tidak Ada Perubahan', message: "Tidak ada catatan minus baru yang berubah ({$importer->unchangedCount} sama, {$importer->skippedCount} dilewati).", type: 'info');
        }
    }

    protected function normalizeMinusDesc(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
        return $normalized === '' ? null : $normalized;
    }

    public function render()
    {
        $isSuperadmin = $this->isSuperadmin();
        $effectiveBuId = $this->resolveEffectiveBuId();

        // KPI counts dihitung sebelum filter status catatan agar tetap informatif
        $kpiBase = $this->buildBaseQuery(false);
        $stats = [
            'total_available' => (clone $kpiBase)->count('sell_phones.id'),
            'empty_count' => (clone $kpiBase)->where(function (Builder $q) {
                $q->whereNull('sell_phones.minus_desc')
                    ->orWhereRaw("TRIM(sell_phones.minus_desc) = ''");
            })->count('sell_phones.id'),
            'edited_count' => $this->hasLogTable
                ? (clone $kpiBase)->whereHas('minusDescLogs')->count('sell_phones.id')
                : 0,
        ];

        $unitsQuery = $this->buildBaseQuery(true)
            ->with(['businessUnit', 'branch', 'productAccurate']);

        if ($this->hasLogTable) {
            $unitsQuery->withCount('minusDescLogs');
        }

        $units = $unitsQuery
            ->orderByDesc('sell_phones.id')
            ->paginate(20);

        $businessUnits = $isSuperadmin
            ? BusinessUnit::where('is_active', true)->orderBy('name')->get()
            : collect();

        $activeBuModel = (!$isSuperadmin && $effectiveBuId)
            ? BusinessUnit::find($effectiveBuId)
            : null;

        $warehouses = Warehouse::query()
            ->when($effectiveBuId !== null, fn ($q) => $q->where('business_unit_id', $effectiveBuId))
            ->orderBy('name')
            ->get();

        return view('livewire.zoffline.reporting.available-unit-minus-correction', [
            'units' => $units,
            'stats' => $stats,
            'isSuperadmin' => $isSuperadmin,
            'businessUnits' => $businessUnits,
            'activeBuModel' => $activeBuModel,
            'warehouses' => $warehouses,
        ])->layout($this->workspaceLayout(), ['title' => 'Koreksi Catatan Minus Unit Available']);
    }
}
