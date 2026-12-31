<?php

namespace App\Livewire\Zoffline\Inbound;

use Livewire\Component;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\DeviceInspection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use App\Services\AccurateService;
use App\Support\ImeiValidator;
use Illuminate\Support\Facades\Log;

#[Layout('layouts.z', ['title' => 'Inbound QC - TokoPun'])]
class Scan extends Component
{
    public PurchaseOrder $po;

    // UI States
    public $activeItemNo = null; // Item yang sedang discan SKU nya
    public $activeItemRowId = null; // ID item yang sedang discan
    public $barcodeInput = '';
    public $errorMessage = '';
    public $successMessage = '';

    // Detailed QC State

    public $scannedImei = '';
    public $activeItemId = null;

    // Inline Editing IMEI State
    public $editingInspectionId = null;
    public $editingImei = '';
    public $editErrorMessage = '';

    // Pushed IMEI Correction Modal State
    public bool $showPushedCorrectionModal = false;
    public ?int $correctingInspectionId = null;
    public string $correctingOldImei = '';
    public string $correctingNewImei = '';
    public string $correctingReason = '';
    public bool $syncAccurateOnCorrection = true;
    public string $correctionErrorMessage = '';

    // Swap IMEI Modal State
    public bool $showSwapModal = false;
    public ?int $swapInspectionAId = null;
    public ?int $swapInspectionBId = null;
    public string $swapSearchImeiB = '';
    public string $swapReason = '';
    public bool $swapSyncAccurate = true;
    public bool $swapAllowSoldOrderResync = false;
    public string $swapErrorMessage = '';
    public ?array $swapPreview = null;

    // Direct Quantity Received Correction Modal State
    public bool $showEditQtyModal = false;
    public ?int $editingQtyItemId = null;
    public int $newQuantityReceived = 0;
    public string $editQtyReason = '';
    public string $editQtyErrorMessage = '';

    // Warehouse Selection & Confirmation Modal
    public $selectedWarehouseId = null;
    public $showConfirmModal = false;

    // Non-SN Batch/Manual Receiving State
    public $showNonSnModal = false;
    public $receivingNonSnItemId = null;
    public $nonSnQtyInput = 1;

    // Migration / Copy from Another PO State
    public $showMigrateModal = false;
    public $sourcePoId = null;
    public $itemMappings = []; // [target_item_id => source_item_id]
    public $migrateOption = 'move'; // 'move' or 'copy'
    public $resetPushedStatus = true;
    public $migrateErrorMessage = '';

    /**
     * Validasi format IMEI atau Serial Number dengan Luhn Checksum Algorithm
     */
    public static function validateImeiOrSn(string $input): array
    {
        return ImeiValidator::validate($input);
    }

    public function mount(PurchaseOrder $po)
    {
        $this->po = $po->load('items.inspections');
        $this->selectedWarehouseId = Auth::user()->warehouse_id;
    }

    public function setActiveItem($itemNo)
    {
        $this->errorMessage = '';
        $this->successMessage = '';

        // Cari item yang belum penuh
        $item = $this->po->items->where('item_no', $itemNo)
            ->filter(function ($i) {
                return $i->quantity_received < $i->quantity_ordered;
            })->first();

        // Jika semua sudah penuh, ambil yang pertama untuk tampilkan error
        if (!$item) {
            $item = $this->po->items->where('item_no', $itemNo)->first();
            if ($item && $item->quantity_received >= $item->quantity_ordered) {
                $this->errorMessage = "Item {$item->item_name} sudah mencapai kuantitas pesanan.";
                return;
            }
        }

        if (!$item) return;

        // Cek apakah produk ini membutuhkan SN / IMEI langsung dari atribut item
        $hasSn = (bool) ($item->has_sn ?? false);

        if (!$hasSn) {
            $item->increment('quantity_received');
            $this->po->refresh();
            $this->successMessage = "1 {$item->item_name} berhasil ditambahkan.";
            return;
        }

        $this->activeItemNo = $itemNo;
        $this->activeItemRowId = $item->id;
        $this->barcodeInput = '';
    }

    public function setActiveItemByRow($id)
    {
        $this->errorMessage = '';
        $this->successMessage = '';

        $item = $this->po->items->where('id', $id)->first();
        if (!$item) return;

        if ($item->quantity_received >= $item->quantity_ordered) {
            $this->errorMessage = "Item {$item->item_name} sudah mencapai kuantitas pesanan.";
            return;
        }

        // Cek apakah produk ini membutuhkan SN / IMEI langsung dari atribut item
        $hasSn = (bool) ($item->has_sn ?? false);

        if (!$hasSn) {
            // Untuk non-SN, buka modal input kuantitas penerimaan
            $this->openNonSnModal($id);
            return;
        }

        $this->activeItemNo = $item->item_no;
        $this->activeItemRowId = $item->id;
        $this->barcodeInput = '';
    }

    /**
     * Buka modal penerimaan manual untuk item persediaan non-IMEI (aksesoris, dsb)
     */
    public function openNonSnModal($itemId)
    {
        $this->errorMessage = '';
        $this->successMessage = '';
        $item = $this->po->items->where('id', $itemId)->first();
        if (!$item) return;

        $remaining = max(0, $item->quantity_ordered - $item->quantity_received);
        if ($remaining <= 0) {
            $this->dispatch('toast', title: 'Info', message: 'Item ini sudah lengkap diterima.', type: 'info');
            return;
        }

        $this->receivingNonSnItemId = $itemId;
        $this->nonSnQtyInput = $remaining; // default isi sisa pesanan
        $this->showNonSnModal = true;
    }

