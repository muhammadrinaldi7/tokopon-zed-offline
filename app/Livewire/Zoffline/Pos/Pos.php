<?php

namespace App\Livewire\Zoffline\Pos;

use App\Mail\SalesReceiptMail;
use App\Models\BusinessUnitProject;
use App\Models\Employe;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodRate;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promo;
use App\Models\SecondProduct;
use App\Models\SecondProductVariant;
use App\Models\User;
use App\Services\AccurateService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;

#[Layout('layouts.z', ['title' => 'Point of Sale'])]
class Pos extends Component
{
    use Traits\WithCart;
    use Traits\WithCustomerAndSales;
    use Traits\WithPaymentAndPromo;
    use Traits\WithCheckoutAndReceipt;

    #[Computed]
    public function activeShift()
    {
        $buId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();
        return \App\Models\CashierShift::where('business_unit_id', $buId)
            ->where('user_id', \Illuminate\Support\Facades\Auth::id())
            ->where('status', 'open')
            ->first();
    }


    public $order_date;

    // ─── Wizard State ──────────────────────────────────────────
    public $currentStep = 1; // 1: Customer, 2: Cart, 3: Upsell, 4: Payment
    public $isPiutangSettlement = false;

    public function nextStep()
    {
        if ($this->isPiutangSettlement) {
            return; // Cannot move from step 4
        }
        if ($this->currentStep == 1) {
            // Validasi Step 1: Customer dan Sales
            if (!$this->selectedCustomerId) {
                $trimmedSearch = trim((string) $this->searchCustomer);
                $rawPhone = (string) $this->customerPhone;
                $rawEmail = (string) $this->customerEmail;

                // Jika kasir menginput nama atau nomor HP (indikasi mendaftarkan pelanggan baru)
                if (strlen($trimmedSearch) >= 2 || !empty($rawPhone) || !empty($rawEmail)) {
                    // 1. Validasi Nama
                    if (strlen($trimmedSearch) < 2) {
                        $this->dispatch('toast', title: 'Nama Tidak Lengkap', message: 'Ketik nama pelanggan minimal 2 karakter.', type: 'warning');
                        return;
                    }

                    // 2. Validasi & Sanitasi Nomor HP
                    if (empty(trim($rawPhone))) {
                        $this->dispatch('toast', title: 'Nomor HP Wajib Diisi', message: 'Nomor WhatsApp wajib diisi untuk pelanggan baru.', type: 'warning');
                        return;
                    }

                    if (str_contains($rawPhone, '/')) {
                        $this->dispatch('toast', title: 'Nomor HP Tidak Valid', message: 'Nomor HP tidak boleh mengandung tanda garis miring (/). Masukkan 1 nomor WhatsApp yang valid.', type: 'error');
                        return;
                    }

                    $cleanPhone = preg_replace('/[^0-9]/', '', $rawPhone);

                    if (empty($cleanPhone) || preg_match('/^0+$/', $cleanPhone)) {
                        $this->dispatch('toast', title: 'Nomor HP Tidak Valid', message: 'Nomor HP tidak boleh hanya berisi angka 0.', type: 'error');
                        return;
                    }

                    if (strlen($cleanPhone) < 9 || strlen($cleanPhone) > 16) {
                        $this->dispatch('toast', title: 'Nomor HP Tidak Valid', message: 'Nomor HP tidak valid. Masukkan nomor HP dengan panjang 9 hingga 16 digit angka.', type: 'error');
                        return;
                    }

                    $this->customerPhone = $cleanPhone;

                    // 3. Validasi Email (Opsional, tapi jika diisi harus valid)
                    $trimmedEmail = trim($rawEmail);
                    if (!empty($trimmedEmail)) {
                        $cleanEmail = strtolower($trimmedEmail);
                        if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
                            $this->dispatch('toast', title: 'Email Tidak Valid', message: 'Format email tidak valid (contoh: nama@domain.com). Kosongkan jika pelanggan tidak memiliki email.', type: 'error');
                            return;
                        }
                        $this->customerEmail = $cleanEmail;

                        // Cek apakah email sudah digunakan pelanggan lain
                        $existingUserWithEmail = \App\Models\User::where('email', $cleanEmail)->first();
                        if ($existingUserWithEmail) {
                            $this->dispatch('toast', title: 'Email Sudah Terdaftar', message: "Email sudah terdaftar atas nama pelanggan '{$existingUserWithEmail->name}'. Silakan gunakan email lain atau cari pelanggan tersebut.", type: 'warning');
                            return;
                        }
                    } else {
                        $this->customerEmail = '';
                    }

                    // 4. Cek apakah nomor HP sudah terdaftar di database (termasuk variasi awalan 0 / 62)
                    $phoneVariations = [$cleanPhone];
                    if (str_starts_with($cleanPhone, '0')) {
                        $phoneVariations[] = '62' . substr($cleanPhone, 1);
                    } elseif (str_starts_with($cleanPhone, '62')) {
                        $phoneVariations[] = '0' . substr($cleanPhone, 2);
                    }

                    $existingProfile = \App\Models\UserProfile::with('user')
                        ->whereIn('phone_number', $phoneVariations)
                        ->first();

                    if ($existingProfile && $existingProfile->user) {
                        $this->existingCustomerToUpdate = $existingProfile->user;
                        $this->customerName = $trimmedSearch;
                        $this->showConfirmUpdateCustomerModal = true;
                        return;
                    }

                    $this->isNewCustomer = true;
                    $this->customerName = $trimmedSearch;
                }

                if (!$this->isNewCustomer) {
                    $this->dispatch('toast', title: 'Customer Belum Lengkap', message: 'Pilih customer dari daftar, atau lengkapi Nama & Nomor HP untuk membuat pelanggan baru.', type: 'warning');
                    return;
                }
            }
            if (empty($this->selectedSales)) {
                $this->dispatch('toast', title: 'Sales Belum Dipilih', message: 'Pilih minimal 1 tenaga penjual.', type: 'warning');
                return;
            }
        } elseif ($this->currentStep == 2) {
            // Validasi Step 2: Cart
            if (empty($this->cart)) {
                $this->dispatch('toast', title: 'Keranjang Kosong', message: 'Tambahkan produk ke keranjang terlebih dahulu.', type: 'warning');
                return;
            }
            foreach ($this->cart as $item) {
                if (!isset($item['has_sn']) || $item['has_sn']) {
                    $sns = $item['serial_numbers'] ?? [];
                    $validSns = array_filter($sns, fn($value) => trim($value) !== '');
                    if (empty($validSns) || count($validSns) < $item['qty']) {
                        $this->dispatch('toast', title: 'SN Belum Lengkap', message: 'Pastikan semua item sudah diisi Serial Number sesuai jumlah barang.', type: 'warning');
                        return;
                    }
                }
            }
        }

