<?php

namespace App\Livewire\Pages;

use App\Models\Employe;
use App\Models\SellPhone;
use App\Models\SellPhoneSalesLog;
use Generator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use App\Services\AccurateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use App\Mail\SellPhonePaymentReceiptMail;
use App\Services\MessageDispatchService;

class SellPhoneDetail extends Component
{
    public SellPhone $sellPhone;
    public string $customerShippingReceipt = '';
    public $dataParamPurchaseInvoice = [];

    // Form Bank Info
    public $isEditBankOpen = false;
    public $bank_name = '';
    public $account_number = '';
    public $account_name = '';

    // Form Email Bukti Transfer
    public $isEmailModalOpen = false;
    public $recipientEmail = '';

    // Edit Salesperson properties
    public bool $showEditSalesModal = false;
    public $selectedNewSalesId = null;
    public string $searchNewSales = '';
    public string $editSalesNotes = '';

    public function mount(SellPhone $sellPhone)
    {
        $relations = ['buybackDevice', 'user', 'inspections', 'salesBy', 'handledBy', 'businessUnit', 'branch'];
        if (Schema::hasTable('sell_phone_sales_logs')) {
            $relations = array_merge($relations, ['salesLogs.previousSales', 'salesLogs.newSales', 'salesLogs.changedBy']);
        }

        $this->sellPhone = $sellPhone->load($relations);
        $this->customerShippingReceipt = $sellPhone->customer_shipping_receipt ?? '';
    }

    private function loadSellPhoneDetails(): void
    {
        $relations = ['buybackDevice', 'user', 'inspections', 'salesBy', 'handledBy', 'businessUnit', 'branch'];
        if (Schema::hasTable('sell_phone_sales_logs')) {
            $relations = array_merge($relations, ['salesLogs.previousSales', 'salesLogs.newSales', 'salesLogs.changedBy']);
        }

        $this->sellPhone->refresh()->load($relations);
    }

    private function userHasEditSalesPermission(): bool
    {
        $user = Auth::user();
        return (bool) ($user && ($user->can('edit-order-salesman') || $user->hasRole(['admin', 'superadmin'])));
    }

    #[Computed]
    public function canEditSales(): bool
    {
        return $this->sellPhone->status === 'COMPLETED' && $this->userHasEditSalesPermission();
    }

    private function eligibleSalesQuery()
    {
        $query = Employe::active();

        if ($this->sellPhone->business_unit_id) {
            $query->where('business_unit_id', $this->sellPhone->business_unit_id);
        }

        $effectiveBranchId = $this->sellPhone->branch_id ?? $this->sellPhone->handledBy?->branch_id;
        if ($effectiveBranchId) {
            $query->where(function ($q) use ($effectiveBranchId) {
                $q->where('branch_id', $effectiveBranchId)
                    ->orWhereNull('branch_id');
            });
        }

        return $query;
    }