    public function closeNonSnModal()
    {
        $this->showNonSnModal = false;
        $this->receivingNonSnItemId = null;
        $this->nonSnQtyInput = 1;
    }

    /**
     * Simpan kuantitas penerimaan barang non-IMEI
     */
    public function submitNonSnReceive()
    {
        if (!$this->receivingNonSnItemId) return;
        $item = $this->po->items->where('id', $this->receivingNonSnItemId)->first();
        if (!$item) return;

        $qty = (int) $this->nonSnQtyInput;
        if ($qty <= 0) {
            $this->dispatch('toast', title: 'Peringatan', message: 'Jumlah kuantitas yang diterima harus lebih dari 0.', type: 'warning');
            return;
        }

        $remaining = max(0, $item->quantity_ordered - $item->quantity_received);
        if ($qty > $remaining) {
            $this->dispatch('toast', title: 'Peringatan', message: "Jumlah yang dimasukkan ({$qty}) melebihi sisa pesanan ({$remaining}).", type: 'warning');
            return;
        }

        $item->increment('quantity_received', $qty);
        $this->po->refresh();
        $this->closeNonSnModal();
        $this->dispatch('toast', title: 'Berhasil', message: "{$qty} unit {$item->item_name} berhasil diterima.", type: 'success');
    }

    /**
     * Terima penuh seluruh sisa barang non-IMEI dengan 1 klik
     */
    public function quickReceiveAllNonSn($itemId)
    {
        $item = $this->po->items->where('id', $itemId)->first();
        if (!$item) return;

        $remaining = max(0, $item->quantity_ordered - $item->quantity_received);
        if ($remaining <= 0) {
            $this->dispatch('toast', title: 'Info', message: 'Item ini sudah lengkap diterima.', type: 'info');
            return;
        }

        $item->increment('quantity_received', $remaining);
        $this->po->refresh();
        $this->dispatch('toast', title: 'Berhasil', message: "{$remaining} unit {$item->item_name} berhasil diterima penuh.", type: 'success');
    }

    /**
     * Kurangi 1 unit penerimaan barang non-IMEI jika ada salah input sebelum push Accurate
     */
    public function decrementNonSnReceive($itemId)
    {
        $item = $this->po->items->where('id', $itemId)->first();
        if (!$item) return;

        if ($item->quantity_received <= 0) {
            return;
        }

        if ($item->quantity_received <= $item->quantity_pushed) {
            $this->dispatch('toast', title: 'Peringatan', message: 'Tidak dapat mengurangi karena kuantitas sudah disinkronkan ke Accurate.', type: 'warning');
            return;
        }

        $item->decrement('quantity_received');
        $this->po->refresh();
        $this->dispatch('toast', title: 'Info', message: "1 unit {$item->item_name} dikurangi.", type: 'info');
    }

    public function processScan()
    {
        $this->errorMessage = '';
        $this->successMessage = '';
        $rawBarcode = trim($this->barcodeInput);
        if (empty($rawBarcode)) return;

        // 1. Cek apakah ini barcode SKU (Item No)
        $item = $this->po->items->where('item_no', $rawBarcode)->first();
        if ($item) {
            $this->setActiveItem($rawBarcode);
            return;
        }

        // 2. Jika bukan SKU, maka ini IMEI (Serial Number). Harus ada activeItemNo
        if (!$this->activeItemNo) {
            $this->errorMessage = "Scan SKU (Barcode Produk) terlebih dahulu sebelum scan IMEI.";
            $this->barcodeInput = '';
            return;
        }

        // 3. Validasi Format & Luhn Checksum IMEI/SN
        $validation = self::validateImeiOrSn($rawBarcode);
        if (!$validation['valid']) {
            $this->errorMessage = $validation['message'];
            return;
        }

        $barcode = $validation['clean'];

        // 4. Proses IMEI
        $activeItem = $this->po->items->where('id', $this->activeItemRowId)->first();
        if (!$activeItem) {
            $activeItem = $this->po->items->where('item_no', $this->activeItemNo)->first();
        }
        if (!$activeItem) return;

        if ($activeItem->quantity_received >= $activeItem->quantity_ordered) {
            $this->errorMessage = "Target kuantitas sudah terpenuhi. Silakan scan SKU produk lain.";
            $this->barcodeInput = '';
            $this->activeItemNo = null;
            $this->activeItemRowId = null;
            return;
        }

        // Cek duplikasi IMEI di tabel device_inspections (untuk semua inbound PO agar tidak dobel scan)
        $exists = DeviceInspection::where('imei', $barcode)->where('inspectable_type', PurchaseOrderItem::class)->exists();
        if ($exists) {
            $this->errorMessage = "IMEI {$barcode} sudah discan sebelumnya.";
            $this->barcodeInput = '';
            return;
        }

        // Tampilkan Form QC Inline
        $this->scannedImei = $barcode;
        $this->activeItemId = $activeItem->id;
        $this->barcodeInput = '';
    }