        if ($this->currentStep == 2 || $this->currentStep == 3) {
            // Validasi Harga 0
            if ($this->hasZeroPriceItem) {
                $this->dispatch('toast', title: 'Harga Tidak Valid', message: 'Terdapat item dengan harga Rp 0. Silakan atur harga terlebih dahulu.', type: 'warning');
                return;
            }
        }

        if ($this->currentStep < 4) {
            $this->currentStep++;
        }
    }

    public function prevStep()
    {
        if ($this->isPiutangSettlement) {
            return; // Cannot move back from step 4
        }
        if ($this->currentStep > 1) {
            $this->currentStep--;
        }
    }

    public function goToStep($step)
    {
        if ($this->isPiutangSettlement && $step != 4) {
            return; // Cannot move to other steps
        }

        if ($step == 4 && $this->selectedCustomerId) {
            $orderId = $this->loadedSoOrderId ?? 0;
            $activeBuId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();
            $this->availableCustomerDeposits = \App\Models\CustomerDeposit::where('user_id', $this->selectedCustomerId)
                ->where('status', 'AVAILABLE')
                ->where('balance', '>', 0)
                ->where(function ($q) use ($activeBuId) {
                    $q->where('business_unit_id', $activeBuId)
                        ->orWhereNull('business_unit_id');
                })
                ->where(function ($q) use ($orderId) {
                    $q->whereNull('origin_order_id')
                        ->orWhere('origin_order_id', '!=', $orderId);
                })
                ->get()
                ->toArray();

            $this->availableCustomerDepositTotal = collect($this->availableCustomerDeposits)->sum('balance');
            if ($this->availableCustomerDepositTotal <= 0) {
                $this->useCustomerDeposit = false;
            }
        }

        $this->currentStep = $step;
    }

    // ─── Modals ────────────────────────────────────────────────
    public $showCheckoutModal = false;
    public $showReceiptModal = false;

    public $completedOrder = null;
    public $showConfirmUpdateCustomerModal = false;
    public $existingCustomerToUpdate = null;

    public function confirmUpdateCustomer()
    {
        $user = $this->existingCustomerToUpdate;
        if (!$user) {
            $this->showConfirmUpdateCustomerModal = false;
            return;
        }

        $trimmedName = trim((string) $this->customerName);
        if (empty($trimmedName)) {
            $this->dispatch('toast', title: 'Nama Tidak Valid', message: 'Nama pelanggan tidak boleh kosong.', type: 'error');
            return;
        }

        // 1. Validasi & Update Email jika diisi
        $cleanEmail = !empty(trim((string) $this->customerEmail)) ? strtolower(trim((string) $this->customerEmail)) : null;
        if ($cleanEmail) {
            if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
                $this->dispatch('toast', title: 'Email Tidak Valid', message: 'Format email tidak valid (contoh: nama@domain.com).', type: 'error');
                return;
            }

            $emailConflict = \App\Models\User::where('email', $cleanEmail)->where('id', '!=', $user->id)->exists();
            if ($emailConflict) {
                $this->dispatch('toast', title: 'Email Sudah Terdaftar', message: 'Email tersebut sudah digunakan oleh akun pelanggan lain.', type: 'error');
                return;
            }
            $user->email = $cleanEmail;
        } else {
            $this->customerEmail = $user->email ?? '';
        }

        $user->name = $trimmedName;
        $user->save();

        // 2. Update nomor HP & profil
        $cleanPhone = preg_replace('/[^0-9]/', '', (string) $this->customerPhone);
        if ($user->profile) {
            $user->profile->full_name = $trimmedName;
            if (!empty($cleanPhone) && !preg_match('/^0+$/', $cleanPhone) && strlen($cleanPhone) >= 9 && strlen($cleanPhone) <= 16) {
                $user->profile->phone_number = $cleanPhone;
            }
            $user->profile->save();
        }

        // 3. Update di Accurate (Background Job)
        try {
            $buId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();
            $bu = \App\Models\BusinessUnit::find($buId);
            $dbSource = $bu ? $bu->code : ($this->databaseSource ?: 'syihab');
            \App\Jobs\SyncAccurateCustomerJob::dispatch($user, $dbSource);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("SyncAccurateCustomerJob dispatch failed: " . $e->getMessage());
        }

        // 4. Pilih customer ini untuk transaksi saat ini
        $this->selectedCustomerId = $user->id;
        $this->searchCustomer = $user->name;
        $this->isNewCustomer = false;

        $this->showConfirmUpdateCustomerModal = false;
        $this->dispatch('toast', title: 'Customer Diperbarui', message: 'Data pelanggan berhasil diperbarui.', type: 'success');

        // Lanjut ke pengecekan sales
        if (empty($this->selectedSales)) {
            $this->dispatch('toast', title: 'Sales Belum Dipilih', message: 'Pilih minimal 1 tenaga penjual.', type: 'warning');
            return;
        }

        if ($this->currentStep < 4) {
            $this->currentStep++;
        }
    }

    public function cancelUpdateCustomer()
    {
        $user = $this->existingCustomerToUpdate;

        $this->selectedCustomerId = $user->id;
        $this->searchCustomer = $user->name;
        $this->customerName = $user->name;
        $this->customerPhone = $user->profile->phone_number ?? '';
        $this->customerEmail = $user->email ?? '';
        $this->isNewCustomer = false;

        $this->showConfirmUpdateCustomerModal = false;

        // Lanjut ke pengecekan sales
        if (empty($this->selectedSales)) {
            $this->dispatch('toast', title: 'Sales Belum Dipilih', message: 'Pilih minimal 1 tenaga penjual.', type: 'warning');
            return;
        }

        if ($this->currentStep < 4) {
            $this->currentStep++;
        }
    }

    // ─── SO Fulfillment Properties ──────────────────────────
    public $showSoModal = false;
    public $soOrders = [];
    public $searchSoKeyword = '';
    public $isSoFulfillment = false;
    public $loadedSoOrderId = null;
    public $soPaidAmount = 0;

    public function updatedSearchSoKeyword()
    {
        $this->fetchSoOrders();
    }

    public function openSoList()
    {
        $this->searchSoKeyword = '';
        $this->fetchSoOrders();
        $this->showSoModal = true;
    }

    public function fetchSoOrders()
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $userBranchId = $user->branch_id ?? null;

        $query = Order::with(['user', 'accurateDocs', 'salesBy', 'handledBy'])
            ->where('order_channel', 'SO')
            ->whereIn('order_status', ['pending', 'down_payment', 'paid'])
            ->where('business_unit_id', $user->getActiveBusinessUnitId())
            ->where('branch_id', $userBranchId);

        if (!empty($this->searchSoKeyword)) {
            $keyword = $this->searchSoKeyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('order_number', 'like', '%' . $keyword . '%')
                    ->orWhere('accurate_so_number', 'like', '%' . $keyword . '%')
                    ->orWhereHas('user', function ($q2) use ($keyword) {
                        $q2->where('name', 'like', '%' . $keyword . '%');
                    });
            });
        }

        $this->soOrders = $query->latest()->take(20)->get();
    }

    public function loadSoOrder($orderId)
    {
        $order = Order::with(['items.variant', 'items.promos', 'user.profile', 'promos', 'accurateDocs', 'salesBy'])->find($orderId);
        if (!$order) {
            $this->dispatch('toast', title: 'Error', message: 'Pesanan SO tidak ditemukan.', type: 'error');
            return;
        }

        // Restore customer
        $this->selectedCustomerId = $order->user_id;
        $this->isNewCustomer = false;
        if ($order->user) {
            $this->customerName = $order->user->name;
            $this->customerPhone = $order->user->profile->phone_number ?? '';
            $this->customerEmail = $order->user->email ?? '';
        }

        // Restore sales from salesBy or sales_id
        $this->selectedSales = [];
        if ($order->salesBy) {
            $this->selectedSales = [[
                'id' => $order->salesBy->id,
                'name' => $order->salesBy->name,
                'employee_no' => $order->salesBy->employee_no
            ]];
        } elseif ($order->sales_id) {
            $sales = \App\Models\Employe::find($order->sales_id);
            if ($sales) {
                $this->selectedSales = [[
                    'id' => $sales->id,
                    'name' => $sales->name,
                    'employee_no' => $sales->employee_no
                ]];
            }
        }

        $this->notes = $order->notes;
        $this->order_date = $order->order_date;
        $this->selectedPromos = $order->promos->pluck('id')->toArray();

        // Restore cart
        $this->cart = [];
        foreach ($order->items as $item) {
            $snArray = array_values(array_filter(array_map('trim', explode(',', $item->serial_number ?? ''))));
            $variant = $item->variant;

            $promoDiscounts = [];
            foreach ($item->promos as $promo) {
                $promoDiscounts[$promo->id] = ($promoDiscounts[$promo->id] ?? 0) + $promo->pivot->discount_amount;
            }

            $projectNo = '';
            if ($variant instanceof \App\Models\ProductAccurate) {
                $buId = $order->business_unit_id ?? $variant->business_unit_id ?? (Auth::check() ? Auth::user()->getActiveBusinessUnitId() : 1);
                $projectNo = BusinessUnitProject::getProjectNoByBusinessUnit($buId, $variant->proyek, $variant->proyek ?? '');
            }

            $this->cart[] = [
                'variant_id' => $item->product_variant_id,
                'variant_type' => $item->product_variant_type,
                'name' => $variant->name ?? 'Unknown',
                'sku' => $variant->item_no ?? ($variant->sku ?? ''),
                'ram' => $variant->ram ?? '-',
                'storage' => $variant->storage ?? '-',
                'color' => $variant->color ?? '-',
                'price' => (int) $item->price_at_checkout,
                'qty' => $item->qty,
                'discount_amount' => (int) ($item->discount_amount / max(1, $item->qty)),
                'promo_discount' => (int) $item->promo_discount_amount,
                'applied_promo_id' => $item->applied_promo_id,
                'serial_numbers' => $snArray,
                'has_sn' => (bool) ($variant->has_sn ?? true),
                'database_source' => $variant->database_source ?? 'syihab',
                'promo_discounts' => $promoDiscounts,
                'item_id' => $item->id, // Important for updating SN later
                'is_so_item' => true,
                'original_so_item_id' => $item->id,
                'project_number' => $projectNo,
            ];
        }

        $this->isSoFulfillment = true;
        $this->loadedSoOrderId = $order->id;
        $this->paymentMode = null;
        $this->paymentWizardStep = 1;
        $this->activePaymentIndex = 0;

        $hasDo = $order->accurateDocs->where('doc_type', 'DELIVERY_ORDER')->isNotEmpty();
        $this->showSoModal = false;

        $paid = $order->payments()
            ->where('status', 'PAID')
            ->sum('amount');

        $this->soPaidAmount = $paid;

        $remaining = max(0, $order->grand_total - $paid);
        $this->payments[0]['amount'] = $remaining;
        // Kita juga perlu me-reset subtotal agar perhitungan valid. Nanti diatur di Computed properties.

        if (empty($this->selectedSales)) {
            $this->dispatch('toast', title: 'Pilih Sales', message: 'Faktur SO berhasil dimuat. Pesanan SO ini belum memiliki data sales, silakan pilih pramuniaga terlebih dahulu.', type: 'warning');
            $this->goToStep(1);
        } else {
            $this->dispatch('toast', title: 'Berhasil', message: 'Faktur SO berhasil dimuat. Anda dapat memeriksa barang atau menambahkan produk lain sebelum pembayaran.', type: 'success');
            $this->goToStep(2);
        }
    }

    // ─── Draft Sales Properties ──────────────────────────────
    public $showDraftModal = false;
    public $draftOrders = [];
    public $loadedDraftId = null;

    public function openDraft()
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $userBranchId = $user->branch_id ?? null;

        $this->draftOrders = Order::with(['user'])
            ->where('order_channel', 'POS')
            ->where('order_status', 'DRAFT')
            ->where('business_unit_id', $user->getActiveBusinessUnitId())
            ->where('branch_id', $userBranchId)
            ->latest()
            ->take(20)
            ->get();

        $this->showDraftModal = true;
    }

    // ─── Piutang Settlement ──────────────────────────────
    public $showPiutangModal = false;
    public $piutangOrders = [];

    public function openPiutang()
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $userBranchId = $user->branch_id ?? null;

        $this->piutangOrders = Order::with(['user'])
            ->where('order_channel', 'POS')
            ->where('order_status', 'PIUTANG')
            ->where('business_unit_id', $user->getActiveBusinessUnitId())
            ->where('branch_id', $userBranchId)
            ->latest()
            ->take(20)
            ->get();

        $this->showPiutangModal = true;
    }

    public function loadPiutang($orderId)
    {
        $order = Order::with(['items.variant', 'items.promos', 'user.profile', 'promos'])->find($orderId);

        if (!$order) {
            $this->dispatch('toast', title: 'Error', message: 'Faktur Piutang tidak ditemukan.', type: 'error');
            return;
        }

        // Restore customer
        $this->selectedCustomerId = $order->user_id;
        $this->isNewCustomer = false;
        if ($order->user) {
            $this->customerName = $order->user->name;
            $this->customerPhone = $order->user->profile->phone_number ?? '';
            $this->customerEmail = $order->user->email ?? '';
        }

        // Restore sales (jika ada)
        if ($order->sales_id) {
            $sales = \App\Models\Employe::find($order->sales_id);
            if ($sales) {
                $this->selectedSales = [[
                    'id' => $sales->id,
                    'name' => $sales->name,
                    'employee_no' => $sales->employee_no
                ]];
            }
        }

        // Restore manual discount
        $this->notes = $order->notes;

        $this->order_date = $order->order_date;
        // Restore promos
        $this->selectedPromos = $order->promos->pluck('id')->toArray();

        // Restore cart
        $this->cart = [];
        foreach ($order->items as $item) {
            $snArray = array_values(array_filter(array_map('trim', explode(',', $item->serial_number))));

            $variant = $item->variant;

            $promoDiscounts = [];
            foreach ($item->promos as $promo) {
                $promoDiscounts[$promo->id] = ($promoDiscounts[$promo->id] ?? 0) + $promo->pivot->discount_amount;
            }

            $projectNo = '';
            if ($variant instanceof \App\Models\ProductAccurate) {
                $buId = $order->business_unit_id ?? $variant->business_unit_id ?? (Auth::check() ? Auth::user()->getActiveBusinessUnitId() : 1);
                $projectNo = BusinessUnitProject::getProjectNoByBusinessUnit($buId, $variant->proyek, $variant->proyek ?? '');
            }

            $this->cart[] = [
                'variant_id' => $item->product_variant_id,
                'variant_type' => $item->product_variant_type,
                'name' => $variant->name ?? 'Unknown',
                'sku' => $variant->item_no ?? ($variant->sku ?? ''),
                'ram' => '-',
                'storage' => '-',
                'color' => '-',
                'price' => (int) $item->price_at_checkout,
                'qty' => $item->qty,
                'discount_amount' => (int) ($item->discount_amount / max(1, $item->qty)),
                'promo_discount' => (int) $item->promo_discount_amount,
                'applied_promo_id' => $item->applied_promo_id,
                'serial_numbers' => $snArray,
                'has_sn' => (bool) ($variant->has_sn ?? true),
                'database_source' => $variant->database_source ?? 'syihab',
                'promo_discounts' => $promoDiscounts,
                'project_number' => $projectNo,
            ];
        }

        $this->loadedDraftId = $order->id;
        $this->isPiutangSettlement = true;
        $this->paymentMode = null;
        $this->paymentWizardStep = 1;
        $this->activePaymentIndex = 0;
        $this->syncSinglePaymentAmount();
        $this->showPiutangModal = false;
        $this->dispatch('toast', title: 'Berhasil', message: 'Faktur Piutang berhasil dimuat.', type: 'success');
        $this->goToStep(4);
    }

    public function loadDraft($orderId)
    {
        $order = Order::with(['items.variant', 'items.promos', 'user.profile', 'promos'])->find($orderId);
        if (!$order) {
            $this->dispatch('toast', title: 'Error', message: 'Draft tidak ditemukan.', type: 'error');
            return;
        }

        // Restore customer
        $this->selectedCustomerId = $order->user_id;
        $this->isNewCustomer = false;
        if ($order->user) {
            $this->customerName = $order->user->name;
            $this->customerPhone = $order->user->profile->phone_number ?? '';
            $this->customerEmail = $order->user->email ?? '';
        }

        // Restore sales (jika ada)
        if ($order->sales_id) {
            $sales = \App\Models\Employe::find($order->sales_id);
            if ($sales) {
                $this->selectedSales = [[
                    'id' => $sales->id,
                    'name' => $sales->name,
                    'employee_no' => $sales->employee_no
                ]];
            }
        }

        // Restore manual discount
        $this->notes = $order->notes;

        $this->order_date = $order->order_date;

        // Restore promos
        $this->selectedPromos = $order->promos->pluck('id')->toArray();

        // Restore cart
        $this->cart = [];
        foreach ($order->items as $item) {
            $snArray = array_values(array_filter(array_map('trim', explode(',', $item->serial_number))));

            $variant = $item->variant; // Instance dari ProductAccurate

            $promoDiscounts = [];
            foreach ($item->promos as $promo) {
                $promoDiscounts[$promo->id] = ($promoDiscounts[$promo->id] ?? 0) + $promo->pivot->discount_amount;
            }

            $projectNo = '';
            if ($variant instanceof \App\Models\ProductAccurate) {
                $buId = $order->business_unit_id ?? $variant->business_unit_id ?? (Auth::check() ? Auth::user()->getActiveBusinessUnitId() : 1);
                $projectNo = BusinessUnitProject::getProjectNoByBusinessUnit($buId, $variant->proyek, $variant->proyek ?? '');
            }

            $this->cart[] = [
                'variant_id' => $item->product_variant_id,
                'variant_type' => $item->product_variant_type,
                'name' => $variant->name ?? 'Unknown',
                'sku' => $variant->item_no ?? ($variant->sku ?? ''),
                'ram' => '-',
                'storage' => '-',
                'color' => '-',
                'price' => (int) $item->price_at_checkout,
                'qty' => $item->qty,
                'discount_amount' => (int) ($item->discount_amount / max(1, $item->qty)),
                'promo_discount' => (int) $item->promo_discount_amount,
                'applied_promo_id' => $item->applied_promo_id,
                'serial_numbers' => $snArray,
                'has_sn' => (bool) ($variant->has_sn ?? true),
                'database_source' => $variant->database_source ?? 'syihab',
                'promo_discounts' => $promoDiscounts,
                'project_number' => $projectNo,
            ];
        }

        // Set the loaded draft ID so we can update it later
        $this->loadedDraftId = $order->id;
        $this->paymentMode = null;
        $this->paymentWizardStep = 1;
        $this->activePaymentIndex = 0;
        $this->syncSinglePaymentAmount();
        $this->showDraftModal = false;
        $this->dispatch('toast', title: 'Berhasil', message: 'Draft berhasil dimuat.', type: 'success');
    }

    public function deleteDraft($orderId)
    {
        $order = Order::with(['items'])->find($orderId);
        if (!$order) {
            $this->dispatch('toast', title: 'Error', message: 'Draft tidak ditemukan.', type: 'error');
            return;
        }

        // Return stock
        foreach ($order->items as $item) {
            $warehouseStock = \App\Models\WarehouseStock::where([
                'warehouse_id' => Auth::user()->warehouse_id,
                'variant_id' => $item->product_variant_id,
                'variant_type' => $item->product_variant_type,
            ])->first();

            if ($warehouseStock) {
                $warehouseStock->update([
                    'stock' => $warehouseStock->stock + (int)$item->qty
                ]);
            }

            // Return SN
            if (!empty($item->serial_number)) {
                $sns = explode(',', $item->serial_number);
                $cleanSns = array_values(array_filter(array_map('trim', $sns)));
                if (!empty($cleanSns)) {
                    \App\Models\ProductSerialNumber::whereIn('serial_number', $cleanSns)
                        ->update(['status' => 'Available']);
                }
            }
        }

        $order->items()->delete();

        // Kembalikan kuota promo sebelum detach
        $promoIds = $order->promos()->pluck('promos.id')->toArray();
        if (!empty($promoIds)) {
            \App\Models\Promo::whereIn('id', $promoIds)->decrement('used_quota');
        }

        $order->promos()->detach();
        $order->delete();

        // Refresh list draft
        $this->openDraft();
        $this->dispatch('toast', title: 'Berhasil', message: 'Draft berhasil dihapus dan stok dikembalikan.', type: 'success');
    }

    // ─── History Sales Properties ──────────────────────────────
    public $showHistoryModal = false;
    public $historyOrders = [];
    public $searchHistory = '';
    public $searchHistoryDate = '';
    public $databaseSource = 'syihab';


    // Method untuk cetak ulang (reprint) dari riwayat
    public function reprintOrder($orderId)
    {
        $this->completedOrder = Order::with(['items', 'user', 'payments.paymentMethod', 'payments.paymentMethodRate', 'handledBy', 'salesBy'])->find($orderId);
        // dd($this->completedOrder);
        if ($this->completedOrder) {
            $this->showHistoryModal = false; // tutup modal history
            $this->showReceiptModal = true;  // buka modal struk bawaan kamu
        }
    }

    /**
     * Helper terpusat untuk bikin PDF
     */
    private function generateReceiptPdf($order)
    {
        // Menggunakan kertas thermal POS 80mm
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.receipt', compact('order'))
            ->setPaper([0, 0, 226, 600], 'portrait');
    }

    public function mount()
    {
        $activeBu = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnit();
        $unit = $activeBu?->code ?? 'all';
        $this->databaseSource = $unit !== 'all' ? $unit : 'syihab';

        if ($activeBu && $activeBu->requires_inbound_qc) {
            $this->productType = 'second';
        } elseif ($unit === 'all') {
            $this->productType = 'all';
        } else {
            $this->productType = 'new';
        }
    }

    public function updatedPayments($value, $key)
    {
        // Reset rate when method changes
        if (str_contains($key, '.payment_method_id')) {
            $parts = explode('.', $key);
            $index = $parts[0];
            $this->payments[$index]['payment_method_rate_id'] = '';
        }
        
        $this->checkPromoPaymentMethodCompatibility();
        
        $this->syncSinglePaymentAmount();
    }



    public function updated($property, $value = null)
    {
        if (str_starts_with($property, 'cart.') && str_ends_with($property, '.qty')) {
            $parts = explode('.', $property);
            if (count($parts) === 3) {
                $index = $parts[1];
                $this->validateCartItemQty($index, $value);
            }
        }

        if (str_starts_with($property, 'cart.')) {
            $this->syncSinglePaymentAmount();
        }
    }




    #[Computed]
    public function customerResults()
    {
        $search = trim($this->searchCustomer);
        if (strlen($search) < 2) return [];

        $cleanPhone = preg_replace('/[^0-9]/', '', $search);

        return User::whereHas('roles', function ($q) {
            $q->where('name', 'user');
        })->where(function ($q) use ($search, $cleanPhone) {
            $q->where('name', 'like', '%' . $search . '%')
                ->orWhere('email', 'like', '%' . $search . '%')
                ->orWhereHas('profile', function ($q2) use ($search, $cleanPhone) {
                    $q2->where('phone_number', 'like', '%' . $search . '%');
                    if (!empty($cleanPhone) && strlen($cleanPhone) >= 4) {
                        $q2->orWhere('phone_number', 'like', '%' . $cleanPhone . '%');
                        if (str_starts_with($cleanPhone, '08')) {
                            $alt = '628' . substr($cleanPhone, 2);
                            $q2->orWhere('phone_number', 'like', '%' . $alt . '%');
                        } elseif (str_starts_with($cleanPhone, '628')) {
                            $alt = '08' . substr($cleanPhone, 3);
                            $q2->orWhere('phone_number', 'like', '%' . $alt . '%');
                        }
                    }
                });
        })->with('profile')->take(8)->get();
    }
    #[Computed]
    public function salesResults()
    {
        if (strlen($this->searchSales) < 2) return [];

        $user = Auth::user();
        $businessUnitId = $user->getActiveBusinessUnitId() ?? 1;

        return Employe::active()
            ->where('business_unit_id', $businessUnitId)
            ->with('branch')
            ->where(function ($q) {
                // Filter 1: Jika cabangnya sama
                $q->where('branch_id', Auth::user()->branch_id)
                    // Filter 2: Karyawan yang cabangnya kosong (null) karena tidak di set di Accurate
                    ->orWhereNull('branch_id');
            })
            ->where(function ($q) {
                $q->where('name', 'like', '%' . $this->searchSales . '%');
            })->take(10)->get();
    }

    #[Computed]
    public function searchResults()
    {
        if (strlen($this->search) < 2) return collect();

        $results = collect();
        $buId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();

        // 1. Exact Match Scan Barcode di tabel ProductSerialNumber (Untuk HP / Barang ber-IMEI)
        $snItems = \App\Models\ProductSerialNumber::where('serial_number', $this->search)
            ->where('status', 'Available')
            ->whereHas('productAccurate', function ($q) use ($buId) {
                $q->where(function ($q2) use ($buId) {
                    $q2->where('business_unit_id', $buId)->orWhereNull('business_unit_id');
                });
            })
            ->get();

        foreach ($snItems as $snItem) {
            $productAccurate = \App\Models\ProductAccurate::where('item_no', $snItem->item_no)->first();
            if ($productAccurate) {
                // Lacak Riwayat QC dari tabel sell_phones jika ini adalah HP Tukar Tambah
                $qcData = \App\Models\SellPhone::where('imei', $snItem->serial_number)->first();
                $condition = $qcData ? $qcData->minus_desc : 'Bagus / Mulus';
                $buyPrice = $qcData ? $qcData->appraised_value : $snItem->hpp;

                $productAccurate->is_second_catalog = ($qcData !== null);
                $productAccurate->matched_sn = $snItem->serial_number;
                $productAccurate->qc_condition = $condition;
                $productAccurate->buy_price = $buyPrice;
                $results->push($productAccurate);
            }
        }

        // 2. Exact Match Scan SKU di tabel ProductAccurate (Untuk Aksesoris / Non-IMEI)
        $skuItems = \App\Models\ProductAccurate::where('item_no', $this->search)
            ->where(function ($q) use ($buId) {
                $q->where('business_unit_id', $buId)->orWhereNull('business_unit_id');
            })
            ->get();

        foreach ($skuItems as $skuItem) {
            if (!$results->contains('id', $skuItem->id)) {
                $skuItem->is_second_catalog = false;
                $results->push($skuItem);
            }
        }

        return $results;
    }

    public $searchAddons = '';

    #[Computed]
    public function addonsResults()
    {
        $unit = \Illuminate\Support\Facades\Auth::user()->businessUnit?->code ?? 'all';
        $buId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();

        $query = \App\Models\ProductAccurate::where(function ($q) use ($buId) {
            $q->where('business_unit_id', $buId)->orWhereNull('business_unit_id');
        });

        // Filter hanya produk Add-On (dari Accurate charField1 = "Ya")
        $query->where('is_addon', true);

        if (strlen($this->searchAddons) >= 2) {
            $query->where(function ($q) {
                $q->where('name', 'like', '%' . $this->searchAddons . '%')
                    ->orWhere('item_no', 'like', '%' . $this->searchAddons . '%');
            });
        }

        $newProducts = $query->take(20)->get();

        return $newProducts;
    }

    // ─── Cart Subtotals ────────────────────────────────────────

    #[Computed]
    public function subtotal()
    {
        return collect($this->cart)->sum(fn($item) => ((int)$item['price'] * (int)$item['qty']));
    }

    #[Computed]
    public function hasZeroPriceItem()
    {
        return collect($this->cart)->contains(fn($item) => (float)($item['price'] ?? 0) <= 0);
    }

    #[Computed]
    public function mdrAmount()
    {
        $totalMdr = 0;
        foreach ($this->payments as $payment) {
            $pct = $this->getMdrPercentage($payment);
            if ($pct > 0) {
                $totalMdr += round((float)$payment['amount'] * $pct / 100, 0);
            }
        }
        return $totalMdr;
    }

    #[Computed]
    public function grandTotal()
    {
        return max(0, $this->subtotal() - (int)$this->totalDiscount());
    }

    #[Computed]
    public function activePromos()
    {
        $service = app(\App\Services\PromoCalculatorService::class);
        $userBranchId = \Illuminate\Support\Facades\Auth::user()->branch_id;
        $businessUnitId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();

        $eligiblePromos = $service->getEligiblePromos($this->cart, $userBranchId, $businessUnitId);

        if (!empty($this->searchPromo)) {
            $searchTerm = strtolower($this->searchPromo);
            $eligiblePromos = $eligiblePromos->filter(function ($promo) use ($searchTerm) {
                return str_contains(strtolower($promo->name), $searchTerm);
            });
        }

        // Check if previously selected promos are still eligible
        $eligibleIds = $eligiblePromos->pluck('id')->toArray();
        $needsUpdate = false;

        // Pastikan format awalnya adalah array
        if (!is_array($this->selectedPromos)) {
            $this->selectedPromos = $this->selectedPromos ? [$this->selectedPromos] : [];
        }

        foreach ($this->selectedPromos as $id) {
            if (!in_array($id, $eligibleIds)) {
                $this->selectedPromos = array_diff($this->selectedPromos, [$id]);
                $needsUpdate = true;
            }
        }

        if ($needsUpdate) {
            // SANGAT PENTING: array_diff merusak urutan index (menjadi assosiatif).
            // Kita harus mengembalikannya menjadi array berurutan (sequential)
            // agar Livewire (JavaScript) membacanya sebagai Array [] bukan Object {},
            // karena Object akan membuat checkbox multi-select nge-bug (uncheck all).
            $this->selectedPromos = array_values($this->selectedPromos);
            $this->applyPromosToCart();
        }

        return $eligiblePromos;
    }

    #[Computed]
    public function potentialPromos()
    {
        $cartSkus = array_column($this->cart, 'sku');
        if (empty($cartSkus)) return collect();

        $userBranchId = \Illuminate\Support\Facades\Auth::user()->branch_id;
        $businessUnitId = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnitId();

        return \App\Models\Promo::with(['skus', 'bundleSkus'])
            ->where('is_active', true)
            ->where('is_bundle', true)
            ->where(function ($q) use ($businessUnitId) {
                $q->whereNull('business_unit_id');
                if ($businessUnitId) {
                    $q->orWhere('business_unit_id', $businessUnitId);
                }
            })
            ->where(function ($q) {
                $q->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->where(function ($q) {
                $q->whereNull('quota')->orWhereColumn('quota', '>', 'used_quota');
            })
            ->where(function ($q) use ($userBranchId) {
                $q->whereDoesntHave('branches')
                    ->orWhereHas('branches', function ($bq) use ($userBranchId) {
                        $bq->where('branches.id', $userBranchId);
                    });
            })
            ->whereHas('bundleSkus', function ($q) use ($cartSkus) {
                $q->whereIn('sku', $cartSkus);
            })
            ->get();
    }

    #[Computed]
    public function itemDiscountTotal()
    {
        // Menghitung total diskon manual per-unit dikali qty
        return collect($this->cart)->sum(fn($item) => (int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1));
    }

    #[Computed]
    public function promoDiscountTotal()
    {
        // Menghitung total diskon promo
        return collect($this->cart)->sum(fn($item) => (int)($item['promo_discount'] ?? 0));
    }

    #[Computed]
    public function totalDiscount()
    {
        return $this->itemDiscountTotal + $this->promoDiscountTotal;
    }

    // discount

    public function applyPromosToCart()
    {
        // Pastikan variabel selalu berupa array untuk mencegah TypeError dari Livewire binding
        if (!is_array($this->selectedPromos)) {
            $this->selectedPromos = $this->selectedPromos ? [$this->selectedPromos] : [];
        }

        $service = app(\App\Services\PromoCalculatorService::class);
        $success = $service->applyPromosToCart($this->cart, $this->selectedPromos);

        if ($success !== true) {
            $errorMessage = is_string($success) ? $success : 'Ada promo yang tidak dapat digabungkan dengan promo lain.';
            $this->dispatch('toast', title: 'Gagal', message: $errorMessage, type: 'error');
            // Revert ke 1 promo saja (yg pertama)
            if (count($this->selectedPromos) > 0) {
                $this->selectedPromos = [$this->selectedPromos[0]];
                $service->applyPromosToCart($this->cart, $this->selectedPromos);
            }
        }
    }

    public function updatedSelectedPromos()
    {
        $this->applyPromosToCart();
        $this->syncSinglePaymentAmount();
    }


    // ─── Trade-In GSK -> GSK Actions ───────────────────────────
    public function openTradeInModal()
    {
        $this->showTradeInModal = true;
    }

    public function closeTradeInModal()
    {
        $this->showTradeInModal = false;
    }

    #[Computed]
    public function readyTradeInList()
    {
        $user = Auth::user();
        $activeBu = $user ? $user->getActiveBusinessUnit() : null;
        if (!$activeBu || strtolower($activeBu->code) !== 'second') {
            return collect();
        }

        $query = \App\Models\SellPhone::with(['user.profile', 'user.bankAccounts', 'productAccurate', 'branch'])
            ->where('is_trade_in', true)
            ->where('status', 'TRADE_IN_READY')
            ->whereNull('linked_order_id')
            ->where('business_unit_id', $activeBu->id);

        if (!$user->hasAnyRole(['admin', 'superadmin', 'director']) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        }

        return $query->orderByDesc('id')->get();
    }

    public function loadTradeIn($sellPhoneId)
    {
        $sp = \App\Models\SellPhone::with(['user.profile', 'user.bankAccounts', 'productAccurate', 'salesBy'])
            ->where('id', $sellPhoneId)
            ->where('is_trade_in', true)
            ->where('status', 'TRADE_IN_READY')
            ->whereNull('linked_order_id')
            ->first();

        if (!$sp) {
            $this->dispatch('toast', title: 'Tidak Tersedia', message: 'Data Trade-In tidak ditemukan atau sudah digunakan.', type: 'warning');
            return;
        }

        // Pastikan tidak sedang dalam mode SO/Piutang/Draft
        $this->isSoFulfillment = false;
        $this->loadedSoOrderId = null;
        $this->isPiutangSettlement = false;
        $this->loadedDraftId = null;

        if ($sp->user_id) {
            $this->selectCustomer($sp->user_id);
        }

        if ($sp->salesBy && empty($this->selectedSales)) {
            $this->selectedSales = [[
                'id' => $sp->salesBy->id,
                'name' => $sp->salesBy->name,
                'employee_no' => $sp->salesBy->employee_no,
            ]];
        }

        $phoneLabel = trim(($sp->phone_brand ? $sp->phone_brand . ' ' : '') . ($sp->phone_model ?: ($sp->productAccurate->name ?? 'HP Bekas')));

        $this->loadedTradeInSellPhoneId = $sp->id;
        $this->tradeInAmount = (float) $sp->appraised_value;
        $this->tradeInInfo = [
            'id' => $sp->id,
            'phone_model' => $phoneLabel,
            'phone_label' => $phoneLabel,
            'imei' => $sp->imei ?? '-',
            'appraised_value' => (float) $sp->appraised_value,
            'customer_name' => $sp->user->name ?? '-',
        ];

        // Pre-fill data rekening customer untuk jaga-jaga jika nanti skenarionya Downgrade
        $primaryBank = $sp->user?->bankAccounts?->where('is_primary', true)->first()
            ?? $sp->user?->bankAccounts?->sortByDesc('id')->first();
        $this->tradeInRefundBankName = $sp->bank_name ?: ($primaryBank?->bank_name ?? '');
        $this->tradeInRefundAccountNumber = $sp->bank_account_number ?: ($primaryBank?->account_number ?? '');
        $this->tradeInRefundAccountName = $sp->bank_account_name ?: ($primaryBank?->account_name ?? '');

        $this->paymentMode = null;
        $this->paymentWizardStep = 1;
        $this->payments = [[
            'category' => '',
            'bank_name' => '',
            'payment_method_id' => '',
            'payment_method_rate_id' => '',
            'no_kontrak' => '',
            'amount' => 0,
        ]];

        $this->showTradeInModal = false;
        if ($this->currentStep == 1) {
            $this->currentStep = 2;
        }

        $this->recalculatePaymentAmount();
        $this->dispatch('toast', title: 'Trade-In Dimuat', message: "Kredit Trade-In Rp " . number_format($this->tradeInAmount, 0, ',', '.') . " ({$this->tradeInInfo['phone_model']}) siap digunakan!", type: 'success');
    }

    public function clearLoadedTradeIn()
    {
        $this->loadedTradeInSellPhoneId = null;
        $this->tradeInAmount = 0;
        $this->tradeInInfo = null;
        $this->tradeInRefundBankName = '';
        $this->tradeInRefundAccountNumber = '';
        $this->tradeInRefundAccountName = '';
        $this->recalculatePaymentAmount();
    }

    // baru


}
