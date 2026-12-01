<?php

namespace App\Livewire\Admin\Finance;

use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;
use App\Models\WarrantyClaim;
use App\Models\AccurateGlAccount;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use App\Services\AccurateService;
use App\Services\WarrantyReplacementLifecycleService;

class WarrantyReturnShow extends Component
{
    use WithFileUploads;

    public WarrantyClaim $claim;
    public $banks;

    public $selectedBankNo = '';
    public $paymentReceipt; // Untuk file upload

    public $isEditingBank = false;
    public $editBankName = '';
    public $editBankAccountNumber = '';
    public $editBankAccountName = '';

    public $isDowngrade = false;
    public $refundAmount = 0;

    // Guard Khusus Pembayaran FINANCE
    public array $financeContext = [];
    public bool $confirmFinanceDowngrade = false;

    public function mount(WarrantyClaim $claim)
    {
        $this->claim = $claim->load(['warranty.orderItem.variant', 'customer.profile', 'customer.bankAccounts', 'warranty.policy.businessUnit', 'claimedBy.branch', 'resetLogs.actor', 'resetLogs.approver']);

        $this->isDowngrade = $this->claim->status === 'waiting_refund';
        $this->refundAmount = $this->claim->refund_amount ?? 0;
        $this->financeContext = app(WarrantyReplacementLifecycleService::class)->detectFinanceContext($this->claim, true);

        // Load bank based on Business Unit
        $businessUnitCode = $this->claim->warranty->policy->businessUnit->code ?? 'syihab';

        $this->banks = AccurateGlAccount::where('account_type', 'CASH_BANK')
            ->where('database_source', $businessUnitCode)
            ->get();

        // Jika tidak ada bank spesifik BU, tampilkan semua (fallback)
        if ($this->banks->isEmpty()) {
            $this->banks = AccurateGlAccount::where('account_type', 'CASH_BANK')->get();
        }
    }

    #[Layout('layouts.z')]
    public function render()
    {
        return view('livewire.admin.finance.warranty-return-show');
    }

    public function openEditBank()
    {
        $userBank = $this->claim->customer?->bankAccounts?->first();
        $this->editBankName = $userBank?->bank_name ?? '';
        $this->editBankAccountNumber = $userBank?->account_number ?? '';
        $this->editBankAccountName = $userBank?->account_name ?? '';
        $this->isEditingBank = true;
    }

    public function saveBankInfo()
    {
        $this->validate([
            'editBankName' => 'required|string|max:100',
            'editBankAccountNumber' => 'required|string|max:50',
            'editBankAccountName' => 'required|string|max:100',
        ], [
            'editBankName.required' => 'Nama Bank wajib diisi.',
            'editBankAccountNumber.required' => 'Nomor Rekening wajib diisi.',
            'editBankAccountName.required' => 'Atas Nama Rekening wajib diisi.',
        ]);

        $bankName = trim($this->editBankName);
        $bankAccNo = trim($this->editBankAccountNumber);
        $bankAccName = trim($this->editBankAccountName);

        if ($this->claim->customer) {
            $primaryBank = $this->claim->customer->bankAccounts()->where('is_primary', true)->first()
                ?: $this->claim->customer->bankAccounts()->first();

            if ($primaryBank) {
                $primaryBank->update([
                    'bank_name' => $bankName,
                    'account_number' => $bankAccNo,
                    'account_name' => $bankAccName,
                ]);
            } else {
                $this->claim->customer->bankAccounts()->create([
                    'bank_name' => $bankName,
                    'account_number' => $bankAccNo,
                    'account_name' => $bankAccName,
                    'is_primary' => true,
                ]);
            }
        }

        $this->isEditingBank = false;
        $this->claim->refresh(); // Refresh relationship
        $this->dispatch('toast', title: 'Sukses', message: 'Data rekening pelanggan berhasil diperbarui.', type: 'success');
    }


    public function processTransaction(AccurateService $accurateService)
    {
        $rules = [
            'selectedBankNo' => 'required',
        ];

        // Jika Refund (Uang Keluar), wajib upload bukti transfer sesuai diskusi ("refund saja")
        if ($this->isDowngrade) {
            $rules['paymentReceipt'] = 'required|image|max:5120'; // max 5MB

            // Guard Khusus Finance: jika transaksi asli Finance dan piutang Finance di Accurate BELUM LUNAS (primeOwing > 0),
            // wajib mencentang konfirmasi eksplisit agar tidak terjadi kerugian dobel!
            if (($this->financeContext['is_finance'] ?? false) && ($this->financeContext['is_finance_paid'] === false)) {
                $rules['confirmFinanceDowngrade'] = 'accepted';
            }
        }

        $this->validate($rules, [
            'selectedBankNo.required' => 'Pilih akun bank asal toko terlebih dahulu.',
            'paymentReceipt.required' => 'Bukti transfer wajib diunggah untuk proses refund.',
            'paymentReceipt.image' => 'File harus berupa gambar.',
            'paymentReceipt.max' => 'Ukuran gambar maksimal 5MB.',
            'confirmFinanceDowngrade.accepted' => 'Wajib centang konfirmasi status kontrak Finance sebelum mencairkan refund.',
        ]);

        try {
            // 1. Hit Accurate API
            if ($this->isDowngrade) {
                // Refund ke customer (Uang Keluar)
                $accurateService->processDowngradeRefund($this->claim, $this->selectedBankNo, $this->refundAmount);
            }
            // Catatan: Jika Upgrade (waiting_payment), saat ini AccurateService processWarrantyReplacement
            // dipanggil di langkah sebelumnya (saat CS approve replacement_different upgrade).
            // Jadi di Finance hanya mencatat bank saja (tidak ada proses pelunasan terpisah di AccurateService untuk Upgrade yang berdiri sendiri di form ini, kecuali kalau memang belum dilunasi).
            // Berdasarkan alur eksisting, `confirmResolve` hanya mengeksekusi `processDowngradeRefund` untuk waiting_refund.
            // Untuk waiting_payment, hanya set status = completed.

            // 2. Simpan path gambar jika ada
            $receiptPath = null;
            if ($this->paymentReceipt) {
                $receiptPath = $this->paymentReceipt->store('finance/warranty_refunds', 'public');
            }

            // 3. Update Status Klaim
            $this->claim->update([
                'status' => 'completed',
                'resolved_at' => Carbon::now(),
                'store_bank_no' => $this->selectedBankNo,
                'payment_receipt_path' => $receiptPath
            ]);

            $this->dispatch('toast', title: 'Berhasil', message: 'Transaksi berhasil diproses.', type: 'success');

            return redirect()->route('admin.finance.warranty-return');
        } catch (\Exception $e) {
            Log::error("Gagal memproses transaksi finance garansi: " . $e->getMessage());
            $this->addError('general', 'Gagal memproses ke Accurate: ' . $e->getMessage());
        }
    }
}