    #[On('qc-inspection-saved')]
    public function handleQcSaved($verdict = 'pass')
    {
        $activeItem = $this->po->items->where('id', $this->activeItemRowId)->first();
        if (!$activeItem) {
            $activeItem = $this->po->items->where('item_no', $this->activeItemNo)->first();
        }
        if ($activeItem) {
            $activeItem->increment('quantity_received');
            $this->po->refresh();
        }
        $this->scannedImei = '';
        $this->activeItemId = null;
    }

    public function startEditImei($inspectionId)
    {
        $this->errorMessage = '';
        $this->editErrorMessage = '';
        /** @var DeviceInspection|null $inspection */
        $inspection = DeviceInspection::where('id', $inspectionId)->first();
        if ($inspection) {
            if ($inspection->is_pushed) {
                $this->dispatch('toast', title: 'Peringatan', message: 'Item ini sudah disinkronkan ke Accurate dan tidak dapat diedit di sini.', type: 'warning');
                return;
            }
            $this->editingInspectionId = $inspectionId;
            $this->editingImei = $inspection->imei;
        }
    }

    public function cancelEditImei()
    {
        $this->editingInspectionId = null;
        $this->editingImei = '';
        $this->editErrorMessage = '';
    }

    public function saveEditImei()
    {
        $this->editErrorMessage = '';
        if (!$this->editingInspectionId) return;

        /** @var DeviceInspection|null $inspection */
        $inspection = DeviceInspection::where('id', $this->editingInspectionId)->first();
        if (!$inspection) {
            $this->cancelEditImei();
            return;
        }

        if ($inspection->is_pushed) {
            $this->dispatch('toast', title: 'Peringatan', message: 'Item ini sudah disinkronkan ke Accurate.', type: 'warning');
            $this->cancelEditImei();
            return;
        }

        $validation = self::validateImeiOrSn($this->editingImei);
        if (!$validation['valid']) {
            $this->editErrorMessage = $validation['message'];
            return;
        }

        $newImei = $validation['clean'];

        // Cek duplikasi jika nomor berubah
        if ($newImei !== $inspection->imei) {
            $exists = DeviceInspection::where('imei', $newImei)
                ->where('inspectable_type', PurchaseOrderItem::class)
                ->where('id', '!=', $inspection->id)
                ->exists();

            if ($exists) {
                $this->editErrorMessage = "IMEI {$newImei} sudah terdaftar pada data inspeksi lain.";
                return;
            }
        }

        $oldImei = $inspection->imei;
        $inspection->imei = $newImei;
        $inspection->save();

        $this->cancelEditImei();
        $this->po->refresh();
        $this->dispatch('toast', title: 'Berhasil', message: "IMEI {$oldImei} berhasil dikoreksi menjadi {$newImei}.", type: 'success');
    }

    /**
     * Buka modal koreksi IMEI yang sudah tersinkron ke Accurate (memerlukan izin)
     */
    public function openPushedImeiCorrectionModal(int $inspectionId)
    {
        if (!Auth::user()->can('correct-inbound-imei')) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki hak akses untuk mengkoreksi IMEI yang sudah disinkronkan ke Accurate.', type: 'error');
            return;
        }

        $inspection = DeviceInspection::find($inspectionId);
        if (!$inspection) {
            $this->dispatch('toast', title: 'Error', message: 'Data inspeksi unit tidak ditemukan.', type: 'error');
            return;
        }

