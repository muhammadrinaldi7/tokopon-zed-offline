<?php

namespace App\Livewire\Admin\Orders;

use App\Mail\SalesReceiptMail;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\Employe;
use App\Models\Order;
use App\Models\OrderIssue;
use App\Models\OrderResetLog;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\PurchaseOrder;
use App\Models\SellPhone;
use App\Models\SellPhoneIssue;
use App\Models\SellPhoneResetLog;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\MessageDispatchService;
use App\Services\TradeInSettlementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin', ['title' => 'Kelola Transaksi'])]
class OrderManagement extends Component
{
    use WithPagination;

    // ─── Tab Utama: Penjualan vs Pembelian ───
    public string $transactionType = 'sales'; // 'sales' | 'buyback' | 'purchase_orders'

    // ─── Filter Umum ───
    public $search = '';
    public $statusFilter = '';
    public $warehouseFilter = '';
    public $channelFilter = '';
    public $businessUnitFilter = '';
    public $buybackTypeFilter = 'all'; // 'all' | 'jual_putus' | 'trade_in'
    public $datePreset = 'all'; // 'all' | 'today' | 'yesterday' | 'this_week' | 'this_month' | 'last_month' | 'custom'
    public $startDate = '';
    public $endDate = '';

    // ─── Properties for Receipt Modal (Order) ───
    public $showReceiptModal = false;
    public $completedOrder = null;

    // ─── Properties for Mobile Payment Verification Modal ───
    public $showVerificationModal = false;
    public $selectedMobileOrder = null;
    public $verificationWarehouseId = null;
    public $verificationBranchName = null;
    public $verificationSalesId = null;
    public $verificationItemSns = []; // [order_item_id => serial_number]

    // ─── Properties for Issue Modal (Order) ───
    public $showIssueModal = false;
    public $selectedOrderForIssue = null;
    public $issueCategory = 'SALAH_METODE_BAYAR';
    public $issueComment = '';

    // ─── Properties for Detail PO Supplier Modal ───
    public bool $showPoDetailModal = false;
    public ?PurchaseOrder $selectedPurchaseOrder = null;

    // ─── Properties for Detail Pembelian HP (Quick View) Modal ───
    public bool $showSellPhoneDetailModal = false;
    public ?SellPhone $selectedSellPhone = null;

    // ─── Properties for Modal Edit Status Aman ───
    public bool $showEditStatusModal = false;
    public string $editTargetType = ''; // 'order' | 'sell_phone' | 'purchase_order'
    public ?int $editTargetId = null;
    public string $editTargetCode = '';
    public string $editTargetParty = '';
    public string $editCurrentStatus = '';
    public string $editNewStatus = '';
    public string $editStatusReason = '';
    public bool $editSyncStockAndSn = false;
    public bool $editReleaseTradeIn = true;
    public bool $editHasLinkedTradeIn = false;
    public string $editAccurateRefInput = '';
    public array $editImpactWarnings = [];
    public $editAuditLogs = [];

    protected $queryString = [
        'transactionType'    => ['except' => 'sales'],
        'search'             => ['except' => ''],
        'statusFilter'       => ['except' => ''],
        'businessUnitFilter' => ['except' => ''],
        'datePreset'         => ['except' => 'all'],
    ];

    public function mount(): void
    {
        if ($this->datePreset && $this->datePreset !== 'all' && $this->datePreset !== 'custom') {
            $this->applyDatePreset($this->datePreset);
        }
    }

    public function setTransactionType(string $type): void
    {
        if (in_array($type, ['sales', 'buyback', 'purchase_orders'], true)) {
            $this->transactionType = $type;
            $this->statusFilter = '';
            $this->channelFilter = '';
            $this->buybackTypeFilter = 'all';
            $this->resetPage();
        }
    }

    public function setDatePreset(string $preset): void
    {
        $this->datePreset = $preset;
        $this->applyDatePreset($preset);
        $this->resetPage();
    }

