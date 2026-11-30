<?php

namespace App\Livewire\Zoffline\Pos\Traits;

use App\Mail\SalesReceiptMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\AccurateService;
use App\Services\MessageDispatchService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;

trait WithCheckoutAndReceipt
{
    protected array $relinkData = ['inspections' => [], 'warranties' => []];

    // ─── Checkout ──────────────────────────────────────────────

    public function openCheckout()
    {
        if (empty($this->cart)) {
            $this->dispatch('toast', title: 'Keranjang Kosong', message: 'Tambahkan produk ke keranjang terlebih dahulu.', type: 'warning');
            return;
        }
        // Validate all items have SN
        foreach ($this->cart as $item) {
            // Jika produk tidak membutuhkan SN, lewati validasi
            if (!isset($item['has_sn']) || $item['has_sn']) {
                // Ambil array serial_numbers, default ke array kosong jika tidak ada
                $sns = $item['serial_numbers'] ?? [];

                // array_filter akan membuang elemen yang isinya string kosong '' atau null
                $validSns = array_filter($sns, fn($value) => trim($value) !== '');

                // Jika setelah difilter ternyata kosong, atau jumlah SN yang diisi kurang dari QTY
                if (empty($validSns) || count($validSns) < $item['qty']) {
                    $this->dispatch('toast', title: 'SN Belum Lengkap', message: 'Pastikan semua item sudah diisi Serial Number / IMEI sesuai jumlah barang.', type: 'warning');
                    return;
                }
            }
        }

        // Validate QC Serah Terima for Second items with SN
        foreach ($this->cart as $item) {
            if (!empty($item['is_second']) && (!isset($item['has_sn']) || $item['has_sn'])) {
                $sns = array_filter($item['serial_numbers'] ?? [], fn($value) => trim($value) !== '');
                foreach ($sns as $sn) {
                    $hasPassedQc = \App\Models\DeviceInspection::where('imei', $sn)
                        ->where('label', 'QC Serah Terima')
                        ->where('verdict', 'pass')
                        ->exists();

                    if (!$hasPassedQc) {
                        $this->dispatch('toast', title: 'QC Serah Terima Belum Lulus', message: "Serial Number {$sn} belum lulus QC Serah Terima. Silakan lakukan QC dari keranjang belanja.", type: 'warning');
                        return;
                    }
                }
            }
        }

        if (!$this->selectedCustomerId) {
            if (strlen($this->searchCustomer) >= 2 && !empty($this->customerPhone)) {
                $this->isNewCustomer = true;
                $this->customerName = $this->searchCustomer;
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

        foreach ($this->payments as $p) {
            if (($p['category'] ?? '') === 'NON-TUNAI' && strtoupper($p['bank_name'] ?? '') === 'FINANCE' && empty($p['no_kontrak'])) {
                $this->dispatch('toast', title: 'Nomor Kontrak Wajib', message: 'Nomor kontrak wajib diisi untuk metode pembayaran Finance.', type: 'warning');
                return;
            }
        }

        if (!$this->isPaymentsValid()) {
            $this->dispatch('toast', title: 'Pembayaran Belum Sesuai', message: 'Pastikan total pembayaran cocok dengan tagihan dan semua metode pembayaran sudah dipilih.', type: 'warning');
            return;
        }

        $this->showCheckoutModal = true;
    }

    public function saveDraft()
    {
        $handler = Auth::user();
        if (!$handler || !$handler->branch || !$handler->warehouse) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Akun Anda belum terhubung dengan Cabang (Branch) atau Gudang. Harap hubungi Admin.', type: 'error');
            return;
        }

        // Jalankan validasi Customer (sama seperti Checkout)
        if (!$this->selectedCustomerId) {
            if (strlen($this->searchCustomer) >= 2 && !empty($this->customerPhone)) {
                $this->isNewCustomer = true;
                $this->customerName = $this->searchCustomer;
            }

            if (!$this->isNewCustomer) {
                $this->dispatch('toast', title: 'Customer Belum Lengkap', message: 'Pilih customer dari daftar, atau lengkapi Nama & Nomor HP untuk membuat pelanggan baru sebelum menyimpan draft.', type: 'warning');
                return;
            }
        }

        try {
            $customerId = $this->resolveCustomerId();
            if (!$customerId) {
                $this->dispatch('toast', title: 'Error', message: 'Customer belum dipilih.', type: 'error');
                return;
            }

            if (!empty($this->selectedPromos)) {
                $handler = Auth::user();
                $service = app(\App\Services\PromoCalculatorService::class);
                $promoValid = $service->validatePromosBeforeCheckout($this->selectedPromos, $handler->branch_id ?? 0, $handler->getActiveBusinessUnitId());
                if ($promoValid !== true) {
                    $this->dispatch('toast', title: 'Promo Gagal', message: $promoValid, type: 'error');
                    return;
                }
            }

            $subtotal = $this->subtotal();
            $manualDiscountAmount = collect($this->cart)->sum(fn($item) => (int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1));
            $promoDiscountAmount = collect($this->cart)->sum(fn($item) => (int)($item['promo_discount'] ?? 0));
            $totalDiscountAmount = $manualDiscountAmount + $promoDiscountAmount;
            $grandTotal = max(0, $subtotal - $totalDiscountAmount);

            \Illuminate\Support\Facades\DB::beginTransaction();

            $dateToUse = !empty($this->order_date) ? \Carbon\Carbon::parse($this->order_date) : now();

            // Jika sebelumnya meload draft, kita update draft yang sudah ada
            $order = null;
            if ($this->loadedDraftId) {
                $order = Order::find($this->loadedDraftId);
                if ($order) {
                    $this->restoreStockFromOldItems($order);

                    $order->update([
                        'user_id' => $customerId,
                        'order_date' => $dateToUse->format('Y-m-d'),
                        'total_amount' => $subtotal,
                        'shipping_cost' => 0,
                        'discount_amount' => $totalDiscountAmount,
                        'mdr_percentage' => 0,
                        'mdr_amount' => 0,
                        'grand_total' => $grandTotal,
                        'order_status' => 'DRAFT', // Tetap DRAFT
                        'sales_id' => count($this->selectedSales) > 0 ? $this->selectedSales[0]['id'] : null,
                        'shipping_address_snapshot' => ['type' => 'POS', 'store' => Auth::user()->branch->name ?? 'Toko'],
                        'notes' => $this->notes,
                        'branch_id' => Auth::user()->branch_id,
                    ]);
                }
            }

            if (!$order) {
                // Buat Order Number baru jika belum ada
                $businessUnit = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnit();
                $draftPrefix = $businessUnit->draft_prefix ?? 'POS-DRF-';

                $orderNumber = $draftPrefix . $dateToUse->format('Ymd') . '-' . mt_rand(1000, 9999) . '-' . str_pad(
                    Order::whereDate('order_date', $dateToUse->format('Y-m-d'))
                        ->where('order_channel', 'POS')
                        ->count() + 1,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                // Create Order DRAFT baru
                $order = Order::create([
                    'business_unit_id' => Auth::user()->getActiveBusinessUnitId() ?? 1,
                    'user_id' => $customerId,
                    'order_number' => $orderNumber,
                    'order_date' => $dateToUse->format('Y-m-d'),
                    'total_amount' => $subtotal,
                    'shipping_cost' => 0,
                    'discount_amount' => $totalDiscountAmount,
                    'mdr_percentage' => 0,
                    'mdr_amount' => 0,
                    'grand_total' => $grandTotal,
                    'order_status' => 'DRAFT',
                    'order_channel' => 'POS',
                    'handled_by' => Auth::id(),
                    'sales_id' => count($this->selectedSales) > 0 ? $this->selectedSales[0]['id'] : null,
                    'shipping_address_snapshot' => ['type' => 'POS', 'store' => Auth::user()->branch->name ?? 'Toko'],
                    'notes' => $this->notes,
                    'branch_id' => Auth::user()->branch_id,
                ]);
            }

            // Save promos to pivot table
            if (!empty($this->selectedPromos)) {
                $service = app(\App\Services\PromoCalculatorService::class);
                $service->recordPromosToOrder($order, $this->cart, $this->selectedPromos);
            }

            $this->createOrderItemsFromCart($order);

            \Illuminate\Support\Facades\DB::commit();

            $this->resetCheckout();
            $this->dispatch('toast', title: 'Draft Disimpan', message: 'Transaksi berhasil disimpan sebagai Draft dan stok telah dikunci.', type: 'success');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::channel('pos_accurate')->error('POS Save Draft Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal menyimpan draft: ' . $e->getMessage(), type: 'error');
        }
    }

    public function processPayment()
    {
        $handler = Auth::user();
        if (!$handler || !$handler->branch || !$handler->warehouse) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Akun Anda belum terhubung dengan Cabang (Branch) atau Gudang. Harap hubungi Admin.', type: 'error');
            return;
        }

        try {
            $customerId = $this->resolveCustomerId();
            if (!$customerId) return;

            if (empty($this->selectedSales)) {
                $this->dispatch('toast', title: 'Sales Belum Dipilih', message: 'Pilih minimal 1 tenaga penjual sebelum memproses pembayaran.', type: 'warning');
                $this->goToStep(1);
                return;
            }

            // Validasi Promo vs Metode Pembayaran
            if (!empty($this->selectedPromos)) {
                $service = app(\App\Services\PromoCalculatorService::class);
                $promoValid = $service->validatePromosBeforeCheckout($this->selectedPromos, $handler->branch_id ?? 0, $handler->getActiveBusinessUnitId());
                if ($promoValid !== true) {
                    $this->dispatch('toast', title: 'Promo Gagal', message: $promoValid, type: 'error');
                    return;
                }

                $promos = \App\Models\Promo::with('paymentMethods')->whereIn('id', $this->selectedPromos)->get();
                $usedPaymentMethodIds = collect($this->payments)->pluck('payment_method_id')->filter()->unique()->toArray();

                foreach ($promos as $promo) {
                    if ($promo->paymentMethods->count() > 0) {
                        $requiredPmIds = $promo->paymentMethods->pluck('id')->toArray();
                        $unsupportedUsedIds = array_diff($usedPaymentMethodIds, $requiredPmIds);
                        $hasValidPm = count($unsupportedUsedIds) === 0;
                        if (!$hasValidPm) {
                            $pmNames = $promo->paymentMethods->pluck('name')->implode(', ');
                            $this->dispatch('toast', title: 'Promo Tidak Berlaku', message: "Promo {$promo->name} hanya berlaku untuk pembayaran menggunakan: {$pmNames}.", type: 'error');
                            return;
                        }
                    }
                }
            }

            foreach ($this->payments as $p) {
                if (($p['category'] ?? '') === 'NON-TUNAI' && strtoupper($p['bank_name'] ?? '') === 'FINANCE' && empty($p['no_kontrak'])) {
                    $this->dispatch('toast', title: 'Nomor Kontrak Wajib', message: 'Nomor kontrak wajib diisi untuk metode pembayaran Finance.', type: 'error');
                    return;
                }
            }

            if (!$this->isPaymentsValid()) {
                $this->dispatch('toast', title: 'Error', message: 'Pembayaran belum valid.', type: 'error');
                return;
            }

            $subtotal = $this->subtotal();
            $manualDiscountAmount = collect($this->cart)->sum(fn($item) => (int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1));
            $promoDiscountAmount = collect($this->cart)->sum(fn($item) => (int)($item['promo_discount'] ?? 0));
            $loyaltyDiscount = ($this->useLoyaltyPoints && $this->loyaltyDiscountAmount > 0) ? (float)$this->loyaltyDiscountAmount : 0;
            $totalDiscountAmount = $manualDiscountAmount + $promoDiscountAmount + $loyaltyDiscount;

            $mdrAmt = $this->mdrAmount();
            $grandTotal = max(0, $subtotal - $totalDiscountAmount);

            if ($this->isSoFulfillment) {
                $order = Order::find($this->loadedSoOrderId);
                if ($order) {
                    $dpInvoices = $order->accurateDocs()
                        ->where('doc_type', 'DP_INVOICE')
                        ->where('status', 'SUCCESS')
                        ->get();
                    $dpPaid = 0;
                    foreach ($dpInvoices as $dpInv) {
                        $hasReceipt = $order->accurateDocs()
                            ->where('doc_type', 'DP_RECEIPT')
                            ->where('status', 'SUCCESS')
                            ->where('created_at', '>=', $dpInv->created_at)
                            ->exists();
                        if ($hasReceipt) {
                            $dpPaid += (float) $dpInv->amount;
                        }
                    }
                    if ($grandTotal < $dpPaid) {
                        $this->dispatch('toast', title: 'Error', message: 'Grand Total (Rp ' . number_format($grandTotal, 0, ',', '.') . ') tidak boleh lebih kecil dari Uang Muka (DP) yang sudah dibayar (Rp ' . number_format($dpPaid, 0, ',', '.') . ').', type: 'error');
                        return;
                    }
                }
                return $this->processSoFulfillment($grandTotal);
            }

            \Illuminate\Support\Facades\DB::beginTransaction();

            $lockedDeposits = [];
            if ($this->useCustomerDeposit && !empty($this->availableCustomerDeposits)) {
                $depositIds = collect($this->availableCustomerDeposits)->pluck('id')->toArray();
                $lockedDeposits = \App\Models\CustomerDeposit::whereIn('id', $depositIds)
                    ->where('status', 'AVAILABLE')
                    ->lockForUpdate()
                    ->get();

                if ($lockedDeposits->count() !== count($this->availableCustomerDeposits)) {
                    \Illuminate\Support\Facades\DB::rollBack();
                    $this->dispatch('toast', title: 'Error', message: 'Beberapa deposit sudah tidak tersedia. Silakan muat ulang customer dan coba lagi.', type: 'error');
                    return;
                }
            }

            if ($this->isPiutangSettlement) {
                $order = Order::find($this->loadedDraftId);

                if (!$order) {
                    \Illuminate\Support\Facades\DB::rollBack();
                    $this->dispatch('toast', title: 'Error', message: 'Faktur Piutang tidak ditemukan.', type: 'error');
                    return;
                }

                $orderNumber = $order->order_number;

                $order->update([
                    'order_status' => 'COMPLETED',
                    'notes' => $this->notes, // User might add notes during settlement
                ]);

                // Create OrderPayments (for each split payment row)
                foreach ($this->payments as $payment) {
                    $rowTotal = (float)$payment['amount'];

                    $pm = \App\Models\PaymentMethod::find($payment['payment_method_id']);
                    $isFinance = $pm && !empty($pm->accurate_customer_no);

                    OrderPayment::create([
                        'order_id' => $order->id,
                        'xendit_external_id' => 'ORD-PTG-' . date('YmdHis') . rand(1000, 9999),
                        'amount' => $rowTotal,
                        'status' => $isFinance ? 'PENDING' : 'PAID',
                        'paid_at' => $isFinance ? null : \Carbon\Carbon::now(),
                        'payment_method_id' => $payment['payment_method_id'],
                        'payment_method_rate_id' => $payment['payment_method_rate_id'] ?: null,
                        'no_kontrak' => $payment['no_kontrak'] ?? null,
                    ]);
                }

                \Illuminate\Support\Facades\DB::commit();

                // Only do Accurate Sales Receipt, NO Sales Invoice needed because it's already there
                try {
                    $accurateService = app(AccurateService::class);
                    $dbSource = $order->businessUnit->code ?? 'syihab';

                    $handler = Auth::user();
                    $branchName = $handler->branch->name ?? 'Banjarbaru';
                    $accurateBranchName = $order->businessUnit
                        ? $order->businessUnit->resolveAccurateBranchName($branchName)
                        : $branchName;

                    if (!$order->accurate_receipt_no && $order->accurate_invoice_no) {
                        $srNumbers = [];
                        foreach ($this->payments as $index => $payment) {
                            $pm = \App\Models\PaymentMethod::findOrFail($payment['payment_method_id']);

                            // SKIP jika ini adalah payment finance (punya accurate_customer_no)
                            if (!empty($pm->accurate_customer_no)) {
                                continue;
                            }

                            $rate = $payment['payment_method_rate_id'] ? \App\Models\PaymentMethodRate::find($payment['payment_method_rate_id']) : null;

                            $pct = $this->getMdrPercentage($payment);
                            $rowMdr = $pct > 0 ? round((float)$payment['amount'] * $pct / 100, 0) : 0;
                            $rowBaseAmount = (float)$payment['amount'];
                            $netReceiptAmount = $rowBaseAmount - $rowMdr;

                            $detailDiscounts = [];
                            if ($rowMdr > 0 && $rate && $rate->accurate_account_no) {
                                $detailDiscounts[] = [
                                    'accountNo' => $rate->accurate_account_no,
                                    'amount' => (float) $rowMdr,
                                    'departmentName' => $accurateBranchName,
                                    'discountNotes' => 'MDR ' . ($rate->name ?? ' ')
                                ];
                            }

                            $detailInvoiceItem = [
                                'invoiceNo' => $order->accurate_invoice_no,
                                'paymentAmount' => $rowBaseAmount,
                            ];

                            if (!empty($detailDiscounts)) {
                                $detailInvoiceItem['detailDiscount'] = $detailDiscounts;
                            }

                            $srData = [
                                'customerNo' => $order->user->getAccurateCustomerNo($dbSource),
                                'branchName' => $accurateBranchName,
                                'bankNo' => $pm->accurate_bank_no ?? 'KAS-CASH',
                                'receiptAmount' => (float) $netReceiptAmount,
                                'chequeAmount' => (float) $netReceiptAmount,
                                'transDate'    => now()->format('d/m/Y'),
                                'detailInvoice' => [
                                    $detailInvoiceItem
                                ],
                                'description' => 'Pelunasan Piutang POS'
                            ];

                            $srResult = $accurateService->postSalesReceipt($srData, $dbSource);
                            if (isset($srResult['r']['number'])) {
                                $srNumbers[] = $srResult['r']['number'];
                                \App\Models\OrderAccurateDoc::create([
                                    'order_id' => $order->id,
                                    'doc_type' => 'SALES_RECEIPT',
                                    'doc_number' => $srResult['r']['number'],
                                    'accurate_id' => $srResult['r']['id'] ?? null,
                                    'amount' => (float) $netReceiptAmount,
                                    'status' => 'SUCCESS',
                                    'payload' => $srData,
                                ]);
                            } else {
                                $apiError = $srResult['d'][0] ?? ($srResult['message'] ?? json_encode($srResult));
                                throw new \Exception("Gagal membuat Penerimaan Pelunasan Piutang (SR) di Accurate: {$apiError}");
                            }
                        }

                        if (!empty($srNumbers)) {
                            $order->update(['accurate_receipt_no' => implode(', ', $srNumbers)]);
                        }
                    }

                    $order->update([
                        'accurate_sync_status' => 'SYNCED',
                        'accurate_synced_at' => now(),
                        'accurate_sync_last_error' => null,
                    ]);

                    \App\Models\OrderAccurateSyncLog::create([
                        'order_id' => $order->id,
                        'business_unit_id' => $order->business_unit_id,
                        'branch_id' => $order->branch_id,
                        'trigger_type' => 'REALTIME_POS',
                        'status' => 'SUCCESS',
                        'attempt_number' => 1,
                        'accurate_invoice_no' => $order->accurate_invoice_no,
                        'accurate_receipt_no' => $order->accurate_receipt_no,
                        'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                    ]);
                } catch (\Exception $e) {
                    $errorMessage = $e->getMessage();
                    Log::channel('pos_accurate')->error('POS Accurate Integration Error (Pelunasan Piutang): ' . $errorMessage);
                    $errorCategory = \App\Models\OrderAccurateSyncLog::categorizeError($errorMessage);

                    $order->update([
                        'accurate_sync_status' => 'PENDING',
                        'accurate_sync_attempts' => (int)$order->accurate_sync_attempts + 1,
                        'accurate_sync_last_error' => $errorMessage,
                    ]);

                    \App\Models\OrderAccurateSyncLog::create([
                        'order_id' => $order->id,
                        'business_unit_id' => $order->business_unit_id,
                        'branch_id' => $order->branch_id,
                        'trigger_type' => 'REALTIME_POS',
                        'status' => 'FAILED',
                        'attempt_number' => (int)$order->accurate_sync_attempts,
                        'accurate_invoice_no' => $order->accurate_invoice_no,
                        'accurate_receipt_no' => $order->accurate_receipt_no,
                        'error_category' => $errorCategory,
                        'error_message' => $errorMessage,
                        'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                    ]);

                    $this->dispatch('toast', title: 'Peringatan', message: 'Pelunasan piutang berhasil, tapi sinkronisasi ke Accurate tertunda dan masuk antrean otomatis.', type: 'warning');
                }

                $this->completedOrder = $order->load(['items', 'user', 'payments.paymentMethod', 'payments.paymentMethodRate', 'handledBy', 'salesBy']);
                $this->showCheckoutModal = false;
                $this->showReceiptModal = true;

                $this->resetCheckout();
                $this->dispatch('toast', title: 'Transaksi Berhasil', message: 'Pelunasan Piutang ' . $orderNumber . ' berhasil diproses.', type: 'success');
                return;
            }

            $dateToUse = !empty($this->order_date) ? \Carbon\Carbon::parse($this->order_date) : now();

            $order = null;
            if ($this->loadedDraftId) {
                $order = Order::find($this->loadedDraftId);
                if ($order) {
                    $this->restoreStockFromOldItems($order);
                    $order->payments()->delete(); // in case there are payments attached to draft

                    $order->update([
                        'user_id' => $customerId,
                        'order_date' => $dateToUse->format('Y-m-d'),
                        'total_amount' => $subtotal,
                        'shipping_cost' => 0,
                        'discount_amount' => $totalDiscountAmount,
                        'grand_total' => $grandTotal,
                        'order_status' => 'COMPLETED',
                        'order_channel' => 'POS',
                        'handled_by' => Auth::id(),
                        'sales_id' => count($this->selectedSales) > 0 ? $this->selectedSales[0]['id'] : null,
                        'shipping_address_snapshot' => ['type' => 'POS', 'store' => Auth::user()->branch->name ?? 'Toko'],
                        'notes' => $this->notes,
                    ]);
                    $orderNumber = $order->order_number;
                }
            }

            if (!$order) {
                // 1. Tentukan tanggal yang digunakan (dari input form atau hari ini)
                $dateToUse = !empty($this->order_date) ? \Carbon\Carbon::parse($this->order_date) : now();

                // 2. Generate order number berdasarkan order_date
                $businessUnit = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnit();
                $completedPrefix = $businessUnit->order_prefix ?? 'POS-';

                $orderNumber = $completedPrefix . $dateToUse->format('Ymd') . '-' . mt_rand(1000, 9999) . '-' . str_pad(
                    Order::whereDate('order_date', $dateToUse->format('Y-m-d')) // <- Menggunakan order_date
                        ->where('order_channel', 'POS')
                        ->count() + 1,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                // Create Order
                $order = Order::create([
                    'business_unit_id' => Auth::user()->getActiveBusinessUnitId() ?? 1,
                    'user_id' => $customerId,
                    'order_number' => $orderNumber,
                    'order_date' => $dateToUse->format('Y-m-d'),
                    'total_amount' => $subtotal,
                    'shipping_cost' => 0,
                    'discount_amount' => $totalDiscountAmount,
                    'grand_total' => $grandTotal,
                    'order_status' => 'COMPLETED',
                    'order_channel' => 'POS',
                    'handled_by' => Auth::id(),
                    'sales_id' => count($this->selectedSales) > 0 ? $this->selectedSales[0]['id'] : null,
                    'shipping_address_snapshot' => ['type' => 'POS', 'store' => Auth::user()->branch->name ?? 'Toko'],
                    'notes' => $this->notes,
                    'branch_id' => Auth::user()->branch_id,
                    'loyalty_points_redeemed' => ($this->useLoyaltyPoints && $this->customLoyaltyPoints > 0) ? (int)$this->customLoyaltyPoints : 0,
                    'loyalty_discount_amount' => ($this->useLoyaltyPoints && $this->loyaltyDiscountAmount > 0) ? (float)$this->loyaltyDiscountAmount : 0,
                ]);
            }

            // Save promos to pivot table
            if (!empty($this->selectedPromos)) {
                $service = app(\App\Services\PromoCalculatorService::class);
                $service->recordPromosToOrder($order, $this->cart, $this->selectedPromos);
            }

            $this->createOrderItemsFromCart($order);

            // Eksekusi penukaran poin loyalty jika dipilih kasir
            if ($this->useLoyaltyPoints && $this->customLoyaltyPoints > 0) {
                try {
                    app(\App\Services\LoyaltyService::class)->redeemPoints($order, (int)$this->customLoyaltyPoints, Auth::user());
                } catch (\Exception $e) {
                    Log::channel('pos_accurate')->warning('POS Loyalty Redeem Warning: ' . $e->getMessage());
                }
            }

            // Otomatis catat perolehan poin belanja baru untuk pelanggan
            try {
                app(\App\Services\LoyaltyService::class)->earnPoints($order);
            } catch (\Exception $e) {
                Log::channel('pos_accurate')->warning('POS Loyalty Earn Warning: ' . $e->getMessage());
            }

            // ─── TRADE-IN LOCK & VALIDASI LOKAL (GSK -> GSK) ───
            $linkedTradeInSellPhone = null;
            $appliedTradeInAmount = 0;
            $refundTradeInAmount = 0;
            $tradeInType = null;

            if ($this->loadedTradeInSellPhoneId) {
                $linkedTradeInSellPhone = \App\Models\SellPhone::where('id', $this->loadedTradeInSellPhoneId)
                    ->where('is_trade_in', true)
                    ->where('status', 'TRADE_IN_READY')
                    ->whereNull('linked_order_id')
                    ->lockForUpdate()
                    ->first();

                if (!$linkedTradeInSellPhone) {
                    \Illuminate\Support\Facades\DB::rollBack();
                    $this->dispatch('toast', title: 'Trade-In Tidak Valid', message: 'Data Trade-In sudah digunakan atau tidak tersedia lagi.', type: 'error');
                    return;
                }

                $tradeInVal = (float) $linkedTradeInSellPhone->appraised_value;
                $loyaltyDiscVal = $this->useLoyaltyPoints ? (float) ($this->loyaltyDiscountAmount ?? 0) : 0;
                $depositUsedPreview = $this->useCustomerDeposit ? (float) $this->depositToUseAmount() : 0;
                $netOrderBeforeTradeIn = max(0, (float) $grandTotal - $depositUsedPreview - $loyaltyDiscVal);

                $appliedTradeInAmount = min($tradeInVal, $netOrderBeforeTradeIn);
                $refundTradeInAmount = max(0, $tradeInVal - $appliedTradeInAmount);

                if ($refundTradeInAmount > 0) {
                    $tradeInType = 'downgrade';
                    if (empty(trim((string) $this->tradeInRefundBankName)) || empty(trim((string) $this->tradeInRefundAccountNumber)) || empty(trim((string) $this->tradeInRefundAccountName))) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        $this->dispatch('toast', title: 'Rekening Wajib Diisi', message: 'Pada Trade-In Downgrade, lengkapi rekening bank customer untuk antrean transfer Finance.', type: 'error');
                        return;
                    }
                } elseif ($netOrderBeforeTradeIn > $tradeInVal) {
                    $tradeInType = 'upgrade';
                } else {
                    $tradeInType = 'even';
                }
            }

            // Create OrderPayments (for each split payment row)
            if ($linkedTradeInSellPhone && $appliedTradeInAmount > 0) {
                $order->update([
                    'linked_sell_phone_id' => $linkedTradeInSellPhone->id,
                    'trade_in_amount' => $appliedTradeInAmount,
                ]);

                $activeBuLocal = Auth::user()->getActiveBusinessUnit() ?: \App\Models\BusinessUnit::find($order->business_unit_id);
                $tradeInServiceLocal = app(\App\Services\TradeInSettlementService::class);
                $tempBankNo = $activeBuLocal?->accurate_trade_in_bank_no ?: 'TRADE-IN';
                $tradeInPm = $tradeInServiceLocal->getOrCreateTradeInPaymentMethod($activeBuLocal, $tempBankNo);

                OrderPayment::create([
                    'order_id' => $order->id,
                    'xendit_external_id' => 'TRD-USE-' . date('YmdHis') . rand(1000, 9999),
                    'amount' => $appliedTradeInAmount,
                    'status' => 'PAID',
                    'paid_at' => \Carbon\Carbon::now(),
                    'payment_method_id' => $tradeInPm->id,
                    'no_kontrak' => $linkedTradeInSellPhone->imei ? ('IMEI: ' . $linkedTradeInSellPhone->imei) : null,
                ]);

                $spUpdateData = [
                    'linked_order_id' => $order->id,
                    'trade_in_type' => $tradeInType,
                    'trade_in_applied_amount' => $appliedTradeInAmount,
                    'trade_in_refund_amount' => $refundTradeInAmount,
                    'status' => $tradeInType === 'downgrade' ? 'PAYING' : 'COMPLETED',
                ];

                if ($tradeInType === 'downgrade') {
                    $spUpdateData['bank_name'] = trim((string) $this->tradeInRefundBankName);
                    $spUpdateData['bank_account_number'] = trim((string) $this->tradeInRefundAccountNumber);
                    $spUpdateData['bank_account_name'] = trim((string) $this->tradeInRefundAccountName);

                    if ($linkedTradeInSellPhone->user) {
                        $linkedTradeInSellPhone->user->bankAccounts()->updateOrCreate(
                            ['account_number' => $spUpdateData['bank_account_number']],
                            [
                                'bank_name' => $spUpdateData['bank_name'],
                                'account_name' => $spUpdateData['bank_account_name'],
                                'is_primary' => true,
                            ]
                        );
                    }
                }

                $linkedTradeInSellPhone->update($spUpdateData);
            }

            foreach ($this->payments as $payment) {
                $rowTotal = (float)($payment['amount'] ?? 0);
                if ($rowTotal <= 0 || empty($payment['payment_method_id'])) {
                    continue;
                }

                $pm = \App\Models\PaymentMethod::find($payment['payment_method_id']);
                $isFinance = $pm && !empty($pm->accurate_customer_no);

                OrderPayment::create([
                    'order_id' => $order->id,
                    'xendit_external_id' => 'ORD-BUY-' . date('YmdHis') . rand(1000, 9999),
                    'amount' => $rowTotal,
                    'status' => $isFinance ? 'PENDING' : 'PAID',
                    'paid_at' => $isFinance ? null : \Carbon\Carbon::now(),
                    'payment_method_id' => $payment['payment_method_id'],
                    'payment_method_rate_id' => $payment['payment_method_rate_id'] ?: null,
                    'no_kontrak' => $payment['no_kontrak'] ?? null,
                ]);
            }

            // Hitung validDpInvoices dan potong deposit secara lokal
            $validDpInvoices = [];
            $remainingGrandTotalForDp = (float)($this->subtotal() - $this->totalDiscount());

            if ($this->useCustomerDeposit && !empty($lockedDeposits)) {
                foreach ($lockedDeposits as $deposit) {
                    if (!empty($deposit->accurate_invoice_no) && $remainingGrandTotalForDp > 0) {
                        $useAmount = min((float)$deposit->balance, $remainingGrandTotalForDp);
                        $validDpInvoices[] = [
                            'invoiceNumber' => $deposit->accurate_invoice_no,
                            'paymentAmount' => $useAmount,
                        ];

                        \App\Models\CustomerDepositUsage::create([
                            'customer_deposit_id' => $deposit->id,
                            'order_id' => $order->id,
                            'amount_used' => $useAmount,
                        ]);

                        \App\Models\OrderPayment::create([
                            'order_id' => $order->id,
                            'xendit_external_id' => 'DP-USE-' . date('YmdHis') . rand(1000, 9999),
                            'amount' => $useAmount,
                            'status' => 'PAID',
                            'paid_at' => \Carbon\Carbon::now(),
                        ]);

                        $deposit->balance -= $useAmount;
                        if ($deposit->balance <= 0) {
                            $deposit->status = 'USED';
                        }
                        $deposit->save();

                        $remainingGrandTotalForDp -= $useAmount;
                    }
                }
            }

            // KUNCI TRANSAKSI: Jika sampai sini aman, simpan permanen ke DB Lokal
            \Illuminate\Support\Facades\DB::commit();


            // ─── INTEGRASI ACCURATE (Di luar DB Transaction agar POS tidak macet jika API lambat) ───
            try {
                $accurateService = app(AccurateService::class);
                $customerUser = User::find($customerId);
                $handler = Auth::user();
                $branchName = $handler->branch->name ?? 'Banjarbaru';
                $warehouseName = $handler->warehouse->name ?? 'Head Office';

                $activeBu = Auth::user()->getActiveBusinessUnit();
                $dbSource = $activeBu?->code ?? 'syihab';

                // Gunakan nama Cabang & Gudang sesuai Business Unit untuk dikirim ke Accurate
                $accurateBranchName = $activeBu
                    ? $activeBu->resolveAccurateBranchName($branchName)
                    : $branchName;
                $accurateWarehouseName = $warehouseName;

                // Sync Customer to Accurate
                $accurateService->syncCustomer($customerUser, $dbSource);
                $customerUser->refresh();

                // ─── STEP A TRADE-IN: Buat PI + PP Kliring ('trade-in') di Accurate ───
                $resolvedTradeInBankNo = null;
                if ($linkedTradeInSellPhone && $appliedTradeInAmount > 0 && $activeBu) {
                    $tradeInSettlementService = app(\App\Services\TradeInSettlementService::class);
                    $resolvedTradeInBankNo = $tradeInSettlementService->resolveTradeInBankNo($activeBu);
                    // Pastikan PaymentMethod sistem 'Trade-In' tersimpan dengan nomor akun akurat
                    $tradeInSettlementService->getOrCreateTradeInPaymentMethod($activeBu, $resolvedTradeInBankNo);
                    $tradeInSettlementService->syncPurchaseWithClearing(
                        $linkedTradeInSellPhone,
                        (float) $appliedTradeInAmount,
                        $resolvedTradeInBankNo,
                        $order->order_date ? $order->order_date->format('Y-m-d') : now()->format('Y-m-d')
                    );
                }

                // Tentukan Customer No untuk Invoice (Cek apakah ada payment finance)
                $financePayment = null;
                foreach ($this->payments as $payment) {
                    if (empty($payment['payment_method_id']) || (float)($payment['amount'] ?? 0) <= 0) {
                        continue;
                    }
                    $pm = \App\Models\PaymentMethod::find($payment['payment_method_id']);
                    if ($pm && !empty($pm->accurate_customer_no)) {
                        $financePayment = $pm;
                        break;
                    }
                }

                $invoiceCustomerNo = $financePayment
                    ? $financePayment->accurate_customer_no
                    : $customerUser->getAccurateCustomerNo($dbSource);

                // Sales Invoice
                if (!$order->accurate_invoice_no) {
                    $detailItems = [];
                    foreach ($this->cart as $item) {

                        // PERBAIKAN SN ACCURATE: Filter bersih data SN terlebih dahulu
                        $rawSns = $item['serial_numbers'] ?? [];
                        $cleanSns = array_values(array_filter(array_map('trim', $rawSns)));

                        $detailSN = [];
                        if (!empty($cleanSns)) {
                            foreach ($cleanSns as $sn) {
                                $detailSN[] = ['serialNumberNo' => $sn, 'quantity' => 1];
                            }
                        }

                        $detailSalesman = [];
                        foreach ($this->selectedSales as $sales) {
                            if (!empty($sales['employee_no'])) {
                                $detailSalesman[] = (string) $sales['employee_no'];
                            }
                        }

                        $itemData = [
                            'itemNo' => $item['sku'] ?: 'ITEM-UNKNOWN',
                            'warehouseName' => $accurateWarehouseName,
                            'unitPrice' => $item['price'],
                            'quantity' => $item['qty'],
                            'itemCashDiscount' => ((int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1)) + (int)($item['promo_discount'] ?? 0),
                            'salesmanListNumber' => $detailSalesman,
                            'projectNo' => $item['project_number'] ?? ''
                        ];

                        $condition = $item['condition'] ?? '';
                        if (in_array($condition, ['Inter', 'Resmi'])) {
                            // Ekstrak nama kota dari cabang secara dinamis berdasarkan Prefix Global BU
                            $buTag = $activeBu ? $activeBu->getBuTag() : '';
                            $city = $buTag !== ''
                                ? trim(preg_replace('/^' . preg_quote($buTag, '/') . '\s*[-\s]\s*/i', '', $accurateWarehouseName))
                                : trim($accurateWarehouseName);

                            // Inter = Distri, Resmi = Retail
                            $departmentPrefix = ($condition === 'Inter') ? 'Distri' : 'Retail';

                            $itemData['departmentName'] = $departmentPrefix . ' ' . $city;
                        }

                        if (!empty($detailSN)) {
                            $itemData['detailSerialNumber'] = $detailSN;
                        }

                        $detailItems[] = $itemData;
                    }

                    $buConfig = \App\Models\BusinessUnit::where('code', $dbSource)->first();
                    $isTaxable = $buConfig ? (bool) $buConfig->is_taxable : false;

                    $siData = [
                        'customerNo' => $invoiceCustomerNo,
                        'branchName' => $accurateBranchName,
                        'detailItem' => $detailItems,
                        // 'cashDiscount' => $manualDiscountAmount,
                        'transDate'    => $this->order_date
                            ? Carbon::parse($this->order_date)->format('d/m/Y')
                            : now()->format('d/m/Y'),
                        'inclusiveTax' => $isTaxable,
                        'taxable' => $isTaxable,
                        'useTax1' => $isTaxable,
                        'description' => $this->notes
                    ];



                    if (count($validDpInvoices) > 0) {
                        $siData['detailDownPayment'] = $validDpInvoices;
                    }

                    $mdrExpenses = $order->getMdrExpenseDetails();
                    if (!empty($mdrExpenses)) {
                        $siData['detailExpense'] = $mdrExpenses;
                    }

                    $siResult = $accurateService->postSalesInvoice($siData, $dbSource);
                    if (isset($siResult['r']['number'])) {
                        $order->update(['accurate_invoice_no' => $siResult['r']['number']]);
                        \App\Models\OrderAccurateDoc::create([
                            'order_id' => $order->id,
                            'doc_type' => 'SALES_INVOICE',
                            'doc_number' => $siResult['r']['number'],
                            'accurate_id' => $siResult['r']['id'] ?? null,
                            'amount' => $grandTotal,
                            'status' => 'SUCCESS',
                            'payload' => $siData,
                        ]);
                    } else {
                        $apiError = $siResult['d'][0] ?? ($siResult['message'] ?? json_encode($siResult));
                        throw new \Exception("Gagal membuat Faktur Penjualan (SI) di Accurate: {$apiError}");
                    }
                }

                // Sales Receipts (jika belum ada dan ada invoice)
                if (!$order->accurate_receipt_no && $order->accurate_invoice_no) {
                    $srNumbers = [];
                    $promosAppliedToSR = false; // Flag agar promo hanya diaplikasikan 1x di SR pertama

                    // ─── STEP B TRADE-IN: SR #1 Kliring ('trade-in') agar akun kliring kembali Rp 0 ───
                    if ($linkedTradeInSellPhone && $appliedTradeInAmount > 0 && $resolvedTradeInBankNo) {
                        $tradeInSettlementService = app(\App\Services\TradeInSettlementService::class);
                        $clearingSrNo = $tradeInSettlementService->postClearingSalesReceipt(
                            $order,
                            $linkedTradeInSellPhone,
                            (float) $appliedTradeInAmount,
                            $invoiceCustomerNo,
                            $resolvedTradeInBankNo,
                            $accurateBranchName,
                            $dbSource,
                            $order->order_date ? $order->order_date->format('Y-m-d') : now()->format('Y-m-d')
                        );
                        if ($clearingSrNo) {
                            $srNumbers[] = $clearingSrNo;
                        }
                    }

                    foreach ($this->payments as $index => $payment) {
                        $rowTotal = (float)($payment['amount'] ?? 0);
                        if ($rowTotal <= 0 || empty($payment['payment_method_id'])) continue;

                        $pm = \App\Models\PaymentMethod::findOrFail($payment['payment_method_id']);

                        // SKIP jika ini adalah payment finance (punya accurate_customer_no)
                        if (!empty($pm->accurate_customer_no)) {
                            continue;
                        }

                        $rate = $payment['payment_method_rate_id'] ? \App\Models\PaymentMethodRate::find($payment['payment_method_rate_id']) : null;

                        $pct = $this->getMdrPercentage($payment);
                        $rowMdr = $pct > 0 ? round((float)$payment['amount'] * $pct / 100, 0) : 0;
                        $netReceiptAmount = (float)$payment['amount'] - $rowMdr;

                        $detailInvoiceItem = [
                            'invoiceNo' => $order->accurate_invoice_no,
                            'paymentAmount' => $netReceiptAmount, // Bayar sisa tagihan invoice net
                        ];

                        $srData = [
                            'customerNo' => $invoiceCustomerNo,
                            'branchName' => $accurateBranchName,
                            'bankNo' => $pm->accurate_bank_no ?? 'KAS-CASH',
                            'receiptAmount' => (float) $netReceiptAmount, // Net cash ke bank
                            'chequeAmount' => (float) $netReceiptAmount,
                            'transDate'    => $this->order_date
                                ? Carbon::parse($this->order_date)->format('d/m/Y')
                                : now()->format('d/m/Y'),
                            'detailInvoice' => [
                                $detailInvoiceItem
                            ],
                            'description' => $this->notes
                        ];
                        Log::channel('pos_accurate')->info('POS Accurate Integration SR Data: ' . json_encode($srData));
                        $srResult = $accurateService->postSalesReceipt($srData, $dbSource);
                        if (isset($srResult['r']['number'])) {
                            $srNumbers[] = $srResult['r']['number'];
                            \App\Models\OrderAccurateDoc::create([
                                'order_id' => $order->id,
                                'doc_type' => 'SALES_RECEIPT',
                                'doc_number' => $srResult['r']['number'],
                                'accurate_id' => $srResult['r']['id'] ?? null,
                                'amount' => (float) $netReceiptAmount,
                                'status' => 'SUCCESS',
                                'payload' => $srData,
                            ]);
                        } else {
                            $apiError = $srResult['d'][0] ?? ($srResult['message'] ?? json_encode($srResult));
                            throw new \Exception("Gagal membuat Penerimaan Penjualan (SR) di Accurate: {$apiError}");
                        }
                    }

                    if (!empty($srNumbers)) {
                        $order->update(['accurate_receipt_no' => implode(', ', $srNumbers)]);
                    }
                }

                $order->update([
                    'accurate_sync_status' => 'SYNCED',
                    'accurate_synced_at' => now(),
                    'accurate_sync_last_error' => null,
                ]);

                \App\Models\OrderAccurateSyncLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'branch_id' => $order->branch_id,
                    'trigger_type' => 'REALTIME_POS',
                    'status' => 'SUCCESS',
                    'attempt_number' => 1,
                    'accurate_invoice_no' => $order->accurate_invoice_no,
                    'accurate_receipt_no' => $order->accurate_receipt_no,
                    'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                ]);
            } catch (\Exception $e) {
                $errorMessage = $e->getMessage();
                Log::channel('pos_accurate')->error('POS Accurate Integration Error: ' . $errorMessage);
                $errorCategory = \App\Models\OrderAccurateSyncLog::categorizeError($errorMessage);

                $order->update([
                    'accurate_sync_status' => 'PENDING',
                    'accurate_sync_attempts' => (int)$order->accurate_sync_attempts + 1,
                    'accurate_sync_last_error' => $errorMessage,
                ]);

                \App\Models\OrderAccurateSyncLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'branch_id' => $order->branch_id,
                    'trigger_type' => 'REALTIME_POS',
                    'status' => 'FAILED',
                    'attempt_number' => (int)$order->accurate_sync_attempts,
                    'accurate_invoice_no' => $order->accurate_invoice_no,
                    'accurate_receipt_no' => $order->accurate_receipt_no,
                    'error_category' => $errorCategory,
                    'error_message' => $errorMessage,
                    'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                ]);

                $this->dispatch('toast', title: 'Peringatan', message: 'Transaksi berhasil, tapi sinkronisasi ke Accurate tertunda dan masuk antrean otomatis.', type: 'warning');
                // Sengaja tidak me-rethrow exception agar transaksi POS lokal tetap dianggap berhasil
            }



            // Success! Show receipt
            $this->completedOrder = $order->load(['items', 'user', 'payments.paymentMethod', 'payments.paymentMethodRate', 'handledBy', 'salesBy']);
            $this->showCheckoutModal = false;
            $this->showReceiptModal = true;

            // Otomatis kirim nota via WhatsApp gateway aktif jika diaktifkan di pengaturan
            if (\App\Services\CrmWhatsAppService::isAutoSendOrderEnabled()) {
                if (\App\Services\CrmWhatsAppService::isCrmActive()) {
                    $this->sendReceiptToCrm(true);
                } elseif (\App\Services\CrmWhatsAppService::isQontakActive()) {
                    $this->sendReceiptToQontak(true);
                }
            }

            $this->resetCheckout();
            $this->dispatch('toast', title: 'Transaksi Berhasil', message: 'Order ' . $orderNumber . ' berhasil diproses.', type: 'success');
        } catch (\Exception $e) {
            // BATALKAN semua penulisan DB lokal jika terjadi kegagalan sebelum commit
            \Illuminate\Support\Facades\DB::rollBack();
            Log::channel('pos_accurate')->error('POS Payment Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: $e->getMessage(), type: 'error');
        }
    }

    public function processPiutang()
    {
        if ($this->isSoFulfillment) {
            $this->dispatch('toast', title: 'Tidak Diizinkan', message: 'SO tidak dapat diproses sebagai Piutang POS baru.', type: 'error');
            return;
        }

        $handler = Auth::user();
        if (!$handler || !$handler->branch || !$handler->warehouse) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Akun Anda belum terhubung dengan Cabang (Branch) atau Gudang. Harap hubungi Admin.', type: 'error');
            return;
        }

        try {
            $customerId = $this->resolveCustomerId();
            if (!$customerId) return;

            $subtotal = $this->subtotal();
            $manualDiscountAmount = collect($this->cart)->sum(fn($item) => (int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1));
            $promoDiscountAmount = collect($this->cart)->sum(fn($item) => (int)($item['promo_discount'] ?? 0));
            $totalDiscountAmount = $manualDiscountAmount + $promoDiscountAmount;

            $mdrAmt = 0;
            $grandTotal = max(0, $subtotal - $totalDiscountAmount);

            \Illuminate\Support\Facades\DB::beginTransaction();

            $dateToUse = !empty($this->order_date) ? \Carbon\Carbon::parse($this->order_date) : now();

            $order = null;
            if ($this->loadedDraftId) {
                $order = Order::find($this->loadedDraftId);
                if ($order) {
                    $this->restoreStockFromOldItems($order);
                    $order->payments()->delete();

                    $order->update([
                        'user_id' => $customerId,
                        'order_date' => $dateToUse->format('Y-m-d'),
                        'total_amount' => $subtotal,
                        'shipping_cost' => 0,
                        'discount_amount' => $totalDiscountAmount,
                        'mdr_percentage' => 0,
                        'mdr_amount' => 0,
                        'grand_total' => $grandTotal,
                        'order_status' => 'PIUTANG',
                        'order_channel' => 'POS',
                        'handled_by' => Auth::id(),
                        'sales_id' => count($this->selectedSales) > 0 ? $this->selectedSales[0]['id'] : null,
                        'payment_method_id' => null,
                        'payment_method_rate_id' => null,
                        'shipping_address_snapshot' => ['type' => 'POS', 'store' => Auth::user()->branch->name ?? 'Toko'],
                        'notes' => $this->notes,
                    ]);
                    $orderNumber = $order->order_number;
                }
            }

            if (!$order) {
                $businessUnit = \Illuminate\Support\Facades\Auth::user()->getActiveBusinessUnit();
                $completedPrefix = $businessUnit->order_prefix ?? 'POS-';

                $orderNumber = $completedPrefix . $dateToUse->format('Ymd') . '-' . mt_rand(1000, 9999) . '-' . str_pad(
                    Order::whereDate('order_date', $dateToUse->format('Y-m-d'))
                        ->where('order_channel', 'POS')
                        ->count() + 1,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                $order = Order::create([
                    'business_unit_id' => Auth::user()->getActiveBusinessUnitId() ?? 1,
                    'user_id' => $customerId,
                    'order_number' => $orderNumber,
                    'order_date' => $dateToUse->format('Y-m-d'),
                    'total_amount' => $subtotal,
                    'shipping_cost' => 0,
                    'discount_amount' => $totalDiscountAmount,
                    'mdr_percentage' => 0,
                    'mdr_amount' => 0,
                    'grand_total' => $grandTotal,
                    'order_status' => 'PIUTANG',
                    'order_channel' => 'POS',
                    'handled_by' => Auth::id(),
                    'sales_id' => count($this->selectedSales) > 0 ? $this->selectedSales[0]['id'] : null,
                    'payment_method_id' => null,
                    'payment_method_rate_id' => null,
                    'shipping_address_snapshot' => ['type' => 'POS', 'store' => Auth::user()->branch->name ?? 'Toko'],
                    'notes' => $this->notes,
                    'branch_id' => Auth::user()->branch_id,
                ]);
            }

            if (!empty($this->selectedPromos)) {
                $service = app(\App\Services\PromoCalculatorService::class);
                $service->recordPromosToOrder($order, $this->cart, $this->selectedPromos);
            }

            $this->createOrderItemsFromCart($order);

            \Illuminate\Support\Facades\DB::commit();

            try {
                $accurateService = app(AccurateService::class);
                $customerUser = User::find($customerId);
                $handler = Auth::user();
                $branchName = $handler->branch->name ?? 'Banjarbaru';
                $warehouseName = $handler->warehouse->name ?? 'Head Office';

                $activeBu = Auth::user()->getActiveBusinessUnit();
                $dbSource = $activeBu?->code ?? 'syihab';

                $accurateBranchName = $activeBu
                    ? $activeBu->resolveAccurateBranchName($branchName)
                    : $branchName;
                $accurateWarehouseName = $warehouseName;

                $accurateService->syncCustomer($customerUser, $dbSource);
                $customerUser->refresh();

                if (!$order->accurate_invoice_no) {
                    $detailItems = [];
                    foreach ($this->cart as $item) {

                        $rawSns = $item['serial_numbers'] ?? [];
                        $cleanSns = array_values(array_filter(array_map('trim', $rawSns)));

                        $detailSN = [];
                        if (!empty($cleanSns)) {
                            foreach ($cleanSns as $sn) {
                                $detailSN[] = ['serialNumberNo' => $sn, 'quantity' => 1];
                            }
                        }

                        $detailSalesman = [];
                        foreach ($this->selectedSales as $sales) {
                            if (!empty($sales['employee_no'])) {
                                $detailSalesman[] = (string) $sales['employee_no'];
                            }
                        }

                        $itemData = [
                            'itemNo' => $item['sku'] ?: 'ITEM-UNKNOWN',
                            'warehouseName' => $accurateWarehouseName,
                            'unitPrice' => $item['price'],
                            'quantity' => $item['qty'],
                            'itemCashDiscount' => ((int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1)) + (int)($item['promo_discount'] ?? 0),
                            'salesmanListNumber' => $detailSalesman,
                            'projectNo' => $item['project_number'] ?? ''
                        ];

                        $condition = $item['condition'] ?? '';
                        if (in_array($condition, ['Inter', 'Resmi'])) {
                            $buTag = $activeBu ? $activeBu->getBuTag() : '';
                            $city = $buTag !== ''
                                ? trim(preg_replace('/^' . preg_quote($buTag, '/') . '\s*[-\s]\s*/i', '', $accurateWarehouseName))
                                : trim($accurateWarehouseName);
                            $departmentPrefix = ($condition === 'Inter') ? 'Distri' : 'Retail';
                            $itemData['departmentName'] = $departmentPrefix . ' ' . $city;
                        }

                        if (!empty($detailSN)) {
                            $itemData['detailSerialNumber'] = $detailSN;
                        }

                        $detailItems[] = $itemData;
                    }

                    $buConfig = \App\Models\BusinessUnit::where('code', $dbSource)->first();
                    $isTaxable = $buConfig ? (bool) $buConfig->is_taxable : false;

                    $siData = [
                        'customerNo' => $customerUser->getAccurateCustomerNo($dbSource),
                        'branchName' => $accurateBranchName,
                        'detailItem' => $detailItems,
                        'inclusiveTax' => $isTaxable,
                        'transDate'    => $this->order_date
                            ? Carbon::parse($this->order_date)->format('d/m/Y')
                            : now()->format('d/m/Y'),
                        'taxable' => $isTaxable,
                        'useTax1' => $isTaxable,
                        'description' => $this->notes
                    ];

                    $siResult = $accurateService->postSalesInvoice($siData, $dbSource);
                    if (isset($siResult['r']['number'])) {
                        $order->update(['accurate_invoice_no' => $siResult['r']['number']]);
                        \App\Models\OrderAccurateDoc::create([
                            'order_id' => $order->id,
                            'doc_type' => 'SALES_INVOICE',
                            'doc_number' => $siResult['r']['number'],
                            'accurate_id' => $siResult['r']['id'] ?? null,
                            'amount' => $grandTotal,
                            'status' => 'SUCCESS',
                            'payload' => $siData,
                        ]);
                    } else {
                        $apiError = $siResult['d'][0] ?? ($siResult['message'] ?? json_encode($siResult));
                        throw new \Exception("Gagal membuat Faktur Penjualan (SI) Piutang di Accurate: {$apiError}");
                    }
                }

                $order->update([
                    'accurate_sync_status' => 'SYNCED',
                    'accurate_synced_at' => now(),
                    'accurate_sync_last_error' => null,
                ]);

                \App\Models\OrderAccurateSyncLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'branch_id' => $order->branch_id,
                    'trigger_type' => 'REALTIME_POS',
                    'status' => 'SUCCESS',
                    'attempt_number' => 1,
                    'accurate_invoice_no' => $order->accurate_invoice_no,
                    'accurate_receipt_no' => $order->accurate_receipt_no,
                    'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                ]);
            } catch (\Exception $e) {
                $errorMessage = $e->getMessage();
                Log::channel('pos_accurate')->error('POS Accurate Integration Error (Piutang): ' . $errorMessage);
                $errorCategory = \App\Models\OrderAccurateSyncLog::categorizeError($errorMessage);

                $order->update([
                    'accurate_sync_status' => 'PENDING',
                    'accurate_sync_attempts' => (int)$order->accurate_sync_attempts + 1,
                    'accurate_sync_last_error' => $errorMessage,
                ]);

                \App\Models\OrderAccurateSyncLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'branch_id' => $order->branch_id,
                    'trigger_type' => 'REALTIME_POS',
                    'status' => 'FAILED',
                    'attempt_number' => (int)$order->accurate_sync_attempts,
                    'accurate_invoice_no' => $order->accurate_invoice_no,
                    'accurate_receipt_no' => $order->accurate_receipt_no,
                    'error_category' => $errorCategory,
                    'error_message' => $errorMessage,
                    'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                ]);

                $this->dispatch('toast', title: 'Peringatan', message: 'Transaksi piutang berhasil, tapi sinkronisasi ke Accurate tertunda dan masuk antrean otomatis.', type: 'warning');
            }

            $this->completedOrder = $order->load(['items', 'user', 'payments.paymentMethod', 'payments.paymentMethodRate', 'handledBy', 'salesBy']);
            $this->showCheckoutModal = false;
            $this->showPiutangModal = false; // Add this too
            $this->showReceiptModal = true;

            $this->resetCheckout();
            $this->dispatch('toast', title: 'Transaksi Piutang Berhasil', message: 'Order ' . $orderNumber . ' berhasil diproses.', type: 'success');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::channel('pos_accurate')->error('POS Payment Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: $e->getMessage(), type: 'error');
        }
    }

    public function resetCheckout()
    {
        $this->isSoFulfillment = false;
        $this->isPiutangSettlement = false;
        $this->loadedDraftId = null;
        $this->loadedSoOrderId = null;
        $this->soPaidAmount = 0;
        $this->cart = [];
        $this->selectedSales = [];
        $this->notes = '';
        $this->selectedCustomerId = null;
        $this->isNewCustomer = false;
        $this->searchCustomer = '';
        $this->customerName = '';
        $this->customerPhone = '';
        $this->customerEmail = '';
        $this->search = '';
        $this->payments = [
            [
                'category' => '',
                'bank_name' => '',
                'payment_method_id' => '',
                'payment_method_rate_id' => '',
                'no_kontrak' => '',
                'amount' => 0,
            ]
        ];
        $this->order_date = null;
        $this->currentStep = 1;
        $this->loadedDraftId = null;

        // Reset deposit state
        $this->useCustomerDeposit = false;
        $this->availableCustomerDeposits = [];
        $this->availableCustomerDepositTotal = 0;
        $this->customDepositAmount = null;

        // Reset trade-in state
        $this->loadedTradeInSellPhoneId = null;
        $this->tradeInAmount = 0;
        $this->tradeInInfo = null;
        $this->tradeInRefundBankName = '';
        $this->tradeInRefundAccountNumber = '';
        $this->tradeInRefundAccountName = '';
        $this->showTradeInModal = false;

        // Reset loyalty state
        $this->useLoyaltyPoints = false;
        $this->customLoyaltyPoints = null;
        $this->loyaltyDiscountAmount = 0;
        $this->availableLoyaltyPoints = 0;
        $this->availableLoyaltyCashValue = 0;
        $this->customerLoyaltyTier = 'BRONZE';
    }

    public function closeReceipt()
    {
        $this->newTransaction();
    }

    public function newTransaction()
    {
        $this->cart = [];
        $this->notes = '';
        $this->payments = [
            [
                'category' => '',
                'bank_name' => '',
                'payment_method_id' => '',
                'payment_method_rate_id' => '',
                'no_kontrak' => '',
                'amount' => 0,
            ]
        ];
        $this->selectedCustomerId = null;
        $this->isNewCustomer = false;
        $this->searchCustomer = '';
        $this->search = '';
        $this->showReceiptModal = false;
        $this->completedOrder = null;

        // Reset wizard steps to step 1
        $this->currentStep = 1;
        $this->paymentWizardStep = 1;
        $this->paymentMode = null;
        $this->activePaymentIndex = 0;

        // Reset promo data
        $this->selectedPromos = [];

        // Reset deposit state
        $this->useCustomerDeposit = false;
        $this->availableCustomerDeposits = [];
        $this->availableCustomerDepositTotal = 0;
        $this->customDepositAmount = null;

        // Reset trade-in state
        $this->loadedTradeInSellPhoneId = null;
        $this->tradeInAmount = 0;
        $this->tradeInInfo = null;
        $this->tradeInRefundBankName = '';
        $this->tradeInRefundAccountNumber = '';
        $this->tradeInRefundAccountName = '';
        $this->showTradeInModal = false;

        // Reset loyalty state
        $this->useLoyaltyPoints = false;
        $this->customLoyaltyPoints = null;
        $this->loyaltyDiscountAmount = 0;
        $this->availableLoyaltyPoints = 0;
        $this->availableLoyaltyCashValue = 0;
        $this->customerLoyaltyTier = 'BRONZE';
    }

    // ─── Kirim Struk via Email (SMTP) ─────────────────────────
    public function sendReceiptToEmail()
    {
        if (!$this->completedOrder) return;

        // Ambil ID dari state, lalu tarik data paling FRESH langsung dari database
        $orderId = $this->completedOrder->id;
        $order = Order::with('user')->find($orderId);
        $email = $order->user->email ?? null;

        // ─── VALIDASI PEMBATASAN AKSES UTK FRONT-LINER (FL) ───
        $userAktif = Auth::user();
        if (!$userAktif->hasRole('admin') && $order->is_email_sent) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Struk email hanya dapat dikirim sekali oleh Kasir/FL.', type: 'warning');
            return;
        }

        // Validasi jika email kosong atau merupakan email dummy sistem POS
        if (!$email || str_contains($email, '@pos.tokopun.com') || str_contains($email, '@tokopon.com') || str_contains($email, '@zpos.com')) {
            $this->dispatch('toast', title: 'Gagal Kirim', message: 'Email customer tidak valid atau kosong.', type: 'warning');
            return;
        }

        try {
            // Generate file PDF
            $pdf = $this->generateReceiptPdf($order);
            $pdfContent = $pdf->output();
            $filename = 'Struk_' . $order->order_number . '.pdf';

            // Kirim email & simpan log ke message_logs via MessageDispatchService
            $result = app(MessageDispatchService::class)->sendOrderEmail($order, $pdfContent, $filename, $userAktif);

            // PAKSA REFRESH STATE LIVEWIRE UTAMA
            $this->completedOrder->refresh();

            if ($result['success']) {
                $this->dispatch('toast', title: 'Berhasil', message: $result['message'], type: 'success');
            } else {
                $this->dispatch('toast', title: 'Gagal', message: $result['message'], type: 'error');
            }
        } catch (\Exception $e) {
            Log::channel('pos_accurate')->error('POS Email Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Koneksi SMTP bermasalah: ' . $e->getMessage(), type: 'error');
        }
    }

    // ─── Kirim Struk via WA + Simpan di Storage (Qontak) ─────────────────────────
    public function sendReceiptToQontak(bool $isSilent = false)
    {
        // 1. Validasi Awal data order
        if (!$this->completedOrder) return;

        // Ambil ID dari state, lalu tarik data paling FRESH langsung dari database
        $orderId = $this->completedOrder->id;
        $order = Order::with('user.profile')->find($orderId);
        if (!$order) return;
        $phone = $order->user?->profile?->phone_number ?? null;

        // ─── VALIDASI PEMBATASAN AKSES UTK FRONT-LINER (FL) ───
        $userAktif = Auth::user();
        if (!$isSilent && !$userAktif->hasRole('admin') && $order->is_wa_sent) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Struk WhatsApp hanya dapat dikirim sekali oleh Kasir/FL.', type: 'warning');
            return;
        }

        if (!$phone) {
            if (!$isSilent) {
                $this->dispatch('toast', title: 'Gagal', message: 'Nomor HP customer tidak ditemukan.', type: 'warning');
            }
            return;
        }

        // ─── 2. PROSES GENERATE PDF & SIMPAN KE STORAGE PUBLIK ────
        try {
            // Panggil helper terpusat untuk generate instance PDF
            $pdf = $this->generateReceiptPdf($order);
            $filename = 'Struk_' . $order->order_number . '.pdf';
            $folderPath = 'receipts';
            $path = $folderPath . '/' . $filename;

            // Simpan output binary PDF ke disk 'public'
            \Illuminate\Support\Facades\Storage::disk('public')->put($path, $pdf->output());

            // Ambil URL Publik asset
            $pdfPublicUrl = asset('storage/' . $path);

            // Kirim via WhatsApp Qontak & simpan log ke message_logs via MessageDispatchService
            $result = app(MessageDispatchService::class)->sendOrderWhatsApp($order, $pdfPublicUrl, $filename, $userAktif);

            // REFRESH STATE LIVEWIRE UTAMA
            $this->completedOrder->refresh();

            if (!$isSilent) {
                if ($result['success']) {
                    $this->dispatch('toast', title: 'Berhasil (Qontak WA)', message: $result['message'], type: 'success');
                } else {
                    $this->dispatch('toast', title: 'Gagal API', message: $result['message'], type: 'error');
                }
            }
        } catch (\Exception $e) {
            Log::channel('pos_accurate')->error('Qontak Process Error: ' . $e->getMessage());
            if (!$isSilent) {
                $this->dispatch('toast', title: 'Gagal', message: 'Crash: ' . $e->getMessage(), type: 'error');
            }
        }
    }

    // ─── Kirim Struk via CRM WhatsApp Zed Group ─────────────────────────
    public function sendReceiptToCrm(bool $isSilent = false)
    {
        // 1. Validasi Awal data order
        if (!$this->completedOrder) return;

        $orderId = $this->completedOrder->id;
        $order = Order::with('user.profile')->find($orderId);
        if (!$order) return;
        $phone = $order->user?->profile?->phone_number ?? null;

        // ─── VALIDASI PEMBATASAN AKSES UTK FRONT-LINER (FL) ───
        $userAktif = Auth::user();
        if (!$isSilent && !$userAktif->hasRole('admin') && $order->is_wa_sent) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Struk WhatsApp hanya dapat dikirim sekali oleh Kasir/FL.', type: 'warning');
            return;
        }

        if (!$phone) {
            if (!$isSilent) {
                $this->dispatch('toast', title: 'Gagal', message: 'Nomor HP customer tidak ditemukan.', type: 'warning');
            }
            return;
        }

        // ─── 2. PROSES GENERATE PDF & SIMPAN KE STORAGE PUBLIK ────
        try {
            $pdf = $this->generateReceiptPdf($order);
            $filename = 'Struk_' . $order->order_number . '.pdf';
            $folderPath = 'receipts';
            $path = $folderPath . '/' . $filename;

            \Illuminate\Support\Facades\Storage::disk('public')->put($path, $pdf->output());
            $pdfPublicUrl = asset('storage/' . $path);

            $result = app(\App\Services\CrmWhatsAppService::class)->sendOrder($order, $pdfPublicUrl, $filename, $userAktif);

            $this->completedOrder->refresh();

            if (!$isSilent) {
                if ($result['success']) {
                    $this->dispatch('toast', title: 'Berhasil (CRM WA)', message: $result['message'], type: 'success');
                } else {
                    $this->dispatch('toast', title: 'Gagal API CRM', message: $result['message'], type: 'error');
                }
            }
        } catch (\Throwable $e) {
            Log::channel('pos_accurate')->error('CRM WhatsApp Process Error: ' . $e->getMessage());
            if (!$isSilent) {
                $this->dispatch('toast', title: 'Gagal', message: 'Crash: ' . $e->getMessage(), type: 'error');
            }
        }
    }

    public function printEscpos()
    {
        if (!$this->completedOrder) {
            $this->dispatch('toast', title: 'Error', message: 'Tidak ada transaksi aktif untuk dicetak.', type: 'error');
            return;
        }

        try {
            $connector = new WindowsPrintConnector("PrinterKasir");
            $printer = new Printer($connector);
            $printer->initialize();

            $this->generateEscposContent($printer);


            // Mengubah kata 'thermal' menjadi 'dot matrix' atau 'kasir'
            $this->dispatch('toast', title: 'Sukses', message: 'Perintah cetak kasir terkirim ke ' . "PrinterKasir", type: 'success');
        } catch (\Exception $e) {
            Log::channel('pos_accurate')->error('ESCPOS Print Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Cetak Gagal', message: 'Tidak dapat mencetak ke "PrinterKasir" : ' . $e->getMessage(), type: 'error');
        }
    }

    private function generateEscposContent($printer)
    {

        // Ubah ke 33 karena printer menggunakan Font besar/Font B agar tidak meluber
        $maxColumns = 40;
        $separator = str_repeat("-", $maxColumns) . "\n"; // Otomatis membuat 33 karakter '-'

        // Store Title (Center, Large)
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);

        // PERBAIKAN 1: Tambahkan MODE_FONT_B di sini agar ukuran double-nya berbasis Font B
        $printer->selectPrintMode(
            \Mike42\Escpos\Printer::MODE_FONT_B |
                \Mike42\Escpos\Printer::MODE_DOUBLE_WIDTH |
                \Mike42\Escpos\Printer::MODE_DOUBLE_HEIGHT
        );
        $storeTitle = optional($this->completedOrder->businessUnit)->store_title ?? 'Z-POS STORE';
        $printer->text($storeTitle . "\n");

        // PERBAIKAN 2: Kembalikan ke MODE_FONT_B standar (jangan dikosongkan)
        $printer->selectPrintMode(\Mike42\Escpos\Printer::MODE_FONT_B);

        $storeName = $this->completedOrder->shipping_address_snapshot['store'] ?? 'Toko';
        $printer->text($storeName . "\n");
        $printer->text($this->completedOrder->receipt_date_formatted . "\n");
        $printer->text($separator);

        // Info (Left)
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
        $printer->text($this->formatLine("No. Transaksi", $this->completedOrder->order_number, $maxColumns) . "\n");
        if ($this->completedOrder->so_created_date_label) {
            $printer->text($this->formatLine("Tgl. SO", $this->completedOrder->so_created_date_label, $maxColumns) . "\n");
        }
        $printer->text($this->formatLine("Kasir", $this->completedOrder->handledBy->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine("Sales", $this->completedOrder->salesBy->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine("Customer", $this->completedOrder->user->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine("Customer No", $this->completedOrder->user->profile->phone_number ?? '-', $maxColumns) . "\n");
        $printer->text($separator);

        // Items List
        foreach ($this->completedOrder->items as $item) {
            $v = $item->variant;

            if ($v instanceof \App\Models\ProductAccurate) {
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

            // Bersihkan awalan nama
            $itemName = preg_replace('/^(?:DS\s*-\s*HP\s*|DS\s*-\s*|HP\s*-\s*|HP\s*)/i', '', trim($itemName));

            if ($v && !($v instanceof \App\Models\ProductAccurate)) {
                $variantDetails = "";
                if ($ram != null && $ram !== '') $variantDetails .= $ram . "/";
                $variantDetails .= $storage;
                if ($color != null && $color !== '') $variantDetails .= " " . $color;
                if (trim($variantDetails) !== '') $itemName .= " " . trim($variantDetails);
            }

            $printer->text($itemName . "\n");

            $qtyAndPrice = $item->qty . "x Rp " . number_format($item->price_at_checkout, 0, ',', '.');
            $subtotal = "Rp " . number_format($item->subtotal, 0, ',', '.');

            // Mengurangi space di depan menjadi 1 spasi saja agar menghemat karakter yang makin sempit
            $printer->text($this->formatLine(" " . $qtyAndPrice, $subtotal, $maxColumns) . "\n");

            if ($item->serial_number) {
                $printer->text(" SN: " . $item->serial_number . "\n");
            }
        }
        $printer->text($separator);

        // Total Section
        $showDiscount = optional($this->completedOrder->businessUnit)->receipt_show_discount;
        if ($showDiscount) {
            $printer->text($this->formatLine("Subtotal", "Rp " . number_format($this->completedOrder->total_amount, 0, ',', '.'), $maxColumns) . "\n");
            if ($this->completedOrder->discount_amount > 0) {
                $printer->text($this->formatLine("Diskon", "-Rp " . number_format($this->completedOrder->discount_amount, 0, ',', '.'), $maxColumns) . "\n");
            }
            $printer->text($this->formatLine("TOTAL", "Rp " . number_format($this->completedOrder->grand_total, 0, ',', '.'), $maxColumns) . "\n");
        } else {
            $printer->text($this->formatLine("Total", "Rp " . number_format($this->completedOrder->total_amount, 0, ',', '.'), $maxColumns) . "\n");
        }
        $printer->text($separator);

        // // Grand Total (Bold)
        // $printer->setEmphasis(true);
        // $printer->text($this->formatLine("TOTAL", "Rp " . number_format($this->completedOrder->grand_total, 0, ',', '.'), $maxColumns) . "\n");
        // $printer->setEmphasis(false);
        // $printer->text($separator);

        // // Payments (Split Payments Support)
        // foreach ($this->completedOrder->payments as $payment) {
        //     $label = "Bayar (" . ($payment->paymentMethod->name ?? 'Cash') . ")";
        //     $amount = "Rp " . number_format($payment->amount, 0, ',', '.');

        //     // Jika label terlalu panjang untuk 33 kolom, otomatis akan terformat rapi oleh formatLine
        //     $printer->text($this->formatLine($label, $amount, $maxColumns) . "\n");
        // }

        if ($this->completedOrder->accurate_invoice_no) {
            $printer->text($this->formatLine("No. SI", $this->completedOrder->accurate_invoice_no, $maxColumns) . "\n");
        }
        $printer->text($separator);

        // Loyalty Rewards Section
        if (false && ($this->completedOrder->loyalty_points_earned > 0 || $this->completedOrder->loyalty_points_redeemed > 0)) {
            $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
            $printer->text("* TOKOPON REWARDS *\n");
            $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
            if ($this->completedOrder->loyalty_points_redeemed > 0) {
                $printer->text($this->formatLine("Poin Digunakan", number_format($this->completedOrder->loyalty_points_redeemed, 0, ',', '.') . " pts", $maxColumns) . "\n");
            }
            if ($this->completedOrder->loyalty_points_earned > 0) {
                $printer->text($this->formatLine("Poin Didapat", "+" . number_format($this->completedOrder->loyalty_points_earned, 0, ',', '.') . " pts", $maxColumns) . "\n");
            }
            $loyaltyAcc = \App\Models\LoyaltyAccount::where('user_id', $this->completedOrder->user_id)->first();
            if ($loyaltyAcc) {
                $printer->text($this->formatLine("Sisa Saldo Poin", number_format($loyaltyAcc->points_balance, 0, ',', '.') . " pts", $maxColumns) . "\n");
                $printer->text($this->formatLine("Tier Member", $loyaltyAcc->tier_level, $maxColumns) . "\n");
            }
            $printer->text($separator);
        }

        // Footer (Center)
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
        $printer->text("\nTerima kasih telah berbelanja!\n");
        $printer->text("Call Center : 0811-5600-6464\n");

        // Spasi kosong untuk dorong kertas keluar (karena TM-U220D sobek manual)
        $printer->text("\n\n\n\n\n");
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
            // ==========================================
            // TAMBAHKAN PERINTAH POTONG DI SINI
            // ==========================================
            // 2. Gulung kertas beberapa baris agar teks terakhir tidak ikut terpotong pisau
            $printer->feed(1);

            // 3. Perintahkan printer untuk memotong kertas (Partial Cut)
            $printer->cut();
            // ==========================================
            $data = $connector->getData();
            $base64 = base64_encode($data);

            $printer->close();

            // Cukup dispatch SATU event saja, kirim juga orderNumber jika ada
            $orderNumber = $this->completedOrder->order_number ?? 'terbaru';
            $this->dispatch('print-receipt', base64Data: $base64, orderNumber: $orderNumber);
        } catch (\Exception $e) {
            Log::channel('pos_accurate')->error('ESCPOS Base64 Generation Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal memproses cetakan: ' . $e->getMessage(), type: 'error');
        }
    }

    /**
     * Method uji coba khusus QZ Tray Silent Print
     * Mendispatch event 'print-receipt-silent' ke frontend
     */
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
            Log::channel('pos_accurate')->error('ESCPOS Base64 QZ Silent Generation Error: ' . $e->getMessage());
            $this->dispatch('toast', title: 'Gagal', message: 'Gagal memproses cetakan: ' . $e->getMessage(), type: 'error');
        }
    }



    private function formatLine($left, $right, $width = 58)
    {
        $leftWidth = strlen($left);
        $rightWidth = strlen($right);
        $spaces = $width - $leftWidth - $rightWidth;
        if ($spaces < 1) {
            $spaces = 1;
        }
        return $left . str_repeat(' ', $spaces) . $right;
    }
    public function render()
    {
        return view('livewire.zoffline.pos.pos');
    }

    /**
     * Resolve customer ID — find existing or create new.
     * @return int|null Customer ID, or null if validation fails (toast dispatched)
     */
    private function resolveCustomerId(): ?int
    {
        if ($this->selectedCustomerId) {
            return $this->selectedCustomerId;
        }

        if ($this->isNewCustomer) {
            $rawPhone = (string) $this->customerPhone;
            if (str_contains($rawPhone, '/')) {
                $this->dispatch('toast', title: 'Data Customer Tidak Valid', message: 'Nomor HP tidak boleh mengandung tanda garis miring (/).', type: 'error');
                return null;
            }

            $cleanPhone = preg_replace('/[^0-9]/', '', $rawPhone);
            if (empty($cleanPhone) || preg_match('/^0+$/', $cleanPhone) || strlen($cleanPhone) < 9 || strlen($cleanPhone) > 16) {
                $this->dispatch('toast', title: 'Data Customer Tidak Valid', message: 'Nomor HP customer tidak valid (minimal 9 hingga 16 digit angka).', type: 'error');
                return null;
            }

            // Sanitasi & Validasi Email jika diisi
            $trimmedEmail = !empty(trim((string) $this->customerEmail)) ? strtolower(trim((string) $this->customerEmail)) : null;
            if ($trimmedEmail && !filter_var($trimmedEmail, FILTER_VALIDATE_EMAIL)) {
                $this->dispatch('toast', title: 'Data Customer Tidak Valid', message: 'Format email customer tidak valid (contoh: nama@domain.com).', type: 'error');
                return null;
            }

            // Cek apakah nomor HP sudah terdaftar (termasuk variasi 0 / 62)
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
                $this->selectedCustomerId = $existingProfile->user->id;
                return $this->selectedCustomerId;
            }

            $emailToValidate = $trimmedEmail ?: ($cleanPhone . '_' . rand(1000, 9999) . '@zpos.com');

            $validator = \Illuminate\Support\Facades\Validator::make(
                [
                    'customerName'  => trim((string) $this->customerName),
                    'customerPhone' => $cleanPhone,
                    'customerEmail' => $emailToValidate,
                ],
                [
                    'customerName'  => 'required|string|max:255',
                    'customerPhone' => 'required|string|min:9|max:16',
                    'customerEmail' => 'required|email:rfc,filter|unique:users,email',
                ],
                [
                    'customerName.required'  => 'Nama customer wajib diisi.',
                    'customerPhone.required' => 'Nomor HP customer wajib diisi.',
                    'customerPhone.min'      => 'Nomor HP minimal 9 digit.',
                    'customerPhone.max'      => 'Nomor HP maksimal 16 digit.',
                    'customerEmail.email'    => 'Format email tidak valid.',
                    'customerEmail.unique'   => 'Email ini sudah terdaftar. Silakan gunakan email lain.',
                ]
            );

            if ($validator->fails()) {
                $errors = $validator->errors();
                $failedRules = $validator->failed();
                $firstErrorMessage = $errors->first();

                // Jika fallback dummy email bentrok, gunakan token unik
                if (isset($failedRules['customerEmail']['Unique']) && empty($trimmedEmail)) {
                    $emailToValidate = $cleanPhone . '_' . uniqid() . '@zpos.com';
                } else {
                    $this->dispatch('toast', title: 'Data Customer Tidak Valid', message: $firstErrorMessage, type: 'error');
                    return null;
                }
            }

            try {
                $newUser = User::create([
                    'name'     => trim((string) $this->customerName),
                    'email'    => $emailToValidate,
                    'password' => bcrypt('tokopun' . rand(1000, 9999)),
                ]);
                $newUser->assignRole('user');

                $newUser->profile()->create([
                    'full_name'    => trim((string) $this->customerName),
                    'phone_number' => $cleanPhone,
                ]);

                $this->selectedCustomerId = $newUser->id;
                return $newUser->id;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Gagal membuat customer baru di POS: " . $e->getMessage());
                $this->dispatch('toast', title: 'Gagal Daftar Customer', message: 'Terjadi kesalahan saat menyimpan data customer baru: ' . $e->getMessage(), type: 'error');
                return null;
            }
        }

        return null;
    }

    /**
     * Restore stock and SN from old draft items.
     */
    private function restoreStockFromOldItems(Order $order): void
    {
        $this->relinkData = ['inspections' => [], 'warranties' => []];

        foreach ($order->items as $oldItem) {
            // Backup existing inspections attached to this old item
            $inspections = \App\Models\DeviceInspection::where('inspectable_type', get_class($oldItem))
                ->where('inspectable_id', $oldItem->id)
                ->get(['id', 'imei']);
            foreach ($inspections as $ins) {
                $key = strtolower(trim($ins->imei));
                $this->relinkData['inspections'][$key][] = $ins->id;
            }

            // Backup existing warranties attached to this old item
            $warranties = \App\Models\Warranty::where('order_item_id', $oldItem->id)
                ->get(['id', 'serial_number']);
            foreach ($warranties as $w) {
                $key = strtolower(trim($w->serial_number));
                $this->relinkData['warranties'][$key][] = $w->id;
            }

            $warehouseStock = \App\Models\WarehouseStock::where([
                'warehouse_id' => Auth::user()->warehouse_id,
                'variant_id' => $oldItem->product_variant_id,
                'variant_type' => $oldItem->product_variant_type,
            ])->first();

            if ($warehouseStock) {
                $warehouseStock->update([
                    'stock' => $warehouseStock->stock + (int)$oldItem->qty
                ]);
            }

            if (!empty($oldItem->serial_number)) {
                $oldSns = array_values(array_filter(array_map('trim', explode(',', $oldItem->serial_number))));
                if (!empty($oldSns)) {
                    \App\Models\ProductSerialNumber::whereIn('serial_number', $oldSns)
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
    }

    /**
     * Create order items from cart, reduce stock, update SN status, and attach promos.
     */
    private function createOrderItemsFromCart(Order $order): void
    {
        foreach ($this->cart as $item) {
            $rawSns = $item['serial_numbers'] ?? [];
            $cleanSns = array_values(array_filter(array_map('trim', $rawSns)));

            if (!empty($cleanSns)) {
                \App\Models\ProductSerialNumber::whereIn('serial_number', $cleanSns)
                    ->update(['status' => 'Unavailable']);
            }

            $variant = null;
            if (!empty($item['variant_type']) && !empty($item['variant_id'])) {
                $variant = $item['variant_type']::find($item['variant_id']);
            }

            $hppData = \App\Services\OrderHppResolverService::resolve(
                $variant,
                $cleanSns,
                $order->business_unit_id,
                $item['qty'],
                false
            );

            $orderItem = OrderItem::create([
                'order_id' => $order->id,
                'product_variant_id' => $item['variant_id'],
                'product_variant_type' => $item['variant_type'],
                'product_name' => $item['name'] ?? 'Unknown Product',
                'qty' => $item['qty'],
                'price_at_checkout' => $item['price'],
                'subtotal' => $item['price'] * $item['qty'],
                'unit_hpp' => $hppData['unit_hpp'],
                'total_hpp' => $hppData['total_hpp'],
                'vendor_name' => $hppData['vendor_name'] ?? null,
                'discount_amount' => (int)($item['discount_amount'] ?? 0) * (int)($item['qty'] ?? 1),
                'promo_discount_amount' => (int)($item['promo_discount'] ?? 0),
                'serial_number' => !empty($cleanSns) ? implode(', ', $cleanSns) : '',
                'sales_ids' => !empty($this->selectedSales) ? json_encode(array_column($this->selectedSales, 'id')) : (!empty($order->sales_id) ? json_encode([$order->sales_id]) : null),
            ]);

            $this->attachPromoBreakdownToItem($orderItem, $item, $cleanSns);
            $this->reduceWarehouseStock($item);

            // Re-link inspections & warranties if applicable (from previous draft/settlement)
            if (!empty($cleanSns)) {
                foreach ($cleanSns as $sn) {
                    $key = strtolower(trim($sn));

                    // 1. Relink DeviceInspection
                    if (!empty($this->relinkData['inspections'][$key])) {
                        \App\Models\DeviceInspection::whereIn('id', $this->relinkData['inspections'][$key])
                            ->update([
                                'inspectable_type' => get_class($orderItem),
                                'inspectable_id' => $orderItem->id,
                            ]);
                    } else {
                        // Fallback: relink inspeksi yatim jika ada
                        $orphanedInspection = \App\Models\DeviceInspection::where('imei', $sn)
                            ->where('inspectable_type', get_class($orderItem))
                            ->whereNotExists(function ($q) {
                                $q->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('order_items')
                                    ->whereColumn('order_items.id', 'device_inspections.inspectable_id');
                            })
                            ->latest()
                            ->first();

                        if ($orphanedInspection) {
                            $orphanedInspection->update(['inspectable_id' => $orderItem->id]);
                        }
                    }

                    // 2. Relink Warranty
                    if (!empty($this->relinkData['warranties'][$key])) {
                        \App\Models\Warranty::whereIn('id', $this->relinkData['warranties'][$key])
                            ->update([
                                'order_item_id' => $orderItem->id,
                            ]);
                    } else {
                        // Fallback: relink garansi aktif yang order_item_id-nya NULL
                        \App\Models\Warranty::where('serial_number', $sn)
                            ->where('status', 'active')
                            ->whereNull('order_item_id')
                            ->where('customer_user_id', $order->user_id)
                            ->update([
                                'order_item_id' => $orderItem->id,
                            ]);
                    }
                }
            }
        }

        // Reset relink buffer
        $this->relinkData = ['inspections' => [], 'warranties' => []];
    }

    /**
     * Attach promo discount breakdown per SN to order_item_promos pivot.
     */
    private function attachPromoBreakdownToItem(OrderItem $orderItem, array $item, array $cleanSns): void
    {
        $vendorNameFallback = (clone $orderItem)->vendor_name;

        foreach ($item['promo_discounts'] ?? [] as $promoId => $discAmount) {
            if ($discAmount <= 0) continue;

            if (!empty($cleanSns)) {
                $promo = \App\Models\Promo::with('bundleSkus')->find($promoId);
                $maxDiscountPerUnit = (float)$item['price'];

                if ($promo) {
                    $isBundleItem = $promo->is_bundle && in_array($item['sku'] ?? '', $promo->bundleSkus->pluck('sku')->toArray());

                    if ($isBundleItem) {
                        $bundleSku = $promo->bundleSkus->where('sku', $item['sku'] ?? '')->first();
                        $type = ($bundleSku && $bundleSku->discount_value > 0) ? $bundleSku->discount_type : $promo->bundle_discount_type;
                        $val = ($bundleSku && $bundleSku->discount_value > 0) ? (float)$bundleSku->discount_value : (float)$promo->bundle_discount_value;
                        $max = ($bundleSku && $bundleSku->discount_value > 0) ? (float)$bundleSku->max_discount : (float)$promo->bundle_max_discount;

                        if ($type === 'fixed') {
                            $maxDiscountPerUnit = $val;
                        } else {
                            $calc = (float)$item['price'] * ($val / 100);
                            $maxDiscountPerUnit = ($max > 0) ? min($calc, $max) : $calc;
                        }
                    } else {
                        if ($promo->discount_type === 'fixed') {
                            $maxDiscountPerUnit = (float)$promo->discount_value;
                        } else {
                            $calc = (float)$item['price'] * ((float)$promo->discount_value / 100);
                            $maxDiscountPerUnit = ($promo->max_discount > 0) ? min($calc, (float)$promo->max_discount) : $calc;
                        }
                    }
                }

                $remainingAmount = $discAmount;

                foreach ($cleanSns as $sn) {
                    if ($remainingAmount <= 0) break;

                    $snModel = \App\Models\ProductSerialNumber::with('vendor')->where('serial_number', $sn)->first();
                    $actualVendorName = $snModel?->vendor?->vendor_name ?? $vendorNameFallback;

                    $appliedDiscount = round(min($maxDiscountPerUnit, $remainingAmount, (float)$item['price']));

                    if ($appliedDiscount > 0) {
                        $orderItem->promos()->attach($promoId, [
                            'discount_amount' => $appliedDiscount,
                            'serial_number' => $sn,
                            'vendor_name' => $actualVendorName,
                        ]);

                        $remainingAmount -= $appliedDiscount;
                    }
                }
            } else {
                $orderItem->promos()->attach($promoId, [
                    'discount_amount' => $discAmount,
                    'serial_number' => '',
                    'vendor_name' => $vendorNameFallback,
                ]);
            }
        }
    }

    /**
     * Reduce warehouse stock for a cart item.
     */
    private function reduceWarehouseStock(array $item): void
    {
        $warehouseStock = \App\Models\WarehouseStock::firstOrCreate(
            [
                'warehouse_id' => Auth::user()->warehouse_id,
                'variant_id' => $item['variant_id'],
                'variant_type' => $item['variant_type'],
            ],
            ['stock' => 0]
        );
        $warehouseStock->update([
            'stock' => max(0, $warehouseStock->stock - (int)$item['qty'])
        ]);
    }

    public function processSoFulfillment($grandTotal)
    {
        try {
            \Illuminate\Support\Facades\DB::beginTransaction();

            $lockedDeposits = [];
            if ($this->useCustomerDeposit && !empty($this->availableCustomerDeposits)) {
                $depositIds = collect($this->availableCustomerDeposits)->pluck('id')->toArray();
                $lockedDeposits = \App\Models\CustomerDeposit::whereIn('id', $depositIds)
                    ->where('status', 'AVAILABLE')
                    ->lockForUpdate()
                    ->get();

                if ($lockedDeposits->count() !== count($this->availableCustomerDeposits)) {
                    \Illuminate\Support\Facades\DB::rollBack();
                    $this->dispatch('toast', title: 'Error', message: 'Beberapa deposit sudah tidak tersedia. Silakan muat ulang customer dan coba lagi.', type: 'error');
                    return;
                }
            }

            $order = Order::with(['items.variant', 'user', 'accurateDocs', 'businessUnit'])->find($this->loadedSoOrderId);
            if (!$order) {
                \Illuminate\Support\Facades\DB::rollBack();
                $this->dispatch('toast', title: 'Error', message: 'Pesanan SO tidak ditemukan.', type: 'error');
                return;
            }

            if ($order->order_status === 'COMPLETED') {
                \Illuminate\Support\Facades\DB::rollBack();
                $this->dispatch('toast', title: 'Peringatan', message: 'Pesanan SO ini sudah lunas/selesai (COMPLETED) dan tidak dapat diproses lagi.', type: 'warning');
                return;
            }

            $accurateService = app(AccurateService::class);
            $dbSource = $order->businessUnit->code ?? 'syihab';
            $handler = Auth::user();
            $warehouseName = $handler->warehouse->name ?? 'Gudang Utama';
            $branchName = $handler->branch->name ?? 'Banjarbaru';

            $accurateBranchName = $order->businessUnit
                ? $order->businessUnit->resolveAccurateBranchName($branchName)
                : $branchName;

            // Ambil sales aktif dari form POS jika kasir mengganti/memilih sales, atau fallback ke order sebelumnya
            $activeSalesId = !empty($this->selectedSales) ? $this->selectedSales[0]['id'] : ($order->sales_id ?? null);

            $detailSalesman = [];
            if (!empty($this->selectedSales)) {
                foreach ($this->selectedSales as $sales) {
                    if (!empty($sales['employee_no'])) {
                        $detailSalesman[] = (string) $sales['employee_no'];
                    }
                }
            } elseif ($order->salesBy && !empty($order->salesBy->employee_no)) {
                $detailSalesman[] = (string) $order->salesBy->employee_no;
            }

            // --- 1. SYNC LOCAL DATABASE WITH POS CART ---
            $subTotal = collect($this->cart)->sum(fn($i) => (float)$i['price'] * (float)$i['qty']);
            $discountTotal = collect($this->cart)->sum(fn($i) => (float)($i['discount_amount'] ?? 0) * (float)$i['qty']);
            $promoDiscountTotal = collect($this->cart)->sum(fn($i) => (float)($i['promo_discount'] ?? 0));
            $totalDiscountAmount = $discountTotal + $promoDiscountTotal;

            $order->update([
                'order_date' => now()->format('Y-m-d'),
                'handled_by' => Auth::id(),
                'total_amount' => $subTotal,
                'discount_amount' => $totalDiscountAmount,
                'grand_total' => $grandTotal,
                'notes' => $this->notes,
                'sales_id' => $activeSalesId,
            ]);

            $this->restoreStockFromOldItems($order);
            $this->createOrderItemsFromCart($order);

            if (!empty($this->selectedPromos)) {
                $promoService = app(\App\Services\PromoCalculatorService::class);
                $promoService->recordPromosToOrder($order, $this->cart, $this->selectedPromos);
            }

            // 4. Update order status and Create local OrderPayments BEFORE Accurate
            $order->update(['order_status' => 'COMPLETED']);
            foreach ($this->payments as $payment) {
                $rowTotal = (float)($payment['amount'] ?? 0);
                if ($rowTotal <= 0) continue;

                $pm = \App\Models\PaymentMethod::find($payment['payment_method_id']);
                $isFinance = $pm && !empty($pm->accurate_customer_no);

                OrderPayment::create([
                    'order_id' => $order->id,
                    'xendit_external_id' => 'ORD-SO-POS-' . date('YmdHis') . rand(1000, 9999),
                    'amount' => $rowTotal,
                    'status' => $isFinance ? 'PENDING' : 'PAID',
                    'paid_at' => $isFinance ? null : \Carbon\Carbon::now(),
                    'payment_method_id' => $payment['payment_method_id'],
                    'payment_method_rate_id' => $payment['payment_method_rate_id'] ?: null,
                    'no_kontrak' => $payment['no_kontrak'] ?? null,
                ]);
            }
            // Hitung validDpInvoices dan potong deposit secara lokal
            $dpInvoices = $order->accurateDocs()
                ->where('doc_type', 'DP_INVOICE')
                ->where('status', 'SUCCESS')
                ->get();
            $validDpInvoices = [];
            $totalSoDp = 0;
            foreach ($dpInvoices as $dpInv) {
                $hasReceipt = $order->accurateDocs()
                    ->where('doc_type', 'DP_RECEIPT')
                    ->where('status', 'SUCCESS')
                    ->where('created_at', '>=', $dpInv->created_at)
                    ->exists();
                if ($hasReceipt) {
                    $validDpInvoices[] = [
                        'invoiceNumber' => $dpInv->doc_number,
                        'paymentAmount' => (float) $dpInv->amount,
                    ];
                    $totalSoDp += (float) $dpInv->amount;
                }
            }

            // Apply Standalone Customer Deposits if enabled
            $remainingGrandTotalForDp = $grandTotal - $totalSoDp;
            if ($this->useCustomerDeposit && !empty($lockedDeposits)) {
                foreach ($lockedDeposits as $deposit) {
                    if (!empty($deposit->accurate_invoice_no) && $remainingGrandTotalForDp > 0) {
                        $useAmount = min((float)$deposit->balance, $remainingGrandTotalForDp);
                        $validDpInvoices[] = [
                            'invoiceNumber' => $deposit->accurate_invoice_no,
                            'paymentAmount' => $useAmount,
                        ];

                        \App\Models\CustomerDepositUsage::create([
                            'customer_deposit_id' => $deposit->id,
                            'order_id' => $order->id,
                            'amount_used' => $useAmount,
                        ]);

                        \App\Models\OrderPayment::create([
                            'order_id' => $order->id,
                            'xendit_external_id' => 'DP-USE-' . date('YmdHis') . rand(1000, 9999),
                            'amount' => $useAmount,
                            'status' => 'PAID',
                            'paid_at' => \Carbon\Carbon::now(),
                        ]);

                        $deposit->balance -= $useAmount;
                        if ($deposit->balance <= 0) {
                            $deposit->status = 'USED';
                        }
                        $deposit->save();

                        $remainingGrandTotalForDp -= $useAmount;
                    }
                }
            }

            // Tandai deposit yang berasal dari SO ini (DP SO) menjadi USED
            \App\Models\CustomerDeposit::where('origin_order_id', $order->id)
                ->update([
                    'status' => 'USED',
                ]);

            \Illuminate\Support\Facades\DB::commit();

            try {
                // --- CUSTOMER SWAP FOR FINANCE (RUTE A) ---
                $financePayment = null;
                foreach ($this->payments as $payment) {
                    $pm = \App\Models\PaymentMethod::find($payment['payment_method_id']);
                    if ($pm && !empty($pm->accurate_customer_no)) {
                        $financePayment = $pm;
                        break;
                    }
                }

                $isFinance = $financePayment ? true : false;
                $invoiceCustomerNo = $financePayment
                    ? $financePayment->accurate_customer_no
                    : $order->user->getAccurateCustomerNo($dbSource);
                // ------------------------------------------

                // --- 2. COLLECT DATA FOR ACCURATE ---
                $doDetailItems = [];
                $siDetailItems = [];
                $hasSN = false;

                foreach ($this->cart as $cartItem) {
                    $rawSns = $cartItem['serial_numbers'] ?? [];
                    $cleanSns = array_values(array_filter(array_map('trim', $rawSns)));

                    if (!empty($cleanSns)) {
                        $hasSN = true;
                    }

                    $detailSNs = [];
                    foreach ($cleanSns as $sn) {
                        $detailSNs[] = ['serialNumberNo' => $sn, 'quantity' => 1];
                    }

                    $sku = $cartItem['sku'] ?: 'ITEM-UNKNOWN';
                    $projectNo = $cartItem['project_number'] ?? '';

                    // For DO
                    $doItem = [
                        'itemNo' => $sku,
                        'quantity' => (float)$cartItem['qty'],
                        'warehouseName' => $warehouseName,
                    ];
                    if (!empty($projectNo)) {
                        $doItem['projectNo'] = $projectNo;
                    }
                    if (!empty($cartItem['is_so_item']) && !$isFinance) {
                        $doItem['salesOrderNumber'] = $order->accurate_so_number;
                    }
                    if (!empty($detailSNs)) {
                        $doItem['detailSerialNumber'] = $detailSNs;
                    }
                    $doDetailItems[] = $doItem;

                    // For SI
                    $siItem = [
                        'itemNo' => $sku,
                        'warehouseName' => $warehouseName,
                        'unitPrice' => (float)$cartItem['price'],
                        'quantity' => (float)$cartItem['qty'],
                        'detailName' => $cartItem['name'],
                        'itemCashDiscount' => ((float)($cartItem['discount_amount'] ?? 0) * (float)$cartItem['qty']) + (float)($cartItem['promo_discount'] ?? 0),
                    ];
                    if (!empty($projectNo)) {
                        $siItem['projectNo'] = $projectNo;
                    }
                    if (!empty($detailSalesman)) {
                        $siItem['salesmanListNumber'] = $detailSalesman;
                    }
                    if (!empty($detailSNs)) {
                        $siItem['detailSerialNumber'] = $detailSNs;
                    }
                    $siDetailItems[] = $siItem;
                }

                // 2. Check legacy DO jika ada (untuk SO lama), untuk SO baru langsung ke Faktur (SI) dengan detailSerialNumber
                $doDoc = $order->accurateDocs()->where('doc_type', 'DELIVERY_ORDER')->where('status', 'SUCCESS')->first();

                // 3. Create SI (Sales Invoice)
                if (!$order->accurate_invoice_no) {
                    if ($doDoc) {
                        if ($isFinance) {
                            // Jika SO lama sudah terlanjur memiliki DO atas nama customer asli,
                            // Accurate akan menolak jika Faktur Finance (Kredivo) menautkan DO milik customer asli.
                            // Hapus DO lama di Accurate agar IMEI bebas dan Faktur Finance langsung memotong persediaan.
                            if ($doDoc->accurate_id) {
                                try {
                                    $accurateService->deleteDeliveryOrder($doDoc->accurate_id, $dbSource);
                                    $doDoc->update(['status' => 'CANCELLED']);
                                    $doDoc = null;
                                    Log::channel('pos_accurate')->info("Legacy DO berhasil dibatalkan di Accurate karena pelunasan dialihkan ke Finance.");
                                } catch (\Exception $e) {
                                    Log::channel('pos_accurate')->warning("Peringatan: Gagal menghapus legacy DO saat pelunasan finance: " . $e->getMessage());
                                }
                            }
                        } else {
                            foreach ($siDetailItems as $index => &$i) {
                                if (!empty($this->cart[$index]['is_so_item'])) {
                                    $i['deliveryOrderNumber'] = $doDoc->doc_number;
                                }
                            }
                        }
                    } elseif ($order->accurate_so_number && !$isFinance) {
                        foreach ($siDetailItems as $index => &$i) {
                            // Hanya set salesOrderNumber ke SI jika item tersebut berasal dari SO
                            if (!empty($this->cart[$index]['is_so_item'])) {
                                $i['salesOrderNumber'] = $order->accurate_so_number;
                            }
                        }
                    }

                    $isTaxable = $order->businessUnit ? (bool) $order->businessUnit->is_taxable : false;

                    $siData = [
                        'customerNo' => $invoiceCustomerNo,
                        'branchName' => $accurateBranchName,
                        'transDate' => now()->format('d/m/Y'),
                        'detailItem' => $siDetailItems,
                        'inclusiveTax' => $isTaxable,
                        'taxable' => $isTaxable,
                        'useTax1' => $isTaxable,
                        'description' => 'Pelunasan SO via POS' . (!empty($this->notes) ? ' - ' . $this->notes : '')
                    ];

                    // DP


                    if (count($validDpInvoices) > 0 && !$isFinance) {
                        $siData['detailDownPayment'] = $validDpInvoices;
                    }

                    $mdrExpenses = [];
                    foreach ($this->payments as $payment) {
                        $rate = $payment['payment_method_rate_id'] ? \App\Models\PaymentMethodRate::find($payment['payment_method_rate_id']) : null;
                        $pct = $this->getMdrPercentage($payment);
                        $rowMdr = $pct > 0 ? round((float)$payment['amount'] * $pct / 100, 0) : 0;

                        if ($rowMdr > 0 && $rate && $rate->accurate_account_no) {
                            $mdrExpenses[] = [
                                'accountNo' => $rate->accurate_account_no,
                                'expenseAmount' => -abs((float)$rowMdr),
                                'expenseNotes' => 'MDR ' . ($rate->name ?? ' ')
                            ];
                        }
                    }

                    if (!empty($mdrExpenses)) {
                        $siData['detailExpense'] = $mdrExpenses;
                    }

                    $siResult = $accurateService->postSalesInvoice($siData, $dbSource);
                    if (isset($siResult['r']['number'])) {
                        $order->update(['accurate_invoice_no' => $siResult['r']['number']]);
                        \App\Models\OrderAccurateDoc::create([
                            'order_id' => $order->id,
                            'doc_type' => 'SALES_INVOICE',
                            'doc_number' => $siResult['r']['number'],
                            'accurate_id' => $siResult['r']['id'] ?? null,
                            'amount' => $order->grand_total,
                            'status' => 'SUCCESS',
                        ]);

                        if ($isFinance && $order->accurate_so_number) {
                            try {
                                $accurateService->closeSalesOrder($order->accurate_so_number, $dbSource);
                                Log::channel('pos_accurate')->info("Sales Order {$order->accurate_so_number} ditutup paksa karena pelunasan menggunakan Leasing.");
                            } catch (\Exception $e) {
                                Log::channel('pos_accurate')->error("Gagal menutup SO {$order->accurate_so_number} secara otomatis: " . $e->getMessage());
                            }
                        }
                    } else {
                        throw new \Exception('Gagal membuat Faktur Penjualan (SI) di Accurate: ' . ($siResult['d'][0] ?? json_encode($siResult)));
                    }
                }

                // 4. Create SR (Sales Receipt) and save local OrderPayments
                if ($order->accurate_invoice_no) {
                    $srNumbers = [];
                    foreach ($this->payments as $payment) {
                        $rowTotal = (float)($payment['amount'] ?? 0);
                        if ($rowTotal <= 0) continue;

                        $pm = \App\Models\PaymentMethod::findOrFail($payment['payment_method_id']);
                        if (!empty($pm->accurate_customer_no)) {
                            continue; // Finance
                        }

                        $rate = $payment['payment_method_rate_id'] ? \App\Models\PaymentMethodRate::find($payment['payment_method_rate_id']) : null;
                        $pct = $this->getMdrPercentage($payment);
                        $rowMdr = $pct > 0 ? round((float)$payment['amount'] * $pct / 100, 0) : 0;
                        $rowBaseAmount = (float)$payment['amount'];
                        $netReceiptAmount = $rowBaseAmount - $rowMdr;

                        $detailInvoiceItem = [
                            'invoiceNo' => $order->accurate_invoice_no,
                            'paymentAmount' => $netReceiptAmount,
                        ];

                        $srData = [
                            'customerNo' => $invoiceCustomerNo,
                            'branchName' => $accurateBranchName,
                            'bankNo' => $pm->accurate_bank_no ?? 'KAS-CASH',
                            'receiptAmount' => (float) $netReceiptAmount,
                            'chequeAmount' => (float) $netReceiptAmount,
                            'transDate' => now()->format('d/m/Y'),
                            'detailInvoice' => [$detailInvoiceItem],
                            'description' => 'Pelunasan SO via POS' . (!empty($this->notes) ? ' - ' . $this->notes : '')
                        ];

                        $srResult = $accurateService->postSalesReceipt($srData, $dbSource);
                        if (isset($srResult['r']['number'])) {
                            $srNumbers[] = $srResult['r']['number'];
                            \App\Models\OrderAccurateDoc::create([
                                'order_id' => $order->id,
                                'doc_type' => 'SALES_RECEIPT',
                                'doc_number' => $srResult['r']['number'],
                                'accurate_id' => $srResult['r']['id'] ?? null,
                                'amount' => (float) $netReceiptAmount,
                                'status' => 'SUCCESS',
                                'payload' => $srData,
                            ]);
                        } else {
                            throw new \Exception('Gagal membuat Penerimaan Penjualan (SR) di Accurate: ' . ($srResult['d'][0] ?? json_encode($srResult)));
                        }
                    }
                    if (!empty($srNumbers)) {
                        $order->update(['accurate_receipt_no' => implode(', ', $srNumbers)]);
                    }
                }

                $order->update([
                    'accurate_sync_status' => 'SYNCED',
                    'accurate_synced_at' => now(),
                    'accurate_sync_last_error' => null,
                ]);

                \App\Models\OrderAccurateSyncLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'branch_id' => $order->branch_id,
                    'trigger_type' => 'REALTIME_POS',
                    'status' => 'SUCCESS',
                    'attempt_number' => 1,
                    'accurate_invoice_no' => $order->accurate_invoice_no,
                    'accurate_receipt_no' => $order->accurate_receipt_no,
                    'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                ]);
            } catch (\Exception $e) {
                $errorMessage = $e->getMessage();
                Log::channel('pos_accurate')->error('POS Accurate Integration Error (SO Fulfillment): ' . $errorMessage . "\nTrace: " . $e->getTraceAsString());
                $errorCategory = \App\Models\OrderAccurateSyncLog::categorizeError($errorMessage);

                $order->update([
                    'accurate_sync_status' => 'PENDING',
                    'accurate_sync_attempts' => (int)$order->accurate_sync_attempts + 1,
                    'accurate_sync_last_error' => $errorMessage,
                ]);

                \App\Models\OrderAccurateSyncLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'branch_id' => $order->branch_id,
                    'trigger_type' => 'REALTIME_POS',
                    'status' => 'FAILED',
                    'attempt_number' => (int)$order->accurate_sync_attempts,
                    'accurate_invoice_no' => $order->accurate_invoice_no,
                    'accurate_receipt_no' => $order->accurate_receipt_no,
                    'error_category' => $errorCategory,
                    'error_message' => $errorMessage,
                    'executed_by' => \Illuminate\Support\Facades\Auth::id(),
                ]);

                $this->dispatch('toast', title: 'Peringatan', message: 'Transaksi berhasil, tapi sinkronisasi ke Accurate tertunda dan masuk antrean otomatis.', type: 'warning');
            }

            $this->completedOrder = $order->load(['items', 'user', 'payments.paymentMethod', 'payments.paymentMethodRate', 'handledBy', 'salesBy']);
            $this->showCheckoutModal = false;
            $this->showReceiptModal = true;

            $this->resetCheckout();
            $this->dispatch('toast', title: 'Transaksi Berhasil', message: 'Pelunasan SO ' . $order->order_number . ' berhasil diproses.', type: 'success');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::channel('pos_accurate')->error('POS SO Fulfillment Error: ' . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
            $this->dispatch('toast', title: 'Error', message: 'Gagal memproses pelunasan SO: ' . $e->getMessage(), type: 'error');
        }
    }
}