        $this->correctingInspectionId = $inspectionId;
        $this->correctingOldImei = $inspection->imei;
        $this->correctingNewImei = '';
        $this->correctingReason = '';
        $this->syncAccurateOnCorrection = true;
        $this->correctionErrorMessage = '';
        $this->showPushedCorrectionModal = true;
    }

    public function closePushedImeiCorrectionModal()
    {
        $this->showPushedCorrectionModal = false;
        $this->correctingInspectionId = null;
        $this->correctingOldImei = '';
        $this->correctingNewImei = '';
        $this->correctingReason = '';
        $this->correctionErrorMessage = '';
    }

    /**
     * Simpan koreksi IMEI pasca-push dan selaraskan ke Accurate Online
     */
    public function savePushedImeiCorrection()
    {
        if (!Auth::user()->can('correct-inbound-imei')) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki izin untuk tindakan ini.', type: 'error');
            return;
        }

        $this->correctionErrorMessage = '';

        if (empty(trim($this->correctingNewImei))) {
            $this->correctionErrorMessage = 'Nomor IMEI baru tidak boleh kosong.';
            return;
        }

        if (empty(trim($this->correctingReason)) || strlen(trim($this->correctingReason)) < 5) {
            $this->correctionErrorMessage = 'Alasan koreksi wajib diisi (minimal 5 karakter).';
            return;
        }

        $inspection = DeviceInspection::find($this->correctingInspectionId);
        if (!$inspection) {
            $this->closePushedImeiCorrectionModal();
            $this->dispatch('toast', title: 'Error', message: 'Data inspeksi tidak ditemukan.', type: 'error');
            return;
        }

        try {
            $service = app(\App\Services\InboundImeiCorrectionService::class);
            $res = $service->correctPushedImei(
                $inspection,
                $this->correctingNewImei,
                $this->correctingReason,
                Auth::id(),
                $this->syncAccurateOnCorrection
            );

            $this->closePushedImeiCorrectionModal();
            $this->po->refresh();
            $this->dispatch('toast', title: 'Koreksi Berhasil', message: $res['message'], type: 'success');
        } catch (\Throwable $e) {
            $this->correctionErrorMessage = $e->getMessage();
            $this->dispatch('toast', title: 'Gagal Koreksi', message: $e->getMessage(), type: 'error');
        }
    }

    /**
     * Cek izin otorisasi untuk menukar (swap) 2 IMEI antar item PO
     */
    public function canSwapImei(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        return $user->can('correct-inbound-imei')
            || $user->hasRole(['admin', 'superadmin', 'Admin', 'Super Admin']);
    }

    public function openSwapImeiModal(?int $preselectedInspectionId = null): void
    {
        if (!$this->canSwapImei()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki hak akses untuk menukar (swap) IMEI.', type: 'error');
            return;
        }

        $this->swapInspectionAId = $preselectedInspectionId;
        $this->swapInspectionBId = null;
        $this->swapSearchImeiB = '';
        $this->swapReason = '';
        $this->swapSyncAccurate = true;
        $this->swapAllowSoldOrderResync = false;
        $this->swapErrorMessage = '';
        $this->swapPreview = null;
        $this->showSwapModal = true;
    }

    public function closeSwapImeiModal(): void
    {
        $this->showSwapModal = false;
        $this->swapInspectionAId = null;
        $this->swapInspectionBId = null;
        $this->swapSearchImeiB = '';
        $this->swapReason = '';
        $this->swapSyncAccurate = true;
        $this->swapAllowSoldOrderResync = false;
        $this->swapErrorMessage = '';
        $this->swapPreview = null;
    }

    public function updatedSwapInspectionAId(): void
    {
        $this->swapAllowSoldOrderResync = false;
        $this->swapErrorMessage = '';
        $this->refreshSwapPreview();
    }

    public function updatedSwapInspectionBId(): void
    {
        $this->swapAllowSoldOrderResync = false;
        $this->swapErrorMessage = '';
        $this->refreshSwapPreview();
    }

    /**
     * Cari IMEI pasangan (Unit B) dari PO lain dalam Unit Bisnis yang sama
     */
    public function findCrossPoInspectionB(): void
    {
        $this->swapErrorMessage = '';
        $targetImei = strtoupper(trim($this->swapSearchImeiB));

        if ($targetImei === '') {
            $this->swapErrorMessage = 'Masukkan nomor IMEI pasangan yang ingin dicari.';
            return;
        }

        $dbSource = strtolower(trim((string) ($this->po->database_source ?? 'syihab')));

        $found = DeviceInspection::query()
            ->where('imei', $targetImei)
            ->where('inspectable_type', PurchaseOrderItem::class)
            ->whereHasMorph('inspectable', [PurchaseOrderItem::class], function ($q) use ($dbSource) {
                $q->whereHas('purchaseOrder', function ($poQ) use ($dbSource) {
                    $poQ->whereRaw('LOWER(TRIM(database_source)) = ?', [$dbSource]);
                });
            })
            ->latest('id')
            ->first();

        if (!$found) {
            $this->swapErrorMessage = "IMEI {$targetImei} tidak ditemukan pada QC Inbound PO Unit Bisnis '{$dbSource}'.";
            return;
        }

        if ($this->swapInspectionAId && (int) $found->id === (int) $this->swapInspectionAId) {
            $this->swapErrorMessage = 'IMEI pasangan tidak boleh sama dengan Unit A.';
            return;
        }

        $this->swapInspectionBId = (int) $found->id;
        $this->swapAllowSoldOrderResync = false;
        $this->refreshSwapPreview();
    }

    public function refreshSwapPreview(): void
    {
        $this->swapPreview = null;

        if (!$this->swapInspectionAId || !$this->swapInspectionBId) {
            return;
        }

        $insA = DeviceInspection::find($this->swapInspectionAId);
        $insB = DeviceInspection::find($this->swapInspectionBId);

        if (!$insA || !$insB) {
            return;
        }

        $this->swapPreview = app(\App\Services\InboundImeiCorrectionService::class)->previewSwap($insA, $insB);
    }

    public function executeSwapImei(): void
    {
        if (!$this->canSwapImei()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki hak akses untuk menukar (swap) IMEI.', type: 'error');
            return;
        }

        $this->swapErrorMessage = '';

        if (!$this->swapInspectionAId || !$this->swapInspectionBId) {
            $this->swapErrorMessage = 'Pilih Unit A dan Unit B terlebih dahulu.';
            return;
        }

        if (strlen(trim($this->swapReason)) < 5) {
            $this->swapErrorMessage = 'Alasan tukar IMEI wajib diisi (minimal 5 karakter).';
            return;
        }

        $insA = DeviceInspection::find($this->swapInspectionAId);
        $insB = DeviceInspection::find($this->swapInspectionBId);

        if (!$insA || !$insB) {
            $this->swapErrorMessage = 'Salah satu data inspeksi unit tidak ditemukan.';
            return;
        }

        try {
            $service = app(\App\Services\InboundImeiCorrectionService::class);
            $preview = $service->previewSwap($insA, $insB);
            $this->swapPreview = $preview;

            if (!$preview['valid']) {
                $this->swapErrorMessage = implode(' ', $preview['blockers']);
                return;
            }

            if ($preview['has_sold_unit'] && !$this->swapAllowSoldOrderResync) {
                $this->swapErrorMessage = 'Harap centang konfirmasi Rollback & Terbitkan Ulang faktur penjualan terlebih dahulu.';
                return;
            }

            $res = $service->swapInboundImeis(
                $insA,
                $insB,
                $this->swapReason,
                (int) Auth::id(),
                $this->swapSyncAccurate,
                $this->swapAllowSoldOrderResync
            );

            $this->closeSwapImeiModal();
            $this->po->refresh()->load('items.inspections');
            $this->dispatch(
                'toast',
                title: !empty($res['partial']) ? 'Swap Berhasil (Perlu Re-sync Faktur)' : 'Swap IMEI Berhasil',
                message: $res['message'],
                type: !empty($res['partial']) ? 'warning' : 'success'
            );
        } catch (\Throwable $e) {
            $this->swapErrorMessage = $e->getMessage();
            $this->dispatch('toast', title: 'Gagal Swap IMEI', message: $e->getMessage(), type: 'error');
        }
    }

    public function deleteQc($inspectionId)
    {
        /** @var DeviceInspection|null $inspection */
        $inspection = DeviceInspection::where('id', $inspectionId)->first();
        if ($inspection) {
            /** @var PurchaseOrderItem|null $item */
            $item = PurchaseOrderItem::where('id', $inspection->inspectable_id)->first();
            $inspection->delete();
            if ($item) {
                $item->decrement('quantity_received');
            }
            $this->po->refresh();
        }
    }

    /**
     * Cek izin otorisasi untuk mengubah / mengoreksi quantity_received
     */
    public function canEditQuantity(): bool
    {
        $user = Auth::user();
        if (!$user) return false;

        return $user->can('edit-inbound-qty')
            || $user->can('correct-inbound-imei')
            || $user->can('manage-inbound')
            || $user->hasRole(['admin', 'superadmin', 'Admin', 'Super Admin']);
    }

    /**
     * Buka modal koreksi langsung kuantitas diterima (quantity_received) per item
     */
    public function openEditQtyModal(int $itemId)
    {
        if (!$this->canEditQuantity()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki hak akses untuk mengubah kuantitas diterima.', type: 'error');
            return;
        }

        $item = $this->po->items->where('id', $itemId)->first();
        if (!$item) {
            $this->dispatch('toast', title: 'Error', message: 'Item pesanan tidak ditemukan.', type: 'error');
            return;
        }

        $this->editingQtyItemId = $itemId;
        $this->newQuantityReceived = (int)$item->quantity_received;
        $this->editQtyReason = '';
        $this->editQtyErrorMessage = '';
        $this->showEditQtyModal = true;
    }

    public function closeEditQtyModal()
    {
        $this->showEditQtyModal = false;
        $this->editingQtyItemId = null;
        $this->newQuantityReceived = 0;
        $this->editQtyReason = '';
        $this->editQtyErrorMessage = '';
    }

    /**
     * Pintasan modal: Set kuantitas sesuai total scan IMEI pada item ini
     */
    public function setQtyToInspections()
    {
        if (!$this->editingQtyItemId) return;
        $item = $this->po->items->where('id', $this->editingQtyItemId)->first();
        if ($item) {
            $this->newQuantityReceived = $item->inspections->count();
        }
    }

    /**
     * Pintasan modal: Set kuantitas sesuai target pesanan PO
     */
    public function setQtyToOrdered()
    {
        if (!$this->editingQtyItemId) return;
        $item = $this->po->items->where('id', $this->editingQtyItemId)->first();
        if ($item) {
            $this->newQuantityReceived = (int)$item->quantity_ordered;
        }
    }

    /**
     * Pintasan modal: Set kuantitas sesuai yang sudah tersinkron ke Accurate
     */
    public function setQtyToPushed()
    {
        if (!$this->editingQtyItemId) return;
        $item = $this->po->items->where('id', $this->editingQtyItemId)->first();
        if ($item) {
            $this->newQuantityReceived = (int)$item->quantity_pushed;
        }
    }

    /**
     * Simpan perubahan kuantitas diterima ke database
     */
    public function saveEditQty()
    {
        if (!$this->canEditQuantity()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki hak akses.', type: 'error');
            return;
        }

        $this->editQtyErrorMessage = '';

        if (!$this->editingQtyItemId) {
            $this->closeEditQtyModal();
            return;
        }

        /** @var PurchaseOrderItem|null $item */
        $item = $this->po->items->where('id', $this->editingQtyItemId)->first();
        if (!$item) {
            $this->closeEditQtyModal();
            $this->dispatch('toast', title: 'Error', message: 'Item pesanan tidak ditemukan.', type: 'error');
            return;
        }

        $newQty = (int)$this->newQuantityReceived;
        if ($newQty < 0) {
            $this->editQtyErrorMessage = 'Kuantitas diterima tidak boleh kurang dari 0.';
            return;
        }

        $oldQty = (int)$item->quantity_received;
        $item->quantity_received = $newQty;
        $item->save();

        Log::info("Koreksi Inbound Qty: Item ID {$item->id} ({$item->item_name}) Qty Received diubah dari {$oldQty} ke {$newQty} oleh User ID " . Auth::id() . ($this->editQtyReason ? " | Alasan: {$this->editQtyReason}" : ''));

        $this->closeEditQtyModal();
        $this->po->refresh();
        $this->dispatch('toast', title: 'Berhasil', message: "Kuantitas diterima untuk {$item->item_name} berhasil diubah menjadi {$newQty} unit.", type: 'success');
    }

    /**
     * 1-Klik Selaraskan Qty Diterima dengan jumlah hasil scan IMEI
     */
    public function quickSyncQtyWithInspections(int $itemId)
    {
        if (!$this->canEditQuantity()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki hak akses untuk menyelaraskan kuantitas.', type: 'error');
            return;
        }

        /** @var PurchaseOrderItem|null $item */
        $item = $this->po->items->where('id', $itemId)->first();
        if (!$item) return;

        $inspectionsCount = $item->inspections->count();
        $oldQty = (int)$item->quantity_received;

        $item->quantity_received = $inspectionsCount;
        $item->save();

        Log::info("Quick Sync Inbound Qty: Item ID {$item->id} ({$item->item_name}) Qty diselaraskan dari {$oldQty} ke {$inspectionsCount} (sesuai IMEI scan) oleh User ID " . Auth::id());

        $this->po->refresh();
        $this->dispatch('toast', title: 'Kuantitas Diselaraskan', message: "Kuantitas {$item->item_name} berhasil diselaraskan dari {$oldQty} menjadi {$inspectionsCount} unit sesuai hasil scan IMEI.", type: 'success');
    }

    public function openConfirmModal()
    {
        $this->errorMessage = '';
        $this->successMessage = '';

        $received = $this->po->items->sum('quantity_received');
        if ($received === 0) {
            $this->dispatch('toast', title: 'Peringatan', message: 'Belum ada item yang di-scan untuk diterima.', type: 'warning');
            return;
        }

        $hasUnpushed = false;
        foreach ($this->po->items as $item) {
            if (($item->quantity_received - $item->quantity_pushed) > 0) {
                $hasUnpushed = true;
                break;
            }
        }

        if (!$hasUnpushed) {
            $this->dispatch('toast', title: 'Info', message: 'Semua item yang discan sudah berhasil dikirim ke Accurate sebelumnya.', type: 'info');
            return;
        }

        if (!$this->selectedWarehouseId) {
            $this->selectedWarehouseId = Auth::user()->warehouse_id 
                ?? \App\Models\Warehouse::where('business_unit_id', Auth::user()->getActiveBusinessUnitId() ?? 2)->first()?->id;
        }

        $this->showConfirmModal = true;
    }

    public function closeConfirmModal()
    {
        $this->showConfirmModal = false;
    }

    public function completeReceiveItem()
    {
        // Validasi
        $ordered = $this->po->items->sum('quantity_ordered');
        $received = $this->po->items->sum('quantity_received');

        if ($received === 0) {
            $this->dispatch('admin-alert', type: 'error', message: 'Tidak ada item yang di-scan.');
            $this->showConfirmModal = false;
            return;
        }

        // Jika tidak 100%, tandai PARTIAL, jika 100% COMPLETED. 
        // Accurate akan mencatat apa yang dipush.
        $status = ($received < $ordered) ? 'PARTIAL' : 'COMPLETED';

        try {
            $service = app(AccurateService::class);
            list($host, $token, $secretKey) = $service->getCredentials($this->po->database_source);

            $targetWarehouse = \App\Models\Warehouse::find($this->selectedWarehouseId) ?? Auth::user()->warehouse;
            if (!$targetWarehouse) {
                $this->dispatch('toast', title: 'Peringatan', message: 'Gudang tujuan penerimaan belum dipilih atau user belum memiliki penempatan gudang.', type: 'warning');
                return;
            }
            $targetWarehouseName = $targetWarehouse->name;

            // Kita tidak perlu memisahkan item menjadi chunk yang berbeda (chunking) 
            // karena kita sekarang mengirimkan purchaseOrderDetailId.
            $detailItems = [];

            foreach ($this->po->items as $item) {
                $qtyToPush = $item->quantity_received - $item->quantity_pushed;

                if ($qtyToPush > 0) {
                    $serialNumbers = [];
                    foreach ($item->inspections as $ins) {
                        if (!$ins->is_pushed) {
                            $serialNumbers[] = [
                                'serialNumberNo' => $ins->imei,
                                'quantity' => 1
                            ];
                        }
                    }

                    $detailData = [
                        'itemNo' => $item->item_no,
                        'unitPrice' => (float)$item->unit_price,
                        'quantity' => (float)$qtyToPush,
                        'purchaseOrderNumber' => $this->po->po_number,
                        'warehouseName' => $targetWarehouseName
                    ];

                    if ($item->accurate_detail_id) {
                        $detailData['purchaseOrderDetailId'] = $item->accurate_detail_id;
                    }

                    if (!empty($serialNumbers)) {
                        $detailData['detailSerialNumber'] = $serialNumbers;
                    }

                    $detailItems[] = $detailData;
                }
            }

            if (empty($detailItems)) {
                $this->dispatch('toast', title: 'Info', message: 'Semua item yang discan sudah berhasil dikirim ke Accurate sebelumnya.', type: 'info');
                $this->showConfirmModal = false;
                return;
            }

            $baseSj = 'SJ-' . $this->po->po_number;
            $successCount = 0;
            $errorMessages = [];
            $allSuccess = true;

            $suffix = '-' . date('His');
            $maxBaseLen = 30 - strlen($suffix);
            $receiveNumber = substr($baseSj, 0, $maxBaseLen) . $suffix;

            $poBu = \App\Models\BusinessUnit::where('code', $this->po->database_source)->first();
            $rawBranchName = Auth::user()->branch->name ?? null;
            $accurateBranchName = ($poBu && $rawBranchName) ? $poBu->resolveAccurateBranchName($rawBranchName) : $rawBranchName;

            $payload = [
                'receiveNumber' => $receiveNumber,
                'vendorNo' => $this->po->vendor->vendor_no ?? '',
                'warehouseName' => $targetWarehouseName,
                'detailItem' => $detailItems,
                'branchName' => $accurateBranchName
            ];

            $timestamp = now()->toIso8601String();
            $signature = hash_hmac('sha256', $timestamp, $secretKey);

            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'Authorization'   => 'Bearer ' . $token,
                'X-Api-Timestamp' => $timestamp,
                'X-Api-Signature' => $signature,
                'Content-Type'    => 'application/json',
            ])->post($host . '/receive-item/save.do', $payload);

            if ($response->successful() && isset($response->json()['s']) && $response->json()['s'] === true) {
                $successCount++;
            } else {
                $allSuccess = false;
                $err = 'Error dari Accurate.';
                if (isset($response->json()['d']) && is_array($response->json()['d'])) {
                    $err = implode(', ', $response->json()['d']);
                }
                $errorMessages[] = $err;
                Log::error('Accurate Receive Item Error: ' . $response->body());
            }

            if ($successCount > 0) {
                // Update tracking status loka
                $this->po->update(['status' => $status]);
                foreach ($this->po->items as $item) {
                    if ($item->quantity_received > $item->quantity_pushed) {
                        $item->quantity_pushed = $item->quantity_received;
                        $item->save();

                        foreach ($item->inspections as $ins) {
                            if (!$ins->is_pushed) {
                                $ins->is_pushed = true;
                                $ins->save();
                            }
                        }
                    }
                }
            }

            $this->showConfirmModal = false;

            if ($allSuccess) {
                $this->dispatch('toast', title: 'Berhasil', message: 'Sinkronisasi Penerimaan Barang ke Accurate berhasil.', type: 'success');
            } else if ($successCount > 0) {
                $this->dispatch('toast', title: 'Berhasil Sebagian', message: 'Sebagian data berhasil dikirim, namun ada error: ' . implode(' | ', $errorMessages), type: 'warning');
            } else {
                $this->dispatch('toast', title: 'Gagal', message: 'Gagal kirim ke Accurate: ' . implode(' | ', $errorMessages), type: 'error');
            }
        } catch (\Exception $e) {
            $this->errorMessage = "Error: " . $e->getMessage();
            $this->dispatch('toast', title: 'Error', message: $e->getMessage(), type: 'error');
        }
    }

    public function openMigrateModal()
    {
        $this->migrateErrorMessage = '';
        $this->sourcePoId = null;
        $this->itemMappings = [];
        $this->migrateOption = 'move';
        $this->resetPushedStatus = true;
        $this->showMigrateModal = true;
    }

    public function closeMigrateModal()
    {
        $this->showMigrateModal = false;
        $this->sourcePoId = null;
        $this->itemMappings = [];
        $this->migrateErrorMessage = '';
    }

    public function updatedSourcePoId($poId)
    {
        $this->migrateErrorMessage = '';
        $this->itemMappings = [];

        if (!$poId) {
            return;
        }

        /** @var PurchaseOrder|null $sourcePo */
        $sourcePo = PurchaseOrder::with(['items.inspections', 'items.productAccurate'])->where('id', $poId)->first();
        if (!$sourcePo) {
            return;
        }

        // Smart Auto-Matching
        foreach ($this->po->items as $targetItem) {
            $bestMatchId = null;

            // 1. Coba cari yang nama item persis sama
            $exactMatch = $sourcePo->items->first(function ($sItem) use ($targetItem) {
                return strtolower(trim($sItem->item_name)) === strtolower(trim($targetItem->item_name)) && $sItem->inspections->count() > 0;
            });

            if ($exactMatch) {
                $bestMatchId = $exactMatch->id;
            } else {
                // 2. Coba cari yang mengandung kata kunci sama dan punya data inspeksi
                $cleanTargetName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $targetItem->item_name));
                $fuzzyMatch = $sourcePo->items->first(function ($sItem) use ($cleanTargetName) {
                    $cleanSourceName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $sItem->item_name));
                    return $sItem->inspections->count() > 0 && (
                        str_contains($cleanTargetName, $cleanSourceName) || str_contains($cleanSourceName, $cleanTargetName)
                    );
                });

                if ($fuzzyMatch) {
                    $bestMatchId = $fuzzyMatch->id;
                }
            }

            $this->itemMappings[$targetItem->id] = $bestMatchId;
        }
    }

    public function executeMigration()
    {
        $this->migrateErrorMessage = '';

        if (!$this->sourcePoId) {
            $this->migrateErrorMessage = 'Silakan pilih PO asal yang akan disalin.';
            return;
        }

        /** @var PurchaseOrder|null $sourcePo */
        $sourcePo = PurchaseOrder::with(['items.inspections'])->where('id', $this->sourcePoId)->first();
        if (!$sourcePo) {
            $this->migrateErrorMessage = 'PO asal tidak ditemukan.';
            return;
        }

        // Validasi minimal ada 1 mapping yang dipilih
        $validMappings = array_filter($this->itemMappings, function ($sourceItemId) {
            return !empty($sourceItemId);
        });

        if (empty($validMappings)) {
            $this->migrateErrorMessage = 'Pilih minimal satu item sumber untuk dipindahkan.';
            return;
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($sourcePo, $validMappings) {
                $totalMigrated = 0;

                foreach ($validMappings as $targetItemId => $sourceItemId) {
                    /** @var PurchaseOrderItem|null $targetItem */
                    $targetItem = PurchaseOrderItem::where('id', $targetItemId)->first();
                    /** @var PurchaseOrderItem|null $sourceItem */
                    $sourceItem = PurchaseOrderItem::with('inspections')->where('id', $sourceItemId)->first();

                    if (!$targetItem || !$sourceItem) {
                        continue;
                    }

                    $inspections = $sourceItem->inspections;
                    if ($inspections->isEmpty()) {
                        continue;
                    }

                    foreach ($inspections as $ins) {
                        if ($this->migrateOption === 'move') {
                            $ins->inspectable_id = $targetItem->id;
                            if ($this->resetPushedStatus) {
                                $ins->is_pushed = false;
                            }
                            $ins->save();
                            $totalMigrated++;
                        } else {
                            // Copy mode
                            DeviceInspection::create([
                                'inspectable_type'          => PurchaseOrderItem::class,
                                'inspectable_id'            => $targetItem->id,
                                'second_product_variant_id' => $ins->second_product_variant_id,
                                'qc_template_id'            => $ins->qc_template_id,
                                'imei'                      => $ins->imei,
                                'label'                     => $ins->label ?? 'QC Inbound PO Grosir',
                                'checklist_results'         => $ins->checklist_results,
                                'passed_count'              => $ins->passed_count,
                                'failed_count'              => $ins->failed_count,
                                'total_items'               => $ins->total_items,
                                'verdict'                   => $ins->verdict,
                                'notes'                     => $ins->notes,
                                'is_pushed'                 => false,
                                'inspected_by'              => Auth::id() ?? $ins->inspected_by,
                                'inspected_at'              => now(),
                            ]);
                            $totalMigrated++;
                        }
                    }

                    // Update quantity_received
                    $targetItem->quantity_received = $targetItem->inspections()->count();
                    $targetItem->save();

                    if ($this->migrateOption === 'move') {
                        $sourceItem->quantity_received = $sourceItem->inspections()->count();
                        $sourceItem->save();
                    }
                }

                $this->po->refresh();
                if ($this->migrateOption === 'move') {
                    $sourcePo->refresh();
                }
            });

            $this->closeMigrateModal();
            $this->dispatch('toast', title: 'Berhasil Migrasi Data', message: 'Data hasil scan IMEI berhasil dipindahkan ke PO ini dan siap dipush ke Accurate.', type: 'success');
        } catch (\Exception $e) {
            Log::error('Inbound PO Migration Error: ' . $e->getMessage());
            $this->migrateErrorMessage = 'Terjadi kesalahan saat migrasi data: ' . $e->getMessage();
        }
    }

    public function render()
    {
        $buId = Auth::user()->getActiveBusinessUnitId() ?? Auth::user()->business_unit_id ?? 2;
        $availableWarehouses = \App\Models\Warehouse::where('business_unit_id', $buId)
            ->whereNotNull('warehouse_id')
            ->orderBy('name')
            ->get();

        $availableSourcePos = PurchaseOrder::where('id', '!=', $this->po->id)
            ->whereHas('items.inspections')
            ->orderBy('id', 'desc')
            ->take(30)
            ->get();

        /** @var PurchaseOrder|null $sourcePoObj */
        $sourcePoObj = $this->sourcePoId 
            ? PurchaseOrder::with(['items.inspections', 'items.productAccurate'])->where('id', $this->sourcePoId)->first() 
            : null;

        $poInspections = $this->po->items->flatMap(function ($item) {
            return $item->inspections->map(function ($ins) use ($item) {
                return [
                    'id' => (int) $ins->id,
                    'imei' => (string) $ins->imei,
                    'is_pushed' => (bool) $ins->is_pushed,
                    'po_item_id' => (int) $item->id,
                    'item_no' => (string) $item->item_no,
                    'item_name' => (string) $item->item_name,
                ];
            });
        })->values();

        return view('livewire.zoffline.inbound.scan', [
            'availableWarehouses' => $availableWarehouses,
            'availableSourcePos'  => $availableSourcePos,
            'sourcePoObj'         => $sourcePoObj,
            'poInspections'       => $poInspections,
            'po'                  => $this->po
        ]);
    }
}
