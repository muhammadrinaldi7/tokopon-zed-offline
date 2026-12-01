<?php

namespace App\Services;

use App\Models\AccurateGlAccount;
use App\Models\BusinessUnitProject;
use App\Models\Employe;
use App\Models\Order;
use App\Models\OrderAccurateDoc;
use App\Models\OrderItem;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\WarrantyClaim;
use App\Models\WarrantyReplacement;
use App\Models\WarrantyReplacementResetLog;
use App\Models\WarrantySerialLog;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WarrantyReplacementLifecycleService
{
    public function __construct(protected AccurateService $accurateService)
    {
    }

    /**
     * Temukan pasangan Order aktif (non-CANCELLED) hasil ganti unit untuk sebuah klaim:
     * - ret_order: RET-{claim_number}*
     * - wr_order:  WR-{claim_number}*
     */
    public function findActiveReplacementOrders(WarrantyClaim $claim): array
    {
        $retOrder = Order::with(['items', 'accurateDocs'])
            ->where('order_number', 'like', 'RET-' . $claim->claim_number . '%')
            ->where('order_status', '!=', 'CANCELLED')
            ->latest('id')
            ->first();

        $wrOrder = Order::with(['items.variant', 'accurateDocs', 'salesBy'])
            ->where('order_number', 'like', 'WR-' . $claim->claim_number . '%')
            ->where('order_status', '!=', 'CANCELLED')
            ->latest('id')
            ->first();

        return [
            'ret_order' => $retOrder,
            'wr_order'  => $wrOrder,
        ];
    }

    /**
     * Deteksi informasi pembayaran asli (khususnya FINANCE: Akulaku/Kredivo/Home Credit/Indodana)
     * dan opsional cek status piutang live di Accurate Online.
     */
    public function detectFinanceContext(WarrantyClaim $claim, bool $fetchLiveAccurate = false): array
    {
        $claim->loadMissing([
            'warranty.policy.businessUnit',
            'warranty.orderItem.order.payments.paymentMethod',
            'warranty.serialLogs',
            'customer',
        ]);

        $businessUnit = $claim->warranty?->policy?->businessUnit;
        $businessUnitCode = $businessUnit?->code ?? 'syihab';

        // 1. Cari OrderItem & Order penjualan tepat sebelum klaim ini (bukan RET-%)
        $returnedItem = $claim->returned_order_item;
        $sourceOrder = $returnedItem?->order ?? $claim->warranty?->orderItem?->order;

        // Tentukan nomor invoice yang menjadi referensi retur (faktur tepat sebelum klaim ini)
        $originalInvoiceNo = null;
        if ($sourceOrder && !str_starts_with((string) $sourceOrder->order_number, 'RET-')) {
            $originalInvoiceNo = $sourceOrder->accurate_invoice_no
                ?: $sourceOrder->accurateDocs()->where('doc_type', 'SALES_INVOICE')->where('status', 'SUCCESS')->value('doc_number');
        }

        // Fallback: jika masih WR dari klaim ini sendiri, cari order penjualan lain dengan SN klaim
        if ($sourceOrder && str_starts_with((string) $sourceOrder->order_number, 'WR-' . $claim->claim_number)) {
            $altItem = OrderItem::with('order.payments.paymentMethod')
                ->where('serial_number', $claim->serial_number)
                ->whereHas('order', function ($q) use ($claim) {
                    $q->where('order_number', 'not like', 'RET-%')
                        ->where('order_number', 'not like', 'WR-' . $claim->claim_number . '%')
                        ->where('order_status', '!=', 'CANCELLED')
                        ->where('grand_total', '>', 0);
                })
                ->latest('id')
                ->first();

            if ($altItem && $altItem->order) {
                $sourceOrder = $altItem->order;
                $originalInvoiceNo = $sourceOrder->accurate_invoice_no
                    ?: $sourceOrder->accurateDocs()->where('doc_type', 'SALES_INVOICE')->where('status', 'SUCCESS')->value('doc_number');
            }
        }

        // 2. Telusuri root POS order (jika sourceOrder adalah WR-xxx dari klaim sebelumnya)
        $rootOrder = $sourceOrder;
        if ($rootOrder && str_starts_with((string) $rootOrder->order_number, 'WR-')) {
            $originalSerial = $claim->warranty?->original_serial_number
                ?: ($claim->warranty?->serialLogs?->sortBy('id')->first()?->old_serial_number)
                ?: $claim->serial_number;

            if ($originalSerial) {
                $foundRoot = Order::with('payments.paymentMethod')
                    ->whereHas('items', fn($q) => $q->where('serial_number', $originalSerial))
                    ->where('order_number', 'not like', 'WR-%')
                    ->where('order_number', 'not like', 'RET-%')
                    ->where('order_status', '!=', 'CANCELLED')
                    ->oldest('id')
                    ->first();
                if ($foundRoot) {
                    $rootOrder = $foundRoot;
                }
            }
        }

        // 3. Cek pembayaran Finance pada sourceOrder atau rootOrder
        $financePayment = null;
        foreach (array_filter([$sourceOrder, $rootOrder]) as $candidateOrder) {
            $candidateOrder->loadMissing('payments.paymentMethod');
            $found = $candidateOrder->payments->first(function ($p) {
                return $p->paymentMethod && !empty($p->paymentMethod->accurate_customer_no);
            });
            if ($found) {
                $financePayment = $found;
                break;
            }
        }

        $isFinance = (bool) $financePayment;
        $financeMethodName = $financePayment?->paymentMethod?->name;
        $financeCustomerNo = $financePayment?->paymentMethod?->accurate_customer_no;

        $accurateCustomerNo = $financeCustomerNo ?: ($claim->customer?->getAccurateCustomerNo($businessUnitCode) ?? 'UMUM');
        $accurateCustomerName = $financeMethodName ?: ($claim->customer?->name ?? 'Pelanggan');
        $invoiceStatusName = null;
        $invoicePrimeOwing = null;
        $isFinancePaid = null;

        // 4. Opsional live-check ke Accurate untuk status piutang faktur asli
        if ($fetchLiveAccurate && $originalInvoiceNo) {
            try {
                $liveInvoice = $this->accurateService->getSalesInvoiceDetail($originalInvoiceNo, $businessUnitCode);
                if ($liveInvoice) {
                    $liveCustNo = $liveInvoice['customer']['customerNo'] ?? ($liveInvoice['customerNo'] ?? null);
                    $liveCustName = $liveInvoice['customer']['name'] ?? ($liveInvoice['customerName'] ?? null);
                    if (!empty($liveCustNo)) {
                        $accurateCustomerNo = $liveCustNo;
                    }
                    if (!empty($liveCustName)) {
                        $accurateCustomerName = $liveCustName;
                    }
                    $invoiceStatusName = $liveInvoice['statusName'] ?? null;
                    if (isset($liveInvoice['primeOwing'])) {
                        $invoicePrimeOwing = (float) $liveInvoice['primeOwing'];
                        $isFinancePaid = $invoicePrimeOwing <= 0.01;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("detectFinanceContext live invoice fetch failed ({$originalInvoiceNo}): " . $e->getMessage());
            }
        }

        return [
            'business_unit_code'          => $businessUnitCode,
            'is_finance'                  => $isFinance,
            'finance_payment_method_name' => $financeMethodName,
            'finance_customer_no'         => $financeCustomerNo,
            'accurate_customer_no'        => $accurateCustomerNo,
            'accurate_customer_name'      => $accurateCustomerName,
            'original_invoice_no'         => $originalInvoiceNo,
            'original_order_number'       => $sourceOrder?->order_number,
            'root_order_number'           => $rootOrder?->order_number,
            'original_order_total'        => (float) ($returnedItem ? ($returnedItem->price_at_checkout - ($returnedItem->discount_amount ?? 0) - ($returnedItem->promo_discount_amount ?? 0)) : ($sourceOrder?->grand_total ?? 0)),
            'invoice_status_name'         => $invoiceStatusName,
            'invoice_prime_owing'         => $invoicePrimeOwing,
            'is_finance_paid'             => $isFinancePaid,
        ];
    }

    /**
     * Validasi prasyarat keamanan sebelum mengizinkan pengajuan/eksekusi Rollback atau Koreksi Harga.
     */
    public function validateCanModifyReplacement(WarrantyClaim $claim, bool $ignoreApprovalId = false, ?int $currentApprovalId = null): array
    {
        if ($claim->resolution !== 'replaced' || !in_array($claim->status, ['completed', 'waiting_payment', 'waiting_refund'], true)) {
            return [
                'ok' => false,
                'message' => 'Klaim ini belum berstatus Ganti Unit selesai/aktif sehingga tidak dapat di-rollback atau dikoreksi.',
            ];
        }

        // Guard 1: Cek rantai klaim (jangan ubah klaim lama jika sudah ada klaim penggantian lebih baru!)
        $newerClaim = WarrantyClaim::where('warranty_id', $claim->warranty_id)
            ->where('id', '>', $claim->id)
            ->where('resolution', 'replaced')
            ->whereIn('status', ['completed', 'waiting_payment', 'waiting_refund'])
            ->orderByDesc('id')
            ->first();

        if ($newerClaim) {
            return [
                'ok' => false,
                'message' => "Unit ini sudah pernah diproses retur lanjutan (#{$newerClaim->claim_number}). Batalkan klaim yang paling baru terlebih dahulu.",
            ];
        }

        // Guard 2: Cek apakah ada pengajuan rollback/koreksi lain yang masih PENDING
        $pendingQuery = \App\Models\ApprovalRequest::where('approvable_type', WarrantyClaim::class)
            ->where('approvable_id', $claim->id)
            ->whereIn('request_type', ['WARRANTY_REPLACEMENT_ROLLBACK', 'WARRANTY_REPLACEMENT_PRICE_CORRECTION'])
            ->where('status', 'PENDING');

        if ($ignoreApprovalId && $currentApprovalId) {
            $pendingQuery->where('id', '!=', $currentApprovalId);
        }

        if ($pendingQuery->exists()) {
            return [
                'ok' => false,
                'message' => 'Sudah ada pengajuan Pembatalan/Koreksi Harga yang sedang menunggu Approval pada klaim ini.',
            ];
        }

        return ['ok' => true, 'message' => 'OK'];
    }

    /**
     * Helper hapus dokumen Accurate yang idempoten:
     * mengabaikan error "tidak ditemukan / sudah dihapus" agar rollback tidak macet di tengah jalan.
     */
    protected function safeDeleteAccurateDoc(string $docType, $idOrNumber, string $dbSource, array &$deletedLog): void
    {
        if (empty($idOrNumber)) {
            return;
        }

        try {
            if ($docType === 'SALES_RECEIPT') {
                $this->accurateService->deleteSalesReceipt($idOrNumber, $dbSource);
            } elseif ($docType === 'SALES_INVOICE') {
                $this->accurateService->deleteSalesInvoice($idOrNumber, $dbSource);
            } elseif ($docType === 'SALES_RETURN') {
                $this->accurateService->deleteSalesReturn($idOrNumber, $dbSource);
            }
            $deletedLog[] = [
                'doc_type' => $docType,
                'ref'      => (string) $idOrNumber,
                'result'   => 'DELETED',
            ];
        } catch (\Exception $e) {
            $msg = strtolower($e->getMessage());
            $isNotFound = str_contains($msg, 'tidak ditemukan')
                || str_contains($msg, 'not found')
                || str_contains($msg, 'tidak ada')
                || str_contains($msg, 'already deleted');

            if ($isNotFound) {
                Log::warning("[WarrantyLifecycle] Dokumen Accurate {$docType} ({$idOrNumber}) sudah tidak ada, lanjutkan proses.");
                $deletedLog[] = [
                    'doc_type' => $docType,
                    'ref'      => (string) $idOrNumber,
                    'result'   => 'ALREADY_ABSENT',
                ];
                return;
            }

            throw $e;
        }
    }

    /**
     * FITUR 2: 1-Klik Batal / Reset Ganti Unit (Full Rollback Accurate + 6 Tabel Lokal).
     * Dipanggil setelah Approval `WARRANTY_REPLACEMENT_ROLLBACK` disetujui.
     */
    public function rollbackReplacement(
        WarrantyClaim $claim,
        string $reason,
        int $actorId,
        ?int $approvedById = null,
        ?int $approvalRequestId = null
    ): WarrantyReplacementResetLog {
        $claim->load(['warranty.policy.businessUnit', 'warranty.orderItem.order', 'replacement']);

        $guard = $this->validateCanModifyReplacement($claim, true, $approvalRequestId);
        if (!$guard['ok']) {
            throw new Exception($guard['message']);
        }

        $financeCtx = $this->detectFinanceContext($claim, false);
        $dbSource = $financeCtx['business_unit_code'];

        $orders = $this->findActiveReplacementOrders($claim);
        /** @var Order|null $retOrder */
        $retOrder = $orders['ret_order'];
        /** @var Order|null $wrOrder */
        $wrOrder = $orders['wr_order'];

        $oldImei = $claim->serial_number;
        $replacementImei = $claim->replacement?->new_imei
            ?: $wrOrder?->items?->first()?->serial_number
            ?: $claim->warranty?->serial_number;

        // Guard tambahan: pastikan replacement IMEI tidak dipakai oleh order penjualan POS lain setelah WR ini
        if ($replacementImei && $replacementImei !== $oldImei) {
            $otherOrderUsingSn = Order::where('order_status', '!=', 'CANCELLED')
                ->where('order_number', 'not like', 'RET-%')
                ->when($wrOrder, fn($q) => $q->where('id', '!=', $wrOrder->id))
                ->whereHas('items', fn($q) => $q->where('serial_number', $replacementImei))
                ->where('created_at', '>=', $wrOrder?->created_at ?? $claim->updated_at)
                ->first();

            if ($otherOrderUsingSn) {
                throw new Exception("IMEI pengganti ({$replacementImei}) sudah terpakai pada transaksi lain ({$otherOrderUsingSn->order_number}). Rollback dibatalkan.");
            }
        }

        $previousStatus = $claim->status;
        $previousResType = $claim->resolution_type;
        $previousItemNo = $claim->replacement_item_no;
        $previousPrice = (float) ($wrOrder?->grand_total ?? 0);
        $originalPrice = (float) abs($retOrder?->grand_total ?? $financeCtx['original_order_total']);
        $previousDiff = $previousPrice - $originalPrice;

        // 1. HAPUS DOKUMEN DI ACCURATE ONLINE (DI LUAR DB TRANSACTION — URUTAN BELAKANG KE DEPAN)
        $deletedDocs = [];

        // 1a. Hapus SR Refund Downgrade (jika ada)
        $refundDocs = $wrOrder
            ? $wrOrder->accurateDocs->where('doc_type', 'DOWNGRADE_REFUND_RECEIPT')->where('status', 'SUCCESS')
            : collect();
        foreach ($refundDocs as $doc) {
            $this->safeDeleteAccurateDoc('SALES_RECEIPT', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
        }
        if ($refundDocs->isEmpty() && (!empty($claim->downgrade_refund_sr_id) || !empty($claim->downgrade_refund_sr_no))) {
            $this->safeDeleteAccurateDoc('SALES_RECEIPT', $claim->downgrade_refund_sr_id ?: $claim->downgrade_refund_sr_no, $dbSource, $deletedDocs);
        }

        // 1b. Hapus semua SR Offsetting & Split Upgrade milik WR
        $srDocs = $wrOrder
            ? $wrOrder->accurateDocs->whereIn('doc_type', ['UPGRADE_SPLIT_RECEIPT', 'SALES_RECEIPT'])->where('status', 'SUCCESS')->sortByDesc('id')
            : collect();
        foreach ($srDocs as $doc) {
            $this->safeDeleteAccurateDoc('SALES_RECEIPT', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
        }

        // 1c. Hapus Sales Invoice (SI_BARU) milik WR
        $siDocs = $wrOrder
            ? $wrOrder->accurateDocs->where('doc_type', 'SALES_INVOICE')->where('status', 'SUCCESS')
            : collect();
        if ($siDocs->isNotEmpty()) {
            foreach ($siDocs as $doc) {
                $this->safeDeleteAccurateDoc('SALES_INVOICE', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
            }
        } elseif ($wrOrder && !empty($wrOrder->accurate_invoice_no)) {
            $this->safeDeleteAccurateDoc('SALES_INVOICE', $wrOrder->accurate_invoice_no, $dbSource, $deletedDocs);
        }

        // 1d. Hapus Sales Return (SRT) milik RET
        $srtDocs = $retOrder
            ? $retOrder->accurateDocs->where('doc_type', 'SALES_RETURN')->where('status', 'SUCCESS')
            : collect();
        if ($srtDocs->isNotEmpty()) {
            foreach ($srtDocs as $doc) {
                $this->safeDeleteAccurateDoc('SALES_RETURN', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
            }
        } elseif ($retOrder && !empty($retOrder->accurate_invoice_no)) {
            $this->safeDeleteAccurateDoc('SALES_RETURN', $retOrder->accurate_invoice_no, $dbSource, $deletedDocs);
        }

        // 2. ROLLBACK ATOMIK 6 TABEL LOKAL
        return DB::transaction(function () use (
            $claim,
            $retOrder,
            $wrOrder,
            $oldImei,
            $replacementImei,
            $previousStatus,
            $previousResType,
            $previousItemNo,
            $previousPrice,
            $previousDiff,
            $financeCtx,
            $deletedDocs,
            $reason,
            $actorId,
            $approvedById,
            $approvalRequestId
        ) {
            // 2a. Kembalikan status SN pengganti menjadi Available
            if ($replacementImei && $replacementImei !== $oldImei) {
                ProductSerialNumber::where('serial_number', $replacementImei)->update(['status' => 'Available']);
            }

            // 2b. Kembalikan data Warranty ke kondisi sebelum ganti unit
            $warranty = $claim->warranty;
            if ($warranty) {
                $previousOrderItemId = $claim->previous_warranty_order_item_id;
                if (!$previousOrderItemId && $oldImei) {
                    $previousOrderItemId = OrderItem::where('serial_number', $oldImei)
                        ->whereHas('order', function ($q) use ($claim) {
                            $q->where('order_number', 'not like', 'RET-%')
                                ->where('order_number', 'not like', 'WR-' . $claim->claim_number . '%')
                                ->where('order_status', '!=', 'CANCELLED')
                                ->where('grand_total', '>', 0);
                        })
                        ->latest('id')
                        ->value('id');
                }

                if ($oldImei) {
                    $warranty->serial_number = $oldImei;
                }
                if ($previousOrderItemId) {
                    $warranty->order_item_id = $previousOrderItemId;
                }
                $warranty->claims_used = max(0, (int) ($warranty->claims_used ?? 1) - 1);
                $warranty->replacement_count = max(0, (int) ($warranty->replacement_count ?? 1) - 1);
                if ($claim->previous_warranty_activated_at) {
                    $warranty->activated_at = $claim->previous_warranty_activated_at;
                }
                if ($claim->previous_warranty_expires_at) {
                    $warranty->expires_at = $claim->previous_warranty_expires_at;
                }
                $warranty->status = 'active';
                $warranty->save();
            }

            // 2c. Tandai Order RET- & WR- sebagai CANCELLED + AccurateDoc DELETED
            foreach (array_filter([$retOrder, $wrOrder]) as $ord) {
                $ord->update([
                    'order_status' => 'CANCELLED',
                    'notes' => trim(($ord->notes ?? '') . "\n[ROLLBACK GANTI UNIT " . now()->format('d/m/Y H:i') . "] Alasan: {$reason}"),
                ]);
                OrderAccurateDoc::where('order_id', $ord->id)
                    ->where('status', 'SUCCESS')
                    ->update(['status' => 'DELETED']);
            }

            // 2d. Bersihkan log penggantian untuk klaim ini
            WarrantySerialLog::where('warranty_claim_id', $claim->id)->delete();
            WarrantyReplacement::where('warranty_claim_id', $claim->id)->delete();

            // 2e. Reset WarrantyClaim kembali ke status approved (siap diinput ulang)
            $claim->update([
                'status'                   => 'approved',
                'resolution'               => null,
                'resolution_type'          => null,
                'replacement_item_no'      => null,
                'replacement_product_name' => null,
                'refund_amount'            => null,
                'resolved_at'              => null,
                'store_bank_no'            => null,
                'payment_receipt_path'     => null,
                'downgrade_refund_sr_no'   => null,
                'downgrade_refund_sr_id'   => null,
                'resolution_notes'         => trim(($claim->resolution_notes ?? '') . "\n[DIBATALKAN/ROLLBACK " . now()->format('d/m/Y H:i') . "] Alasan: {$reason}"),
            ]);

            // 2f. Catat ke Audit Log
            return WarrantyReplacementResetLog::create([
                'warranty_claim_id'              => $claim->id,
                'action_type'                    => 'ROLLBACK_REPLACEMENT',
                'actor_id'                       => $actorId,
                'approved_by'                    => $approvedById,
                'approval_request_id'            => $approvalRequestId,
                'reason'                         => $reason,
                'previous_status'                => $previousStatus,
                'new_status'                     => 'approved',
                'previous_resolution_type'       => $previousResType,
                'new_resolution_type'            => null,
                'old_imei'                       => $oldImei,
                'previous_replacement_imei'      => $replacementImei,
                'previous_item_no'               => $previousItemNo,
                'previous_price'                 => $previousPrice,
                'new_price'                      => null,
                'previous_diff'                  => $previousDiff,
                'new_diff'                       => null,
                'is_finance_order'               => $financeCtx['is_finance'],
                'finance_customer_no'            => $financeCtx['finance_customer_no'],
                'deleted_accurate_docs_snapshot' => $deletedDocs,
                'created_accurate_docs_snapshot' => null,
            ]);
        }, 3);
    }

    /**
     * FITUR 3: 1-Klik Koreksi Harga / Upgrade Susulan (Tanpa Full Cancel — tidak menyentuh SRT).
     * Dipanggil setelah Approval `WARRANTY_REPLACEMENT_PRICE_CORRECTION` disetujui.
     *
     * @param array $paymentRows Format: [['bank_no' => '110101', 'amount' => 500000], ...] (wajib jika newPrice > originalPrice)
     */
    public function correctReplacementPrice(
        WarrantyClaim $claim,
        float $newPrice,
        array $paymentRows,
        string $reason,
        int $actorId,
        ?int $approvedById = null,
        ?int $approvalRequestId = null
    ): WarrantyReplacementResetLog {
        $claim->load(['warranty.policy.businessUnit', 'warranty.orderItem.order', 'replacement', 'claimedBy.branch', 'claimedBy.warehouse']);

        $guard = $this->validateCanModifyReplacement($claim, true, $approvalRequestId);
        if (!$guard['ok']) {
            throw new Exception($guard['message']);
        }

        if ($newPrice < 0) {
            throw new Exception('Harga baru tidak boleh kurang dari Rp 0.');
        }

        $orders = $this->findActiveReplacementOrders($claim);
        /** @var Order|null $retOrder */
        $retOrder = $orders['ret_order'];
        /** @var Order|null $wrOrder */
        $wrOrder = $orders['wr_order'];

        if (!$wrOrder) {
            throw new Exception("Order pengganti (WR-{$claim->claim_number}) tidak ditemukan. Gunakan fitur Batal / Reset penuh.");
        }

        $financeCtx = $this->detectFinanceContext($claim, true);
        $dbSource = $financeCtx['business_unit_code'];
        $originalInvoiceNo = $financeCtx['original_invoice_no'];
        $customerNo = $financeCtx['accurate_customer_no'];

        if (!$originalInvoiceNo) {
            throw new Exception('Nomor Faktur Penjualan Asli (SI Lama) di Accurate tidak ditemukan.');
        }

        $originalPrice = (float) ($retOrder ? abs((float) $retOrder->grand_total) : $financeCtx['original_order_total']);
        $previousPrice = (float) $wrOrder->grand_total;
        $previousDiff = $previousPrice - $originalPrice;
        $newDiff = $newPrice - $originalPrice;

        if (abs($newPrice - $previousPrice) < 0.01) {
            throw new Exception('Harga baru sama persis dengan harga yang sudah tercatat saat ini.');
        }

        // Validasi pembayaran jika hasil koreksi adalah Upgrade (newDiff > 0)
        $validPayments = [];
        if ($newDiff > 0) {
            $sumPay = 0.0;
            foreach ($paymentRows as $row) {
                $bNo = trim((string) ($row['bank_no'] ?? ''));
                $amt = (float) ($row['amount'] ?? 0);
                if ($bNo !== '' && $amt > 0) {
                    $validPayments[] = ['bank_no' => $bNo, 'amount' => $amt];
                    $sumPay += $amt;
                }
            }
            if (empty($validPayments)) {
                throw new Exception('Untuk koreksi Upgrade (tambah bayar), akun Kas/Bank penerimaan wajib diisi.');
            }
            if (abs($sumPay - $newDiff) > 1) {
                throw new Exception(
                    'Total pembayaran selisih (Rp ' . number_format($sumPay, 0, ',', '.') .
                    ') harus sama dengan selisih harga baru (Rp ' . number_format($newDiff, 0, ',', '.') . ').'
                );
            }
        }

        // Resolusi item pengganti, IMEI, cabang, gudang, proyek, salesman
        $wrItem = $wrOrder->items->first();
        $replacementImei = $wrItem?->serial_number ?: $claim->replacement?->new_imei ?: $claim->warranty?->serial_number;
        $targetItemNo = $claim->replacement_item_no;
        if (!$targetItemNo && $replacementImei) {
            $snRec = ProductSerialNumber::with('productAccurate')->where('serial_number', $replacementImei)->first();
            $targetItemNo = $snRec?->item_no ?: $snRec?->productAccurate?->item_no;
        }
        if (!$targetItemNo && $wrItem?->variant && isset($wrItem->variant->item_no)) {
            $targetItemNo = $wrItem->variant->item_no;
        }
        if (!$targetItemNo) {
            throw new Exception('SKU / Item No unit pengganti tidak ditemukan untuk membuat ulang Sales Invoice Accurate.');
        }

        $businessUnit = $claim->warranty?->policy?->businessUnit;
        $businessUnitId = $businessUnit?->id ?? $wrOrder->business_unit_id ?? 1;
        $isTaxable = (bool) ($businessUnit?->is_taxable ?? false);
        $actionUser = $claim->claimedBy ?? Auth::user();

        $rawBranchName = $wrOrder->shipping_address_snapshot['store']
            ?? $actionUser?->branch?->name
            ?? 'Cabang Utama';
        $branchName = $businessUnit ? $businessUnit->resolveAccurateBranchName($rawBranchName) : $rawBranchName;
        $warehouseMainName = $actionUser?->warehouse?->name ?? 'Gudang Utama';

        $paProyek = ProductAccurate::where('item_no', $targetItemNo)->value('proyek');
        $projectName = trim(strtoupper((string) ($paProyek ?? '')));
        $projectNo = BusinessUnitProject::getProjectNoByBusinessUnit($businessUnitId, $projectName, $projectName ?: null);

        $salesmanNo = null;
        if ($wrOrder->sales_id) {
            $salesmanNo = Employe::find($wrOrder->sales_id)?->employee_no;
        }

        $transDateFormatted = $wrOrder->order_date
            ? Carbon::parse($wrOrder->order_date)->format('d/m/Y')
            : now()->format('d/m/Y');

        // 1. EKSEKUSI ACCURATE ONLINE (TANPA MENYENTUH SALES RETURN / SRT!)
        $deletedDocs = [];
        $createdDocs = [];

        // 1a. Hapus SR Refund Downgrade lama (jika pernah dicairkan)
        $oldRefundDocs = $wrOrder->accurateDocs->where('doc_type', 'DOWNGRADE_REFUND_RECEIPT')->where('status', 'SUCCESS');
        foreach ($oldRefundDocs as $doc) {
            $this->safeDeleteAccurateDoc('SALES_RECEIPT', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
        }
        if ($oldRefundDocs->isEmpty() && (!empty($claim->downgrade_refund_sr_id) || !empty($claim->downgrade_refund_sr_no))) {
            $this->safeDeleteAccurateDoc('SALES_RECEIPT', $claim->downgrade_refund_sr_id ?: $claim->downgrade_refund_sr_no, $dbSource, $deletedDocs);
        }

        // 1b. Hapus semua SR lama (Offsetting & Split) milik WR
        $oldSrDocs = $wrOrder->accurateDocs
            ->whereIn('doc_type', ['UPGRADE_SPLIT_RECEIPT', 'SALES_RECEIPT'])
            ->where('status', 'SUCCESS')
            ->sortByDesc('id');
        foreach ($oldSrDocs as $doc) {
            $this->safeDeleteAccurateDoc('SALES_RECEIPT', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
        }

        // 1c. Hapus SI_BARU lama agar bisa dibuat ulang dengan harga yang tepat
        $oldSiDocs = $wrOrder->accurateDocs->where('doc_type', 'SALES_INVOICE')->where('status', 'SUCCESS');
        if ($oldSiDocs->isNotEmpty()) {
            foreach ($oldSiDocs as $doc) {
                $this->safeDeleteAccurateDoc('SALES_INVOICE', $doc->accurate_id ?: $doc->doc_number, $dbSource, $deletedDocs);
            }
        } elseif (!empty($wrOrder->accurate_invoice_no)) {
            $this->safeDeleteAccurateDoc('SALES_INVOICE', $wrOrder->accurate_invoice_no, $dbSource, $deletedDocs);
        }

        // 1d. Buat ulang SI_BARU dengan harga baru ($newPrice)
        $itemDetailSI = [
            'itemNo'        => $targetItemNo,
            'quantity'      => 1,
            'unitPrice'     => $newPrice,
            'itemDiscount'  => 0,
            'warehouseName' => $warehouseMainName,
            'detailSerialNumber' => [
                ['serialNumberNo' => $replacementImei, 'quantity' => 1],
            ],
        ];
        if ($projectNo) {
            $itemDetailSI['projectNo'] = $projectNo;
        }
        if ($salesmanNo) {
            $itemDetailSI['salesmanListNumber'] = [(string) $salesmanNo];
        }

        $siPayload = [
            'customerNo'   => $customerNo,
            'transDate'    => $transDateFormatted,
            'branchName'   => $branchName,
            'taxable'      => $isTaxable,
            'inclusiveTax' => $isTaxable,
            'description'  => "Koreksi Harga Penggantian Unit Garansi #{$claim->claim_number} (Faktur Asli: {$originalInvoiceNo}). SN: {$replacementImei}. Alasan: {$reason}",
            'detailItem'   => [$itemDetailSI],
        ];

        $siResp = $this->accurateService->postSalesInvoice($siPayload, $dbSource);
        $newInvoiceId = $siResp['r']['id'] ?? null;
        $newInvoiceNo = $siResp['r']['number'] ?? null;
        if (!$newInvoiceNo) {
            throw new Exception('Gagal membuat ulang Sales Invoice di Accurate saat koreksi harga.');
        }

        $createdDocs[] = [
            'doc_type'    => 'SALES_INVOICE',
            'accurate_id' => $newInvoiceId,
            'doc_number'  => $newInvoiceNo,
            'amount'      => $newPrice,
        ];

        // 1e. Buat ulang Sales Receipt (Offsetting + Split bila Upgrade multi-bank)
        $defaultBank = AccurateGlAccount::where('account_type', 'CASH_BANK')
            ->where('database_source', $dbSource)
            ->first();
        $fallbackBankNo = $defaultBank ? $defaultBank->account_no : '110101';

        $newReceiptsToSave = [];

        if ($newDiff > 0 && count($validPayments) > 1) {
            // Split Payment Upgrade
            $first = $validPayments[0];
            $sr1Payload = [
                'customerNo'   => $customerNo,
                'bankNo'       => $first['bank_no'],
                'transDate'    => now()->format('d/m/Y'),
                'branchName'   => $branchName,
                'chequeAmount' => $first['amount'],
                'useCredit'    => false,
                'description'  => "Koreksi Pelunasan Ganti Unit (Split 1/" . count($validPayments) . "). Faktur Baru: {$newInvoiceNo}. Potong Faktur Lama: {$originalInvoiceNo}",
                'detailInvoice' => [
                    ['invoiceNo' => $originalInvoiceNo, 'paymentAmount' => -$originalPrice],
                    ['invoiceNo' => $newInvoiceNo, 'paymentAmount' => $originalPrice + $first['amount']],
                ],
            ];
            $sr1Resp = $this->accurateService->postSalesReceipt($sr1Payload, $dbSource);
            $newReceiptsToSave[] = [
                'doc_type'    => 'SALES_RECEIPT',
                'accurate_id' => $sr1Resp['r']['id'] ?? null,
                'doc_number'  => $sr1Resp['r']['number'] ?? null,
                'bank_no'     => $first['bank_no'],
                'amount'      => $first['amount'],
            ];

            for ($i = 1; $i < count($validPayments); $i++) {
                $row = $validPayments[$i];
                $srSplitPayload = [
                    'customerNo'   => $customerNo,
                    'bankNo'       => $row['bank_no'],
                    'transDate'    => now()->format('d/m/Y'),
                    'branchName'   => $branchName,
                    'chequeAmount' => $row['amount'],
                    'useCredit'    => false,
                    'description'  => "Koreksi Pelunasan Ganti Unit (Split " . ($i + 1) . "/" . count($validPayments) . "). Faktur Baru: {$newInvoiceNo}",
                    'detailInvoice' => [
                        ['invoiceNo' => $newInvoiceNo, 'paymentAmount' => $row['amount']],
                    ],
                ];
                $srSplitResp = $this->accurateService->postSalesReceipt($srSplitPayload, $dbSource);
                $newReceiptsToSave[] = [
                    'doc_type'    => 'UPGRADE_SPLIT_RECEIPT',
                    'accurate_id' => $srSplitResp['r']['id'] ?? null,
                    'doc_number'  => $srSplitResp['r']['number'] ?? null,
                    'bank_no'     => $row['bank_no'],
                    'amount'      => $row['amount'],
                ];
            }
        } else {
            $chosenBank = ($newDiff > 0 && !empty($validPayments)) ? $validPayments[0]['bank_no'] : $fallbackBankNo;
            if ($newDiff < 0) {
                $oldDeduction = -$newPrice;
                $actualCheque = 0;
                $suffix = " (Sisa overpayment Rp " . number_format(abs($newDiff), 0, ',', '.') . " tertinggal di faktur lama untuk refund Finance)";
            } else {
                $oldDeduction = -$originalPrice;
                $actualCheque = $newDiff;
                $suffix = "";
            }

            $srPayload = [
                'customerNo'   => $customerNo,
                'bankNo'       => $chosenBank,
                'transDate'    => now()->format('d/m/Y'),
                'branchName'   => $branchName,
                'chequeAmount' => $actualCheque,
                'useCredit'    => false,
                'description'  => "Koreksi Pelunasan Ganti Unit. Faktur Baru: {$newInvoiceNo}. Potong Faktur Lama: {$originalInvoiceNo}{$suffix}",
                'detailInvoice' => [
                    ['invoiceNo' => $originalInvoiceNo, 'paymentAmount' => $oldDeduction],
                    ['invoiceNo' => $newInvoiceNo, 'paymentAmount' => $newPrice],
                ],
            ];
            $srResp = $this->accurateService->postSalesReceipt($srPayload, $dbSource);
            $newReceiptsToSave[] = [
                'doc_type'    => 'SALES_RECEIPT',
                'accurate_id' => $srResp['r']['id'] ?? null,
                'doc_number'  => $srResp['r']['number'] ?? null,
                'bank_no'     => $chosenBank,
                'amount'      => $actualCheque,
            ];
        }

        foreach ($newReceiptsToSave as $r) {
            $createdDocs[] = $r;
        }

        $previousStatus = $claim->status;
        $previousResType = $claim->resolution_type;

        // 2. SINKRONISASI DB LOKAL ATOMIK
        return DB::transaction(function () use (
            $claim,
            $wrOrder,
            $wrItem,
            $newInvoiceId,
            $newInvoiceNo,
            $newReceiptsToSave,
            $newPrice,
            $previousPrice,
            $previousDiff,
            $newDiff,
            $previousStatus,
            $previousResType,
            $replacementImei,
            $targetItemNo,
            $financeCtx,
            $deletedDocs,
            $createdDocs,
            $reason,
            $actorId,
            $approvedById,
            $approvalRequestId
        ) {
            // Tandai AccurateDoc lama pada WR sebagai REPLACED
            OrderAccurateDoc::where('order_id', $wrOrder->id)
                ->whereIn('doc_type', ['SALES_INVOICE', 'SALES_RECEIPT', 'UPGRADE_SPLIT_RECEIPT', 'DOWNGRADE_REFUND_RECEIPT'])
                ->where('status', 'SUCCESS')
                ->update(['status' => 'REPLACED']);

            // Simpan AccurateDoc baru
            OrderAccurateDoc::create([
                'order_id'    => $wrOrder->id,
                'doc_type'    => 'SALES_INVOICE',
                'accurate_id' => $newInvoiceId,
                'doc_number'  => $newInvoiceNo,
                'status'      => 'SUCCESS',
            ]);
            foreach ($newReceiptsToSave as $rec) {
                if (!empty($rec['doc_number']) || !empty($rec['accurate_id'])) {
                    OrderAccurateDoc::create([
                        'order_id'    => $wrOrder->id,
                        'doc_type'    => $rec['doc_type'],
                        'accurate_id' => $rec['accurate_id'],
                        'doc_number'  => $rec['doc_number'] ?? ('SR-' . $wrOrder->id),
                        'status'      => 'SUCCESS',
                    ]);
                }
            }

            // Update Order WR & OrderItem
            $wrOrder->update([
                'accurate_invoice_no' => $newInvoiceNo,
                'total_amount'        => $newPrice,
                'grand_total'         => $newPrice,
                'notes'               => trim(($wrOrder->notes ?? '') . "\n[KOREKSI HARGA " . now()->format('d/m/Y H:i') . "] Rp " . number_format($previousPrice, 0, ',', '.') . " -> Rp " . number_format($newPrice, 0, ',', '.') . " ({$reason})"),
            ]);

            if ($wrItem) {
                $wrItem->update([
                    'price_at_checkout' => $newPrice,
                    'subtotal'          => $newPrice,
                ]);
            }

            // Tentukan status & tipe baru pada WarrantyClaim
            $newStatus = $newDiff < 0 ? 'waiting_refund' : 'completed';
            $newResType = (abs($newDiff) < 0.01 && $previousResType === 'replacement_same')
                ? 'replacement_same'
                : 'replacement_different';
            $newReasonLog = $newDiff > 0
                ? 'replacement_upgrade'
                : ($newDiff < 0 ? 'replacement_downgrade' : 'replacement_same');

            $claim->update([
                'status'                 => $newStatus,
                'resolution_type'        => $newResType,
                'refund_amount'          => abs($newDiff) > 0 ? abs($newDiff) : null,
                'resolved_at'            => $newStatus === 'completed' ? now() : null,
                'downgrade_refund_sr_no' => null,
                'downgrade_refund_sr_id' => null,
                'resolution_notes'       => trim(($claim->resolution_notes ?? '') . "\n[KOREKSI HARGA " . now()->format('d/m/Y H:i') . "] Rp " . number_format($previousPrice, 0, ',', '.') . " -> Rp " . number_format($newPrice, 0, ',', '.') . " (Selisih: " . ($newDiff >= 0 ? '+' : '-') . "Rp " . number_format(abs($newDiff), 0, ',', '.') . ") | Alasan: {$reason}"),
            ]);

            WarrantySerialLog::where('warranty_claim_id', $claim->id)
                ->update(['reason' => $newReasonLog]);

            return WarrantyReplacementResetLog::create([
                'warranty_claim_id'              => $claim->id,
                'action_type'                    => 'CORRECTION_PRICE',
                'actor_id'                       => $actorId,
                'approved_by'                    => $approvedById,
                'approval_request_id'            => $approvalRequestId,
                'reason'                         => $reason,
                'previous_status'                => $previousStatus,
                'new_status'                     => $newStatus,
                'previous_resolution_type'       => $previousResType,
                'new_resolution_type'            => $newResType,
                'old_imei'                       => $claim->serial_number,
                'previous_replacement_imei'      => $replacementImei,
                'previous_item_no'               => $targetItemNo,
                'previous_price'                 => $previousPrice,
                'new_price'                      => $newPrice,
                'previous_diff'                  => $previousDiff,
                'new_diff'                       => $newDiff,
                'is_finance_order'               => $financeCtx['is_finance'],
                'finance_customer_no'            => $financeCtx['finance_customer_no'],
                'deleted_accurate_docs_snapshot' => $deletedDocs,
                'created_accurate_docs_snapshot' => $createdDocs,
            ]);
        }, 3);
    }
}