    protected function applyDatePreset(string $preset): void
    {
        $now = Carbon::now();
        match ($preset) {
            'today' => [
                $this->startDate = $now->copy()->startOfDay()->toDateString(),
                $this->endDate   = $now->copy()->endOfDay()->toDateString(),
            ],
            'yesterday' => [
                $this->startDate = $now->copy()->subDay()->startOfDay()->toDateString(),
                $this->endDate   = $now->copy()->subDay()->endOfDay()->toDateString(),
            ],
            'this_week' => [
                $this->startDate = $now->copy()->startOfWeek()->toDateString(),
                $this->endDate   = $now->copy()->endOfWeek()->toDateString(),
            ],
            'this_month' => [
                $this->startDate = $now->copy()->startOfMonth()->toDateString(),
                $this->endDate   = $now->copy()->endOfMonth()->toDateString(),
            ],
            'last_month' => [
                $this->startDate = $now->copy()->subMonth()->startOfMonth()->toDateString(),
                $this->endDate   = $now->copy()->subMonth()->endOfMonth()->toDateString(),
            ],
            'all' => [
                $this->startDate = '',
                $this->endDate   = '',
            ],
            default => null,
        };
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'warehouseFilter', 'channelFilter', 'businessUnitFilter']);
        $this->buybackTypeFilter = 'all';
        $this->setDatePreset('all');
    }

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingStatusFilter(): void { $this->resetPage(); }
    public function updatingWarehouseFilter(): void { $this->resetPage(); }
    public function updatingChannelFilter(): void { $this->resetPage(); }
    public function updatingBusinessUnitFilter(): void { $this->resetPage(); }
    public function updatingBuybackTypeFilter(): void { $this->resetPage(); }
    public function updatedStartDate(): void { $this->datePreset = 'custom'; $this->resetPage(); }
    public function updatedEndDate(): void { $this->datePreset = 'custom'; $this->resetPage(); }

    // ─── Status Options Helper ──────────────────────────────────────────
    public static function orderStatuses(): array
    {
        return [
            'DRAFT'                => 'Draft POS',
            'DRAFT_LOADED'         => 'Draft Dimuat POS',
            'WAITING_PAYMENT'      => 'Menunggu Bayar (Mobile)',
            'WAITING_VERIFICATION' => 'Verifikasi Bukti (Mobile)',
            'PENDING'              => 'Pending',
            'PROCESSING'           => 'Diproses',
            'SHIPPED'              => 'Dikirim',
            'PIUTANG'              => 'Piutang Toko',
            'SALES_ORDER'          => 'Sales Order (SO)',
            'SO_PENDING'           => 'SO Pending',
            'PAID'                 => 'Dibayar (Paid)',
            'COMPLETED'            => 'Selesai (Completed)',
            'RETURNED'             => 'Diretur',
            'CANCELLED'            => 'Dibatalkan',
        ];
    }

    public static function sellPhoneStatuses(): array
    {
        return [
            'PENDING'            => 'Pending',
            'OFFERED'            => 'Penawaran Dikirim',
            'REVISED_OFFER'      => 'Revisi Penawaran',
            'WAITING_FOR_DEVICE' => 'Menunggu Unit',
            'PENDING_APPROVAL'   => 'Menunggu Approval SPV',
            'INSPECTING'         => 'Inspeksi QC',
            'TRADE_IN_READY'     => 'Siap Trade-In POS',
            'PAYING'             => 'Menunggu Transfer Finance',
            'COMPLETED'          => 'Selesai (Completed)',
            'CANCELLED'          => 'Dibatalkan',
            'REJECTED'           => 'Ditolak',
        ];
    }

    public static function purchaseOrderStatuses(): array
    {
        return [
            'PENDING'   => 'Pending (Belum Diterima)',
            'PARTIAL'   => 'Sebagian Diterima (Partial)',
            'COMPLETED' => 'Selesai (Completed)',
        ];
    }

    // ─── Modal Edit Status Aman ─────────────────────────────────────────
    public function openEditStatusModal(string $type, int $id): void
    {
        if (!$this->canEditTransactionStatus()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki izin untuk mengubah status transaksi.', type: 'error');
            return;
        }

        $this->resetValidation(['editNewStatus', 'editStatusReason']);
        $this->editTargetType = $type;
        $this->editTargetId = $id;
        $this->editStatusReason = '';
        $this->editSyncStockAndSn = false;
        $this->editReleaseTradeIn = true;
        $this->editHasLinkedTradeIn = false;
        $this->editAccurateRefInput = '';
        $this->editImpactWarnings = [];
        $this->editAuditLogs = [];

        if ($type === 'order') {
            $order = Order::with(['user', 'accurateDocs', 'linkedSellPhone', 'resetLogs.resetBy'])->find($id);
            if (!$order) {
                $this->dispatch('toast', title: 'Tidak Ditemukan', message: 'Data order tidak ditemukan.', type: 'error');
                return;
            }
            $this->editTargetCode = $order->order_number;
            $this->editTargetParty = $order->user?->name ?? 'Pelanggan Umum';
            $this->editCurrentStatus = (string) $order->order_status;
            $this->editNewStatus = (string) $order->order_status;
            $this->editAccurateRefInput = (string) ($order->accurate_invoice_no ?? '');

            $hasAccDocs = !empty($order->accurate_invoice_no) || $order->accurateDocs->where('status', 'SUCCESS')->isNotEmpty();
            if ($hasAccDocs) {
                $docRef = $order->accurate_invoice_no ?: $order->accurateDocs->where('status', 'SUCCESS')->pluck('doc_number')->implode(', ');
                $this->editImpactWarnings[] = "Order ini memiliki dokumen Accurate aktif ({$docRef}). Mengubah status di sini HANYA mengubah database lokal (tidak menghapus dokumen di Accurate). Untuk pembatalan penuh beserta Accurate, gunakan menu Reset ke Draft.";
            }
            $linkedTradeInId = $order->linked_sell_phone_id
                ?: SellPhone::where('linked_order_id', $order->id)->value('id');
            if ($linkedTradeInId) {
                $this->editHasLinkedTradeIn = true;
                $this->editImpactWarnings[] = "Order ini terhubung ke transaksi Trade-In #SPL-{$linkedTradeInId}. Jika dibatalkan/di-draft, centang opsi pelepasan unit agar bisa ditarik lagi di POS.";
            }

            $this->editAuditLogs = $order->resetLogs()
                ->with('resetBy')
                ->latest('id')
                ->take(5)
                ->get()
                ->map(fn($l) => [
                    'action' => $l->action_type ?? 'RESET_TO_DRAFT',
                    'from'   => $l->previous_status,
                    'to'     => $l->new_status,
                    'reason' => $l->reason,
                    'actor'  => $l->resetBy?->name ?? 'Sistem',
                    'at'     => $l->created_at?->format('d M Y H:i'),
                ])->toArray();
        } elseif ($type === 'sell_phone') {
            $sp = SellPhone::with(['user', 'linkedOrder', 'resetLogs.resetBy'])->find($id);
            if (!$sp) {
                $this->dispatch('toast', title: 'Tidak Ditemukan', message: 'Data pembelian HP tidak ditemukan.', type: 'error');
                return;
            }
            $this->editTargetCode = '#SPL-' . $sp->id . ' (' . trim(($sp->phone_brand ?? '') . ' ' . ($sp->phone_model ?? '')) . ')';
            $this->editTargetParty = $sp->user?->name ?? 'Pelanggan';
            $this->editCurrentStatus = (string) $sp->status;
            $this->editNewStatus = (string) $sp->status;
            $this->editAccurateRefInput = (string) ($sp->invoice_number ?? '');

            if (!empty($sp->invoice_number) || !empty($sp->accurate_pp_clearing_no) || !empty($sp->accurate_pp_cash_no)) {
                $refs = array_filter([$sp->invoice_number, $sp->accurate_pp_clearing_no, $sp->accurate_pp_cash_no]);
                $this->editImpactWarnings[] = 'Pembelian ini memiliki referensi Accurate (' . implode(', ', $refs) . '). Edit status di sini hanya mengubah DB lokal; untuk hapus PI/PP di Accurate gunakan tombol Batal/Reset di Detail SellPhone.';
            }
            if ($sp->linked_order_id) {
                $this->editImpactWarnings[] = "Unit Trade-In ini terikat ke Order POS " . ($sp->linkedOrder?->order_number ?? ('#' . $sp->linked_order_id)) . '.';
            }

            $this->editAuditLogs = $sp->resetLogs()
                ->with('resetBy')
                ->latest('id')
                ->take(5)
                ->get()
                ->map(fn($l) => [
                    'action' => $l->action_type ?? 'STATUS_UPDATE',
                    'from'   => $l->previous_status,
                    'to'     => $l->new_status,
                    'reason' => $l->reason,
                    'actor'  => $l->resetBy?->name ?? 'Sistem',
                    'at'     => $l->created_at?->format('d M Y H:i'),
                ])->toArray();
        } elseif ($type === 'purchase_order') {
            $po = PurchaseOrder::with('vendor')->find($id);
            if (!$po) {
                $this->dispatch('toast', title: 'Tidak Ditemukan', message: 'Data PO Supplier tidak ditemukan.', type: 'error');
                return;
            }
            $this->editTargetCode = $po->po_number;
            $this->editTargetParty = $po->vendor?->vendor_name ?? 'Vendor';
            $this->editCurrentStatus = (string) $po->status;
            $this->editNewStatus = (string) $po->status;
            if (!empty($po->accurate_po_id)) {
                $this->editImpactWarnings[] = "PO ini tersinkron dari Accurate (ID: {$po->accurate_po_id}). Mengubah status hanya memengaruhi status penerimaan lokal.";
            }
        }

        $this->showEditStatusModal = true;
    }

    public function closeEditStatusModal(): void
    {
        $this->showEditStatusModal = false;
        $this->editTargetType = '';
        $this->editTargetId = null;
        $this->editTargetCode = '';
        $this->editTargetParty = '';
        $this->editCurrentStatus = '';
        $this->editNewStatus = '';
        $this->editStatusReason = '';
        $this->editSyncStockAndSn = false;
        $this->editReleaseTradeIn = true;
        $this->editHasLinkedTradeIn = false;
        $this->editAccurateRefInput = '';
        $this->editImpactWarnings = [];
        $this->editAuditLogs = [];
    }

    public function saveEditedStatus(): void
    {
        if (!$this->canEditTransactionStatus()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki izin mengubah status transaksi.', type: 'error');
            return;
        }

        $allowedMap = match ($this->editTargetType) {
            'order'          => array_keys(self::orderStatuses()),
            'sell_phone'     => array_keys(self::sellPhoneStatuses()),
            'purchase_order' => array_keys(self::purchaseOrderStatuses()),
            default          => [],
        };

        $this->validate([
            'editNewStatus'    => ['required', 'string', 'in:' . implode(',', $allowedMap)],
            'editStatusReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'editNewStatus.required'    => 'Status baru wajib dipilih.',
            'editNewStatus.in'          => 'Status baru tidak valid untuk tipe transaksi ini.',
            'editStatusReason.required' => 'Alasan perubahan status wajib diisi.',
            'editStatusReason.min'      => 'Alasan perubahan status minimal 5 karakter.',
        ]);

        $newStatus = $this->editNewStatus;
        $reason = trim($this->editStatusReason);
        $releasedTradeIn = null;

        try {
            DB::transaction(function () use ($newStatus, $reason, &$releasedTradeIn) {
                if ($this->editTargetType === 'order') {
                    $order = Order::with(['items', 'payments', 'accurateDocs'])->lockForUpdate()->findOrFail($this->editTargetId);
                    $oldStatus = (string) $order->order_status;

                    if ($oldStatus === $newStatus && trim($this->editAccurateRefInput) === (string) ($order->accurate_invoice_no ?? '')) {
                        throw new \Exception('Status baru sama dengan status saat ini.');
                    }

                    $updateData = ['order_status' => $newStatus];
                    if (trim($this->editAccurateRefInput) !== '' && $newStatus === 'COMPLETED') {
                        $updateData['accurate_invoice_no'] = trim($this->editAccurateRefInput);
                    }

                    // Opsional: kembalikan SN/IMEI & stok gudang lokal jika dibatalkan
                    $stockNotes = '';
                    if ($this->editSyncStockAndSn && in_array($newStatus, ['CANCELLED', 'DRAFT'], true) && !str_starts_with((string) $order->order_number, 'RET-')) {
                        $restoredSnCount = 0;
                        foreach ($order->items as $item) {
                            if (!empty($item->serial_number)) {
                                $sns = array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $item->serial_number) ?: []));
                                foreach ($sns as $sn) {
                                    $snRec = ProductSerialNumber::where('serial_number', $sn)
                                        ->when($order->business_unit_id, fn($q) => $q->where('business_unit_id', $order->business_unit_id))
                                        ->first();
                                    if ($snRec && $snRec->status !== 'Available') {
                                        $snRec->update(['status' => 'Available']);
                                        $restoredSnCount++;
                                    }
                                }
                            }
                            $whId = $order->warehouse_id ?: $order->handledBy?->warehouse_id;
                            if ($whId && $item->product_variant_type && $item->product_variant_id && (int) $item->qty > 0) {
                                $ws = WarehouseStock::firstOrCreate(
                                    [
                                        'warehouse_id' => $whId,
                                        'variant_id'   => $item->product_variant_id,
                                        'variant_type' => $item->product_variant_type,
                                    ],
                                    ['stock' => 0]
                                );
                                $ws->increment('stock', (int) $item->qty);
                            }
                        }
                        if ($restoredSnCount > 0) {
                            $stockNotes = " (SN dipulihkan ke Available: {$restoredSnCount})";
                        }
                    }

                    // Order::booted() akan otomatis mengurus Loyalty & Coupon rollback/earn saat order_status berubah
                    $order->update($updateData);

                    OrderResetLog::create([
                        'order_id'                       => $order->id,
                        'action_type'                    => 'STATUS_UPDATE',
                        'reset_by'                       => Auth::id(),
                        'reason'                         => "[EDIT STATUS: {$oldStatus} -> {$newStatus}] {$reason}{$stockNotes}",
                        'previous_status'                => $oldStatus,
                        'new_status'                     => $newStatus,
                        'previous_handled_by'            => $order->handled_by,
                        'new_handled_by'                 => $order->handled_by,
                        'previous_grand_total'           => (float) ($order->grand_total ?? 0),
                        'previous_accurate_invoice_no'   => $order->accurate_invoice_no,
                        'previous_accurate_so_number'    => $order->accurate_so_number,
                        'previous_payments_snapshot'     => $order->payments->toArray(),
                        'previous_accurate_docs_snapshot'=> $order->accurateDocs->toArray(),
                    ]);

                    // Lepas unit Trade-In yang terikat agar kembali siap ditarik di POS.
                    if ($this->editReleaseTradeIn && in_array($newStatus, ['CANCELLED', 'DRAFT'], true)) {
                        $releasedTradeIn = app(TradeInSettlementService::class)
                            ->releaseTradeInFromOrder($order, $reason, Auth::id());
                    }
                } elseif ($this->editTargetType === 'sell_phone') {
                    $sp = SellPhone::with(['handledBy', 'productAccurate'])->lockForUpdate()->findOrFail($this->editTargetId);
                    $oldStatus = (string) $sp->status;

                    if ($oldStatus === $newStatus && trim($this->editAccurateRefInput) === (string) ($sp->invoice_number ?? '')) {
                        throw new \Exception('Status baru sama dengan status saat ini.');
                    }

                    $updateData = ['status' => $newStatus];
                    if ($newStatus === 'CANCELLED' || $newStatus === 'REJECTED') {
                        $updateData['reject_reason'] = $reason;
                    }
                    if (trim($this->editAccurateRefInput) !== '' && $newStatus === 'COMPLETED') {
                        $updateData['invoice_number'] = trim($this->editAccurateRefInput);
                    }

                    if ($this->editSyncStockAndSn && in_array($newStatus, ['CANCELLED', 'REJECTED'], true) && !empty($sp->imei)) {
                        $snRec = ProductSerialNumber::where('serial_number', $sp->imei)
                            ->when($sp->business_unit_id, fn($q) => $q->where('business_unit_id', $sp->business_unit_id))
                            ->first();
                        if ($snRec) {
                            if ($snRec->status !== 'Available') {
                                throw new \Exception("Tidak dapat menghapus stok SN {$sp->imei} karena statusnya sudah '{$snRec->status}' (sudah terjual/terpakai).");
                            }
                            $snRec->delete();
                        }
                        $whId = $sp->handledBy?->warehouse_id;
                        if ($whId && $sp->product_accurate_id) {
                            $ws = WarehouseStock::where('warehouse_id', $whId)
                                ->where('variant_id', $sp->product_accurate_id)
                                ->where('variant_type', ProductAccurate::class)
                                ->first();
                            if ($ws && $ws->stock > 0) {
                                $ws->decrement('stock', 1);
                            }
                        }
                    }

                    // Jika diarahkan ke TRADE_IN_READY, bersihkan relasi order & nominal trade-in
                    // agar unit muncul lagi di daftar Trade-In POS.
                    if ($newStatus === 'TRADE_IN_READY') {
                        if (!$sp->is_trade_in) {
                            throw new \Exception('Status TRADE_IN_READY hanya untuk transaksi Trade-In.');
                        }

                        if ($sp->linked_order_id) {
                            $linkedOrder = $sp->linkedOrder ?: Order::find($sp->linked_order_id);
                            if ($linkedOrder && !in_array(strtoupper((string) $linkedOrder->order_status), ['CANCELLED', 'DRAFT', 'RETURNED'], true)) {
                                throw new \Exception("Unit Trade-In masih terikat ke Order aktif {$linkedOrder->order_number}. Batalkan atau reset order tersebut terlebih dahulu.");
                            }
                            if ($linkedOrder) {
                                $releasedTradeIn = app(TradeInSettlementService::class)
                                    ->releaseTradeInFromOrder($linkedOrder, $reason, Auth::id());
                            }
                        } else {
                            $releasedTradeIn = app(TradeInSettlementService::class)
                                ->resetSellPhoneToTradeInReady($sp, $reason, Auth::id());
                        }

                        $sp->refresh();
                        $updateData['reject_reason'] = null;
                    }

                    $sp->update($updateData);

                    SellPhoneResetLog::create([
                        'sell_phone_id'                => $sp->id,
                        'action_type'                  => 'STATUS_UPDATE',
                        'reset_by'                     => Auth::id(),
                        'reason'                       => "[EDIT STATUS: {$oldStatus} -> {$newStatus}] {$reason}",
                        'previous_status'              => $oldStatus,
                        'new_status'                   => $newStatus,
                        'previous_phone_model'         => $sp->phone_model,
                        'new_phone_model'              => $sp->phone_model,
                        'previous_item_no'             => $sp->productAccurate?->item_no,
                        'new_item_no'                  => $sp->productAccurate?->item_no,
                        'previous_product_accurate_id' => $sp->product_accurate_id,
                        'new_product_accurate_id'      => $sp->product_accurate_id,
                        'previous_appraised_value'     => $sp->appraised_value,
                        'new_appraised_value'          => $sp->appraised_value,
                        'previous_invoice_number'      => $sp->invoice_number,
                        'new_invoice_number'           => $updateData['invoice_number'] ?? $sp->invoice_number,
                    ]);
                } elseif ($this->editTargetType === 'purchase_order') {
                    $po = PurchaseOrder::lockForUpdate()->findOrFail($this->editTargetId);
                    $oldStatus = (string) $po->status;
                    if ($oldStatus === $newStatus) {
                        throw new \Exception('Status baru sama dengan status saat ini.');
                    }
                    $po->update([
                        'status'      => $newStatus,
                        'description' => trim(($po->description ? $po->description . "\n" : '') . "[EDIT STATUS {$oldStatus} -> {$newStatus} oleh " . (Auth::user()?->name ?? 'Admin') . " (" . now()->format('d/m/Y H:i') . ")] {$reason}"),
                    ]);
                }
            });

            $code = $this->editTargetCode;
            $this->closeEditStatusModal();
            $message = "Status transaksi {$code} berhasil diubah menjadi {$newStatus}.";
            if ($releasedTradeIn) {
                $message .= " Unit Trade-In #SPL-{$releasedTradeIn->id} berhasil dikembalikan ke TRADE_IN_READY (siap ditarik lagi di POS).";
            }
            $this->dispatch('toast', title: 'Status Diperbarui', message: $message, type: 'success');
        } catch (\Exception $e) {
            $this->addError('editNewStatus', $e->getMessage());
            $this->dispatch('toast', title: 'Gagal Ubah Status', message: $e->getMessage(), type: 'error');
        }
    }

    protected function canEditTransactionStatus(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        return $user->hasAnyRole(['admin', 'superadmin', 'Super Admin']) || $user->can('manage-orders');
    }

    // ─── Quick View Modals untuk PO & Pembelian HP ──────────────────────
    public function openPoDetail(int $poId): void
    {
        $this->selectedPurchaseOrder = PurchaseOrder::with(['vendor', 'items.productAccurate'])->find($poId);
        if ($this->selectedPurchaseOrder) {
            $this->showPoDetailModal = true;
        }
    }

    public function closePoDetail(): void
    {
        $this->showPoDetailModal = false;
        $this->selectedPurchaseOrder = null;
    }

    public function openSellPhoneDetail(int $sellPhoneId): void
    {
        $this->selectedSellPhone = SellPhone::with([
            'user.profile', 'handledBy', 'salesBy', 'branch', 'businessUnit', 'productAccurate', 'linkedOrder', 'resetLogs.resetBy'
        ])->find($sellPhoneId);
        if ($this->selectedSellPhone) {
            $this->showSellPhoneDetailModal = true;
        }
    }

    public function closeSellPhoneDetail(): void
    {
        $this->showSellPhoneDetailModal = false;
        $this->selectedSellPhone = null;
    }

    // ─── Receipt Modal (Existing Order Features) ────────────────────────
    public function viewReceipt(int $orderId): void
    {
        $this->completedOrder = Order::with(['items.variant', 'user', 'payments.paymentMethod', 'handledBy', 'salesBy', 'linkedSellPhone'])->find($orderId);

        if ($this->completedOrder) {
            $this->showReceiptModal = true;
        }
    }

    public function closeReceipt(): void
    {
        $this->showReceiptModal = false;
        $this->completedOrder = null;
    }

    public function openVerification(int $orderId): void
    {
        $this->selectedMobileOrder = Order::with([
            'payments.media',
            'payments.paymentMethod',
            'items.variant',
            'user.profile',
            'warehouse',
            'salesBy',
            'branch'
        ])->find($orderId);

        if ($this->selectedMobileOrder) {
            $this->verificationWarehouseId = $this->selectedMobileOrder->warehouse_id;

            $settingService = app(\App\Services\SettingService::class);
            $buId = $this->selectedMobileOrder->business_unit_id;
            $defaultBranchName = $buId
                ? $settingService->get("ecommerce_branch_{$buId}", $settingService->get('ecommerce_default_branch_name', 'Banjarbaru'))
                : $settingService->get('ecommerce_default_branch_name', 'Banjarbaru');
            $this->verificationBranchName = $this->selectedMobileOrder->branch?->name ?? $defaultBranchName;

            $defaultSalesId = $buId
                ? $settingService->get("ecommerce_sales_{$buId}", $settingService->get('ecommerce_default_sales_id'))
                : $settingService->get('ecommerce_default_sales_id');
            $this->verificationSalesId = $this->selectedMobileOrder->sales_id ?? (!empty($defaultSalesId) ? (int) $defaultSalesId : null);

            $this->verificationItemSns = [];
            foreach ($this->selectedMobileOrder->items as $item) {
                $this->verificationItemSns[$item->id] = $item->serial_number ?? '';
            }

            $this->showVerificationModal = true;
        }
    }

    public function closeVerification(): void
    {
        $this->showVerificationModal = false;
        $this->selectedMobileOrder = null;
        $this->verificationWarehouseId = null;
        $this->verificationBranchName = null;
        $this->verificationSalesId = null;
        $this->verificationItemSns = [];
    }

    public function setItemSn(int $itemId, string $sn): void
    {
        $this->verificationItemSns[$itemId] = $sn;
    }

    public function getAvailableSerialNumbersForOrder(): array
    {
        if (!$this->selectedMobileOrder || !$this->verificationWarehouseId) {
            return [];
        }

        $result = [];
        foreach ($this->selectedMobileOrder->items as $item) {
            $itemNo = $item->variant?->item_no ?? null;
            if (!$itemNo) {
                $itemNo = ProductAccurate::where('id', $item->product_variant_id)->value('item_no');
            }

            if ($itemNo) {
                $available = ProductSerialNumber::where('item_no', $itemNo)
                    ->where('warehouse_id', $this->verificationWarehouseId)
                    ->where('status', 'Available')
                    ->limit(10)
                    ->pluck('serial_number')
                    ->toArray();
                $result[$item->id] = $available;
            } else {
                $result[$item->id] = [];
            }
        }

        return $result;
    }

    public function approveMobilePayment(int $orderId): void
    {
        $order = Order::find($orderId);
        if (!$order) {
            return;
        }

        try {
            $overrides = [
                'warehouse_id' => $this->verificationWarehouseId ? (int) $this->verificationWarehouseId : null,
                'branch_name'  => $this->verificationBranchName ? trim($this->verificationBranchName) : null,
                'sales_id'     => $this->verificationSalesId ? (int) $this->verificationSalesId : null,
                'item_sns'     => $this->verificationItemSns,
            ];

            app(\App\Services\MobileOrderService::class)->approvePayment($order, Auth::user(), $overrides);
            $this->closeVerification();
            $this->dispatch('toast', title: 'Berhasil', message: "Pembayaran pesanan #{$order->order_number} disetujui & sinkronisasi Accurate diproses.", type: 'success');
        } catch (\Throwable $e) {
            $this->dispatch('toast', title: 'Gagal', message: $e->getMessage(), type: 'error');
        }
    }

    public function rejectMobilePayment(int $orderId): void
    {
        $order = Order::find($orderId);
        if (!$order) {
            return;
        }

        try {
            app(\App\Services\MobileOrderService::class)->cancelOrExpireOrder($order, 'DITOLAK_ADMIN');
            $this->closeVerification();
            $this->dispatch('toast', title: 'Berhasil', message: "Pesanan #{$order->order_number} dibatalkan dan stok dikembalikan.", type: 'info');
        } catch (\Throwable $e) {
            $this->dispatch('toast', title: 'Gagal', message: $e->getMessage(), type: 'error');
        }
    }

    public function openIssues(int $orderId): void
    {
        $this->selectedOrderForIssue = Order::with(['issues.user'])->find($orderId);
        if ($this->selectedOrderForIssue) {
            $this->issueCategory = 'SALAH_METODE_BAYAR';
            $this->issueComment = '';
            $this->showIssueModal = true;
        }
    }

    public function closeIssues(): void
    {
        $this->showIssueModal = false;
        $this->selectedOrderForIssue = null;
        $this->issueCategory = 'SALAH_METODE_BAYAR';
        $this->issueComment = '';
    }

    public function saveIssue(): void
    {
        if (!$this->selectedOrderForIssue) {
            return;
        }

        $this->validate([
            'issueCategory' => 'required|string|max:50',
            'issueComment'  => 'required|string|min:3',
        ], [
            'issueCategory.required' => 'Kategori wajib dipilih.',
            'issueComment.required'  => 'Catatan kendala wajib diisi.',
            'issueComment.min'       => 'Catatan kendala minimal 3 karakter.',
        ]);

        OrderIssue::create([
            'order_id' => $this->selectedOrderForIssue->id,
            'user_id'  => Auth::id(),
            'category' => $this->issueCategory,
            'comment'  => trim($this->issueComment),
            'status'   => 'OPEN',
        ]);

        $this->issueComment = '';
        $this->issueCategory = 'SALAH_METODE_BAYAR';
        $this->selectedOrderForIssue->refresh();
        $this->selectedOrderForIssue->load(['issues.user']);

        $this->dispatch('toast', title: 'Berhasil', message: 'Catatan kendala berhasil ditambahkan.', type: 'success');
    }

    public function toggleIssueStatus(int $issueId): void
    {
        $issue = OrderIssue::find($issueId);
        if ($issue) {
            $newStatus = $issue->status === 'OPEN' ? 'RESOLVED' : 'OPEN';
            $issue->update(['status' => $newStatus]);

            if ($this->selectedOrderForIssue) {
                $this->selectedOrderForIssue->refresh();
                $this->selectedOrderForIssue->load(['issues.user']);
            }

            $message = $newStatus === 'RESOLVED' ? 'Kendala ditandai Selesai.' : 'Kendala dibuka kembali.';
            $this->dispatch('toast', title: 'Berhasil', message: $message, type: 'info');
        }
    }

    public function deleteIssue(int $issueId): void
    {
        $issue = OrderIssue::find($issueId);
        if ($issue) {
            $issue->delete();
            if ($this->selectedOrderForIssue) {
                $this->selectedOrderForIssue->refresh();
                $this->selectedOrderForIssue->load(['issues.user']);
            }
            $this->dispatch('toast', title: 'Berhasil', message: 'Catatan kendala dihapus.', type: 'success');
        }
    }

    private function generateReceiptPdf($order)
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.receipt', compact('order'))
            ->setPaper([0, 0, 226, 600], 'portrait');
    }

    // Quick status update (tetap kompatibel dengan tombol cepat; Loyalty/Coupon ditangani Order::booted())
    public function updateOrderStatus(int $orderId, string $status): void
    {
        $order = Order::find($orderId);
        if ($order) {
            $oldStatus = (string) $order->order_status;
            $order->update(['order_status' => $status]);

            OrderResetLog::create([
                'order_id'             => $order->id,
                'action_type'          => 'STATUS_UPDATE',
                'reset_by'             => Auth::id(),
                'reason'               => "[QUICK STATUS: {$oldStatus} -> {$status}]",
                'previous_status'      => $oldStatus,
                'new_status'           => $status,
                'previous_handled_by'  => $order->handled_by,
                'new_handled_by'       => $order->handled_by,
                'previous_grand_total' => (float) ($order->grand_total ?? 0),
            ]);

            $this->dispatch('toast', title: 'Berhasil', message: "Status pesanan diubah ke {$status}", type: 'success');
        }
    }

    public function resendEmail(int $orderId): void
    {
        $order = Order::with(['user', 'items', 'handledBy', 'paymentMethod'])->find($orderId);
        if (!$order || !$order->user?->email || str_contains($order->user->email, '@pos.tokopun.com') || str_contains($order->user->email, '@tokopon.com')) {
            $this->dispatch('toast', title: 'Gagal', message: 'Data email order tidak valid.', type: 'warning');
            return;
        }

        try {
            $pdf = $this->generateReceiptPdf($order);
            $pdfContent = $pdf->output();
            $filename = 'Struk_' . $order->order_number . '.pdf';

            $result = app(MessageDispatchService::class)->sendOrderEmail($order, $pdfContent, $filename, Auth::user());

            if ($result['success']) {
                $this->dispatch('toast', title: 'Berhasil', message: "Re-send Email berhasil untuk #{$order->order_number}", type: 'success');
            } else {
                $this->dispatch('toast', title: 'Gagal', message: $result['message'], type: 'error');
            }
        } catch (\Exception $e) {
            $this->dispatch('toast', title: 'Gagal', message: 'SMTP Error: ' . $e->getMessage(), type: 'error');
        }
    }

    public function resendWhatsApp(int $orderId): void
    {
        $order = Order::with(['user.profile'])->find($orderId);

        if (!$order) {
            $this->dispatch('toast', title: 'Gagal', message: 'Data order tidak ditemukan.', type: 'error');
            return;
        }

        $phone = $order->user?->profile?->phone_number ?? null;

        if (!$phone) {
            $this->dispatch('toast', title: 'Gagal', message: 'Nomor HP tidak ditemukan.', type: 'warning');
            return;
        }

        try {
            $pdf = $this->generateReceiptPdf($order);
            $filename = 'Struk_' . $order->order_number . '.pdf';
            $path = 'receipts/' . $filename;

            \Illuminate\Support\Facades\Storage::disk('public')->put($path, $pdf->output(), 'public');
            $pdfPublicUrl = asset('storage/' . $path);

            $result = app(MessageDispatchService::class)->sendOrderWhatsApp($order, $pdfPublicUrl, $filename, Auth::user());

            if ($result['success']) {
                $this->dispatch('toast', title: 'Berhasil', message: "Re-send WA + PDF Sukses untuk #{$order->order_number}", type: 'success');
            } else {
                $this->dispatch('toast', title: 'Gagal API', message: $result['message'], type: 'error');
            }
        } catch (\Exception $e) {
            Log::error('Qontak Resend Crash: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Crash: ' . $e->getMessage(), type: 'error');
        }
    }

    public function resendCrmWhatsApp($orderId)
    {
        $order = Order::with('user.profile')->find($orderId);
        if (!$order) {
            $this->dispatch('toast', title: 'Gagal', message: 'Data order tidak ditemukan.', type: 'error');
            return;
        }

        $phone = $order->user?->profile?->phone_number ?? null;
        if (!$phone) {
            $this->dispatch('toast', title: 'Gagal', message: 'Nomor HP tidak ditemukan.', type: 'warning');
            return;
        }

        try {
            $pdf = $this->generateReceiptPdf($order);
            $filename = 'Struk_' . $order->order_number . '.pdf';
            $path = 'receipts/' . $filename;

            \Illuminate\Support\Facades\Storage::disk('public')->put($path, $pdf->output(), 'public');
            $pdfPublicUrl = asset('storage/' . $path);

            $result = app(\App\Services\CrmWhatsAppService::class)->sendOrder($order, $pdfPublicUrl, $filename, Auth::user());

            if ($result['success']) {
                $this->dispatch('toast', title: 'Berhasil (CRM WA)', message: "Kirim CRM WA Sukses untuk #{$order->order_number}", type: 'success');
            } else {
                $this->dispatch('toast', title: 'Gagal API CRM', message: $result['message'], type: 'error');
            }
        } catch (\Throwable $e) {
            Log::error('CRM WhatsApp Resend Crash: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Crash: ' . $e->getMessage(), type: 'error');
        }
    }

    public function sendReceiptToEmail()
    {
        if (!$this->completedOrder) return;
        $this->resendEmail($this->completedOrder->id);
        $this->completedOrder->refresh();
    }

    public function sendReceiptToQontak()
    {
        if (!$this->completedOrder) return;
        $this->resendWhatsApp($this->completedOrder->id);
        $this->completedOrder->refresh();
    }

    public function sendReceiptToCrm()
    {
        if (!$this->completedOrder) return;
        $this->resendCrmWhatsApp($this->completedOrder->id);
        $this->completedOrder->refresh();
    }

    public function getEscposBase64()
    {
        if (!$this->completedOrder) {
            $this->dispatch('toast', title: 'Error', message: 'Tidak ada transaksi aktif untuk dicetak.', type: 'error');
            return;
        }

        try {
            $connector = new \Mike42\Escpos\PrintConnectors\DummyPrintConnector();
            $printer = new \Mike42\Escpos\Printer($connector);
            $printer->initialize();

            $this->generateEscposContent($printer);
            $printer->feed(1);
            $printer->cut();

            $data = $connector->getData();
            $base64 = base64_encode($data);

            $printer->close();

            $orderNumber = $this->completedOrder->order_number ?? 'terbaru';
            $this->dispatch('print-receipt', base64Data: $base64, orderNumber: $orderNumber);
        } catch (\Exception $e) {
            Log::error('ESCPOS Base64 Generation Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal memproses cetakan: ' . $e->getMessage(), type: 'error');
        }
    }

    public function getEscposBase64QzSilent()
    {
        if (!$this->completedOrder) {
            $this->dispatch('toast', title: 'Error', message: 'Tidak ada transaksi aktif untuk dicetak.', type: 'error');
            return;
        }

        try {
            $connector = new \Mike42\Escpos\PrintConnectors\DummyPrintConnector();
            $printer = new \Mike42\Escpos\Printer($connector);
            $printer->initialize();

            $this->generateEscposContent($printer);
            $printer->feed(1);
            $printer->cut();

            $data = $connector->getData();
            $base64 = base64_encode($data);

            $printer->close();

            $orderNumber = $this->completedOrder->order_number ?? 'terbaru';
            $this->dispatch('print-receipt-silent', base64Data: $base64, orderNumber: $orderNumber);
        } catch (\Exception $e) {
            Log::error('ESCPOS Base64 QZ Silent Generation Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal memproses cetakan: ' . $e->getMessage(), type: 'error');
        }
    }

    private function generateEscposContent($printer)
    {
        $maxColumns = 40;
        $separator = str_repeat('-', $maxColumns) . "\n";

        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode(
            \Mike42\Escpos\Printer::MODE_FONT_B |
                \Mike42\Escpos\Printer::MODE_DOUBLE_WIDTH |
                \Mike42\Escpos\Printer::MODE_DOUBLE_HEIGHT
        );
        $storeTitle = optional($this->completedOrder->businessUnit)->store_title ?? 'Z-POS STORE';
        $printer->text($storeTitle . "\n");
        $printer->selectPrintMode(\Mike42\Escpos\Printer::MODE_FONT_B);

        $storeName = $this->completedOrder->shipping_address_snapshot['store'] ?? 'Toko';
        $printer->text($storeName . "\n");
        $printer->text($this->completedOrder->receipt_date_formatted . "\n");
        $printer->text($separator);

        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
        $printer->text($this->formatLine('No. Transaksi', $this->completedOrder->order_number, $maxColumns) . "\n");
        if ($this->completedOrder->so_created_date_label) {
            $printer->text($this->formatLine('Tgl. SO', $this->completedOrder->so_created_date_label, $maxColumns) . "\n");
        }
        $printer->text($this->formatLine('Kasir', $this->completedOrder->handledBy->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('Sales', $this->completedOrder->salesBy->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('Customer', $this->completedOrder->user->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('Customer No', $this->completedOrder->user->profile->phone_number ?? '-', $maxColumns) . "\n");
        $printer->text($separator);

        foreach ($this->completedOrder->items as $item) {
            $v = $item->variant;

            if ($v instanceof ProductAccurate) {
                $itemName = $v->name ?? '-';
                $ram = '';
                $storage = '';
                $color = '';
            } else {
                $itemName = $v ? $v->product->name ?? ($v->secondProduct->name ?? '-') : '-';
                $ram = $v ? $v->ram ?? '' : '';
                $storage = $v ? $v->storage ?? '' : '';
                $color = $v ? $v->color ?? '' : '';
            }

            $itemName = preg_replace('/^(?:DS\s*-\s*HP\s*|DS\s*-\s*|HP\s*-\s*|HP\s*)/i', '', trim($itemName));

            if ($v && !($v instanceof ProductAccurate)) {
                $variantDetails = '';
                if ($ram != null && $ram !== '') $variantDetails .= $ram . '/';
                $variantDetails .= $storage;
                if ($color != null && $color !== '') $variantDetails .= ' ' . $color;
                if (trim($variantDetails) !== '') $itemName .= ' ' . trim($variantDetails);
            }

            $printer->text($itemName . "\n");

            $qtyAndPrice = $item->qty . 'x Rp ' . number_format($item->price_at_checkout, 0, ',', '.');
            $subtotal = 'Rp ' . number_format($item->subtotal, 0, ',', '.');

            $printer->text($this->formatLine(' ' . $qtyAndPrice, $subtotal, $maxColumns) . "\n");

            if ($item->serial_number) {
                $printer->text(' SN: ' . $item->serial_number . "\n");
            }
        }
        $printer->text($separator);

        $showDiscount = optional($this->completedOrder->businessUnit)->receipt_show_discount;
        if ($showDiscount) {
            $printer->text($this->formatLine('Subtotal', 'Rp ' . number_format($this->completedOrder->total_amount, 0, ',', '.'), $maxColumns) . "\n");
            if ($this->completedOrder->discount_amount > 0) {
                $printer->text($this->formatLine('Diskon', '-Rp ' . number_format($this->completedOrder->discount_amount, 0, ',', '.'), $maxColumns) . "\n");
            }
            $printer->text($this->formatLine('TOTAL', 'Rp ' . number_format($this->completedOrder->grand_total, 0, ',', '.'), $maxColumns) . "\n");
        } else {
            $printer->text($this->formatLine('Total', 'Rp ' . number_format($this->completedOrder->total_amount, 0, ',', '.'), $maxColumns) . "\n");
        }
        $printer->text($separator);
        if ($this->completedOrder->accurate_invoice_no) {
            $printer->text($this->formatLine('No. SI', $this->completedOrder->accurate_invoice_no, $maxColumns) . "\n");
        }
        $printer->text($separator);
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
        $printer->text("\nTerima kasih telah berbelanja!\n");
        $printer->text("Call Center : 0811-5600-6464\n");
        $printer->text("\n\n\n\n\n");
    }

    private function formatLine($left, $right, $width = 58)
    {
        $leftWidth = strlen($left);
        $rightWidth = strlen($right);
        $spaces = $width - $leftWidth - $rightWidth;
        if ($spaces < 1) $spaces = 1;
        return $left . str_repeat(' ', $spaces) . $right;
    }

    // ─── Query Builders per Tab ─────────────────────────────────────────
    protected function buildOrdersQuery()
    {
        $query = Order::with(['user', 'items', 'shipping', 'payments.paymentMethod', 'payments.media', 'businessUnit', 'branch', 'linkedSellPhone', 'handledBy'])
            ->withCount(['openIssues'])
            ->orderByDesc('created_at');

        if (!empty(trim((string) $this->search))) {
            $term = '%' . trim((string) $this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', $term)
                    ->orWhere('accurate_invoice_no', 'like', $term)
                    ->orWhere('accurate_so_number', 'like', $term)
                    ->orWhereHas('user', fn($uq) => $uq->where('name', 'like', $term))
                    ->orWhereHas('items', fn($iq) => $iq->where('serial_number', 'like', $term));
            });
        }

        if ($this->businessUnitFilter !== '') {
            $query->where('business_unit_id', (int) $this->businessUnitFilter);
        }

        if ($this->statusFilter !== '') {
            $query->where('order_status', $this->statusFilter);
        }

        if ($this->channelFilter !== '') {
            $query->where('order_channel', $this->channelFilter);
        }

        if ($this->warehouseFilter !== '') {
            $whId = (int) $this->warehouseFilter;
            $query->where(function ($q) use ($whId) {
                $q->where('warehouse_id', $whId)
                    ->orWhereHas('handledBy', fn($hq) => $hq->where('warehouse_id', $whId));
            });
        }

        if ($this->startDate !== '') {
            $query->whereDate('created_at', '>=', $this->startDate);
        }
        if ($this->endDate !== '') {
            $query->whereDate('created_at', '<=', $this->endDate);
        }

        return $query;
    }

    protected function buildSellPhonesQuery()
    {
        $query = SellPhone::with(['user', 'handledBy', 'salesBy', 'branch', 'businessUnit', 'productAccurate', 'linkedOrder'])
            ->withCount(['openIssues'])
            ->orderByDesc('created_at');

        if (!empty(trim((string) $this->search))) {
            $term = '%' . trim((string) $this->search) . '%';
            $cleanId = str_ireplace(['#SPL-', 'SPL-', 'SPL', '#'], '', trim((string) $this->search));
            $query->where(function ($q) use ($term, $cleanId) {
                $q->where('invoice_number', 'like', $term)
                    ->orWhere('imei', 'like', $term)
                    ->orWhere('phone_brand', 'like', $term)
                    ->orWhere('phone_model', 'like', $term)
                    ->orWhereHas('user', fn($uq) => $uq->where('name', 'like', $term));
                if (is_numeric($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
            });
        }

        if ($this->businessUnitFilter !== '') {
            $query->where('business_unit_id', (int) $this->businessUnitFilter);
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->buybackTypeFilter === 'trade_in') {
            $query->where('is_trade_in', true);
        } elseif ($this->buybackTypeFilter === 'jual_putus') {
            $query->where(function ($q) {
                $q->where('is_trade_in', false)->orWhereNull('is_trade_in');
            });
        }

        if ($this->warehouseFilter !== '') {
            $whId = (int) $this->warehouseFilter;
            $query->whereHas('handledBy', fn($hq) => $hq->where('warehouse_id', $whId));
        }

        if ($this->startDate !== '') {
            $query->whereDate('created_at', '>=', $this->startDate);
        }
        if ($this->endDate !== '') {
            $query->whereDate('created_at', '<=', $this->endDate);
        }

        return $query;
    }

    protected function buildPurchaseOrdersQuery(array $buCodeMap)
    {
        $query = PurchaseOrder::with(['vendor'])
            ->withCount(['items'])
            ->orderByDesc('po_date')
            ->orderByDesc('id');

        if (!empty(trim((string) $this->search))) {
            $term = '%' . trim((string) $this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('po_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('vendor', fn($vq) => $vq->where('vendor_name', 'like', $term));
            });
        }

        if ($this->businessUnitFilter !== '' && isset($buCodeMap[(int) $this->businessUnitFilter])) {
            $query->where('database_source', $buCodeMap[(int) $this->businessUnitFilter]);
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->startDate !== '') {
            $query->whereDate('po_date', '>=', $this->startDate);
        }
        if ($this->endDate !== '') {
            $query->whereDate('po_date', '<=', $this->endDate);
        }

        return $query;
    }

    public function render()
    {
        $businessUnits = BusinessUnit::orderBy('id')->get();
        $buCodeMap = $businessUnits->pluck('code', 'id')->toArray();

        $orders = null;
        $sellPhones = null;
        $purchaseOrders = null;
        $kpi = [];

        if ($this->transactionType === 'sales') {
            $ordersQuery = $this->buildOrdersQuery();
            $kpi = [
                'total_count'        => (clone $ordersQuery)->count(),
                'completed_total'    => (float) (clone $ordersQuery)->where('order_status', 'COMPLETED')->where('grand_total', '>', 0)->sum('grand_total'),
                'waiting_verify'     => (clone $ordersQuery)->where('order_status', 'WAITING_VERIFICATION')->count(),
                'piutang_so_count'   => (clone $ordersQuery)->whereIn('order_status', ['PIUTANG', 'SALES_ORDER', 'SO_PENDING'])->count(),
            ];
            $orders = $ordersQuery->paginate(12);
        } elseif ($this->transactionType === 'buyback') {
            $spQuery = $this->buildSellPhonesQuery();
            $kpi = [
                'total_count'    => (clone $spQuery)->count(),
                'completed_total'=> (float) (clone $spQuery)->where('status', 'COMPLETED')->sum('appraised_value'),
                'paying_count'   => (clone $spQuery)->where('status', 'PAYING')->count(),
                'trade_in_ready' => (clone $spQuery)->where('status', 'TRADE_IN_READY')->count(),
            ];
            $sellPhones = $spQuery->paginate(12);
        } else {
            $poQuery = $this->buildPurchaseOrdersQuery($buCodeMap);
            $kpi = [
                'total_count'     => (clone $poQuery)->count(),
                'pending_count'   => (clone $poQuery)->where('status', 'PENDING')->count(),
                'partial_count'   => (clone $poQuery)->where('status', 'PARTIAL')->count(),
                'completed_count' => (clone $poQuery)->where('status', 'COMPLETED')->count(),
            ];
            $purchaseOrders = $poQuery->paginate(12);
        }

        $businessUnitId = $this->selectedMobileOrder?->business_unit_id;

        $warehouses = Warehouse::when($businessUnitId, fn($q) => $q->where('business_unit_id', $businessUnitId))
            ->orderBy('name')
            ->get();
        if ($warehouses->isEmpty()) {
            $warehouses = Warehouse::orderBy('name')->get();
        }

        $salesQuery = Employe::active();
        if ($businessUnitId) {
            $salesQuery->where('business_unit_id', $businessUnitId);
        }
        $salesEmployees = $salesQuery->orderBy('name')->get();
        if ($salesEmployees->isEmpty()) {
            $salesEmployees = Employe::active()->orderBy('name')->get();
        }

        $branches = Branch::when($businessUnitId, fn($q) => $q->where('business_unit_id', $businessUnitId))
            ->orderBy('name')
            ->get();
        if ($branches->isEmpty()) {
            $branches = Branch::orderBy('name')->get();
        }

        $tabBadges = [
            'sales_pending' => Order::where('order_status', 'WAITING_VERIFICATION')->count(),
            'buyback_paying' => SellPhone::where('status', 'PAYING')->count(),
            'po_pending' => PurchaseOrder::where('status', '!=', 'COMPLETED')->count(),
        ];

        return view('livewire.admin.orders.order-management', [
            'orders'             => $orders,
            'sellPhones'         => $sellPhones,
            'purchaseOrders'     => $purchaseOrders,
            'kpi'                => $kpi,
            'tabBadges'          => $tabBadges,
            'businessUnits'      => $businessUnits,
            'warehouses'         => $warehouses,
            'allWarehouses'      => Warehouse::orderBy('name')->get(),
            'salesEmployees'     => $salesEmployees,
            'branches'           => $branches,
            'availableSns'       => $this->getAvailableSerialNumbersForOrder(),
            'openIssuesTotal'    => OrderIssue::where('status', 'OPEN')->count(),
            'openSpIssuesTotal'  => SellPhoneIssue::where('status', 'OPEN')->count(),
            'canEditStatus'      => $this->canEditTransactionStatus(),
            'orderStatusesMap'   => self::orderStatuses(),
            'sellPhoneStatusesMap' => self::sellPhoneStatuses(),
            'poStatusesMap'      => self::purchaseOrderStatuses(),
        ]);
    }
}
