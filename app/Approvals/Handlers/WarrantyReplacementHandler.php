<?php

namespace App\Approvals\Handlers;

use App\Approvals\Contracts\ApprovalHandlerInterface;
use App\Models\ApprovalRequest;
use App\Models\Employe;
use App\Models\Order;
use App\Models\OrderAccurateDoc;
use App\Models\OrderItem;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\ProductVariant;
use App\Models\SecondProductVariant;
use App\Models\WarrantyClaim;
use App\Models\WarrantyReplacement;
use App\Models\WarrantySerialLog;
use App\Services\AccurateService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WarrantyReplacementHandler implements ApprovalHandlerInterface
{
    public function handleApproved(ApprovalRequest $request, array $params = []): void
    {
        $claim = $request->approvable;
        if (!$claim) {
            throw new Exception("Warranty Claim not found for approval #{$request->id}.");
        }

        // Memastikan relasi dimuat
        $claim->load(['warranty.orderItem.order', 'warranty.orderItem.variant']);

        $payload = $request->payload ?? [];
        $replacement_imei = $payload['replacement_imei'] ?? null;
        $replacement_type = $payload['replacement_type'] ?? 'same';
        $replacement_item_no = $payload['replacement_item_no'] ?? null;
        $replacement_price = $payload['replacement_price'] ?? 0;
        $bank_no = $payload['bank_no'] ?? null;
        $original_price = $payload['original_price'] ?? 0;
        $selected_sales_id = $payload['selected_sales_id'] ?? null;
        $manual_note = $payload['manual_note'] ?? null;
        $resolution_notes = $payload['resolution_notes'] ?? null;
        $replacement_product_name = $payload['replacement_product_name'] ?? null;

        $business_unit_id = $request->business_unit_id ?? ($payload['business_unit_id'] ?? 1);
        $branch_id = $request->branch_id ?? ($payload['branch_id'] ?? null);
        $branch_name = $payload['branch_name'] ?? 'Toko';

        $originalPrice = (float) $original_price;
        $newItemNo = $replacement_type === 'different' ? $replacement_item_no : null;
        // Izinkan perubahan harga (Upgrade/Downgrade) meskipun SKU sama (misal HP bekas beda kondisi/grade)
        $hasExplicitReplacementPrice = array_key_exists('replacement_price', $payload) && $payload['replacement_price'] !== null && $payload['replacement_price'] !== '';
        $newPrice = $hasExplicitReplacementPrice ? (float) $replacement_price : $originalPrice;
        $priceDifference = $newPrice - $originalPrice;
        $upgradePayments = is_array($payload['upgrade_payments'] ?? null) ? $payload['upgrade_payments'] : [];

        $originalPriceForAccurate = $originalPrice > 0 ? $originalPrice : ($claim->warranty?->orderItem?->price_at_checkout ?? 0);

        $salesmanNo = null;
        if ($selected_sales_id) {
            $salesmanNo = Employe::find($selected_sales_id)?->employee_no;
        }

        // 1. Eksekusi ke Accurate API terlebih dahulu di LUAR transaksi database
        // Mencegah MySQL Deadlock akibat menahan row lock selama request HTTP ke Accurate
        $accurateService = app(AccurateService::class);
        $accurateResult = $accurateService->processWarrantyReplacement(
            $claim,
            $replacement_imei,
            $newItemNo,
            $newPrice,
            $priceDifference,
            $replacement_type,
            $bank_no,
            $originalPriceForAccurate,
            $salesmanNo,
            $branch_name,
            $upgradePayments
        );

        $newVariant = null;
        if ($replacement_type === 'different') {
            // 1. Prioritas Utama: Cari di ProductAccurate berdasarkan item_no
            if ($newItemNo) {
                $newVariant = ProductAccurate::where('item_no', $newItemNo)
                    ->when($business_unit_id, function ($q) use ($business_unit_id) {
                        $q->where('business_unit_id', $business_unit_id);
                    })
                    ->first() ?? ProductAccurate::where('item_no', $newItemNo)->first();
            }

            // 2. Prioritas Kedua: Resolusi dari nomor seri pengganti (ProductSerialNumber)
            if (!$newVariant && $replacement_imei) {
                $psn = ProductSerialNumber::where('serial_number', $replacement_imei)->first();
                if ($psn) {
                    if ($psn->product_accurate_id) {
                        $newVariant = ProductAccurate::find($psn->product_accurate_id);
                    } elseif ($psn->item_no) {
                        $newVariant = ProductAccurate::where('item_no', $psn->item_no)
                            ->when($business_unit_id, function ($q) use ($business_unit_id) {
                                $q->where('business_unit_id', $business_unit_id);
                            })->first() ?? ProductAccurate::where('item_no', $psn->item_no)->first();
                    }
                }
            }

            // 3. Fallback: Cari di katalog lama ProductVariant atau SecondProductVariant
            if (!$newVariant && $newItemNo) {
                $newVariant = ProductVariant::whereHas('accurateData', function ($q) use ($newItemNo) {
                    $q->where('item_no', $newItemNo);
                })->first() ?? SecondProductVariant::whereHas('accurateData', function ($q) use ($newItemNo) {
                    $q->where('item_no', $newItemNo);
                })->first();
            }
        } elseif ($replacement_type === 'same' && $replacement_imei) {
            // Untuk tipe same, jika IMEI pengganti terdaftar dengan ProductAccurate spesifik, gunakan untuk validitas varian
            $psn = ProductSerialNumber::where('serial_number', $replacement_imei)->first();
            if ($psn) {
                if ($psn->product_accurate_id) {
                    $newVariant = ProductAccurate::find($psn->product_accurate_id);
                } elseif ($psn->item_no) {
                    $newVariant = ProductAccurate::where('item_no', $psn->item_no)
                        ->when($business_unit_id, function ($q) use ($business_unit_id) {
                            $q->where('business_unit_id', $business_unit_id);
                        })->first() ?? ProductAccurate::where('item_no', $psn->item_no)->first();
                }
            }
        }

        $userId = $claim->customer_user_id
            ?? $claim->warranty?->customer_user_id
            ?? $claim->warranty?->orderItem?->order?->user_id
            ?? $request->requested_by
            ?? 1;

        // 2. Simpan seluruh perubahan lokal dalam transaksi cepat dengan mekanisme retry jika terjadi lock
        try {
            DB::transaction(function () use (
                $claim,
                $request,
                $replacement_imei,
                $replacement_type,
                $newItemNo,
                $newPrice,
                $priceDifference,
                $manual_note,
                $resolution_notes,
                $replacement_product_name,
                $business_unit_id,
                $branch_id,
                $branch_name,
                $selected_sales_id,
                $originalPriceForAccurate,
                $accurateResult,
                $newVariant,
                $userId
            ) {
                if ($priceDifference < 0) {
                    $claim->status = 'waiting_refund';
                    $claim->refund_amount = abs($priceDifference);
                } elseif ($priceDifference > 0) {
                    $claim->status = 'waiting_payment';
                    $claim->refund_amount = abs($priceDifference);
                } else {
                    $claim->status = 'completed';
                    $claim->refund_amount = null;
                }

                if ($claim->status === 'completed') {
                    $claim->resolved_at = Carbon::now();
                }
                $claim->resolution = 'replaced';
                $claim->resolution_type = ($replacement_type === 'same' && abs($priceDifference) < 0.01) ? 'replacement_same' : 'replacement_different';
                $claim->replacement_item_no = $newItemNo ?: ($payload['replacement_item_no'] ?? null);
                $claim->replacement_product_name = $replacement_product_name;
                $noteType = abs($priceDifference) < 0.01 && $replacement_type === 'same'
                    ? 'Ganti Unit'
                    : ($priceDifference > 0 ? 'Upgrade Unit' : ($priceDifference < 0 ? 'Downgrade Unit' : 'Ganti Unit Beda Tipe'));

                // Simpan snapshot garansi sebelum diubah agar rollback 100% akurat (termasuk retur beruntun)
                $warranty = $claim->warranty;
                $claim->previous_warranty_order_item_id = $warranty->order_item_id;
                $claim->previous_warranty_activated_at = $warranty->activated_at;
                $claim->previous_warranty_expires_at = $warranty->expires_at;

                $finalNotes = "{$noteType} ke IMEI: {$replacement_imei}" .
                    ($newItemNo ? " (Barang Baru: {$replacement_product_name})" : "");

                if (!empty($manual_note)) {
                    $finalNotes .= "\nCatatan Tambahan: {$manual_note}";
                }

                $claim->resolution_notes = $finalNotes . " | {$resolution_notes}";
                $claim->approved_by = Auth::id() ?? $request->requested_by;
                $claim->save();

                $oldSn = $warranty->serial_number;

                if (!$warranty->original_serial_number) {
                    $warranty->original_serial_number = $oldSn;
                }

                $reason = $priceDifference > 0
                    ? 'replacement_upgrade'
                    : ($priceDifference < 0 ? 'replacement_downgrade' : ($replacement_type === 'same' ? 'replacement_same' : 'replacement_different'));

                WarrantySerialLog::create([
                    'warranty_id' => $warranty->id,
                    'warranty_claim_id' => $claim->id,
                    'old_serial_number' => $oldSn,
                    'new_serial_number' => $replacement_imei,
                    'reason' => $reason,
                    'changed_by' => $request->requested_by,
                    'notes' => $finalNotes,
                ]);

                WarrantyReplacement::create([
                    'warranty_claim_id' => $claim->id,
                    'old_imei' => $oldSn,
                    'new_imei' => $replacement_imei,
                    'processed_by' => $request->requested_by,
                    'system_notes' => $finalNotes,
                ]);

                $warranty->serial_number = $replacement_imei;
                $warranty->claims_used = ($warranty->claims_used ?? 0) + 1;
                $warranty->replacement_count = ($warranty->replacement_count ?? 0) + 1;
                $warranty->device_inspection_id = null;
                $warranty->status = 'active';

                $policy = $warranty->policy;
                if ($policy && $policy->replacement_type === 'reset') {
                    $warranty->activated_at = Carbon::now();
                    $warranty->expires_at = Carbon::now()->addDays($policy->duration_days);
                }
                $warranty->save();

                // Rekaman Order Retur (Minus) — collision-safe jika pernah di-rollback sebelumnya
                $retInvoiceNo = $accurateResult['sales_return']['number'] ?? null;
                $baseRetNumber = 'RET-' . $claim->claim_number;
                $retOrderNumber = $baseRetNumber;
                $revIdx = 2;
                while (Order::where('order_number', $retOrderNumber)->exists()) {
                    $retOrderNumber = $baseRetNumber . '-R' . $revIdx;
                    $revIdx++;
                }

                $retOrder = Order::create([
                    'business_unit_id' => $claim->warranty->policy?->business_unit_id ?? $business_unit_id,
                    'user_id' => $userId,
                    'order_number' => $retOrderNumber,
                    'accurate_invoice_no' => $retInvoiceNo,
                    'order_date' => Carbon::now()->format('Y-m-d'),
                    'total_amount' => -$originalPriceForAccurate,
                    'shipping_cost' => 0,
                    'discount_amount' => 0,
                    'mdr_percentage' => 0,
                    'mdr_amount' => 0,
                    'grand_total' => -$originalPriceForAccurate,
                    'order_status' => 'COMPLETED',
                    'order_channel' => 'POS',
                    'handled_by' => $request->requested_by,
                    'sales_id' => $claim->warranty->orderItem?->order?->sales_id ?? $request->requested_by,
                    'shipping_address_snapshot' => ['type' => 'POS', 'store' => $branch_name, 'is_warranty_return' => true],
                    'notes' => "Pengembalian Unit Retur Garansi #{$claim->claim_number}. IMEI Lama: {$oldSn}",
                    'branch_id' => $branch_id,
                ]);

                $origItem = $claim->warranty->orderItem;
                $origVariant = $origItem?->variant;
                if (!$origVariant && $oldSn) {
                    $oldPsn = ProductSerialNumber::with('productAccurate')->where('serial_number', $oldSn)->first();
                    $origVariant = $oldPsn?->productAccurate
                        ?? ($oldPsn?->item_no ? ProductAccurate::where('item_no', $oldPsn->item_no)->where('business_unit_id', $retOrder->business_unit_id)->first() : null)
                        ?? ($oldPsn?->item_no ? ProductAccurate::where('item_no', $oldPsn->item_no)->first() : null);
                }
                if (!$origVariant) {
                    $origVariant = ProductAccurate::where('business_unit_id', $retOrder->business_unit_id)->first()
                        ?? ProductAccurate::first();
                }

                $oldUnitHpp = (float) ($origItem?->unit_hpp ?? 0);
                $oldVendorName = $origItem ? ($origItem->getRawOriginal('vendor_name') ?: null) : null;
                if ($oldVendorName === 'Vendor tidak ditemukan') {
                    $oldVendorName = null;
                }

                if ($oldUnitHpp <= 0 || empty($oldVendorName)) {
                    $hppData = \App\Services\OrderHppResolverService::resolve(
                        $origVariant,
                        $oldSn ? [$oldSn] : [],
                        $retOrder->business_unit_id,
                        -1,
                        true
                    );
                    if ($oldUnitHpp <= 0) {
                        $oldUnitHpp = (float) ($hppData['unit_hpp'] ?? 0);
                    }
                    if (empty($oldVendorName) && !empty($hppData['vendor_name'])) {
                        $oldVendorName = $hppData['vendor_name'];
                    }
                }
                $oldTotalHpp = -abs($oldUnitHpp);

                $retVariantType = $origItem?->product_variant_type ?? ($origVariant ? get_class($origVariant) : ProductAccurate::class);
                $retVariantId = $origItem?->product_variant_id ?? ($origVariant?->id ?? 1);
                $retProductName = $origItem?->product_name ?? ($origVariant?->name ?? "Retur Unit Garansi ({$oldSn})");

                OrderItem::create([
                    'order_id' => $retOrder->id,
                    'product_variant_type' => $retVariantType,
                    'product_variant_id' => $retVariantId,
                    'product_name' => $retProductName,
                    'serial_number' => $oldSn,
                    'qty' => -1,
                    'price_at_checkout' => $originalPriceForAccurate,
                    'unit_hpp' => $oldUnitHpp,
                    'total_hpp' => $oldTotalHpp,
                    'vendor_name' => $oldVendorName,
                    'discount_amount' => 0,
                    'promo_discount_amount' => 0,
                    'subtotal' => -$originalPriceForAccurate,
                ]);

                // Rekaman Order Pengganti (WR-XXX) — collision-safe jika pernah di-rollback sebelumnya
                $newInvoiceNo = $accurateResult['sales_invoice']['number'] ?? null;
                $baseWrNumber = 'WR-' . $claim->claim_number;
                $newOrderNumber = $baseWrNumber;
                $wrRevIdx = 2;
                while (Order::where('order_number', $newOrderNumber)->exists()) {
                    $newOrderNumber = $baseWrNumber . '-R' . $wrRevIdx;
                    $wrRevIdx++;
                }

                $order = Order::create([
                    'business_unit_id' => $claim->warranty->policy?->business_unit_id ?? $business_unit_id,
                    'user_id' => $userId,
                    'order_number' => $newOrderNumber,
                    'accurate_invoice_no' => $newInvoiceNo,
                    'order_date' => Carbon::now()->format('Y-m-d'),
                    'total_amount' => $newPrice,
                    'shipping_cost' => 0,
                    'discount_amount' => 0,
                    'mdr_percentage' => 0,
                    'mdr_amount' => 0,
                    'grand_total' => $newPrice,
                    'order_status' => 'COMPLETED',
                    'order_channel' => 'POS',
                    'handled_by' => $request->requested_by,
                    'sales_id' => $selected_sales_id ?? ($claim->warranty->orderItem?->order?->sales_id ?? $request->requested_by),
                    'shipping_address_snapshot' => ['type' => 'POS', 'store' => $branch_name, 'is_warranty_replacement' => true],
                    'notes' => "Ganti Unit Klaim Garansi #{$claim->claim_number}. Pengganti untuk IMEI: {$oldSn}",
                    'branch_id' => $branch_id,
                ]);

                if (isset($accurateResult['sales_return']) && !empty($accurateResult['sales_return']['id'])) {
                    OrderAccurateDoc::create([
                        'order_id' => $retOrder->id,
                        'doc_type' => 'SALES_RETURN',
                        'accurate_id' => $accurateResult['sales_return']['id'],
                        'doc_number' => $accurateResult['sales_return']['number'],
                        'status' => 'SUCCESS',
                    ]);
                }
                if (isset($accurateResult['sales_invoice']) && !empty($accurateResult['sales_invoice']['id'])) {
                    OrderAccurateDoc::create([
                        'order_id' => $order->id,
                        'doc_type' => 'SALES_INVOICE',
                        'accurate_id' => $accurateResult['sales_invoice']['id'],
                        'doc_number' => $accurateResult['sales_invoice']['number'],
                        'status' => 'SUCCESS',
                    ]);
                }
                if (isset($accurateResult['sales_receipt']) && !empty($accurateResult['sales_receipt']['id'])) {
                    OrderAccurateDoc::create([
                        'order_id' => $order->id,
                        'doc_type' => 'SALES_RECEIPT',
                        'accurate_id' => $accurateResult['sales_receipt']['id'],
                        'doc_number' => $accurateResult['sales_receipt']['number'],
                        'status' => 'SUCCESS',
                    ]);
                }
                if (!empty($accurateResult['split_sales_receipts']) && is_array($accurateResult['split_sales_receipts'])) {
                    foreach ($accurateResult['split_sales_receipts'] as $spSr) {
                        if (!empty($spSr['id']) || !empty($spSr['number'])) {
                            OrderAccurateDoc::create([
                                'order_id' => $order->id,
                                'doc_type' => 'UPGRADE_SPLIT_RECEIPT',
                                'accurate_id' => $spSr['id'] ?? null,
                                'doc_number' => $spSr['number'] ?? ('SR-SPLIT-' . $order->id),
                                'status' => 'SUCCESS',
                            ]);
                        }
                    }
                }

                $targetVariant = $newVariant ?? $claim->warranty->orderItem?->variant;
                $variantType = $targetVariant ? get_class($targetVariant) : ($claim->warranty->orderItem?->product_variant_type ?? ProductAccurate::class);
                $variantId = $targetVariant?->id ?? $claim->warranty->orderItem?->product_variant_id;
                $productName = ($replacement_type === 'different' && $replacement_product_name)
                    ? $replacement_product_name
                    : ($targetVariant?->name ?? $claim->warranty->orderItem?->product_name ?? 'Unit Pengganti Garansi');

                $repVariant = $targetVariant ?? $claim->warranty->orderItem?->variant;
                $repHpp = \App\Services\OrderHppResolverService::resolve(
                    $repVariant,
                    $replacement_imei ? [$replacement_imei] : [],
                    $order->business_unit_id,
                    1,
                    false
                );

                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_variant_type' => $variantType,
                    'product_variant_id' => $variantId,
                    'product_name' => $productName,
                    'serial_number' => $replacement_imei,
                    'qty' => 1,
                    'price_at_checkout' => $newPrice,
                    'unit_hpp' => $repHpp['unit_hpp'],
                    'total_hpp' => $repHpp['total_hpp'],
                    'vendor_name' => $repHpp['vendor_name'] ?? null,
                    'discount_amount' => 0,
                    'promo_discount_amount' => 0,
                    'subtotal' => $newPrice,
                ]);

                // Update status serial number menjadi Sold
                \App\Models\ProductSerialNumber::where('serial_number', $replacement_imei)->update(['status' => 'Sold']);

                $warranty->order_item_id = $orderItem->id;
                $warranty->save();
            }, 3);
        } catch (Exception $e) {
            Log::critical("CRITICAL: Failed to execute WARRANTY_REPLACEMENT approval #{$request->id} in local DB after Accurate succeeded: " . $e->getMessage(), [
                'accurate_result' => $accurateResult,
                'claim_id' => $claim->id,
            ]);
            throw $e;
        }
    }

    public function handleRejected(ApprovalRequest $request, array $params = []): void
    {
        // No specific rollback needed on rejection
    }
}