    #[Computed]
    public function availableSalesList()
    {
        if (!$this->showEditSalesModal) {
            return collect();
        }

        $query = $this->eligibleSalesQuery();

        if (strlen(trim($this->searchNewSales)) >= 1) {
            $keyword = trim($this->searchNewSales);
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('employee_no', 'like', '%' . $keyword . '%');
            });
        }

        return $query->with('branch')->orderBy('name')->take(30)->get();
    }

    public function openEditSalesModal(): void
    {
        if (!$this->userHasEditSalesPermission()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki izin untuk mengubah tenaga penjual.', type: 'error');
            return;
        }

        $this->sellPhone->refresh();
        if ($this->sellPhone->status !== 'COMPLETED') {
            $this->dispatch('toast', title: 'Tidak Diizinkan', message: 'Tenaga penjual hanya dapat diubah pada transaksi yang sudah selesai (COMPLETED).', type: 'error');
            return;
        }

        $this->loadSellPhoneDetails();
        $this->selectedNewSalesId = $this->sellPhone->sales_id;
        $this->searchNewSales = '';
        $this->editSalesNotes = '';
        $this->showEditSalesModal = true;
    }

    public function closeEditSalesModal(): void
    {
        $this->showEditSalesModal = false;
        $this->selectedNewSalesId = null;
        $this->searchNewSales = '';
        $this->editSalesNotes = '';
        $this->resetValidation(['selectedNewSalesId', 'editSalesNotes']);
    }

    public function selectNewSales($salesId): void
    {
        $this->selectedNewSalesId = $salesId;
    }

    public function updateSalesperson(): void
    {
        if (!$this->userHasEditSalesPermission()) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki izin untuk mengubah tenaga penjual.', type: 'error');
            return;
        }

        $this->sellPhone->refresh();
        if ($this->sellPhone->status !== 'COMPLETED') {
            $this->dispatch('toast', title: 'Tidak Diizinkan', message: 'Tenaga penjual hanya dapat diubah pada transaksi yang sudah selesai (COMPLETED).', type: 'error');
            return;
        }

        $this->validate([
            'selectedNewSalesId' => 'required|exists:employes,id',
            'editSalesNotes' => 'nullable|string|max:500',
        ], [
            'selectedNewSalesId.required' => 'Pilih tenaga penjual baru.',
            'selectedNewSalesId.exists' => 'Tenaga penjual tidak valid.',
            'editSalesNotes.max' => 'Catatan perubahan maksimal 500 karakter.',
        ]);

        $newSales = $this->eligibleSalesQuery()->whereKey($this->selectedNewSalesId)->first();
        if (!$newSales) {
            $this->dispatch('toast', title: 'Gagal', message: 'Tenaga penjual tidak aktif atau tidak sesuai Unit Bisnis / Cabang transaksi ini.', type: 'error');
            return;
        }

        if ($this->sellPhone->sales_id !== null && (int) $this->sellPhone->sales_id === (int) $newSales->id) {
            $this->dispatch('toast', title: 'Perhatian', message: 'Tenaga penjual yang dipilih sama dengan sales saat ini.', type: 'warning');
            return;
        }

        $oldSalesId = $this->sellPhone->sales_id;
        $oldSalesName = $this->sellPhone->salesBy?->name ?? 'Belum ada sales';
        $notes = trim($this->editSalesNotes) !== '' ? trim($this->editSalesNotes) : null;
        $actorName = Auth::user()?->name ?? 'Sistem';

        try {
            DB::beginTransaction();

            $this->sellPhone->update([
                'sales_id' => $newSales->id,
            ]);

            if (Schema::hasTable('sell_phone_sales_logs')) {
                SellPhoneSalesLog::create([
                    'sell_phone_id' => $this->sellPhone->id,
                    'previous_sales_id' => $oldSalesId,
                    'new_sales_id' => $newSales->id,
                    'changed_by' => Auth::id(),
                    'notes' => $notes,
                ]);
            }

            Log::channel('sell_phone')->info("Tenaga penjual transaksi SPL-{$this->sellPhone->id} diubah dari '{$oldSalesName}' ke '{$newSales->name}' oleh {$actorName}. Catatan: " . ($notes ?? '-'));

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::channel('sell_phone')->error("Gagal mengubah sales SPL-{$this->sellPhone->id}: " . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal mengubah sales di database: ' . $e->getMessage(), type: 'error');
            return;
        }

        $this->loadSellPhoneDetails();
        $this->closeEditSalesModal();
        $this->dispatch('toast', title: 'Berhasil', message: "Tenaga penjual berhasil diubah menjadi {$newSales->name}.", type: 'success');
    }

    #[Computed]
    public function phoneData()
    {
        // loadMissing akan me-load relasi hanya saat data ini dipanggil di Blade
        return $this->sellPhone->loadMissing(['buybackDevice.secondProductVariant', 'user']);
    }
    public function acceptOffer()
    {
        if ($this->sellPhone->status === 'OFFERED') {
            $this->sellPhone->update(['status' => 'WAITING_FOR_DEVICE']);
            $this->dispatch('show-toast', type: 'success', message: 'Penawaran Diterima! Silakan kirimkan unit HP Anda ke toko kami.');
        } elseif ($this->sellPhone->status === 'REVISED_OFFER') {
            $this->sellPhone->update(['status' => 'PAYING']);
            $this->dispatch('show-toast', type: 'success', message: 'Revisi disetujui! Dana akan segera dicairkan.');
        }
    }

    public function cancel()
    {
        if (!in_array($this->sellPhone->status, ['PENDING', 'OFFERED', 'REVISED_OFFER'])) return;
        $this->sellPhone->update(['status' => 'CANCELLED']);
        $this->dispatch('show-toast', type: 'info', message: 'Pengajuan Jual HP dibatalkan.');
    }

    public function submitReceipt()
    {
        $this->validate(['customerShippingReceipt' => 'required|string|min:5']);
        $this->sellPhone->update([
            'customer_shipping_receipt' => $this->customerShippingReceipt,
            'status' => 'INSPECTING'
        ]);
        return $this->redirect(route('sell-phone-history'));
    }

    private function preparePaymentProofDocument(): ?array
    {
        if (!$this->sellPhone->payment_receipt_path) {
            return null;
        }

        $extension = pathinfo($this->sellPhone->payment_receipt_path, PATHINFO_EXTENSION);
        $imagePath = storage_path('app/public/' . $this->sellPhone->payment_receipt_path);

        if (file_exists($imagePath)) {
            $imageData = base64_encode(file_get_contents($imagePath));
            $mimeType = mime_content_type($imagePath) ?: 'image/jpeg';
            $src = 'data:' . $mimeType . ';base64,' . $imageData;

            $html = '
            <html>
            <body style="margin: 0; padding: 20px; text-align: center;">
                <h3>Bukti Pembayaran Sell Phone</h3>
                <img src="' . $src . '" style="max-width: 100%; height: auto;">
            </body>
            </html>';

            $pdf = Pdf::loadHTML($html);
            $pdfPath = 'payment_receipts/pdf_bukti_' . $this->sellPhone->id . '.pdf';
            Storage::disk('public')->put($pdfPath, $pdf->output());

            $documentUrl = asset('storage/' . $pdfPath);
            $filename = 'Bukti_Transfer_SPL' . $this->sellPhone->id . '.pdf';
        } else {
            $documentUrl = asset('storage/' . $this->sellPhone->payment_receipt_path);
            $filename = 'Bukti_Transfer_SPL' . $this->sellPhone->id . '.' . ($extension ?: 'jpg');
        }

        return [$documentUrl, $filename];
    }

    public function sendPaymentReceiptToQontak()
    {
        $doc = $this->preparePaymentProofDocument();
        if (!$doc) {
            $this->dispatch('toast', title: 'Gagal', message: 'Bukti pembayaran belum diupload oleh finance.', type: 'warning');
            return;
        }
        [$documentUrl, $filename] = $doc;

        $result = app(MessageDispatchService::class)->sendSellPhonePaymentProofWhatsApp($this->sellPhone, $documentUrl, $filename, Auth::user());

        if ($result['success']) {
            $this->dispatch('toast', title: 'Berhasil', message: 'Bukti pembayaran berhasil dikirim via WA (Qontak)!', type: 'success');
        } else {
            $this->dispatch('toast', title: 'Gagal', message: $result['message'], type: 'error');
        }
    }

    public function sendPaymentReceiptToCrm()
    {
        $doc = $this->preparePaymentProofDocument();
        if (!$doc) {
            $this->dispatch('toast', title: 'Gagal', message: 'Bukti pembayaran belum diupload oleh finance.', type: 'warning');
            return;
        }
        [$documentUrl, $filename] = $doc;

        $result = app(\App\Services\CrmWhatsAppService::class)->sendSellPhonePaymentProof($this->sellPhone, $documentUrl, $filename, Auth::user());

        if ($result['success']) {
            $this->dispatch('toast', title: 'Berhasil (CRM WA)', message: 'Bukti pembayaran berhasil dikirim via WA (Zed CRM)!', type: 'success');
        } else {
            $this->dispatch('toast', title: 'Gagal API CRM', message: $result['message'], type: 'error');
        }
    }

    public function openEmailModal()
    {
        if (!$this->sellPhone->payment_receipt_path) {
            $this->dispatch('toast', title: 'Gagal', message: 'Bukti pembayaran belum diupload oleh finance.', type: 'warning');
            return;
        }

        $email = $this->sellPhone->user->email ?? '';
        // If dummy pos/offline email, clear it so user can enter the customer's real email
        if (str_contains($email, '@customer.zpos.local') || str_contains($email, '@pos.tokopun.com') || str_contains($email, '@tokopon.com')) {
            $this->recipientEmail = '';
        } else {
            $this->recipientEmail = $email;
        }

        $this->isEmailModalOpen = true;
    }

    public function closeEmailModal()
    {
        $this->isEmailModalOpen = false;
    }

    public function sendPaymentReceiptToEmail()
    {
        if (!$this->sellPhone->payment_receipt_path) {
            $this->dispatch('toast', title: 'Gagal', message: 'Bukti pembayaran belum diupload oleh finance.', type: 'warning');
            return;
        }

        $this->validate([
            'recipientEmail' => 'required|email'
        ], [
            'recipientEmail.required' => 'Email penerima wajib diisi.',
            'recipientEmail.email' => 'Format email tidak valid.'
        ]);

        $result = app(MessageDispatchService::class)->sendSellPhonePaymentProofEmail($this->sellPhone, $this->recipientEmail, Auth::user());

        $this->sellPhone->refresh();

        if ($result['success']) {
            $this->isEmailModalOpen = false;
            $this->dispatch('toast', title: 'Berhasil', message: $result['message'], type: 'success');
        } else {
            $this->dispatch('toast', title: 'Gagal', message: $result['message'], type: 'error');
        }
    }

    public function saveBankInfo()
    {
        $this->validate([
            'bank_name' => 'required|string|max:50',
            'account_number' => 'required|string|max:50',
            'account_name' => 'required|string|max:100',
        ]);

        $this->sellPhone->update([
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->account_number,
            'bank_account_name' => $this->account_name,
        ]);

        if ($this->sellPhone->user) {
            $this->sellPhone->user->bankAccounts()->where('is_primary', true)->update(['is_primary' => false]);
            $this->sellPhone->user->bankAccounts()->create([
                'bank_name' => $this->bank_name,
                'account_number' => $this->account_number,
                'account_name' => $this->account_name,
                'is_primary' => true,
            ]);
        }

        $this->dispatch('toast', title: 'Berhasil', message: 'Informasi Rekening Bank berhasil disimpan.', type: 'success');
        $this->isEditBankOpen = false;
        $this->sellPhone->load('user.bankAccounts'); // Refresh data
    }



    public function submitComplete()
    {
        // Asumsi generator Anda, misal menambahkan prefix TPB- dengan ID SellPhone
        // Silakan ganti dengan class/fungsi Generator asli milik Anda
        $billNumber = 'TPD-' . date('dmY') . str_pad($this->sellPhone->id, 4, '0', STR_PAD_LEFT);

        if ($this->sellPhone->status === 'PAYING') {

            // Menggunakan method computed phoneData agar relasi ter-load dengan aman
            $phoneData = $this->phoneData;

            // 1. Susun Array untuk detailItem terlebih dahulu agar lebih rapi
            $detailItem = [
                [
                    // Pastikan memanggil kolom yang sesuai dari tabel devices/sell_phones Anda
                    'itemNo' => $phoneData->buybackDevice->secondProductVariant->sku ?? 'TES-001',
                    'warehouseName' => Auth::user()->warehouse->name, // Sesuaikan jika dinamis
                    'unitPrice' => (int) $this->sellPhone->appraised_value, // Harga yang disepakati
                    'quantity' => 1,

                    // Array di dalam array untuk serial number
                    'detailSerialNumber' => [
                        [
                            'serialNumberNo' => 'SN-' . str_pad($this->sellPhone->id, 4, '0', STR_PAD_LEFT) ?? 'SN-UNKNOWN', // Kolom IMEI/SN HP
                            'quantity' => 1
                        ]
                    ]
                ]
            ];

            // 2. Masukkan ke dalam parameter utama Purchase Invoice Accurate
            $this->dataParamPurchaseInvoice = [
                'billNumber' => $billNumber,
                'vendorNo' => str_replace('"', '', $phoneData->user->accurate_vendor_no),
                'branchName' => Auth::user()->branch->name,
                // Field tambahan yang Anda tulis sebelumnya (opsional/dibutuhkan Accurate)
                // 'name' => $phoneData->user->profile->full_name ?? '',
                'transDate' => date('d/m/Y'),
                'currencyCode' => 'IDR',
                'description' => 'Pembelian HP - NIK:' . ($phoneData->user->identity ?? '-'),
                // Sisipkan array detailItem yang sudah dibentuk di atas
                'detailItem' => $detailItem,
            ];

            // Opsional: Cek struktur datanya sebelum di-hit ke API Accurate
            // dd($this->dataParamPurchaseInvoice);
            // 4. Eksekusi Service API dengan Try-Catch
            DB::beginTransaction();
            try {
                // Hit API menggunakan service yang di-inject
                $accurateResponse = app(AccurateService::class)->postPurchaseInvoice($this->dataParamPurchaseInvoice);
                Log::info('data invoice yang masuk ke accurate : ', ['data' => $this->dataParamPurchaseInvoice, 'response' => $accurateResponse]);
                // JIKA BERHASIL: Update status dan redirect
                $this->sellPhone->update([
                    'invoice_number' => $billNumber,
                    'status' => 'COMPLETED'
                ]);

                $this->dispatch('toast', [
                    'type' => 'success',
                    'title' => 'Success',
                    'message' => 'Invoice Accurate Berhasil Dibuat. Pengajuan Jual HP Selesai.'
                ]);
                DB::commit();
                return $this->redirect(route('sell-phone-history'));
            } catch (\Exception $e) {
                // JIKA GAGAL: Tangkap error dari service dan tampilkan ke user via Toast
                // Status SellPhone TIDAK diupdate ke COMPLETED, sehingga user bisa mencoba klik submit lagi
                DB::rollBack();
                Log::error('API Accurate Failed: ' . $e->getMessage());
                $this->dispatch('toast', [
                    'type' => 'error',
                    'title' => 'Error',
                    'message' => 'Gagal membuat faktur di Accurate: ' . $e->getMessage()
                ]);
            }
        }
    }

    #[Layout('layouts.z', ['title' => 'Detail Penjualan HP'])]
    public function render()
    {
        return view('livewire.pages.sell-phone-detail');
    }
}
