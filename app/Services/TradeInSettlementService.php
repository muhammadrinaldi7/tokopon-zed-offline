<?php

namespace App\Services;

use App\Models\AccurateGlAccount;
use App\Models\BusinessUnit;
use App\Models\BusinessUnitProject;
use App\Models\Order;
use App\Models\OrderAccurateDoc;
use App\Models\PaymentMethod;
use App\Models\SellPhone;
use App\Models\SellPhoneResetLog;
use App\Models\Warranty;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class TradeInSettlementService
{
    public function __construct(
        protected AccurateService $accurateService
    ) {}

    /**
     * Resolusi nomor akun Kas/Bank kliring Trade-In di Accurate untuk suatu Business Unit.
     * Prioritas:
     * 1. Konfigurasi business_units.accurate_trade_in_bank_no
     * 2. Auto-deteksi dari accurate_gl_accounts yang namanya mengandung 'trade-in' / 'trade in'
     */
    public function resolveTradeInBankNo(BusinessUnit $bu): string
    {
        if (!empty($bu->accurate_trade_in_bank_no)) {
            return trim($bu->accurate_trade_in_bank_no);
        }

        $dbSource = strtolower($bu->code ?: 'second');
        $glAccount = AccurateGlAccount::where('database_source', $dbSource)
            ->where('account_type', 'CASH_BANK')
            ->where(function ($q) {
                $q->where('name', 'like', '%trade-in%')
                  ->orWhere('name', 'like', '%trade in%')
                  ->orWhere('name', 'like', '%tradein%');
            })
            ->first();

        if ($glAccount && !empty($glAccount->account_no)) {
            return trim($glAccount->account_no);
        }

        // Fallback tanpa filter account_type jika nama akunnya persis trade-in
        $glAny = AccurateGlAccount::where('database_source', $dbSource)
            ->where(function ($q) {
                $q->where('name', 'like', '%trade-in%')
                  ->orWhere('name', 'like', '%trade in%');
            })
            ->first();

        if ($glAny && !empty($glAny->account_no)) {
            return trim($glAny->account_no);
        }

        throw new \Exception("Akun Kas/Bank kliring 'trade-in' di Accurate ({$bu->name}) belum ditemukan. Pastikan akun GL sudah disinkronkan atau isi 'Akun Kliring Trade-In' di Pengaturan Business Unit.");
    }

    /**
     * Mengambil / membuat PaymentMethod sistem 'Trade-In' untuk OrderPayment lokal
     * (kategori TRADE-IN agar TIDAK terhitung sebagai setoran TUNAI di Closing/Monitoring Kasir).
     */
    public function getOrCreateTradeInPaymentMethod(BusinessUnit $bu, string $tradeInBankNo): PaymentMethod
    {
        $pm = PaymentMethod::where('business_unit_id', $bu->id)
            ->where('category', 'TRADE-IN')
            ->first();

        if ($pm) {
            if ($pm->accurate_bank_no !== $tradeInBankNo) {
                $pm->update(['accurate_bank_no' => $tradeInBankNo]);
            }
            return $pm;
        }

        return PaymentMethod::create([
            'name' => 'Trade-In (Tukar Tambah)',
            'category' => 'TRADE-IN',
            'business_unit_id' => $bu->id,
            'bank_name' => 'TRADE-IN',
            'accurate_bank_no' => $tradeInBankNo,
            'mdr_percentage' => 0,
            'is_active' => false, // Disembunyikan dari pilihan manual dropdown POS, hanya dipakai otomatis sistem
            'is_visible_mobile' => false,
        ]);
    }

    /**
     * STEP A (Sisi Pembelian HP Lama):
     * 1. Sync Vendor Customer ke Accurate.
     * 2. Buat Purchase Invoice (PI) penuh sebesar appraised_value (idempotent).
     * 3. Buat Purchase Payment (PP #1) sebesar $clearingAmount menggunakan akun 'trade-in' (idempotent).
     * 4. Void garansi aktif HP lama (jika ada).
     */
    public function syncPurchaseWithClearing(
        SellPhone $sellPhone,
        float $clearingAmount,
        string $tradeInBankNo,
        ?string $transDateYmd = null
    ): array {
        $sellPhone->loadMissing(['user', 'productAccurate', 'businessUnit', 'handledBy.branch', 'handledBy.warehouse', 'branch']);

        $businessUnit = $sellPhone->businessUnit ?: BusinessUnit::where('code', 'second')->firstOrFail();
        $dbSource = strtolower($businessUnit->code ?: 'second');
        $transDateFormatted = $transDateYmd ? Carbon::parse($transDateYmd)->format('d/m/Y') : now()->format('d/m/Y');

        $flUser = $sellPhone->handledBy;
        $rawBranchName = $flUser && $flUser->branch ? $flUser->branch->name : ($sellPhone->branch?->name ?? 'Banjarbaru');
        $accurateBranchName = $businessUnit->resolveAccurateBranchName($rawBranchName);
        $accurateWarehouseName = $flUser && $flUser->warehouse ? $flUser->warehouse->name : 'Head Office';

        $itemNo = $sellPhone->productAccurate?->item_no;
        if (!$itemNo || $itemNo === 'TES-001') {
            throw new \Exception('Master Barang Accurate (Item No) untuk HP Lama Trade-In tidak valid.');
        }

        $namaProyek = trim(strtoupper($sellPhone->productAccurate->proyek ?? ''));
        $projectNo = BusinessUnitProject::getProjectNoByBusinessUnit(
            $businessUnit->id,
            $namaProyek,
            $namaProyek ?: null
        );

        // 1. Sync Vendor (memanfaatkan self-healing syncVendor)
        $customerUser = $sellPhone->user;
        $this->accurateService->syncVendor($customerUser, $dbSource);
        $customerUser->refresh();
        $vendorNo = str_replace('"', '', $customerUser->getAccurateVendorNo($dbSource) ?? 'V-CASH');

        // 2. Buat Purchase Invoice (PI) jika belum ada
        if (empty($sellPhone->invoice_number)) {
            $billNumber = 'TRD-' . date('dmY') . str_pad($sellPhone->id, 4, '0', STR_PAD_LEFT);
            $itemDetail = [
                'itemNo' => $itemNo,
                'warehouseName' => $accurateWarehouseName,
                'unitPrice' => (int) $sellPhone->appraised_value,
                'quantity' => 1,
                'useTax1' => false,
                'detailSerialNumber' => [
                    [
                        'serialNumberNo' => $sellPhone->imei ?: ('NO-IMEI-' . str_pad($sellPhone->id, 4, '0', STR_PAD_LEFT)),
                        'quantity' => 1,
                    ],
                ],
            ];

            if ($projectNo) {
                $itemDetail['projectNo'] = $projectNo;
            }

            $piPayload = [
                'billNumber' => $billNumber,
                'vendorNo' => $vendorNo,
                'branchName' => $accurateBranchName,
                'inclusiveTax' => false,
                'transDate' => $transDateFormatted,
                'currencyCode' => 'IDR',
                'description' => 'Pembelian Trade-In HP - NIK:' . ($customerUser->identity ?? '-'),
                'detailItem' => [$itemDetail],
            ];

            $piResponse = $this->accurateService->postPurchaseInvoice($piPayload, $dbSource);
            Log::info("[TradeInSettlement] PI Response SellPhone #{$sellPhone->id}:", ['payload' => $piPayload, 'response' => $piResponse]);

            if (!empty($piResponse['r']['number'])) {
                $sellPhone->update(['invoice_number' => $piResponse['r']['number']]);
            } else {
                $errMsg = $piResponse['d'][0] ?? ($piResponse['message'] ?? json_encode($piResponse));
                throw new \Exception('Gagal membuat Faktur Pembelian (PI) Trade-In di Accurate: ' . (is_array($errMsg) ? implode(', ', $errMsg) : $errMsg));
            }
        }

        // 3. Buat Purchase Payment Kliring (PP #1 via akun 'trade-in') jika belum ada
        if ($clearingAmount > 0 && empty($sellPhone->accurate_pp_clearing_no)) {
            $ppPayload = [
                'bankNo' => $tradeInBankNo,
                'vendorNo' => $vendorNo,
                'paymentDate' => $transDateFormatted,
                'chequeAmount' => (float) $clearingAmount,
                'branchName' => $accurateBranchName,
                'charField1' => $namaProyek ?: 'UMUM',
                'description' => 'Kliring Trade-In Pembelian HP (Order #' . ($sellPhone->linkedOrder?->order_number ?? '-') . ')',
                'detailInvoice' => [
                    [
                        'invoiceNo' => $sellPhone->invoice_number,
                        'paymentAmount' => (float) $clearingAmount,
                    ],
                ],
            ];

            $ppResponse = $this->accurateService->postPurchasePayment($ppPayload, $dbSource);
            Log::info("[TradeInSettlement] PP Clearing Response SellPhone #{$sellPhone->id}:", ['payload' => $ppPayload, 'response' => $ppResponse]);

            if (!empty($ppResponse['r']['number'])) {
                $sellPhone->update(['accurate_pp_clearing_no' => $ppResponse['r']['number']]);
            } elseif (isset($ppResponse['s']) && $ppResponse['s'] === false) {
                $ppErr = $ppResponse['d'][0] ?? ($ppResponse['message'] ?? json_encode($ppResponse));
                throw new \Exception('PI (' . $sellPhone->invoice_number . ') berhasil, tetapi gagal mencatat PP Kliring Trade-In: ' . (is_array($ppErr) ? implode(', ', $ppErr) : $ppErr));
            }
        }

        // 4. Void garansi aktif HP lama
        if (!empty($sellPhone->imei)) {
            Warranty::where('serial_number', $sellPhone->imei)
                ->where('status', 'active')
                ->update(['status' => 'voided']);
        }

        return [
            'pi_number' => $sellPhone->invoice_number,
            'pp_clearing_no' => $sellPhone->accurate_pp_clearing_no,
        ];
    }

    /**
     * STEP B (Sisi Penjualan HP Target):
     * Menerbitkan Sales Receipt (SR #1) sebesar $clearingAmount menggunakan akun 'trade-in'
     * terhadap Sales Invoice $order->accurate_invoice_no (idempotent).
     */
    public function postClearingSalesReceipt(
        Order $order,
        SellPhone $sellPhone,
        float $clearingAmount,
        string $invoiceCustomerNo,
        string $tradeInBankNo,
        string $accurateBranchName,
        string $dbSource,
        ?string $transDateYmd = null
    ): ?string {
        if ($clearingAmount <= 0 || empty($order->accurate_invoice_no)) {
            return null;
        }

        $existingDoc = OrderAccurateDoc::where('order_id', $order->id)
            ->where('doc_type', 'TRADE_IN_RECEIPT')
            ->where('status', 'SUCCESS')
            ->first();

        if ($existingDoc) {
            return $existingDoc->doc_number;
        }

        $transDateFormatted = $transDateYmd ? Carbon::parse($transDateYmd)->format('d/m/Y') : now()->format('d/m/Y');

        $srData = [
            'customerNo' => $invoiceCustomerNo,
            'branchName' => $accurateBranchName,
            'bankNo' => $tradeInBankNo,
            'receiptAmount' => (float) $clearingAmount,
            'chequeAmount' => (float) $clearingAmount,
            'transDate' => $transDateFormatted,
            'detailInvoice' => [
                [
                    'invoiceNo' => $order->accurate_invoice_no,
                    'paymentAmount' => (float) $clearingAmount,
                ],
            ],
            'description' => "Kliring Trade-In HP Lama ({$sellPhone->phone_model} / IMEI: {$sellPhone->imei} / PI: {$sellPhone->invoice_number})",
        ];

        $srResult = $this->accurateService->postSalesReceipt($srData, $dbSource);
        Log::info("[TradeInSettlement] SR Clearing Response Order #{$order->order_number}:", ['payload' => $srData, 'response' => $srResult]);

        if (!empty($srResult['r']['number'])) {
            OrderAccurateDoc::create([
                'order_id' => $order->id,
                'doc_type' => 'TRADE_IN_RECEIPT',
                'doc_number' => $srResult['r']['number'],
                'accurate_id' => $srResult['r']['id'] ?? null,
                'amount' => (float) $clearingAmount,
                'status' => 'SUCCESS',
                'payload' => $srData,
            ]);

            return $srResult['r']['number'];
        }

        $apiError = $srResult['d'][0] ?? ($srResult['message'] ?? json_encode($srResult));
        throw new \Exception("Gagal membuat Sales Receipt Kliring Trade-In di Accurate: {$apiError}");
    }

    /**
     * STEP C (Khusus Skenario DOWNGRADE — Dieksekusi oleh Tim Finance di admin/sell-phone/{id}):
     * Mencatat Purchase Payment #2 (PP Kas/Bank Riil Toko) sebesar sisa kelebihan bayar ($sellPhone->trade_in_refund_amount)
     * untuk melunasi sisa Purchase Invoice (PI) di Accurate.
     */
    public function completeDowngradeRefundPayment(
        SellPhone $sellPhone,
        string $storeBankNo,
        string $receiptPath
    ): string {
        $sellPhone->loadMissing(['user', 'productAccurate', 'businessUnit', 'handledBy.branch', 'branch', 'linkedOrder']);

        $refundAmount = (float) $sellPhone->trade_in_refund_amount;
        if ($refundAmount <= 0) {
            throw new \Exception('Nominal selisih pengembalian Trade-In Downgrade harus lebih dari Rp 0.');
        }

        if (empty($sellPhone->invoice_number)) {
            throw new \Exception('Nomor Faktur Pembelian (PI) Accurate belum terbentuk pada transaksi Trade-In ini.');
        }

        $businessUnit = $sellPhone->businessUnit ?: BusinessUnit::where('code', 'second')->firstOrFail();
        $dbSource = strtolower($businessUnit->code ?: 'second');

        $flUser = $sellPhone->handledBy;
        $rawBranchName = $flUser && $flUser->branch ? $flUser->branch->name : ($sellPhone->branch?->name ?? 'Banjarbaru');
        $accurateBranchName = $businessUnit->resolveAccurateBranchName($rawBranchName);
        $namaProyek = trim(strtoupper($sellPhone->productAccurate->proyek ?? ''));

        $customerUser = $sellPhone->user;
        $vendorNo = str_replace('"', '', $customerUser->getAccurateVendorNo($dbSource) ?? 'V-CASH');

        $sellPhone->update([
            'payment_receipt_path' => $receiptPath,
            'store_bank_no' => $storeBankNo,
        ]);

        if (empty($sellPhone->accurate_pp_cash_no)) {
            $ppData = [
                'bankNo' => $storeBankNo,
                'vendorNo' => $vendorNo,
                'paymentDate' => date('d/m/Y'),
                'chequeAmount' => $refundAmount,
                'branchName' => $accurateBranchName,
                'charField1' => $namaProyek ?: 'UMUM',
                'description' => 'Pelunasan Selisih Trade-In Downgrade (Order #' . ($sellPhone->linkedOrder?->order_number ?? '-') . ')',
                'detailInvoice' => [
                    [
                        'invoiceNo' => $sellPhone->invoice_number,
                        'paymentAmount' => $refundAmount,
                    ],
                ],
            ];

            $ppResponse = $this->accurateService->postPurchasePayment($ppData, $dbSource);
            Log::info("[TradeInSettlement] PP Downgrade Refund Response SellPhone #{$sellPhone->id}:", ['payload' => $ppData, 'response' => $ppResponse]);

            if (!empty($ppResponse['r']['number'])) {
                $sellPhone->update(['accurate_pp_cash_no' => $ppResponse['r']['number']]);
            } else {
                $ppErr = $ppResponse['d'][0] ?? ($ppResponse['message'] ?? json_encode($ppResponse));
                throw new \Exception('Gagal mencatat Pembayaran Selisih Downgrade di Accurate: ' . (is_array($ppErr) ? implode(', ', $ppErr) : $ppErr));
            }
        }

        $sellPhone->update(['status' => 'COMPLETED']);

        return $sellPhone->accurate_pp_cash_no;
    }

    /**
     * Melepas unit Trade-In dari Order yang dibatalkan / direset ke Draft.
     * Unit dikembalikan ke antrean POS (TRADE_IN_READY) beserta pembersihan
     * relasi order, nominal trade-in, dan rekening refund.
     */
    public function releaseTradeInFromOrder(Order $order, string $reason, ?int $userId = null): ?SellPhone
    {
        $sellPhone = SellPhone::where(function ($q) use ($order) {
                $q->where('linked_order_id', $order->id);
                if (!empty($order->linked_sell_phone_id)) {
                    $q->orWhere('id', $order->linked_sell_phone_id);
                }
            })
            ->where('is_trade_in', true)
            ->lockForUpdate()
            ->first();

        if (!$sellPhone) {
            if (!empty($order->linked_sell_phone_id) || (float) ($order->trade_in_amount ?? 0) > 0) {
                $order->update([
                    'linked_sell_phone_id' => null,
                    'trade_in_amount'      => 0,
                ]);
            }

            return null;
        }

        // Hapus baris pembayaran Trade-In pada order agar tidak dihitung ganda.
        $tradeInPaymentIds = $order->payments()
            ->where(function ($q) {
                $q->where('xendit_external_id', 'like', 'TRD-USE-%')
                    ->orWhereHas('paymentMethod', fn ($pm) => $pm->where('category', 'TRADE-IN'));
            })
            ->pluck('id');

        if ($tradeInPaymentIds->isNotEmpty()) {
            $order->payments()->whereIn('id', $tradeInPaymentIds)->delete();
        }

        $order->update([
            'linked_sell_phone_id' => null,
            'trade_in_amount'      => 0,
        ]);

        return $this->resetSellPhoneToTradeInReady($sellPhone, $reason, $userId, $order);
    }

    /**
     * Mengembalikan SellPhone Trade-In ke status TRADE_IN_READY dan
     * mengosongkan seluruh data linkage trade-in.
     */
    public function resetSellPhoneToTradeInReady(SellPhone $sellPhone, string $reason, ?int $userId = null, ?Order $order = null): SellPhone
    {
        if (!$sellPhone->is_trade_in) {
            throw new \Exception('Hanya transaksi Trade-In yang dapat dikembalikan ke status TRADE_IN_READY.');
        }

        if ($sellPhone->trade_in_type === 'downgrade' && !empty($sellPhone->accurate_pp_cash_no)) {
            throw new \Exception(
                "Trade-In #SPL-{$sellPhone->id} sudah memiliki pembayaran refund downgrade di Accurate "
                . "({$sellPhone->accurate_pp_cash_no}). Selesaikan/void pembayaran refund tersebut terlebih dahulu sebelum melepas unit."
            );
        }

        $previous = [
            'status'                  => $sellPhone->status,
            'linked_order_id'         => $sellPhone->linked_order_id,
            'trade_in_type'           => $sellPhone->trade_in_type,
            'trade_in_applied_amount' => (float) ($sellPhone->trade_in_applied_amount ?? 0),
            'trade_in_refund_amount'  => (float) ($sellPhone->trade_in_refund_amount ?? 0),
            'bank_name'               => $sellPhone->bank_name,
            'bank_account_number'     => $sellPhone->bank_account_number,
            'bank_account_name'       => $sellPhone->bank_account_name,
            'order_number'            => $order?->order_number,
        ];

        $sellPhone->update([
            'status'                  => 'TRADE_IN_READY',
            'linked_order_id'         => null,
            'trade_in_type'           => null,
            'trade_in_applied_amount' => 0,
            'trade_in_refund_amount'  => 0,
            'bank_name'               => null,
            'bank_account_number'     => null,
            'bank_account_name'       => null,
            'reject_reason'           => null,
        ]);

        $orderNote = $order ? " dari Order {$order->order_number}" : '';

        SellPhoneResetLog::create([
            'sell_phone_id'                => $sellPhone->id,
            'action_type'                  => 'RELEASE_TRADE_IN',
            'reset_by'                     => $userId ?? Auth::id(),
            'reason'                       => "[RELEASE TRADE-IN{$orderNote}] {$reason}",
            'previous_status'              => $previous['status'],
            'new_status'                   => 'TRADE_IN_READY',
            'previous_phone_model'         => $sellPhone->phone_model,
            'new_phone_model'              => $sellPhone->phone_model,
            'previous_item_no'             => $sellPhone->productAccurate?->item_no,
            'new_item_no'                  => $sellPhone->productAccurate?->item_no,
            'previous_product_accurate_id' => $sellPhone->product_accurate_id,
            'new_product_accurate_id'      => $sellPhone->product_accurate_id,
            'previous_appraised_value'     => $sellPhone->appraised_value,
            'new_appraised_value'          => $sellPhone->appraised_value,
            'previous_invoice_number'      => $sellPhone->invoice_number,
            'new_invoice_number'           => $sellPhone->invoice_number,
            'previous_payments_snapshot'   => $previous,
        ]);

        return $sellPhone->refresh();
    }
}
