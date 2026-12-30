<?php

namespace App\Livewire\Zoffline\Warehouse;

use App\Exports\SecondUnitPricingExport;
use App\Http\Controllers\ApprovalController;
use App\Imports\SecondUnitPricingImport;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\DeviceInspection;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApprovalService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

#[Layout('layouts.z', ['title' => 'Kontrol Harga Unit (IMEI)'])]
class SecondUnitPricing extends Component
{
    use WithPagination;
    use WithFileUploads;

    public string $search = '';
    public string $scanImei = '';
    public string $filterTab = 'unpriced'; // unpriced | priced | aging | all
    public string $filterWarehouseId = '';
    public string $filterBrand = '';
    public string $filterProyek = '';
    public string $filterPrintStatus = ''; // '' | unprinted | printed
    public ?int $selectedBuId = null;

    // Modal Set / Edit Harga Jual Per-IMEI
    public bool $showPriceModal = false;
    public ?int $editingSnId = null;
    public string $editingSnNumber = '';
    public string $editingProductName = '';
    public string $editingSku = '';
    public string $editingWarehouseName = '';
    public float $editingHpp = 0;
    public float $editingSkuBasePrice = 0;
    public string $editSellPrice = '';
    public string $editPriceNotes = '';
    public bool $editingHasCustomPrice = false;

    // Pengajuan Approval Harga di Bawah HPP
    public bool $showBelowHppApprovalBox = false;
    public string $approvalReason = '';

    // Modal Preview QC & Foto Unit
    public bool $showQcDetailModal = false;
    public array $qcDetailPayload = [];

    // Modal Import Excel Harga Per-IMEI
    public bool $showImportModal = false;
    public $importFile = null;
    public bool $importBlockZeroHpp = true;
    public ?array $importSummary = null;

    public function mount(): void
    {
        $user = Auth::user();
        if (!$user || !$this->canAccessPage($user)) {
            abort(403, 'Anda tidak memiliki izin mengakses Kontrol Harga Unit.');
        }

        if ($this->isGlobalRole($user)) {
            $activeBuId = $user->getActiveBusinessUnitId();
            if (!$activeBuId || !BusinessUnit::isSecondUnitBuId((int) $activeBuId)) {
                $activeBuId = BusinessUnit::whereIn('code', ['second', 'gsk'])
                    ->where('is_active', true)
                    ->value('id');
            }
            $this->selectedBuId = $activeBuId ? (int) $activeBuId : null;
        } else {
            $this->selectedBuId = $user->getActiveBusinessUnitId() ? (int) $user->getActiveBusinessUnitId() : null;
        }

        $effectiveBuId = $this->getEffectiveBusinessUnitId();
        $userWhId = $this->resolveUserWarehouseId($user, $effectiveBuId);
        if ($userWhId !== null) {
            $this->filterWarehouseId = (string) $userWhId;
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterTab(): void
    {
        $this->resetPage();
    }

    public function updatingFilterWarehouseId(): void
    {
        $lockedWhId = $this->getLockedWarehouseId();
        if ($lockedWhId !== null) {
            $this->filterWarehouseId = (string) $lockedWhId;
        }
        $this->resetPage();
    }

    public function updatedFilterWarehouseId(): void
    {
        $lockedWhId = $this->getLockedWarehouseId();
        if ($lockedWhId !== null) {
            $this->filterWarehouseId = (string) $lockedWhId;
        }
        $this->resetPage();
    }

    public function useMyWarehouse(): void
    {
        $user = Auth::user();
        $userWhId = $this->resolveUserWarehouseId($user, $this->getEffectiveBusinessUnitId());
        if ($userWhId !== null) {
            $this->filterWarehouseId = (string) $userWhId;
            $this->resetPage();
        }
    }

    public function showAllWarehouses(): void
    {
        $user = Auth::user();
        if ($user && $this->isCrossWarehouseRole($user)) {
            $this->filterWarehouseId = '';
            $this->resetPage();
        }
    }

    public function updatingFilterBrand(): void
    {
        $this->resetPage();
    }

    public function updatingFilterProyek(): void
    {
        $this->resetPage();
    }

    public function updatingFilterPrintStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSelectedBuId($value): void
    {
        $user = Auth::user();
        if (!$user || !$this->isGlobalRole($user)) {
            $this->selectedBuId = $user?->getActiveBusinessUnitId() ? (int) $user->getActiveBusinessUnitId() : null;
            return;
        }
        $candidateBuId = $value ? (int) $value : null;
        $this->selectedBuId = ($candidateBuId && BusinessUnit::isSecondUnitBuId($candidateBuId))
            ? $candidateBuId
            : $this->getEffectiveBusinessUnitId();
        $userWhId = $this->resolveUserWarehouseId($user, $this->getEffectiveBusinessUnitId());
        $this->filterWarehouseId = $userWhId !== null ? (string) $userWhId : '';
        $this->filterBrand = '';
        $this->filterProyek = '';
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['unpriced', 'priced', 'aging', 'all'], true)) {
            $this->filterTab = $tab;
            $this->resetPage();
        }
    }

    public function scanImeiToEdit(): void
    {
        $imei = trim($this->scanImei);
        if ($imei === '') {
            return;
        }

        $sn = $this->baseScopedSnQuery()
            ->where('product_serial_numbers.serial_number', $imei)
            ->first();

        if (!$sn) {
            $buId = $this->getEffectiveBusinessUnitId();
            $otherWhSn = ProductSerialNumber::with('warehouse')
                ->where('business_unit_id', $buId)
                ->where('status', 'Available')
                ->where('serial_number', $imei)
                ->first();

            if ($otherWhSn && $otherWhSn->warehouse) {
                $this->dispatch(
                    'toast',
                    title: 'Berada di Gudang Lain',
                    message: "IMEI '{$imei}' tersedia di gudang {$otherWhSn->warehouse->name}, bukan di gudang yang sedang difilter.",
                    type: 'warning'
                );
                return;
            }

            $this->dispatch('toast', title: 'IMEI Tidak Ditemukan', message: "IMEI '{$imei}' tidak ditemukan di stok Available cabang/unit bisnis Anda.", type: 'warning');
            return;
        }

        $this->scanImei = '';
        $this->openPriceModal($sn->id);
    }

    public function openPriceModal(int $snId): void
    {
        $sn = $this->findScopedSn($snId);
        if (!$sn) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Data unit tidak ditemukan pada gudang/unit bisnis Anda.', type: 'error');
            return;
        }

        $sn->loadMissing(['productAccurate', 'warehouse']);
        $effectiveHpp = $this->resolveEffectiveHpp($sn);

