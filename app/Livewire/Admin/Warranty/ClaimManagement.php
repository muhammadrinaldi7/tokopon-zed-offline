<?php

namespace App\Livewire\Admin\Warranty;

use App\Models\WarrantyClaim;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Models\DeviceInspection;
use App\Services\AccurateService;
use App\Services\ApprovalService;
use App\Services\WarrantyReplacementLifecycleService;
use App\Models\Order;
use App\Models\OrderItem;
use Livewire\Attributes\Computed;

class ClaimManagement extends Component
{
    use WithPagination;

    public $search = '';
    public $statusFilter = '';

    public $showModal = false;
    public $selectedClaimId = null;
    public $resolution_notes = '';
    public $replacement_imei = '';

    public $showReplacementConfirmModal = false;

    public $originalInspection = null;
    public $claimInspection = null;

    public $viewingQcDetails = null; // 'original' or 'claim'
    public $showReplacementForm = false;
    public $showServiceForm = false;
    public $showRejectForm = false;
    public $showRefundForm = false;

    // Replacement Type (Upgrade/Downgrade)
    public $replacement_type = 'same'; // 'same' or 'different'
    public $replacement_item_no = null;
    public $replacement_price = 0;
    public $original_price = 0;
    public $replacement_product_name = '';
    public $replacement_proyek = '';
    public $search_product_query = '';
    public $product_results = [];
    public $bank_no = '10.02.103';
    public $manual_note = '';
    public $selected_sales_id = null;
    public $search_sales_query = '';

    public $is_editing_replacement_price = false;

    public $search_imei_query = '';
    public $imei_results = [];

    // Smart Detection, Split Payment Upgrade, & Finance Context
    public array $financeContext = [];
    public string $smartPriceWarning = '';
    public array $upgradePayments = [];

    // Modal Pengajuan Approval: Batal / Reset Ganti Unit (Full Rollback)
    public bool $showRollbackModal = false;
    public string $rollbackReason = '';

    // Modal Pengajuan Approval: Koreksi Harga / Upgrade Susulan
    public bool $showPriceCorrectionModal = false;
    public $correctionOriginalPrice = 0;
    public $correctionPreviousPrice = 0;
    public $correctionNewPrice = 0;
    public string $correctionReason = '';
    public array $correctionPaymentRows = [];

    protected $listeners = ['refreshClaims' => '$refresh'];

    public function updatingSearch()
    {
        $this->resetPage();
    }

    #[Computed]
    public function salesResults()
    {
        if (strlen($this->search_sales_query) < 2) return [];

        $user = Auth::user();
        $businessUnitId = $user->getActiveBusinessUnitId() ?? 1;

        return \App\Models\Employe::active()
            ->where('business_unit_id', $businessUnitId)
            ->with('branch')
            ->where(function ($q) {
                $q->where('branch_id', Auth::user()->branch_id)
                    ->orWhereNull('branch_id');
            })
            ->where('name', 'like', '%' . $this->search_sales_query . '%')
            ->take(10)
            ->get();
    }

    public function selectSales($salesId)
    {
        $this->selected_sales_id = $salesId;
        $this->search_sales_query = \App\Models\Employe::find($salesId)->name ?? '';
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function updatedSearchProductQuery()
    {
        if (strlen($this->search_product_query) > 2) {
            $searchTerm = $this->search_product_query;
            $query = \App\Models\ProductAccurate::where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', '%' . $searchTerm . '%')
                    ->orWhere('item_no', 'like', '%' . $searchTerm . '%')
                    ->orWhere('proyek', 'like', '%' . $searchTerm . '%');
            });

            if ($this->selectedClaimId) {
                $claim = WarrantyClaim::with('warranty.policy.businessUnit')->find($this->selectedClaimId);
                $businessUnitId = $claim->warranty->policy->business_unit_id ?? null;

                if ($businessUnitId) {
                    $query->where('business_unit_id', $businessUnitId);
                }
            }

            $this->product_results = $query->limit(10)->get()->toArray();
        } else {
            $this->product_results = [];
        }
    }

    public function updatedReplacementType()
    {
        $this->replacement_imei = '';
        $this->search_imei_query = '';
        $this->imei_results = [];
        $this->smartPriceWarning = '';
        if ($this->replacement_type === 'same') {
            $this->cancelReplacementProduct();
            $this->replacement_price = (float) $this->original_price;
            $this->syncUpgradePaymentsFromPrice();
        }
    }

    public function updatedReplacementPrice()
    {
        $this->syncUpgradePaymentsFromPrice();
    }

    public function updatedOriginalPrice()
    {
        $this->syncUpgradePaymentsFromPrice();
    }

    protected function syncUpgradePaymentsFromPrice(): void
    {
        $diff = (float) ($this->replacement_price ?? 0) - (float) ($this->original_price ?? 0);
        if ($diff > 0) {
            if (empty($this->upgradePayments)) {
                $this->upgradePayments = [[
                    'bank_no' => $this->bank_no ?: '10.02.103',
                    'amount'  => $diff,
                ]];
            } elseif (count($this->upgradePayments) === 1) {
                $this->upgradePayments[0]['amount'] = $diff;
            }
        } else {
            $this->upgradePayments = [];
        }
    }

    public function addUpgradePaymentRow()
    {
        $diff = max(0, (float) ($this->replacement_price ?? 0) - (float) ($this->original_price ?? 0));
        $allocated = collect($this->upgradePayments)->sum(fn($r) => (float) ($r['amount'] ?? 0));
        $remaining = max(0, $diff - $allocated);

        $this->upgradePayments[] = [
            'bank_no' => $this->bank_no ?: '10.02.103',
            'amount'  => $remaining,
        ];
    }

    public function removeUpgradePaymentRow($index)
    {
        if (isset($this->upgradePayments[$index]) && count($this->upgradePayments) > 1) {
            unset($this->upgradePayments[$index]);
            $this->upgradePayments = array_values($this->upgradePayments);
        }
    }

    public function selectReplacementProduct($itemNo, $name, $price, $proyek = null)
    {
        $this->replacement_item_no = $itemNo;
        $this->replacement_product_name = $name;
        $this->replacement_price = $price;
        $this->replacement_proyek = $proyek ?: (\App\Models\ProductAccurate::where('item_no', $itemNo)->value('proyek') ?? '');
        $this->search_product_query = '';
        $this->product_results = [];
        $this->syncUpgradePaymentsFromPrice();
    }

    public function cancelReplacementProduct()
    {
        $this->replacement_item_no = null;
        $this->replacement_product_name = '';
        $this->replacement_price = 0;
        $this->replacement_proyek = '';
        $this->search_product_query = '';
        $this->product_results = [];
    }

    public function openProcessModal($id)
    {
        $this->selectedClaimId = $id;
        $this->resolution_notes = '';
        $this->replacement_imei = '';
        $this->search_imei_query = '';
        $this->imei_results = [];
        $this->resetValidation();
        $this->viewingQcDetails = null;

        $claim = WarrantyClaim::with('warranty')->find($id);
        if ($claim) {
            $this->originalInspection = $claim->warranty->device_inspection_id ? DeviceInspection::with(['media', 'qcTemplate'])->find($claim->warranty->device_inspection_id) : null;
            $this->claimInspection = $claim->receiving_inspection_id ? DeviceInspection::with(['media', 'qcTemplate'])->find($claim->receiving_inspection_id) : null;
            $this->financeContext = app(WarrantyReplacementLifecycleService::class)->detectFinanceContext($claim, false);
        } else {
            $this->financeContext = [];
        }

        $this->showModal = true;
    }

    public function closeModal()
    {
        $this->showModal = false;
        $this->selectedClaimId = null;
        $this->resolution_notes = '';
        $this->replacement_imei = '';
        $this->replacement_type = 'same';
        $this->search_imei_query = '';
        $this->imei_results = [];
        $this->cancelReplacementProduct();
        $this->originalInspection = null;
        $this->claimInspection = null;
        $this->viewingQcDetails = null;
        $this->showRefundForm = false;
        $this->is_editing_replacement_price = false;
        $this->selected_sales_id = null;
        $this->search_sales_query = '';
        $this->financeContext = [];
        $this->smartPriceWarning = '';
        $this->upgradePayments = [];
        $this->showRollbackModal = false;
        $this->rollbackReason = '';
        $this->showPriceCorrectionModal = false;
        $this->correctionReason = '';
        $this->correctionPaymentRows = [];
    }

    public function viewQcDetails($type)
    {
        $this->viewingQcDetails = $type;
    }

    public function closeQcDetails()
    {
        $this->viewingQcDetails = null;
    }

    public function updateStatus($status)
    {
        $this->validate([
            'resolution_notes' => 'nullable|string|max:500'
        ]);

        $claim = WarrantyClaim::findOrFail($this->selectedClaimId);

        $claim->status = $status;
        if ($this->resolution_notes) {
            $claim->resolution_notes = $this->resolution_notes;
        }

        if (in_array($status, ['approved', 'rejected'])) {
            $claim->approved_by = Auth::id();
        }

        if ($status === 'completed') {
            $claim->resolved_at = Carbon::now();
            $claim->resolution = 'repaired';
            $claim->warranty->increment('claims_used');
        }

        $claim->save();

        $this->closeModal();
        $this->dispatch('toast', title: 'Berhasil', message: 'Status klaim diperbarui menjadi ' . strtoupper($status), type: 'success');
    }

    public function confirmReplacement()
    {
        $validator = \Illuminate\Support\Facades\Validator::make([
            'replacement_imei' => $this->replacement_imei,
            'replacement_item_no' => $this->replacement_item_no,
            'bank_no' => $this->bank_no,
            'original_price' => $this->original_price,
            'replacement_type' => $this->replacement_type,
            'selected_sales_id' => $this->selected_sales_id
        ], [
            'replacement_imei' => 'required|string|min:3',
            'replacement_item_no' => 'required_if:replacement_type,different',
            'bank_no' => 'required',
            'original_price' => 'required|numeric|min:0',
            'selected_sales_id' => 'required'
        ], [
            'selected_sales_id.required' => 'Mohon pilih Salesperson untuk unit pengganti.'
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->getMessageBag());
            $this->dispatch('toast', title: 'Validasi Gagal', message: 'Mohon periksa kembali form, pastikan IMEI dan Bank sudah terisi.', type: 'warning');
            return;
        }

        $this->showReplacementConfirmModal = true;
        \Illuminate\Support\Facades\Log::info("confirmReplacement: showReplacementConfirmModal set to TRUE, selectedClaimId=" . $this->selectedClaimId);
    }

    public function cancelReplacementConfirm()
    {
        $this->showReplacementConfirmModal = false;
        $this->resetValidation(['replacement_imei']);
    }

    public function toggleEditReplacementPrice()
    {
        $this->is_editing_replacement_price = !$this->is_editing_replacement_price;
    }

    public function approveReplacement()
    {
        $this->validate([
            'replacement_imei' => 'required|min:3',
            'replacement_type' => 'required|in:same,different',
            'replacement_item_no' => 'required_if:replacement_type,different',
            'replacement_price' => 'required|numeric|min:0',
            'bank_no' => 'required',
            'original_price' => 'required|numeric|min:0',
            'selected_sales_id' => 'required'
        ], [
            'selected_sales_id.required' => 'Mohon pilih Salesperson untuk unit pengganti.'
        ]);

        $claim = WarrantyClaim::with(['warranty.orderItem.order', 'warranty.orderItem.variant', 'warranty.policy'])->findOrFail($this->selectedClaimId);

        // Cek apakah sudah ada request approval yang pending
        $existing = \App\Models\ApprovalRequest::where('approvable_type', WarrantyClaim::class)
            ->where('approvable_id', $claim->id)
            ->where('request_type', 'WARRANTY_REPLACEMENT')
            ->where('status', 'PENDING')
            ->first();

        if ($existing) {
            $this->addError('replacement_imei', 'Klaim ini sedang menunggu persetujuan (Approval PENDING).');
            return;
        }

        // Tentukan Target SKU/Item No untuk validasi
        $targetItemNo = null;
        if ($this->replacement_type === 'different') {
            $targetItemNo = $this->replacement_item_no;
        } else {
            $targetItemNo = $this->getOriginalItemNo($claim);
        }

        // Validasi ketersediaan Unit/IMEI di sistem dan lokasinya
        $buId = $claim->warranty?->policy?->business_unit_id ?? (Auth::user()->getActiveBusinessUnitId() ?? 1);

        $imeiQuery = \App\Models\ProductSerialNumber::where('serial_number', $this->replacement_imei)
            ->where('status', 'Available');
        
        if ($buId) {
            $imeiQuery->where('business_unit_id', $buId);
        }

        if ($targetItemNo) {
            $imeiQuery->where('item_no', $targetItemNo);
        }

        $validImei = $imeiQuery->first();

        if (!$validImei) {
            $this->addError('replacement_imei', 'Unit dengan IMEI ini tidak ditemukan, statusnya tidak Available, atau SKU tidak sesuai dengan pilihan Anda.');
            return;
        }

        $effectiveNewPrice = (float) ($this->replacement_price !== '' && $this->replacement_price !== null ? $this->replacement_price : $this->original_price);
        $priceDiff = $effectiveNewPrice - (float) $this->original_price;

        // Validasi Split Payment jika Upgrade (pelanggan tambah bayar)
        $cleanUpgradePayments = [];
        $buCode = $claim->warranty?->policy?->businessUnit?->code ?? 'syihab';
        $bankLabels = \App\Models\AccurateGlAccount::where('account_type', 'CASH_BANK')
            ->where('database_source', $buCode)
            ->pluck('name', 'account_no');

        if ($priceDiff > 0) {
            if (empty($this->upgradePayments)) {
                $this->upgradePayments = [[
                    'bank_no' => $this->bank_no ?: '10.02.103',
                    'amount'  => $priceDiff,
                ]];
            }

            $sumUpgrade = 0.0;
            foreach ($this->upgradePayments as $row) {
                $bNo = trim((string) ($row['bank_no'] ?? ''));
                $amt = (float) ($row['amount'] ?? 0);
                if ($bNo === '' || $amt <= 0) {
                    $this->addError('upgradePayments', 'Setiap baris pembayaran Upgrade wajib memilih Bank/Kas dan nominal > 0.');
                    return;
                }
                $sumUpgrade += $amt;
                $cleanUpgradePayments[] = [
                    'bank_no'    => $bNo,
                    'bank_label' => $bNo . ' - ' . ($bankLabels[$bNo] ?? $bNo),
                    'amount'     => $amt,
                ];
            }

            if (abs($sumUpgrade - $priceDiff) > 1) {
                $this->addError('upgradePayments', 'Total pembayaran selisih (Rp ' . number_format($sumUpgrade, 0, ',', '.') . ') harus sama persis dengan kurang bayar (Rp ' . number_format($priceDiff, 0, ',', '.') . ').');
                return;
            }
        }

        $financeCtx = app(WarrantyReplacementLifecycleService::class)->detectFinanceContext($claim, false);

        $payload = [
            'replacement_imei' => $this->replacement_imei,
            'replacement_type' => $this->replacement_type,
            'replacement_item_no' => $this->replacement_type === 'different' ? $this->replacement_item_no : ($targetItemNo ?? $validImei->item_no),
            'replacement_price' => $effectiveNewPrice,
            'bank_no' => !empty($cleanUpgradePayments) ? $cleanUpgradePayments[0]['bank_no'] : $this->bank_no,
            'upgrade_payments' => $cleanUpgradePayments,
            'original_price' => (float) $this->original_price,
            'selected_sales_id' => $this->selected_sales_id,
            'manual_note' => $this->manual_note,
            'resolution_notes' => $this->resolution_notes,
            'replacement_product_name' => $this->replacement_type === 'different' ? $this->replacement_product_name : ($claim->warranty?->orderItem?->product_name ?? $validImei->product_name ?? 'Unit Pengganti Sama'),
            'branch_id' => Auth::user()->branch_id,
            'business_unit_id' => $buId,
            'branch_name' => Auth::user()->branch->name ?? 'Toko',
            'is_finance_order' => $financeCtx['is_finance'],
            'finance_payment_method_name' => $financeCtx['finance_payment_method_name'],
            'finance_customer_no' => $financeCtx['finance_customer_no'],
        ];

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $businessUnitId = $claim->warranty?->policy?->business_unit_id ?? (Auth::user()->getActiveBusinessUnitId() ?? 1);
            $approval = app(\App\Services\ApprovalService::class)->createRequest([
                'approvable'       => $claim,
                'request_type'     => 'WARRANTY_REPLACEMENT',
                'requested_by'     => Auth::id(),
                'business_unit_id' => $businessUnitId,
                'branch_id'        => Auth::user()->branch_id,
                'total_amount'     => (float) $this->original_price,
                'payload'          => $payload,
                'reason'           => "Pengajuan Ganti Unit Garansi ke IMEI: {$this->replacement_imei}",
            ]);

            \Illuminate\Support\Facades\DB::commit();
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            $this->addError('replacement_imei', 'Gagal mengajukan approval: ' . $e->getMessage());
            $this->showReplacementConfirmModal = false;
            return;
        }

        $this->showReplacementConfirmModal = false;
        $this->closeReplacementForm();
        $this->closeModal(); // Pastikan modal utama juga tertutup agar state bersih
        $this->dispatch('toast', title: 'Berhasil', message: 'Pengajuan Ganti Unit berhasil dikirim ke Admin untuk di-approve.', type: 'success');
        $this->reset(['replacement_imei', 'search_imei_query', 'imei_results', 'replacement_type', 'replacement_item_no', 'replacement_price', 'replacement_product_name', 'search_product_query', 'product_results', 'manual_note']);
    }

    public function processRefundCash($claimId)
    {
        $this->validate([
            'bank_no' => 'required'
        ]);

        $claim = WarrantyClaim::with(['warranty.orderItem.order'])->findOrFail($claimId);

        if ($claim->status !== 'waiting_refund' || !$claim->refund_amount) {
            $this->addError('bank_no', 'Klaim ini tidak memiliki nominal refund yang valid.');
            return;
        }

        try {
            $accurateService = app(AccurateService::class);
            $accurateService->processDowngradeRefund($claim, $this->bank_no, $claim->refund_amount);

            $claim->status = 'completed';
            $claim->save();

            $this->closeRefundForm();
            $this->closeModal(); // Pastikan modal utama tertutup
            $this->dispatch('toast', title: 'Berhasil', message: 'Refund tunai berhasil diproses ke Accurate!', type: 'success');
            $this->reset(['bank_no', 'showRefundForm', 'selectedClaimId']);
        } catch (\Exception $e) {
            $this->addError('bank_no', 'Gagal memproses refund ke Accurate: ' . $e->getMessage());
        }
    }

    public function openRefundForm()
    {
        $this->showRefundForm = true;
    }

    public function closeRefundForm()
    {
        $this->showRefundForm = false;
    }

    public function confirmPaymentReceived($claimId)
    {
        $claim = WarrantyClaim::findOrFail($claimId);

        if ($claim->status !== 'waiting_payment') {
            $this->dispatch('alert', type: 'error', message: 'Status klaim tidak valid untuk pelunasan.');
            return;
        }

        $claim->status = 'completed';
        $claim->resolved_at = Carbon::now();
        $claim->save();

        $this->dispatch('alert', type: 'success', message: 'Pelunasan berhasil dikonfirmasi. Klaim selesai.');
    }

    public function openReplacementForm()
    {
        $this->showReplacementForm = true;
        $this->replacement_type = 'same';
        $this->smartPriceWarning = '';
        $this->upgradePayments = [];

        $claim = WarrantyClaim::with('warranty.orderItem')->find($this->selectedClaimId);

        if ($claim && $claim->warranty && $claim->warranty->orderItem) {
            $item = $claim->warranty->orderItem;
            $this->original_price = $item->price_at_checkout - ($item->discount_amount ?? 0) - ($item->promo_discount_amount ?? 0);
        } else {
            $this->original_price = 0;
        }

        if ($claim) {
            $this->financeContext = app(WarrantyReplacementLifecycleService::class)->detectFinanceContext($claim, false);
        }

        $this->cancelReplacementProduct();
        $this->replacement_price = (float) $this->original_price;
    }

    public function closeReplacementForm()
    {
        $this->showReplacementForm = false;
        $this->replacement_imei = '';
        $this->search_imei_query = '';
        $this->imei_results = [];
        $this->replacement_type = 'same';
        $this->manual_note = '';
        $this->cancelReplacementProduct();
        $this->resetValidation(['replacement_imei']);
    }

    public function openServiceForm()
    {
        $this->showServiceForm = true;
    }

    public function closeServiceForm()
    {
        $this->showServiceForm = false;
    }

    public function approveService()
    {
        $this->updateStatus('approved');
        $this->closeServiceForm();
    }

    public function openRejectForm()
    {
        $this->showRejectForm = true;
    }

    public function closeRejectForm()
    {
        $this->showRejectForm = false;
    }

    public function rejectClaim()
    {
        $this->updateStatus('rejected');
        $this->closeRejectForm();
    }

    protected function getOriginalItemNo($claim)
    {
        if (!$claim) {
            return null;
        }

        // 1. Cek langsung dari ProductSerialNumber berdasarkan serial_number klaim (unit fisik yang diretur)
        if (!empty($claim->serial_number)) {
            $snRecord = \App\Models\ProductSerialNumber::where('serial_number', $claim->serial_number)->first();
            if ($snRecord) {
                $itemNo = $snRecord->item_no ?: ($snRecord->productAccurate?->item_no ?? null);
                if ($itemNo) {
                    return $itemNo;
                }
            }
        }

        // 2. Cek dari relasi variant orderItem (accurateData atau item_no)
        $variant = $claim->warranty?->orderItem?->variant;
        if ($variant) {
            if (!empty($variant->item_no)) {
                return $variant->item_no;
            }
            if (isset($variant->accurateData->item_no)) {
                return $variant->accurateData->item_no;
            }
            if (method_exists($variant, 'accurateData') && $variant->accurateData()->first()) {
                return $variant->accurateData()->first()->item_no;
            }
        }

        // 3. Cek dari ProductAccurate yang namanya persis sama dengan product_name di orderItem
        $productName = $claim->warranty?->orderItem?->product_name;
        if ($productName) {
            $paItemNo = \App\Models\ProductAccurate::where('name', $productName)->value('item_no');
            if ($paItemNo) {
                return $paItemNo;
            }
        }

        return null;
    }

    public function updatedSearchImeiQuery()
    {
        if (strlen($this->search_imei_query) > 2) {
            $claim = null;
            if ($this->selectedClaimId) {
                $claim = \App\Models\WarrantyClaim::with([
                    'warranty.orderItem.variant' => function (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) {
                        $morphTo->morphWith([
                            \App\Models\ProductVariant::class => ['accurateData'],
                            \App\Models\SecondProductVariant::class => ['accurateData'],
                            \App\Models\ProductAccurate::class => [],
                        ]);
                    },
                    'warranty.policy.businessUnit'
                ])->find($this->selectedClaimId);
            }

            // Tentukan Target SKU/Item No
            $targetItemNo = null;
            if ($this->replacement_type === 'different') {
                $targetItemNo = $this->replacement_item_no;
            } else {
                $targetItemNo = $this->getOriginalItemNo($claim);
            }

            $userWarehouseId = \Illuminate\Support\Facades\Auth::user()->warehouse_id;
            $buId = $claim?->warranty?->policy?->business_unit_id ?? (\Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId() ?? 1);

            $query = \App\Models\ProductSerialNumber::with(['productAccurate', 'warehouse'])
                ->where('serial_number', 'like', '%' . $this->search_imei_query . '%')
                ->where('status', 'Available')
                ->whereNotIn('serial_number', function ($q) {
                    $q->select('serial_number')->from('warranties')->where('status', 'active')->whereNotNull('serial_number');
                });

            if ($buId) {
                $query->where('business_unit_id', $buId);
            }

            // Smart Detection: Jika mode 'different' dan produk sudah dipilih, filter sesuai SKU pilihan.
            // Jika mode 'same', tetap tampilkan IMEI Available lain di BU yang sama (prioritaskan SKU sama di urutan atas)
            // agar jika sales scan IMEI beda tipe, selectImei() otomatis mendeteksi dan beralih ke mode 'different'!
            if ($this->replacement_type === 'different' && $targetItemNo) {
                $query->where('item_no', $targetItemNo);
            } elseif ($targetItemNo) {
                $query->orderByRaw('CASE WHEN item_no = ? THEN 0 ELSE 1 END', [$targetItemNo]);
            }

            if ($userWarehouseId) {
                $query->orderByRaw('CASE WHEN warehouse_id = ? THEN 0 ELSE 1 END', [$userWarehouseId]);
            }

            $this->imei_results = $query->limit(10)
                ->get()
                ->map(function ($sn) use ($userWarehouseId, $targetItemNo) {
                    $productName = $sn->product_name;
                    if (empty($productName) || $productName === '-') {
                        $productName = $sn->productAccurate->name ?? 'Produk Tidak Ditemukan';
                    }

                    return [
                        'serial_number' => $sn->serial_number,
                        'product_name' => $productName,
                        'item_no' => $sn->item_no,
                        'proyek' => $sn->productAccurate->proyek ?? null,
                        'base_price' => (float) ($sn->productAccurate->base_price ?? 0),
                        'is_different_sku' => $targetItemNo ? ($sn->item_no !== $targetItemNo) : false,
                        'warehouse_name' => $sn->warehouse->name ?? 'Gudang Utama / -',
                        'warehouse_id' => $sn->warehouse_id,
                        'is_current_warehouse' => $userWarehouseId ? ($sn->warehouse_id == $userWarehouseId) : true,
                    ];
                })
                ->toArray();
        } else {
            $this->imei_results = [];
        }
    }

    public function selectImei($imei)
    {
        $this->replacement_imei = $imei;
        $this->search_imei_query = '';
        $this->imei_results = [];
        $this->smartPriceWarning = '';

        $claim = $this->selectedClaimId
            ? WarrantyClaim::with(['warranty.orderItem.variant', 'warranty.policy'])->find($this->selectedClaimId)
            : null;
        $originalItemNo = $this->getOriginalItemNo($claim);
        $buId = $claim?->warranty?->policy?->business_unit_id ?? (Auth::user()->getActiveBusinessUnitId() ?? 1);

        $snRecord = \App\Models\ProductSerialNumber::with('productAccurate')
            ->where('serial_number', $imei)
            ->when($buId, fn($q) => $q->where('business_unit_id', $buId))
            ->first();

        if ($snRecord) {
            $snItemNo = $snRecord->item_no ?: ($snRecord->productAccurate?->item_no ?? null);
            $snProductName = $snRecord->product_name && $snRecord->product_name !== '-'
                ? $snRecord->product_name
                : ($snRecord->productAccurate?->name ?? 'Produk Pengganti');
            $catalogPrice = (float) ($snRecord->productAccurate?->base_price ?? 0);

            // Auto-detect SKU berbeda -> otomatis switch ke 'different'
            if ($this->replacement_type === 'same' && $originalItemNo && $snItemNo && $snItemNo !== $originalItemNo) {
                $this->replacement_type = 'different';
                $this->replacement_item_no = $snItemNo;
                $this->replacement_product_name = $snProductName;
                $this->replacement_proyek = $snRecord->productAccurate?->proyek ?? '';
                $this->replacement_price = $catalogPrice > 0 ? $catalogPrice : (float) $this->original_price;
                $this->syncUpgradePaymentsFromPrice();

                $this->dispatch('toast', title: 'SKU Berbeda Terdeteksi', message: "IMEI ini bertipe {$snProductName} ({$snItemNo}). Mode otomatis diubah ke Unit Beda (Upgrade/Downgrade) — periksa harga baru!", type: 'warning');
                return;
            }

            // Jika SKU sama tapi harga master katalog berbeda dengan harga faktur lama -> tampilkan peringatan
            if ($catalogPrice > 0 && abs($catalogPrice - (float) $this->original_price) >= 1000 && $this->replacement_type === 'same') {
                $this->smartPriceWarning = "Harga katalog unit ini Rp " . number_format($catalogPrice, 0, ',', '.') .
                    " (berbeda dari harga faktur lama Rp " . number_format((float) $this->original_price, 0, ',', '.') .
                    "). Jika pelanggan tambah/kurang bayar (misal beda grade/kondisi), klik ikon edit pada Harga Unit Pengganti di bawah!";
            }
        }
    }

    // ─── Pengajuan Approval: Batal / Reset Ganti Unit (Rollback) ────────────
    public function openRollbackModal()
    {
        if (!$this->selectedClaimId) return;
        $claim = WarrantyClaim::find($this->selectedClaimId);
        if (!$claim) return;

        $svc = app(WarrantyReplacementLifecycleService::class);
        $guard = $svc->validateCanModifyReplacement($claim);
        if (!$guard['ok']) {
            $this->dispatch('toast', title: 'Tidak Dapat Dibatalkan', message: $guard['message'], type: 'error');
            return;
        }

        $this->financeContext = $svc->detectFinanceContext($claim, false);
        $this->rollbackReason = '';
        $this->resetValidation(['rollbackReason']);
        $this->showRollbackModal = true;
    }

    public function closeRollbackModal()
    {
        $this->showRollbackModal = false;
        $this->rollbackReason = '';
    }

    public function submitRollbackApproval()
    {
        $this->validate([
            'rollbackReason' => 'required|string|min:5|max:500',
        ], [
            'rollbackReason.required' => 'Alasan pembatalan/rollback wajib diisi.',
            'rollbackReason.min' => 'Alasan minimal 5 karakter.',
        ]);

        $claim = WarrantyClaim::with(['warranty.policy', 'replacement'])->findOrFail($this->selectedClaimId);
        $svc = app(WarrantyReplacementLifecycleService::class);
        $guard = $svc->validateCanModifyReplacement($claim);
        if (!$guard['ok']) {
            $this->addError('rollbackReason', $guard['message']);
            return;
        }

        $orders = $svc->findActiveReplacementOrders($claim);
        $financeCtx = $svc->detectFinanceContext($claim, false);
        $buId = $claim->warranty?->policy?->business_unit_id ?? (Auth::user()->getActiveBusinessUnitId() ?? 1);
        $replacementImei = $claim->replacement?->new_imei
            ?: $orders['wr_order']?->items?->first()?->serial_number
            ?: $claim->warranty?->serial_number;

        app(ApprovalService::class)->createRequest([
            'approvable'       => $claim,
            'request_type'     => 'WARRANTY_REPLACEMENT_ROLLBACK',
            'requested_by'     => Auth::id(),
            'business_unit_id' => $buId,
            'branch_id'        => Auth::user()->branch_id,
            'total_amount'     => (float) ($orders['wr_order']?->grand_total ?? $financeCtx['original_order_total'] ?? 0),
            'reason'           => trim($this->rollbackReason),
            'payload'          => [
                'claim_number'                => $claim->claim_number,
                'old_imei'                    => $claim->serial_number,
                'replacement_imei'            => $replacementImei,
                'wr_order_number'             => $orders['wr_order']?->order_number,
                'ret_order_number'            => $orders['ret_order']?->order_number,
                'is_finance_order'            => $financeCtx['is_finance'],
                'finance_payment_method_name' => $financeCtx['finance_payment_method_name'],
                'finance_customer_no'         => $financeCtx['finance_customer_no'],
                'reason'                      => trim($this->rollbackReason),
            ],
        ]);

        $this->closeRollbackModal();
        $this->dispatch('toast', title: 'Pengajuan Terkirim', message: 'Pengajuan Batal / Reset Ganti Unit telah dikirim ke Approval Manajer.', type: 'success');
    }

    // ─── Pengajuan Approval: Koreksi Harga / Upgrade Susulan ────────────────
    public function openPriceCorrectionModal()
    {
        if (!$this->selectedClaimId) return;
        $claim = WarrantyClaim::with(['warranty.policy'])->find($this->selectedClaimId);
        if (!$claim) return;

        $svc = app(WarrantyReplacementLifecycleService::class);
        $guard = $svc->validateCanModifyReplacement($claim);
        if (!$guard['ok']) {
            $this->dispatch('toast', title: 'Tidak Dapat Dikoreksi', message: $guard['message'], type: 'error');
            return;
        }

        $orders = $svc->findActiveReplacementOrders($claim);
        if (!$orders['wr_order']) {
            $this->dispatch('toast', title: 'Order Tidak Ditemukan', message: 'Order pengganti (WR) tidak ditemukan. Gunakan Batal / Reset penuh.', type: 'error');
            return;
        }

        $this->financeContext = $svc->detectFinanceContext($claim, false);
        $this->correctionOriginalPrice = (float) ($orders['ret_order'] ? abs((float) $orders['ret_order']->grand_total) : $this->financeContext['original_order_total']);
        $this->correctionPreviousPrice = (float) $orders['wr_order']->grand_total;
        $this->correctionNewPrice = $this->correctionPreviousPrice;
        $this->correctionReason = '';
        $this->correctionPaymentRows = [];
        $this->resetValidation(['correctionNewPrice', 'correctionReason', 'correctionPaymentRows']);
        $this->showPriceCorrectionModal = true;
    }

    public function closePriceCorrectionModal()
    {
        $this->showPriceCorrectionModal = false;
        $this->correctionReason = '';
        $this->correctionPaymentRows = [];
    }

    public function updatedCorrectionNewPrice($val)
    {
        if (is_string($val)) {
            $clean = preg_replace('/[^0-9]/', '', explode('.', $val)[0]);
            $this->correctionNewPrice = $clean !== '' ? (float) $clean : 0;
        }
        $diff = (float) $this->correctionNewPrice - (float) $this->correctionOriginalPrice;
        if ($diff > 0) {
            if (empty($this->correctionPaymentRows)) {
                $this->correctionPaymentRows = [[
                    'bank_no' => $this->bank_no ?: '10.02.103',
                    'amount'  => $diff,
                ]];
            } elseif (count($this->correctionPaymentRows) === 1) {
                $this->correctionPaymentRows[0]['amount'] = $diff;
            }
        } else {
            $this->correctionPaymentRows = [];
        }
    }

    public function addCorrectionPaymentRow()
    {
        $diff = max(0, (float) $this->correctionNewPrice - (float) $this->correctionOriginalPrice);
        $allocated = collect($this->correctionPaymentRows)->sum(fn($r) => (float) ($r['amount'] ?? 0));
        $remaining = max(0, $diff - $allocated);
        $this->correctionPaymentRows[] = [
            'bank_no' => $this->bank_no ?: '10.02.103',
            'amount'  => $remaining,
        ];
    }

    public function removeCorrectionPaymentRow($index)
    {
        if (isset($this->correctionPaymentRows[$index]) && count($this->correctionPaymentRows) > 1) {
            unset($this->correctionPaymentRows[$index]);
            $this->correctionPaymentRows = array_values($this->correctionPaymentRows);
        }
    }

    public function submitPriceCorrectionApproval()
    {
        $this->validate([
            'correctionNewPrice' => 'required|numeric|min:0',
            'correctionReason'   => 'required|string|min:5|max:500',
        ], [
            'correctionNewPrice.required' => 'Harga baru wajib diisi.',
            'correctionReason.required'   => 'Alasan koreksi wajib diisi.',
            'correctionReason.min'        => 'Alasan koreksi minimal 5 karakter.',
        ]);

        $newPrice = (float) $this->correctionNewPrice;
        $prevPrice = (float) $this->correctionPreviousPrice;
        $origPrice = (float) $this->correctionOriginalPrice;

        if (abs($newPrice - $prevPrice) < 0.01) {
            $this->addError('correctionNewPrice', 'Harga baru harus berbeda dari harga yang tercatat saat ini.');
            return;
        }

        $claim = WarrantyClaim::with(['warranty.policy.businessUnit'])->findOrFail($this->selectedClaimId);
        $svc = app(WarrantyReplacementLifecycleService::class);
        $guard = $svc->validateCanModifyReplacement($claim);
        if (!$guard['ok']) {
            $this->addError('correctionReason', $guard['message']);
            return;
        }

        $newDiff = $newPrice - $origPrice;
        $buCode = $claim->warranty?->policy?->businessUnit?->code ?? 'syihab';
        $bankLabels = \App\Models\AccurateGlAccount::where('account_type', 'CASH_BANK')
            ->where('database_source', $buCode)
            ->pluck('name', 'account_no');

        $cleanRows = [];
        if ($newDiff > 0) {
            $sum = 0.0;
            foreach ($this->correctionPaymentRows as $row) {
                $bNo = trim((string) ($row['bank_no'] ?? ''));
                $amt = (float) ($row['amount'] ?? 0);
                if ($bNo === '' || $amt <= 0) {
                    $this->addError('correctionPaymentRows', 'Setiap baris pembayaran wajib memilih Bank/Kas dan nominal > 0.');
                    return;
                }
                $sum += $amt;
                $cleanRows[] = [
                    'bank_no'    => $bNo,
                    'bank_label' => $bNo . ' - ' . ($bankLabels[$bNo] ?? $bNo),
                    'amount'     => $amt,
                ];
            }
            if (empty($cleanRows) || abs($sum - $newDiff) > 1) {
                $this->addError('correctionPaymentRows', 'Total pembayaran bank (Rp ' . number_format($sum, 0, ',', '.') . ') harus sama dengan selisih Upgrade (Rp ' . number_format($newDiff, 0, ',', '.') . ').');
                return;
            }
        }

        $financeCtx = $svc->detectFinanceContext($claim, false);
        $buId = $claim->warranty?->policy?->business_unit_id ?? (Auth::user()->getActiveBusinessUnitId() ?? 1);

        app(ApprovalService::class)->createRequest([
            'approvable'       => $claim,
            'request_type'     => 'WARRANTY_REPLACEMENT_PRICE_CORRECTION',
            'requested_by'     => Auth::id(),
            'business_unit_id' => $buId,
            'branch_id'        => Auth::user()->branch_id,
            'total_amount'     => abs($newDiff) > 0 ? abs($newDiff) : $newPrice,
            'reason'           => trim($this->correctionReason),
            'payload'          => [
                'claim_number'                => $claim->claim_number,
                'original_price'              => $origPrice,
                'previous_price'              => $prevPrice,
                'new_price'                   => $newPrice,
                'new_diff'                    => $newDiff,
                'payment_rows'                => $cleanRows,
                'is_finance_order'            => $financeCtx['is_finance'],
                'finance_payment_method_name' => $financeCtx['finance_payment_method_name'],
                'finance_customer_no'         => $financeCtx['finance_customer_no'],
                'reason'                      => trim($this->correctionReason),
            ],
        ]);

        $this->closePriceCorrectionModal();
        $this->dispatch('toast', title: 'Pengajuan Terkirim', message: 'Pengajuan Koreksi Harga Ganti Unit telah dikirim ke Approval Manajer.', type: 'success');
    }

    public function render()
    {
        $claims = WarrantyClaim::with(['warranty.policy', 'customer', 'approvedBy', 'claimedBy'])
            ->when($this->search, function ($query) {
                $query->where('claim_number', 'like', '%' . $this->search . '%')
                    ->orWhere('serial_number', 'like', '%' . $this->search . '%')
                    ->orWhereHas('customer', function ($q) {
                        $q->where('name', 'like', '%' . $this->search . '%');
                    });
            })
            ->when($this->statusFilter, function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        // Ambil data Bank untuk opsi Upgrade/Downgrade berdasarkan Business Unit aktif
        $banks = collect();
        $selectedClaimObj = null;
        if ($this->selectedClaimId) {
            $selectedClaimObj = WarrantyClaim::with(['warranty.policy.businessUnit', 'customer', 'warranty.orderItem.order', 'warranty.orderItem.variant', 'resetLogs.actor', 'resetLogs.approver'])->find($this->selectedClaimId);

            if ($selectedClaimObj) {
                $businessUnitCode = $selectedClaimObj->warranty->policy->businessUnit->code ?? 'syihab';

                $banks = \App\Models\AccurateGlAccount::where('account_type', 'CASH_BANK')
                    ->where('database_source', $businessUnitCode)
                    ->orderBy('name')
                    ->get();
            }
        }

        $hasPendingApproval = false;
        $hasPendingLifecycleApproval = false;
        if ($selectedClaimObj) {
            $hasPendingApproval = \App\Models\ApprovalRequest::where('approvable_type', WarrantyClaim::class)
                ->where('approvable_id', $selectedClaimObj->id)
                ->where('request_type', 'WARRANTY_REPLACEMENT')
                ->where('status', 'PENDING')
                ->exists();

            $hasPendingLifecycleApproval = \App\Models\ApprovalRequest::where('approvable_type', WarrantyClaim::class)
                ->where('approvable_id', $selectedClaimObj->id)
                ->whereIn('request_type', ['WARRANTY_REPLACEMENT_ROLLBACK', 'WARRANTY_REPLACEMENT_PRICE_CORRECTION'])
                ->where('status', 'PENDING')
                ->exists();
        }

        return view('livewire.admin.warranty.claim-management', [
            'claims' => $claims,
            'banks' => $banks,
            'selectedClaimObj' => $selectedClaimObj,
            'hasPendingApproval' => $hasPendingApproval,
            'hasPendingLifecycleApproval' => $hasPendingLifecycleApproval,
        ])->layout('layouts.z');
    }
}