        $this->editingSnId = $sn->id;
        $this->editingSnNumber = (string) $sn->serial_number;
        $this->editingProductName = (string) ($sn->productAccurate?->name ?? $sn->product_name ?? $sn->item_no ?? '-');
        $this->editingSku = (string) ($sn->item_no ?? '-');
        $this->editingWarehouseName = (string) ($sn->warehouse?->name ?? 'Tanpa Gudang');
        $this->editingHpp = $effectiveHpp;
        $this->editingSkuBasePrice = (float) ($sn->productAccurate?->base_price ?? $sn->base_price ?? 0);
        $this->editSellPrice = $sn->hasCustomSellPrice() ? (string) ((int) round((float) $sn->sell_price)) : '';
        $this->editPriceNotes = (string) ($sn->price_notes ?? '');
        $this->editingHasCustomPrice = $sn->hasCustomSellPrice();
        $this->showBelowHppApprovalBox = false;
        $this->approvalReason = '';
        $this->resetValidation();
        $this->showPriceModal = true;
    }

    public function closePriceModal(): void
    {
        $this->showPriceModal = false;
        $this->editingSnId = null;
        $this->editingSnNumber = '';
        $this->editingProductName = '';
        $this->editingSku = '';
        $this->editingWarehouseName = '';
        $this->editingHpp = 0;
        $this->editingSkuBasePrice = 0;
        $this->editSellPrice = '';
        $this->editPriceNotes = '';
        $this->editingHasCustomPrice = false;
        $this->showBelowHppApprovalBox = false;
        $this->approvalReason = '';
        $this->resetValidation();
    }

    public function saveUnitPrice(): void
    {
        if (!$this->editingSnId) {
            return;
        }

        $sn = $this->findScopedSn($this->editingSnId);
        if (!$sn) {
            $this->closePriceModal();
            return;
        }

        $price = $this->parseNumericAmount($this->editSellPrice);
        if ($price <= 0) {
            $this->addError('editSellPrice', 'Masukkan nominal harga jual yang valid (lebih dari Rp 0).');
            return;
        }

        $effectiveHpp = $this->resolveEffectiveHpp($sn);
        if ($effectiveHpp > 0 && $price < $effectiveHpp) {
            $this->showBelowHppApprovalBox = true;
            $this->addError(
                'editSellPrice',
                'Ditolak: Harga jual (Rp ' . number_format($price, 0, ',', '.') . ') berada di bawah HPP (Rp ' . number_format($effectiveHpp, 0, ',', '.') . '). Isi alasan di bawah jika ingin mengajukan Approval.'
            );
            return;
        }

        $user = Auth::user();
        $buId = $this->getEffectiveBusinessUnitId();
        $notes = trim($this->editPriceNotes) ?: null;

        $sn->loadMissing(['productAccurate', 'warehouse']);
        $branchId = $sn->warehouse?->branch_id ?? $user?->branch_id;
        $requiredApprovalLevel = $this->getRequiredFlSellPriceApprovalLevel($user, $buId, $price, $branchId);

        if ($requiredApprovalLevel > 0) {
            app(ApprovalService::class)->createUnitSellPriceRequest(
                $sn,
                $price,
                $effectiveHpp,
                $notes,
                $user?->id,
                $buId,
                $branchId,
                $requiredApprovalLevel
            );

            $this->closePriceModal();
            $this->dispatch(
                'toast',
                title: 'Pengajuan Harga Terkirim',
                message: "Pengajuan harga Rp " . number_format($price, 0, ',', '.') . " untuk IMEI {$sn->serial_number} menunggu persetujuan atasan.",
                type: 'info'
            );
            return;
        }

        // Batalkan pengajuan approval bawah-HPP / harga unit yang masih PENDING jika harga normal >= HPP sudah ditetapkan langsung
        ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn->id)
            ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
            ->where('status', 'PENDING')
            ->update([
                'status' => 'REJECTED',
                'reason' => 'Dibatalkan otomatis (harga jual >= HPP telah disimpan langsung)',
            ]);

        $sn->update([
            'sell_price' => $price,
            'price_notes' => $notes,
            'sell_price_updated_by' => $user?->id,
            'sell_price_updated_at' => now(),
        ]);

        // Sinkronkan juga ke record SellPhone jika ada agar konsisten di riwayat pembelian
        SellPhone::where('imei', $sn->serial_number)
            ->where('business_unit_id', $this->getEffectiveBusinessUnitId())
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->limit(1)
            ->update(['target_sell_price' => $price]);

        $this->closePriceModal();
        $this->dispatch(
            'toast',
            title: 'Harga Unit Disimpan',
            message: "IMEI {$sn->serial_number} sekarang siap tayang dengan harga Rp " . number_format($price, 0, ',', '.') . '.',
            type: 'success'
        );
    }

    public function clearUnitPrice(): void
    {
        if (!$this->editingSnId) {
            return;
        }

        $sn = $this->findScopedSn($this->editingSnId);
        if (!$sn) {
            $this->closePriceModal();
            return;
        }

        $user = Auth::user();

        ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn->id)
            ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
            ->where('status', 'PENDING')
            ->update([
                'status' => 'REJECTED',
                'reason' => 'Dibatalkan otomatis (harga jual unit dikosongkan / ditahan)',
            ]);

        $sn->update([
            'sell_price' => null,
            'price_notes' => null,
            'sell_price_updated_by' => $user?->id,
            'sell_price_updated_at' => now(),
        ]);

        SellPhone::where('imei', $sn->serial_number)
            ->where('business_unit_id', $this->getEffectiveBusinessUnitId())
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->limit(1)
            ->update(['target_sell_price' => null]);

        $this->closePriceModal();
        $this->dispatch(
            'toast',
            title: 'Harga Unit Dikosongkan',
            message: "IMEI {$sn->serial_number} dikembalikan ke status Belum Diset dan ditahan dari katalog online.",
            type: 'info'
        );
    }

    public function submitBelowHppApproval(): void
    {
        if (!$this->editingSnId) {
            return;
        }

        $sn = $this->findScopedSn($this->editingSnId);
        if (!$sn) {
            $this->closePriceModal();
            return;
        }

        $price = $this->parseNumericAmount($this->editSellPrice);
        $effectiveHpp = $this->resolveEffectiveHpp($sn);

        if ($price <= 0) {
            $this->addError('editSellPrice', 'Nominal harga jual pengajuan harus lebih dari Rp 0.');
            return;
        }

        if ($effectiveHpp <= 0 || $price >= $effectiveHpp) {
            $this->saveUnitPrice();
            return;
        }

        $this->validate([
            'approvalReason' => 'required|string|min:5|max:500',
        ], [
            'approvalReason.required' => 'Alasan jual di bawah HPP wajib diisi.',
            'approvalReason.min' => 'Alasan minimal 5 karakter.',
            'approvalReason.max' => 'Alasan maksimal 500 karakter.',
        ]);

        $user = Auth::user();
        $buId = $this->getEffectiveBusinessUnitId();
        $sn->loadMissing(['productAccurate', 'warehouse']);
        $productName = (string) ($sn->productAccurate?->name ?? $sn->product_name ?? $sn->item_no ?? 'Unit Second');
        $lossGap = max(1.0, $effectiveHpp - $price);

        // Tolak pengajuan lama yang masih pending agar tidak menumpuk
        ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn->id)
            ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
            ->where('status', 'PENDING')
            ->update([
                'status' => 'REJECTED',
                'reason' => 'Digantikan oleh pengajuan harga baru.',
            ]);

        $approvalService = app(ApprovalService::class);
        $branchId = $sn->warehouse?->branch_id ?? $user?->branch_id;
        $requiredLevel = $approvalService->getRequiredLevel('UNIT_BELOW_HPP_PRICE', $buId, $lossGap, $branchId);
        if ($requiredLevel <= 0) {
            $requiredLevel = 1;
        }

        $reasonSummary = "Pengajuan Harga Jual di Bawah HPP\n"
            . "Produk: {$productName} ({$sn->item_no})\n"
            . "IMEI: {$sn->serial_number}\n"
            . "HPP: Rp " . number_format($effectiveHpp, 0, ',', '.') . "\n"
            . "Ajuan Harga Jual: Rp " . number_format($price, 0, ',', '.') . " (Selisih -Rp " . number_format($lossGap, 0, ',', '.') . ")\n"
            . "Alasan: " . trim($this->approvalReason);

        $approval = $approvalService->createRequest([
            'approvable' => $sn,
            'request_type' => 'UNIT_BELOW_HPP_PRICE',
            'requested_by' => $user?->id,
            'business_unit_id' => $buId,
            'branch_id' => $branchId,
            'total_amount' => $lossGap,
            'required_level' => $requiredLevel,
            'reason' => $reasonSummary,
            'payload' => [
                'product_serial_number_id' => $sn->id,
                'serial_number' => $sn->serial_number,
                'item_no' => $sn->item_no,
                'product_name' => $productName,
                'warehouse_name' => $sn->warehouse?->name,
                'hpp' => $effectiveHpp,
                'proposed_sell_price' => $price,
                'price_notes' => trim($this->editPriceNotes) ?: trim($this->approvalReason),
            ],
        ]);

        try {
            ApprovalController::sendTelegramNotification($approval);
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim notifikasi Telegram approval UNIT_BELOW_HPP_PRICE #{$approval->id}: " . $e->getMessage());
        }

        $this->closePriceModal();
        $this->dispatch(
            'toast',
            title: 'Pengajuan Approval Terkirim',
            message: "Pengajuan harga Rp " . number_format($price, 0, ',', '.') . " untuk IMEI {$sn->serial_number} menunggu persetujuan.",
            type: 'info'
        );
    }

    public function openQcDetail(int $snId): void
    {
        $sn = $this->findScopedSn($snId);
        if (!$sn) {
            return;
        }

        $sn->loadMissing(['productAccurate', 'warehouse']);
        $inspection = DeviceInspection::with('media')
            ->where('imei', $sn->serial_number)
            ->orderByDesc('inspected_at')
            ->orderByDesc('id')
            ->first();

        $sellPhone = SellPhone::where('imei', $sn->serial_number)
            ->where('business_unit_id', $this->getEffectiveBusinessUnitId())
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->first();

        $qcProfile = $this->formatInspectionForCustomer($inspection);

        $this->qcDetailPayload = [
            'product_name' => $sn->productAccurate?->name ?? $sn->product_name ?? $sn->item_no,
            'imei' => $sn->serial_number,
            'warehouse_name' => $sn->warehouse?->name ?? '-',
            'has_qc_report' => $qcProfile['has_qc_report'],
            'battery_health' => $qcProfile['battery_health'],
            'qc_verdict' => $qcProfile['qc_verdict'],
            'qc_summary' => $qcProfile['qc_summary'],
            'noted_issues' => $qcProfile['noted_issues'],
            'inspector_notes' => $qcProfile['inspector_notes'],
            'qc_photos' => $qcProfile['qc_photos'],
            'minus_desc' => $sellPhone?->minus_desc,
        ];
        $this->showQcDetailModal = true;
    }

    public function closeQcDetail(): void
    {
        $this->showQcDetailModal = false;
        $this->qcDetailPayload = [];
    }

    public function exportExcel()
    {
        $buId = $this->getEffectiveBusinessUnitId();
        $items = $this->buildFilteredSnQuery()->get();

        if ($items->isEmpty()) {
            $this->dispatch('toast', title: 'Data Kosong', message: 'Tidak ada unit yang cocok dengan filter saat ini untuk di-export.', type: 'warning');
            return null;
        }

        $imeis = $items->pluck('serial_number')->filter()->unique()->values()->all();
        $qcMap = [];
        $sellPhoneMap = [];

        if (!empty($imeis)) {
            $inspections = DeviceInspection::whereIn('imei', $imeis)
                ->orderByDesc('inspected_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('imei');

            foreach ($inspections as $imei => $group) {
                $qcMap[$imei] = $this->formatInspectionForCustomer($group->first(), false);
            }

            $sellPhones = SellPhone::whereIn('imei', $imeis)
                ->where('business_unit_id', $buId)
                ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                ->latest('id')
                ->get()
                ->groupBy('imei');

            foreach ($sellPhones as $imei => $group) {
                $sellPhoneMap[$imei] = $group->first();
            }
        }

        // Batch fallback ProductAccurate untuk SN yang belum terhubung via product_accurate_id (0 N+1)
        $missingSkus = $items
            ->filter(fn($sn) => !$sn->productAccurate && !empty($sn->item_no))
            ->pluck('item_no')
            ->unique()
            ->values()
            ->all();

        $fallbackPaMap = !empty($missingSkus)
            ? ProductAccurate::where('business_unit_id', $buId)
                ->whereIn('item_no', $missingSkus)
                ->get()
                ->keyBy('item_no')
            : collect();

        $rows = [];
        foreach ($items as $sn) {
            $qc = $qcMap[$sn->serial_number] ?? null;
            $sell = $sellPhoneMap[$sn->serial_number] ?? null;
            $pa = $sn->productAccurate ?? ($sn->item_no ? $fallbackPaMap->get($sn->item_no) : null);
            $proyek = trim((string) ($pa?->proyek ?? ''));

            $effectiveHpp = (float) ($sn->hpp ?? 0) > 0
                ? (float) $sn->hpp
                : (float) ($sell?->appraised_value ?? 0);
            $skuBasePrice = (float) ($pa?->base_price ?? $sn->base_price ?? 0);
            $ageDays = $sn->receipt_date
                ? (int) Carbon::parse($sn->receipt_date)->startOfDay()->diffInDays(now()->startOfDay())
                : null;

            $qcParts = [];
            if ($qc && !empty($qc['has_qc_report'])) {
                $verdictText = strtoupper((string) ($qc['qc_verdict'] ?? 'QC')) . ' (' . ($qc['qc_summary'] ?? '-') . ')';
                if (!empty($qc['battery_health'])) {
                    $verdictText .= ' | BH ' . $qc['battery_health'];
                }
                $qcParts[] = $verdictText;
                if (!empty($qc['noted_issues'])) {
                    $qcParts[] = 'Minus: ' . implode(', ', $qc['noted_issues']);
                }
            } elseif ($sell && !empty($sell->minus_desc)) {
                $qcParts[] = $sell->minus_desc;
            }

            $rows[] = [
                (int) $sn->id,
                (string) $sn->serial_number,
                (string) ($sn->item_no ?? '-'),
                (string) ($pa?->name ?? $sn->product_name ?? $sn->item_no ?? '-'),
                (string) ($pa?->brandName ?? '-'),
                $proyek !== '' ? $proyek : '-',
                (string) ($sn->warehouse?->name ?? 'Tanpa Gudang'),
                !empty($qcParts) ? implode(' | ', $qcParts) : '-',
                $ageDays !== null ? $ageDays : '-',
                (int) round($effectiveHpp),
                (int) round($skuBasePrice),
                $sn->hasCustomSellPrice() ? (int) round((float) $sn->sell_price) : '',
                (string) ($sn->price_notes ?? ''),
            ];
        }

        $filename = 'kontrol_harga_unit_imei_' . date('Ymd_His') . '.xlsx';
        return Excel::download(new SecondUnitPricingExport($rows), $filename);
    }

    public function openImportModal(): void
    {
        $user = Auth::user();
        $buId = $this->getEffectiveBusinessUnitId();
        if ($this->isFlImportBlockedByApproval($user, $buId)) {
            $this->showImportModal = false;
            $this->dispatch(
                'toast',
                title: 'Import Massal Dikunci',
                message: 'Fitur Import Excel dikhususkan untuk BM / Manager / Admin saat aturan Approval Harga Jual aktif. Silakan ajukan harga per unit.',
                type: 'warning'
            );
            return;
        }

        $this->importFile = null;
        $this->importBlockZeroHpp = true;
        $this->importSummary = null;
        $this->resetValidation();
        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        $this->showImportModal = false;
        $this->importFile = null;
        $this->resetValidation();
    }

    public function importExcel(): void
    {
        $user = Auth::user();
        $buId = $this->getEffectiveBusinessUnitId();
        if ($this->isFlImportBlockedByApproval($user, $buId)) {
            $this->showImportModal = false;
            $this->dispatch(
                'toast',
                title: 'Import Massal Dikunci',
                message: 'Fitur Import Excel dikhususkan untuk BM / Manager / Admin saat aturan Approval Harga Jual aktif. Silakan ajukan harga per unit.',
                type: 'warning'
            );
            return;
        }

        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'importFile.required' => 'Pilih file Excel atau CSV terlebih dahulu.',
            'importFile.mimes' => 'Format file harus .xlsx, .xls, atau .csv.',
            'importFile.max' => 'Ukuran file maksimal 10MB.',
        ]);

        @set_time_limit(180);

        $enforceZeroHppBlock = ($user && $this->isCrossWarehouseRole($user))
            ? $this->importBlockZeroHpp
            : true;

        $importer = new SecondUnitPricingImport(
            $buId,
            $this->getLockedWarehouseId(),
            (int) ($user?->id ?? 0),
            $enforceZeroHppBlock
        );

        try {
            Excel::import($importer, $this->importFile);
        } catch (\Throwable $e) {
            Log::warning('Gagal import kontrol harga unit IMEI: ' . $e->getMessage());
            $this->addError('importFile', 'Gagal membaca file Excel: ' . $e->getMessage());
            return;
        }

        $summary = $importer->getSummary();
        $this->importSummary = $summary;
        $this->importFile = null;

        $hasChanges = ($summary['updated'] + $summary['reset']) > 0;
        $toastType = ($hasChanges && $summary['errors'] === 0 && $summary['below_hpp'] === 0)
            ? 'success'
            : ($hasChanges ? 'info' : 'warning');

        $unchangedInfo = ($summary['unchanged'] ?? 0) > 0
            ? " (termasuk {$summary['unchanged']} harga sama)"
            : '';

        $this->dispatch(
            'toast',
            title: 'Import Selesai',
            message: "{$summary['updated']} diupdate, {$summary['reset']} dikosongkan, {$summary['skipped']} dilewati{$unchangedInfo}, {$summary['below_hpp']} ditolak (< HPP), {$summary['errors']} gagal.",
            type: $toastType
        );
    }

    public function markLabelPrinted(int $snId, array $labelMeta = []): bool
    {
        $sn = $this->findScopedSn($snId);
        if (!$sn) {
            $this->dispatch('toast', title: 'Unit Tidak Ditemukan', message: 'Data unit tidak ditemukan pada gudang/unit bisnis Anda.', type: 'error');
            return false;
        }

        if (!$sn->hasCustomSellPrice()) {
            $this->dispatch('toast', title: 'Harga Belum Diset', message: "Unit IMEI {$sn->serial_number} belum memiliki harga jual. Set harga terlebih dahulu.", type: 'warning');
            return false;
        }

        $hasPendingApproval = ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn->id)
            ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
            ->where('status', 'PENDING')
            ->exists();

        if ($hasPendingApproval) {
            $this->dispatch('toast', title: 'Menunggu Approval', message: "Harga unit IMEI {$sn->serial_number} masih menunggu persetujuan atasan.", type: 'warning');
            return false;
        }

        $updates = [
            'label_printed_at' => now(),
            'label_printed_by' => Auth::id(),
            'label_print_count' => ((int) $sn->label_print_count) + 1,
        ];

        if (!empty($labelMeta)) {
            $updates['label_meta'] = $this->sanitizeLabelMeta($labelMeta, $sn->label_meta);
        }

        $sn->update($updates);

        $this->dispatch(
            'toast',
            title: 'Label Tercetak',
            message: "Status cetak label IMEI {$sn->serial_number} diperbarui.",
            type: 'success'
        );

        return true;
    }

    public function saveLabelMeta(int $snId, array $labelMeta): bool
    {
        $sn = $this->findScopedSn($snId);
        if (!$sn) {
            $this->dispatch('toast', title: 'Unit Tidak Ditemukan', message: 'Data unit tidak ditemukan pada gudang/unit bisnis Anda.', type: 'error');
            return false;
        }

        $sn->update([
            'label_meta' => $this->sanitizeLabelMeta($labelMeta, $sn->label_meta),
        ]);

        $this->dispatch(
            'toast',
            title: 'Info Label Disimpan',
            message: "Data label IMEI {$sn->serial_number} disimpan.",
            type: 'success'
        );

        return true;
    }

    protected function sanitizeLabelMeta(array $input, ?array $existing = null): array
    {
        $meta = is_array($existing) ? $existing : [];
        $limits = [
            'device_profile' => 10,
            'product_name' => 80,
            'garansi' => 30,
            'kondisi_fisik' => 30,
            'bh' => 20,
            'ram_internal' => 30,
            'warranty_until' => 40,
            'corner_tag' => 20,
        ];

        foreach ($limits as $key => $maxLen) {
            if (array_key_exists($key, $input)) {
                $val = trim((string) ($input[$key] ?? ''));
                if ($key === 'device_profile') {
                    $val = strtolower($val) === 'android' ? 'android' : 'ios';
                }
                $meta[$key] = mb_substr($val, 0, $maxLen);
            }
        }

        return $meta;
    }

    public function detectDeviceProfile(?string $brand, string $rawName): string
    {
        if (strtoupper(trim((string) $brand)) === 'APPLE') {
            return 'ios';
        }

        if (preg_match('/\b(IPHONE|IPAD|APPLE|MACBOOK|AIRPODS)\b/i', $rawName)) {
            return 'ios';
        }

        return 'android';
    }

    public function parseRamInternal(string $rawName, ?SellPhone $sell = null): string
    {
        if (preg_match('/\b(\d{1,2})\s*\/\s*(\d{2,4})\s*(GB|TB)?\b/i', $rawName, $m)) {
            $unit = strtoupper($m[3] ?? 'GB');
            if ($unit === '') {
                $unit = 'GB';
            }
            return "{$m[1]}/{$m[2]}{$unit}";
        }

        $ram = trim((string) ($sell?->phone_ram ?? ''));
        $storage = trim((string) ($sell?->phone_storage ?? ''));
        if ($ram !== '' && $storage !== '') {
            $ramNum = preg_replace('/\s*GB$/i', '', $ram);
            $romNorm = preg_match('/(GB|TB)$/i', $storage) ? strtoupper($storage) : ($storage . 'GB');
            return "{$ramNum}/{$romNorm}";
        }

        if (preg_match('/\b(\d{2,4})\s*(GB|TB)\b/i', $rawName, $m)) {
            return $m[1] . strtoupper($m[2]);
        }

        return '';
    }

    public function formatCleanLabelProductName(string $rawName, string $profile = 'ios'): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $rawName));
        if ($clean === '') {
            return 'Unit Second';
        }

        // Hapus prefix kategori stok seperti "HP 2ND", "TAB 2ND", "ECO 2ND"
        $clean = preg_replace('/^(HP|TAB|ECO|LAPTOP|WATCH|ACC)\s+2ND\s+/i', '', $clean);

        $parts = array_values(array_filter(array_map('trim', preg_split('/\s+-\s+/', $clean))));
        if (empty($parts)) {
            return $clean;
        }

        // Buang segmen akhir berupa region/garansi umum
        while (count($parts) > 1 && preg_match('/^(RESMI|INTER|BEACUKAI|IBOX|TAM|GDN|DIGIMAP|EX[\s-]?IBOX|NEW|SECOND)$/i', end($parts))) {
            array_pop($parts);
        }

        $model = $parts[0];
        $storage = '';
        if ($profile === 'ios' && isset($parts[1])) {
            $candidate = $parts[1];
            if (preg_match('/^(\d+\/\d+|\d+)\s*(GB|TB|MM)$/i', $candidate, $m)) {
                $unit = strtoupper($m[2]);
                $storage = $unit === 'GB' ? $m[1] : ($m[1] . $unit);
            }
        }

        $result = trim($model . ($storage !== '' ? ' ' . $storage : ''));

        // Rapikan kapitalisasi khusus produk Apple
        if (preg_match('/\b(IPHONE|IPAD|APPLE\s+WATCH)\b/i', $result)) {
            $result = ucwords(strtolower($result));
            $replacements = [
                '/\bIphone\b/' => 'iPhone',
                '/\bIpad\b/' => 'iPad',
                '/\bWifi\b/' => 'WiFi',
                '/\bSe\b/' => 'SE',
                '/\bXr\b/' => 'XR',
                '/\bXs\b/' => 'XS',
                '/\bGps\b/' => 'GPS',
                '/(\d+)mm\b/i' => '$1MM',
                '/(\d+)tb\b/i' => '$1TB',
            ];
            foreach ($replacements as $pattern => $rep) {
                $result = preg_replace($pattern, $rep, $result);
            }
        }

        return trim($result);
    }

    public function parsePhysicalCondition(?string $minusDesc): string
    {
        $text = trim((string) ($minusDesc ?? ''));
        if ($text === '') {
            return '';
        }

        if (preg_match('/Fisik(?:\/Body)?\s*:\s*([^|.\r\n]+)/i', $text, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    public function parseBatteryHealth(?array $qc, ?string $minusDesc): string
    {
        $qcBh = trim((string) ($qc['battery_health'] ?? ''));
        if ($qcBh !== '') {
            return str_ends_with($qcBh, '%') ? $qcBh : ($qcBh . '%');
        }

        $text = trim((string) ($minusDesc ?? ''));
        if ($text === '') {
            return '';
        }

        // Prioritaskan angka BH spesifik (misal "Bh 83%" atau "BH: 92") dibanding range "<80%"
        if (preg_match('/\b(?:bh|battery\s*health)\s*[:=]?\s*(\d{2,3})\s*%?/i', $text, $m)) {
            $val = (int) $m[1];
            if ($val >= 1 && $val <= 100) {
                return $val . '%';
            }
        }

        if (preg_match('/battery\s*health\s*[:=]?\s*([<>]?\s*\d{2,3}\s*\+?\s*%?)/i', $text, $m)) {
            $raw = preg_replace('/\s+/', '', $m[1]);
            return str_ends_with($raw, '%') ? $raw : ($raw . '%');
        }

        if (preg_match('/\bbh\s*(?:service|servis)\b/i', $text)) {
            return 'Service';
        }

        return '';
    }

    public function resolveLabelGaransi(?string $proyek): string
    {
        $p = trim((string) ($proyek ?? ''));
        if ($p === '' || in_array(strtolower($p), ['non-proyek', 'non', 'accessories'], true)) {
            return '';
        }
        return strtoupper($p);
    }

    protected function buildUnitLabelPayload(ProductSerialNumber $sn, ?array $qc, ?SellPhone $sell): array
    {
        $rawName = (string) ($sn->productAccurate?->name ?? ($sn->product_name ?? $sn->item_no));
        $meta = is_array($sn->label_meta) ? $sn->label_meta : [];
        $detectedProfile = $this->detectDeviceProfile($sn->productAccurate?->brandName, $rawName);
        $profile = in_array($meta['device_profile'] ?? '', ['ios', 'android'], true)
            ? (string) $meta['device_profile']
            : $detectedProfile;

        $pick = function (string $key, string $fallback) use ($meta): string {
            return array_key_exists($key, $meta) ? (string) $meta[$key] : $fallback;
        };

        return [
            'sn_id' => (int) $sn->id,
            'device_profile' => $profile,
            'raw_product_name' => $rawName,
            'product_name' => $pick('product_name', $this->formatCleanLabelProductName($rawName, $profile)),
            'sell_price' => (int) round((float) $sn->sell_price),
            'imei' => (string) $sn->serial_number,
            'sku' => (string) ($sn->item_no ?? ''),
            'proyek' => (string) ($sn->productAccurate?->proyek ?? ''),
            'warehouse_name' => (string) ($sn->warehouse?->name ?? ''),
            'garansi' => $pick('garansi', $this->resolveLabelGaransi($sn->productAccurate?->proyek)),
            'kondisi_fisik' => $pick('kondisi_fisik', $this->parsePhysicalCondition($sell?->minus_desc)),
            'bh' => $pick('bh', $this->parseBatteryHealth($qc, $sell?->minus_desc)),
            'ram_internal' => $pick('ram_internal', $this->parseRamInternal($rawName, $sell)),
            'warranty_until' => $pick('warranty_until', ''),
            'corner_tag' => $pick('corner_tag', ''),
        ];
    }

    protected function buildFilteredSnQuery(): Builder
    {
        $agingCutoff = now()->subDays(30)->toDateString();

        $query = $this->baseScopedSnQuery()
            ->with(['warehouse', 'productAccurate', 'sellPriceUpdatedBy', 'labelPrintedBy']);

        switch ($this->filterTab) {
            case 'unpriced':
                $query->where(function ($q) {
                    $q->whereNull('product_serial_numbers.sell_price')
                        ->orWhere('product_serial_numbers.sell_price', '<=', 0);
                });
                break;
            case 'priced':
                $query->whereNotNull('product_serial_numbers.sell_price')
                    ->where('product_serial_numbers.sell_price', '>', 0);
                break;
            case 'aging':
                $query->whereNotNull('product_serial_numbers.receipt_date')
                    ->whereDate('product_serial_numbers.receipt_date', '<=', $agingCutoff);
                break;
            case 'all':
            default:
                break;
        }

        if (trim($this->filterBrand) !== '') {
            $brand = trim($this->filterBrand);
            $query->whereHas('productAccurate', function ($q) use ($brand) {
                $q->where('brandName', $brand);
            });
        }

        if (trim($this->filterProyek) !== '') {
            $proyek = trim($this->filterProyek);
            $query->whereHas('productAccurate', function ($q) use ($proyek) {
                $q->where('proyek', $proyek);
            });
        }

        if ($this->filterPrintStatus === 'unprinted') {
            $query->whereNotNull('product_serial_numbers.sell_price')
                ->where('product_serial_numbers.sell_price', '>', 0)
                ->where(function ($q) {
                    $q->whereNull('product_serial_numbers.label_printed_at')
                        ->orWhere(function ($outdated) {
                            $outdated->whereNotNull('product_serial_numbers.sell_price_updated_at')
                                ->whereColumn('product_serial_numbers.label_printed_at', '<', 'product_serial_numbers.sell_price_updated_at');
                        });
                });
        } elseif ($this->filterPrintStatus === 'printed') {
            $query->whereNotNull('product_serial_numbers.sell_price')
                ->where('product_serial_numbers.sell_price', '>', 0)
                ->whereNotNull('product_serial_numbers.label_printed_at')
                ->where(function ($q) {
                    $q->whereNull('product_serial_numbers.sell_price_updated_at')
                        ->orWhereColumn('product_serial_numbers.label_printed_at', '>=', 'product_serial_numbers.sell_price_updated_at');
                });
        }

        if (trim($this->search) !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('product_serial_numbers.serial_number', 'like', $term)
                    ->orWhere('product_serial_numbers.item_no', 'like', $term)
                    ->orWhereHas('productAccurate', function ($pa) use ($term) {
                        $pa->where('name', 'like', $term)
                            ->orWhere('brandName', 'like', $term)
                            ->orWhere('categoryName', 'like', $term)
                            ->orWhere('proyek', 'like', $term);
                    });
            });
        }

        return $query
            ->orderByRaw('CASE WHEN product_serial_numbers.sell_price IS NULL OR product_serial_numbers.sell_price <= 0 THEN 0 ELSE 1 END ASC')
            ->orderByDesc('product_serial_numbers.id');
    }

    public function render()
    {
        $user = Auth::user();
        $isGlobal = $user ? $this->isGlobalRole($user) : false;
        $isCrossWh = $user ? $this->isCrossWarehouseRole($user) : false;
        $buId = $this->getEffectiveBusinessUnitId();

        // KPI Statistik sesuai ruang lingkup BU & gudang user
        $statsBase = $this->baseScopedSnQuery();
        $agingCutoff = now()->subDays(30)->toDateString();

        $stats = [
            'total_available' => (clone $statsBase)->count(),
            'unpriced' => (clone $statsBase)->where(function ($q) {
                $q->whereNull('product_serial_numbers.sell_price')
                    ->orWhere('product_serial_numbers.sell_price', '<=', 0);
            })->count(),
            'priced' => (clone $statsBase)->whereNotNull('product_serial_numbers.sell_price')
                ->where('product_serial_numbers.sell_price', '>', 0)->count(),
            'aging' => (clone $statsBase)->whereNotNull('product_serial_numbers.receipt_date')
                ->whereDate('product_serial_numbers.receipt_date', '<=', $agingCutoff)->count(),
            'need_label_print' => (clone $statsBase)
                ->whereNotNull('product_serial_numbers.sell_price')
                ->where('product_serial_numbers.sell_price', '>', 0)
                ->where(function ($q) {
                    $q->whereNull('product_serial_numbers.label_printed_at')
                        ->orWhere(function ($outdated) {
                            $outdated->whereNotNull('product_serial_numbers.sell_price_updated_at')
                                ->whereColumn('product_serial_numbers.label_printed_at', '<', 'product_serial_numbers.sell_price_updated_at');
                        });
                })->count(),
        ];

        $units = $this->buildFilteredSnQuery()->paginate(20);

        // Batch load QC, SellPhone, dan Pending Approval untuk halaman aktif (0 N+1)
        $pageItems = $units->getCollection();
        $imeis = $pageItems->pluck('serial_number')->filter()->unique()->values()->all();
        $snIds = $pageItems->pluck('id')->all();

        $qcMap = [];
        $sellPhoneMap = [];
        $pendingApprovalMap = [];

        if (!empty($imeis)) {
            $inspections = DeviceInspection::with('media')
                ->whereIn('imei', $imeis)
                ->orderByDesc('inspected_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('imei');

            foreach ($inspections as $imei => $group) {
                $qcMap[$imei] = $this->formatInspectionForCustomer($group->first());
            }

            $sellPhones = SellPhone::whereIn('imei', $imeis)
                ->where('business_unit_id', $buId)
                ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                ->latest('id')
                ->get()
                ->groupBy('imei');

            foreach ($sellPhones as $imei => $group) {
                $sellPhoneMap[$imei] = $group->first();
            }
        }

        if (!empty($snIds)) {
            $pendingApprovalMap = ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
                ->whereIn('approvable_id', $snIds)
                ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
                ->where('status', 'PENDING')
                ->orderBy('id', 'asc')
                ->get()
                ->keyBy('approvable_id')
                ->all();
        }

        $lockedWhId = $this->getLockedWarehouseId();
        $userWarehouseId = $this->resolveUserWarehouseId($user, $buId);

        $warehouses = Warehouse::where('business_unit_id', $buId)
            ->when($lockedWhId !== null, fn($q) => $q->where('id', $lockedWhId))
            ->orderBy('name')
            ->get();

        $allBuWarehouses = $warehouses->keyBy('id');
        if ($lockedWhId === null && $userWarehouseId !== null && !$allBuWarehouses->has($userWarehouseId)) {
            $allBuWarehouses = Warehouse::where('business_unit_id', $buId)->get()->keyBy('id');
        }
        $userWarehouseName = $userWarehouseId !== null ? ($allBuWarehouses->get($userWarehouseId)?->name) : null;
        $activeWhId = $lockedWhId ?? (trim($this->filterWarehouseId) !== '' ? (int) $this->filterWarehouseId : null);
        $activeWarehouseName = $activeWhId !== null ? ($allBuWarehouses->get($activeWhId)?->name) : null;

        $brands = ProductAccurate::where('business_unit_id', $buId)
            ->whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName');

        $proyeks = ProductAccurate::where('business_unit_id', $buId)
            ->whereNotNull('proyek')
            ->where('proyek', '!=', '')
            ->distinct()
            ->orderBy('proyek')
            ->pluck('proyek');

        $businessUnits = $isGlobal
            ? BusinessUnit::where('is_active', true)->whereIn('code', ['second', 'gsk'])->orderBy('id')->get()
            : collect();

        $labelPayloads = [];
        foreach ($pageItems as $sn) {
            $labelPayloads[$sn->id] = $this->buildUnitLabelPayload(
                $sn,
                $qcMap[$sn->serial_number] ?? null,
                $sellPhoneMap[$sn->serial_number] ?? null
            );
        }

        return view('livewire.zoffline.warehouse.second-unit-pricing', [
            'units' => $units,
            'stats' => $stats,
            'qcMap' => $qcMap,
            'sellPhoneMap' => $sellPhoneMap,
            'pendingApprovalMap' => $pendingApprovalMap,
            'labelPayloads' => $labelPayloads,
            'warehouses' => $warehouses,
            'brands' => $brands,
            'proyeks' => $proyeks,
            'businessUnits' => $businessUnits,
            'isGlobal' => $isGlobal,
            'isCrossWh' => $isCrossWh,
            'isFlApprovalActive' => $this->isFlImportBlockedByApproval($user, $buId),
            'activeBuId' => $buId,
            'lockedWarehouseId' => $lockedWhId,
            'userWarehouseId' => $userWarehouseId,
            'userWarehouseName' => $userWarehouseName,
            'activeWarehouseName' => $activeWarehouseName,
        ]);
    }

    /**
     * Ekstrak ringkasan profil QC & foto unit dari DeviceInspection.
     */
    protected function formatInspectionForCustomer(?DeviceInspection $inspection, bool $withPhotos = true): array
    {
        if (!$inspection) {
            return [
                'has_qc_report' => false,
                'battery_health' => null,
                'qc_verdict' => null,
                'qc_summary' => null,
                'passed_count' => 0,
                'failed_count' => 0,
                'total_items' => 0,
                'noted_issues' => [],
                'inspector_notes' => 'Siap dicekkan kondisi fisik, foto, & Battery Health oleh CS via Chat.',
                'inspected_at' => null,
                'qc_photos' => [],
            ];
        }

        $checklist = is_array($inspection->checklist_results) ? $inspection->checklist_results : [];
        $batteryHealth = null;
        $notedIssues = [];

        foreach ($checklist as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $type = $item['type'] ?? 'boolean';
            $val = $item['value'] ?? null;

            if ($name !== '' && (str_contains(strtolower($name), 'battery') || str_contains(strtolower($name), 'baterai'))) {
                if ($val !== null && $val !== '' && !is_bool($val)) {
                    $strVal = trim((string) $val);
                    $batteryHealth = str_ends_with($strVal, '%') ? $strVal : ($strVal . '%');
                }
            }

            if ($type === 'boolean' && $val === false && $name !== '') {
                $notedIssues[] = $name;
            }
        }

        $photos = $withPhotos
            ? $inspection->getMedia('qc_photos')
                ->map(fn($media) => $media->getFullUrl())
                ->values()
                ->all()
            : [];

        return [
            'has_qc_report' => true,
            'battery_health' => $batteryHealth,
            'qc_verdict' => $inspection->verdict,
            'qc_summary' => $inspection->summary_label,
            'passed_count' => (int) ($inspection->passed_count ?? 0),
            'failed_count' => (int) ($inspection->failed_count ?? 0),
            'total_items' => (int) ($inspection->total_items ?? 0),
            'noted_issues' => $notedIssues,
            'inspector_notes' => $inspection->inspector_notes,
            'inspected_at' => $inspection->inspected_at?->toIso8601String(),
            'qc_photos' => $photos,
        ];
    }

    protected function canAccessPage(User $user): bool
    {
        if (!$this->isGlobalRole($user) && !BusinessUnit::isSecondUnitBuId($user->getActiveBusinessUnitId())) {
            return false;
        }

        return $user->can('manage-second-unit-price')
            || $user->can('sell-phone')
            || $user->hasAnyRole([
                'superadmin',
                'admin',
                'director',
                'fl',
                'fl_gsk',
                'fl_sju',
                'bm',
                'bm_gsk',
                'manager_operasional',
                'manager_operasional_gsk',
            ]);
    }

    protected function isGlobalRole(User $user): bool
    {
        return $user->hasAnyRole(['superadmin', 'admin', 'director']);
    }

    protected function isCrossWarehouseRole(User $user): bool
    {
        return $user->hasAnyRole([
            'superadmin',
            'admin',
            'director',
            'bm',
            'bm_gsk',
            'manager_operasional',
            'manager_operasional_gsk',
        ]);
    }

    protected function getRequiredFlSellPriceApprovalLevel(?User $user, int $buId, float $price, ?int $branchId): int
    {
        if (!$user || $this->isCrossWarehouseRole($user)) {
            return 0;
        }

        return app(ApprovalService::class)->getRequiredLevel('UNIT_SELL_PRICE', $buId, $price, $branchId);
    }

    protected function isFlImportBlockedByApproval(?User $user, int $buId): bool
    {
        if (!$user || $this->isCrossWarehouseRole($user)) {
            return false;
        }

        return app(ApprovalService::class)->hasActiveRulesForModule('UNIT_SELL_PRICE', $buId, $user->branch_id);
    }

    protected function getEffectiveBusinessUnitId(): int
    {
        $user = Auth::user();
        if ($user && $this->isGlobalRole($user)) {
            if ($this->selectedBuId && BusinessUnit::isSecondUnitBuId($this->selectedBuId)) {
                return (int) $this->selectedBuId;
            }
            $active = $user->getActiveBusinessUnitId();
            if ($active && BusinessUnit::isSecondUnitBuId((int) $active)) {
                return (int) $active;
            }
            return (int) (BusinessUnit::whereIn('code', ['second', 'gsk'])->where('is_active', true)->value('id') ?? 2);
        }

        return (int) ($user?->getActiveBusinessUnitId() ?? 2);
    }

    protected function resolveUserWarehouseId(?User $user, int $buId): ?int
    {
        if (!$user) {
            return null;
        }

        if ($user->warehouse_id) {
            $belongsToBu = Warehouse::where('id', $user->warehouse_id)
                ->where('business_unit_id', $buId)
                ->exists();
            if ($belongsToBu) {
                return (int) $user->warehouse_id;
            }
        }

        if ($user->branch_id) {
            $branchName = Branch::where('id', $user->branch_id)->value('name');
            if ($branchName) {
                $buWarehouses = Warehouse::where('business_unit_id', $buId)->get(['id', 'name']);
                $normalizedBranch = strtolower(trim($branchName));
                $cleanBranch = trim(preg_replace('/^(gsk|syb|syihab)\s*[-:]?\s*/i', '', $normalizedBranch));

                $exactMatch = $buWarehouses->first(
                    fn($wh) => strtolower(trim($wh->name)) === $normalizedBranch
                );
                if ($exactMatch) {
                    return (int) $exactMatch->id;
                }

                if ($cleanBranch !== '') {
                    $partialMatches = $buWarehouses->filter(
                        fn($wh) => str_contains(strtolower($wh->name), $cleanBranch)
                    );
                    if ($partialMatches->count() === 1) {
                        return (int) $partialMatches->first()->id;
                    }
                }
            }
        }

        return null;
    }

    protected function getLockedWarehouseId(): ?int
    {
        $user = Auth::user();
        if ($user && !$this->isCrossWarehouseRole($user)) {
            return $this->resolveUserWarehouseId($user, $this->getEffectiveBusinessUnitId());
        }
        return null;
    }

    protected function baseScopedSnQuery(): Builder
    {
        $buId = $this->getEffectiveBusinessUnitId();
        $validWhIds = Warehouse::where('business_unit_id', $buId)->pluck('id')->all();
        $lockedWhId = $this->getLockedWarehouseId();

        $query = ProductSerialNumber::query()
            ->where('product_serial_numbers.status', 'Available')
            ->where(function ($q) use ($buId, $validWhIds) {
                $q->where('product_serial_numbers.business_unit_id', $buId);
                if (!empty($validWhIds)) {
                    $q->orWhere(function ($legacy) use ($validWhIds) {
                        $legacy->whereNull('product_serial_numbers.business_unit_id')
                            ->whereIn('product_serial_numbers.warehouse_id', $validWhIds);
                    });
                }
            });

        if ($lockedWhId !== null) {
            $query->where('product_serial_numbers.warehouse_id', $lockedWhId);
        } elseif (trim($this->filterWarehouseId) !== '') {
            $query->where('product_serial_numbers.warehouse_id', (int) $this->filterWarehouseId);
        }

        return $query;
    }

    protected function findScopedSn(int $snId): ?ProductSerialNumber
    {
        return $this->baseScopedSnQuery()
            ->where('product_serial_numbers.id', $snId)
            ->first();
    }

    protected function resolveEffectiveHpp(ProductSerialNumber $sn): float
    {
        if ((float) ($sn->hpp ?? 0) > 0) {
            return (float) $sn->hpp;
        }

        $sellPhone = SellPhone::where('imei', $sn->serial_number)
            ->where('business_unit_id', $this->getEffectiveBusinessUnitId())
            ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
            ->latest('id')
            ->first();

        return (float) ($sellPhone?->appraised_value ?? 0);
    }

    protected function parseNumericAmount(string $raw): float
    {
        $cleaned = preg_replace('/[^0-9]/', '', $raw);
        if ($cleaned === '' || $cleaned === null) {
            return 0.0;
        }
        return (float) $cleaned;
    }
}
