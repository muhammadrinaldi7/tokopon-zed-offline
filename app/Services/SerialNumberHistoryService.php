<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\DeviceInspection;
use App\Models\MigrationInvoiceItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemSerialNumber;
use App\Models\OrderResetLog;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\StockAdjustmentItem;
use App\Models\StockOpnameSerial;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WarrantyReplacementResetLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class SerialNumberHistoryService
{
    /**
     * Bangun profil lengkap siklus hidup (lifecycle) untuk 1 Serial Number / IMEI.
     */
    public function build(string $rawSn, ?int $activeBusinessUnitId = null): array
    {
        $sn = trim($rawSn);
        if ($sn === '') {
            return $this->emptyResult($sn);
        }

        // 1. Master ProductSerialNumber (bisa lebih dari 1 jika lintas BU)
        $allProductSns = ProductSerialNumber::with(['vendor', 'warehouse', 'productAccurate', 'businessUnit'])
            ->where('serial_number', $sn)
            ->orderByDesc('id')
            ->get();

        $primaryProductSn = null;
        if ($allProductSns->isNotEmpty()) {
            $primaryProductSn = $activeBusinessUnitId
                ? ($allProductSns->firstWhere('business_unit_id', $activeBusinessUnitId) ?? $allProductSns->first())
                : $allProductSns->first();
        }

        $events = [];
        $fallbackHpp = (float) ($primaryProductSn?->hpp ?? 0);
        $canManageOrders = Route::has('admin.sales-orders.show') && Auth::user()?->can('manage-orders');
        $canManageSellPhones = Route::has('admin.sell-phones.show') && Auth::user()?->can('manage-trade-in');

        // ── A. INBOUND / MASTER SN ────────────────────────────────────────────
        foreach ($allProductSns as $psn) {
            $buName = $psn->businessUnit?->name;
            $events[] = [
                'id'              => 'psn-' . $psn->id,
                'group'           => 'valid',
                'type'            => 'inbound',
                'stock_effect'    => 'in',
                'badge_label'     => 'BARANG MASUK / MASTER SN',
                'theme'           => 'blue',
                'title'           => 'Barang Masuk / Terdaftar',
                'date'            => $psn->created_at ?? now(),
                'actor'           => $psn->vendor?->vendor_name ?: 'Vendor / Inbound',
                'sub_actor'       => 'Gudang: ' . ($psn->warehouse?->name ?? '-'),
                'business_unit'   => $buName,
                'doc_number'      => $psn->item_no ?: null,
                'accurate_no'     => null,
                'payment_badges'  => [],
                'price_label'     => 'Harga Beli (HPP)',
                'price'           => (float) ($psn->hpp ?? 0),
                'discount'        => 0.0,
                'hpp'             => (float) ($psn->hpp ?? 0),
                'profit'          => null,
                'is_strikethrough'=> false,
                'is_cancelled'    => false,
                'is_draft'        => false,
                'cancel_reason'   => null,
                'notes'           => trim(($psn->product_name ?: ($psn->productAccurate?->name ?? '')) . ($psn->proyek ? " • Proyek: {$psn->proyek}" : '')),
                'doc_link'        => null,
                'icon'            => 'inbound',
            ];
        }

        // ── B. PEMBELIAN HP BEKAS / TRADE-IN (SellPhone) ──────────────────────
        $sellPhones = SellPhone::with(['user', 'handledBy', 'branch', 'businessUnit', 'linkedOrder'])
            ->where('imei', $sn)
            ->orderBy('created_at')
            ->get();

        foreach ($sellPhones as $sp) {
            $spStatus = strtoupper((string) $sp->status);
            $isCancelledSp = in_array($spStatus, ['CANCELLED', 'REJECTED'], true);
            $isTradeIn = (bool) $sp->is_trade_in;
            $tradeInSuffix = $isTradeIn
                ? ' (Trade-In' . ($sp->trade_in_type ? ' ' . strtoupper($sp->trade_in_type) : '') . ')'
                : ' (Jual Putus)';

            $notesParts = [];
            if ($sp->phone_brand || $sp->phone_model) {
                $notesParts[] = trim(($sp->phone_brand ?? '') . ' ' . ($sp->phone_model ?? ''));
            }
            if ($sp->linkedOrder) {
                $notesParts[] = 'Terkait Order POS: ' . $sp->linkedOrder->order_number;
            }
            if ($sp->branch) {
                $notesParts[] = 'Cabang: ' . $sp->branch->name;
            }

            $events[] = [
                'id'              => 'sp-' . $sp->id,
                'group'           => $isCancelledSp ? 'cancelled_draft' : 'valid',
                'type'            => $isCancelledSp ? 'cancelled' : 'buyback',
                'stock_effect'    => $isCancelledSp ? 'none' : ($spStatus === 'COMPLETED' ? 'in' : 'none'),
                'badge_label'     => $isCancelledSp ? 'PEMBELIAN DIBATALKAN' : ($isTradeIn ? 'TRADE-IN MASUK' : 'BUYBACK / BELI HP BEKAS') . ' • ' . $spStatus,
                'theme'           => $isCancelledSp ? 'rose' : 'indigo',
                'title'           => ($isCancelledSp ? 'Pembelian HP Dibatalkan' : 'Pembelian HP Bekas' . $tradeInSuffix),
                'date'            => $sp->created_at ?? now(),
                'actor'           => $sp->user?->name ?: 'Pelanggan Penjual',
                'sub_actor'       => 'FL: ' . ($sp->handledBy?->name ?? '-'),
                'business_unit'   => $sp->businessUnit?->name,
                'doc_number'      => '#SPL-' . $sp->id,
                'accurate_no'     => $sp->invoice_number ?: null,
                'payment_badges'  => $isTradeIn ? ['TRADE-IN'] : [],
                'price_label'     => 'Harga Beli (Appraised)',
                'price'           => (float) ($sp->appraised_value ?? 0),
                'discount'        => 0.0,
                'hpp'             => (float) ($sp->appraised_value ?? 0),
                'profit'          => null,
                'is_strikethrough'=> $isCancelledSp,
                'is_cancelled'    => $isCancelledSp,
                'is_draft'        => false,
                'cancel_reason'   => $isCancelledSp ? ($sp->reject_reason ?: 'Dibatalkan') : null,
                'notes'           => implode(' • ', array_filter($notesParts)),
                'doc_link'        => $canManageSellPhones ? route('admin.sell-phones.show', $sp->id) : null,
                'icon'            => $isCancelledSp ? 'cancelled' : 'buyback',
            ];
        }

        // ── C. ORDER PENJUALAN, RETUR, GANTI UNIT, BATAL, & DRAFT ─────────────
        $orderItemIdsFromPivot = OrderItemSerialNumber::where('serial_number', $sn)
            ->pluck('order_item_id')
            ->all();

        $candidateOrderItems = OrderItem::with([
            'order.user',
            'order.handledBy',
            'order.salesBy',
            'order.branch',
            'order.businessUnit',
            'order.payments.paymentMethod',
            'order.accurateDocs',
        ])
            ->where(function ($q) use ($sn, $orderItemIdsFromPivot) {
                $q->where('serial_number', 'like', '%' . $sn . '%');
                if (!empty($orderItemIdsFromPivot)) {
                    $q->orWhereIn('id', $orderItemIdsFromPivot);
                }
            })
            ->get();

        // Filter exact SN match (hindari false positive LIKE misal SN '1234' cocok '12345')
        $matchedOrderItems = $candidateOrderItems->filter(function (OrderItem $item) use ($sn, $orderItemIdsFromPivot) {
            if (in_array($item->id, $orderItemIdsFromPivot, true)) {
                return true;
            }
            return $this->serialStringContainsExact($item->serial_number, $sn);
        })->values();

        // Preload alasan batal dari OrderResetLog & ApprovalRequest
        $cancelledOrderIds = $matchedOrderItems
            ->map(fn($it) => $it->order)
            ->filter(fn($ord) => $ord && in_array(strtoupper((string) $ord->order_status), ['CANCELLED', 'VOID', 'REJECTED'], true))
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        $resetLogsByOrder = collect();
        $cancelApprovalsByOrder = collect();
        if (!empty($cancelledOrderIds)) {
            $resetLogsByOrder = OrderResetLog::with('resetBy')
                ->whereIn('order_id', $cancelledOrderIds)
                ->latest('id')
                ->get()
                ->groupBy('order_id');

            $cancelApprovalsByOrder = ApprovalRequest::with('requestedBy')
                ->where('approvable_type', Order::class)
                ->whereIn('approvable_id', $cancelledOrderIds)
                ->whereIn('request_type', ['ORDER_CANCELLATION', 'cancellation'])
                ->latest('id')
                ->get()
                ->groupBy('approvable_id');
        }

        foreach ($matchedOrderItems as $item) {
            $order = $item->order;
            if (!$order) {
                continue;
            }

            $status = strtoupper((string) ($order->order_status ?? ''));
            $orderNumber = (string) ($order->order_number ?? '');
            $isRetOrder = str_starts_with($orderNumber, 'RET-') || (int) $item->qty < 0 || $status === 'RETURNED';
            $isWrOrder = str_starts_with($orderNumber, 'WR-');
            $isCancelled = in_array($status, ['CANCELLED', 'VOID', 'REJECTED'], true);
            $isDraft = in_array($status, ['DRAFT', 'DRAFT_LOADED'], true);
            $isPendingOrPiutang = in_array($status, ['PIUTANG', 'SALES_ORDER', 'SO_PENDING', 'PENDING', 'UNPAID', 'DP'], true);

            // Tanggal akurat: pakai order_date (fallback created_at) dengan jam dari created_at bila order_date hanya tanggal
            $eventDate = $order->created_at ?? $item->created_at ?? now();
            if ($order->order_date) {
                $parsedOrderDate = Carbon::parse($order->order_date);
                if ($order->created_at && $parsedOrderDate->format('Y-m-d') === $order->created_at->format('Y-m-d')) {
                    $eventDate = $order->created_at;
                } else {
                    $eventDate = $parsedOrderDate->copy()->setTime(
                        $order->created_at ? (int) $order->created_at->format('H') : 12,
                        $order->created_at ? (int) $order->created_at->format('i') : 0
                    );
                }
            }

            // Harga bersih, diskon, HPP, & Margin
            $grossPrice = abs((float) $item->price_at_checkout);
            $itemDiscount = abs((float) ($item->discount_amount ?? 0)) + abs((float) ($item->promo_discount_amount ?? 0));
            $netPrice = max(0.0, $grossPrice - $itemDiscount);
            $itemHpp = abs((float) ($item->unit_hpp ?? 0));
            if ($itemHpp <= 0 && $fallbackHpp > 0) {
                $itemHpp = $fallbackHpp;
            }

            // Payment method badges (highlight FINANCE!)
            $paymentBadges = [];
            foreach ($order->payments as $pay) {
                $pm = $pay->paymentMethod;
                if (!$pm) continue;
                $label = $pm->name;
                if (!empty($pm->accurate_customer_no)) {
                    $label .= ' (FINANCE)';
                }
                $paymentBadges[] = $label;
            }
            $paymentBadges = array_values(array_unique($paymentBadges));

            // Nomor Accurate yang akurat (bukan accurate_so_number!)
            $accNo = $order->accurate_invoice_no
                ?: $order->accurateDocs->whereIn('doc_type', ['SALES_INVOICE', 'SALES_RETURN'])->where('status', 'SUCCESS')->first()?->doc_number
                ?: ($order->accurate_so_number ?: null);

            // Alasan pembatalan (jika CANCELLED)
            $cancelReason = null;
            if ($isCancelled) {
                $rLog = $resetLogsByOrder->get($order->id)?->first();
                $cApp = $cancelApprovalsByOrder->get($order->id)?->first();
                $cancelReason = $rLog?->reason
                    ?: $cApp?->reason
                    ?: ($order->notes ?: 'Transaksi dibatalkan');
            }

            // Tentukan klasifikasi visual
            if ($isCancelled) {
                $type = 'cancelled';
                $group = 'cancelled_draft';
                $stockEffect = 'none';
                $theme = 'rose';
                $badgeLabel = $isWrOrder ? 'GANTI UNIT DIBATALKAN' : ($isRetOrder ? 'RETUR DIBATALKAN' : 'PENJUALAN DIBATALKAN');
                $title = $isWrOrder ? 'Ganti Unit Garansi (Dibatalkan)' : ($isRetOrder ? 'Retur Penjualan (Dibatalkan)' : 'Penjualan Dibatalkan');
                $priceLabel = 'Nominal Batal';
                $profit = null; // JANGAN hitung profit untuk transaksi batal!
                $icon = 'cancelled';
            } elseif ($isDraft) {
                $type = 'draft';
                $group = 'cancelled_draft';
                $stockEffect = 'none';
                $theme = 'slate';
                $badgeLabel = 'DRAFT POS • BELUM TERJUAL';
                $title = 'Draft Penjualan (Belum Checkout)';
                $priceLabel = 'Nominal Draft';
                $profit = null;
                $icon = 'draft';
            } elseif ($isRetOrder) {
                $type = 'return_in';
                $group = 'valid';
                $stockEffect = 'in';
                $theme = 'orange';
                $badgeLabel = 'RETUR PENJUALAN (MASUK KEMBALI)';
                $title = 'Retur Penjualan / Klaim Masuk';
                $priceLabel = 'Nilai Retur';
                $profit = null; // Retur bukan penjualan profit!
                $icon = 'return_in';
            } elseif ($isWrOrder) {
                $type = 'warranty_replacement';
                $group = 'valid';
                $stockEffect = 'out';
                $theme = 'teal';
                $badgeLabel = 'GANTI UNIT GARANSI';
                $title = 'Keluar Sebagai Unit Pengganti Garansi';
                $priceLabel = 'Nilai Unit Pengganti';
                $profit = $itemHpp > 0 ? ($netPrice - $itemHpp) : null;
                $icon = 'swap';
            } elseif ($isPendingOrPiutang) {
                $type = 'sale_pending';
                $group = 'valid';
                $stockEffect = 'out';
                $theme = 'amber';
                $badgeLabel = $status === 'PIUTANG' ? 'PIUTANG (BELUM LUNAS)' : 'SALES ORDER / ' . $status;
                $title = $status === 'PIUTANG' ? 'Penjualan Piutang' : 'Sales Order / Pemesanan';
                $priceLabel = 'Harga Jual Bersih';
                $profit = $itemHpp > 0 ? ($netPrice - $itemHpp) : null;
                $icon = 'pending';
            } else {
                $type = 'sale_completed';
                $group = 'valid';
                $stockEffect = 'out';
                $theme = 'emerald';
                $badgeLabel = 'TERJUAL • LUNAS';
                $title = 'Penjualan Selesai';
                $priceLabel = 'Harga Jual Bersih';
                $profit = $itemHpp > 0 ? ($netPrice - $itemHpp) : null;
                $icon = 'sale';
            }

            $subActorParts = [];
            if ($order->handledBy) $subActorParts[] = 'Kasir: ' . $order->handledBy->name;
            if ($order->salesBy) $subActorParts[] = 'Sales: ' . $order->salesBy->name;
            if ($order->branch) $subActorParts[] = 'Cabang: ' . $order->branch->name;

            $events[] = [
                'id'              => 'ord-' . $order->id . '-item-' . $item->id,
                'group'           => $group,
                'type'            => $type,
                'stock_effect'    => $stockEffect,
                'badge_label'     => $badgeLabel,
                'theme'           => $theme,
                'title'           => $title,
                'date'            => $eventDate,
                'actor'           => $order->user?->name ?: 'Pelanggan Umum',
                'sub_actor'       => implode(' • ', $subActorParts),
                'business_unit'   => $order->businessUnit?->name,
                'doc_number'      => $orderNumber,
                'accurate_no'     => $accNo,
                'payment_badges'  => $paymentBadges,
                'price_label'     => $priceLabel,
                'price'           => $netPrice,
                'discount'        => $itemDiscount,
                'hpp'             => $itemHpp,
                'profit'          => $profit,
                'is_strikethrough'=> $isCancelled || $isDraft,
                'is_cancelled'    => $isCancelled,
                'is_draft'        => $isDraft,
                'cancel_reason'   => $cancelReason,
                'notes'           => $order->notes ?: ($item->product_name ?: ''),
                'doc_link'        => $canManageOrders ? route('admin.sales-orders.show', $order->id) : null,
                'icon'            => $icon,
            ];
        }

        // ── D. PENJUALAN LAMA (MigrationInvoiceItem) ──────────────────────────
        $legacyItems = MigrationInvoiceItem::with('invoice')
            ->where('serial_numbers', 'like', '%' . $sn . '%')
            ->get()
            ->filter(fn($it) => $this->serialStringContainsExact($it->serial_numbers, $sn));

        foreach ($legacyItems as $item) {
            $sellingPrice = (float) $item->unit_price;
            $profit = $fallbackHpp > 0 ? ($sellingPrice - $fallbackHpp) : null;
            $invDate = ($item->invoice && $item->invoice->invoice_date)
                ? Carbon::parse($item->invoice->invoice_date)
                : ($item->created_at ?? now());

            $events[] = [
                'id'              => 'legacy-' . $item->id,
                'group'           => 'valid',
                'type'            => 'sale_legacy',
                'stock_effect'    => 'out',
                'badge_label'     => 'PENJUALAN LAMA (MIGRASI)',
                'theme'           => 'emerald',
                'title'           => 'Penjualan Lama (Invoice Migrasi)',
                'date'            => $invDate,
                'actor'           => $item->invoice?->customer_name ?: 'Pelanggan Lama',
                'sub_actor'       => 'Data Migrasi',
                'business_unit'   => null,
                'doc_number'      => $item->invoice?->invoice_number ?: '-',
                'accurate_no'     => $item->invoice?->invoice_number ?: null,
                'payment_badges'  => ['LEGACY'],
                'price_label'     => 'Harga Jual',
                'price'           => $sellingPrice,
                'discount'        => 0.0,
                'hpp'             => $fallbackHpp,
                'profit'          => $profit,
                'is_strikethrough'=> false,
                'is_cancelled'    => false,
                'is_draft'        => false,
                'cancel_reason'   => null,
                'notes'           => $item->product_name ?? 'Invoice Migrasi Accurate',
                'doc_link'        => null,
                'icon'            => 'sale',
            ];
        }

        // ── E. KLAIM GARANSI & ROLLBACK/KOREKSI GARANSI ───────────────────────
        $warrantyClaims = WarrantyClaim::with(['customer', 'claimedBy', 'replacement'])
            ->where(function ($q) use ($sn) {
                $q->where('serial_number', $sn)
                    ->orWhereHas('replacement', fn($rq) => $rq->where('old_imei', $sn)->orWhere('new_imei', $sn));
            })
            ->orderBy('created_at')
            ->get();

        foreach ($warrantyClaims as $wc) {
            $wcStatus = strtoupper((string) $wc->status);
            $isRejected = $wcStatus === 'REJECTED';
            $events[] = [
                'id'              => 'wc-' . $wc->id,
                'group'           => 'qc_warranty',
                'type'            => 'warranty_claim',
                'stock_effect'    => 'none',
                'badge_label'     => 'KLAIM GARANSI • ' . $wcStatus,
                'theme'           => $isRejected ? 'rose' : 'purple',
                'title'           => 'Klaim Garansi #' . $wc->claim_number,
                'date'            => $wc->claimed_at ?? $wc->created_at ?? now(),
                'actor'           => $wc->customer?->name ?: 'Pelanggan',
                'sub_actor'       => 'Diproses oleh: ' . ($wc->claimedBy?->name ?? '-'),
                'business_unit'   => null,
                'doc_number'      => $wc->claim_number,
                'accurate_no'     => null,
                'payment_badges'  => $wc->resolution ? [strtoupper($wc->resolution)] : [],
                'price_label'     => null,
                'price'           => null,
                'discount'        => 0.0,
                'hpp'             => 0.0,
                'profit'          => null,
                'is_strikethrough'=> $isRejected,
                'is_cancelled'    => $isRejected,
                'is_draft'        => false,
                'cancel_reason'   => $isRejected ? ($wc->resolution_notes ?: 'Klaim ditolak') : null,
                'notes'           => trim(($wc->issue_description ? 'Keluhan: ' . $wc->issue_description : '') . ($wc->resolution_notes ? ' | Catatan: ' . $wc->resolution_notes : '')),
                'doc_link'        => null,
                'icon'            => 'warranty',
            ];
        }

        // Log Rollback & Koreksi Harga Ganti Unit (baru)
        $resetLogs = WarrantyReplacementResetLog::with(['claim', 'actor', 'approver'])
            ->where(function ($q) use ($sn) {
                $q->where('old_imei', $sn)->orWhere('previous_replacement_imei', $sn);
            })
            ->orderBy('created_at')
            ->get();

        foreach ($resetLogs as $rl) {
            $isRollback = $rl->action_type === 'ROLLBACK_REPLACEMENT';
            $events[] = [
                'id'              => 'wrl-' . $rl->id,
                'group'           => $isRollback ? 'cancelled_draft' : 'qc_warranty',
                'type'            => $isRollback ? 'cancelled' : 'warranty_correction',
                'stock_effect'    => 'none',
                'badge_label'     => $isRollback ? 'ROLLBACK GANTI UNIT' : 'KOREKSI HARGA GANTI UNIT',
                'theme'           => $isRollback ? 'rose' : 'indigo',
                'title'           => $isRollback
                    ? 'Pembatalan / Rollback Ganti Unit #' . ($rl->claim?->claim_number ?? $rl->warranty_claim_id)
                    : 'Koreksi Harga Ganti Unit #' . ($rl->claim?->claim_number ?? $rl->warranty_claim_id),
                'date'            => $rl->created_at ?? now(),
                'actor'           => 'Pemohon: ' . ($rl->actor?->name ?? '-'),
                'sub_actor'       => 'Disetujui: ' . ($rl->approver?->name ?? '-'),
                'business_unit'   => null,
                'doc_number'      => $rl->claim?->claim_number,
                'accurate_no'     => null,
                'payment_badges'  => $rl->is_finance_order ? ['FINANCE'] : [],
                'price_label'     => !$isRollback ? 'Harga Koreksi Baru' : null,
                'price'           => !$isRollback ? (float) ($rl->new_price ?? 0) : null,
                'discount'        => 0.0,
                'hpp'             => 0.0,
                'profit'          => null,
                'is_strikethrough'=> false,
                'is_cancelled'    => $isRollback,
                'is_draft'        => false,
                'cancel_reason'   => $rl->reason,
                'notes'           => $rl->reason,
                'doc_link'        => null,
                'icon'            => $isRollback ? 'cancelled' : 'warranty',
            ];
        }

        // ── F. RIWAYAT INSPEKSI QC (DeviceInspection) ─────────────────────────
        $inspections = DeviceInspection::with('inspector')
            ->where('imei', $sn)
            ->orderBy('created_at')
            ->get();

        foreach ($inspections as $qc) {
            $verdict = strtoupper((string) ($qc->verdict ?? 'PASS'));
            $events[] = [
                'id'              => 'qc-' . $qc->id,
                'group'           => 'qc_warranty',
                'type'            => 'qc',
                'stock_effect'    => 'none',
                'badge_label'     => 'INSPEKSI QC • ' . $verdict,
                'theme'           => $verdict === 'FAIL' ? 'rose' : 'purple',
                'title'           => $qc->label ?: 'Inspeksi QC Perangkat',
                'date'            => $qc->inspected_at ?? $qc->created_at ?? now(),
                'actor'           => $qc->inspector?->name ?: 'Tim QC',
                'sub_actor'       => "Hasil: {$qc->passed_count}/{$qc->total_items} OK",
                'business_unit'   => null,
                'doc_number'      => 'QC-' . $qc->id,
                'accurate_no'     => null,
                'payment_badges'  => [$verdict],
                'price_label'     => null,
                'price'           => null,
                'discount'        => 0.0,
                'hpp'             => 0.0,
                'profit'          => null,
                'is_strikethrough'=> false,
                'is_cancelled'    => false,
                'is_draft'        => false,
                'cancel_reason'   => null,
                'notes'           => $qc->inspector_notes ?: 'Pemeriksaan fisik & fungsi perangkat.',
                'doc_link'        => null,
                'icon'            => 'qc',
            ];
        }

        // ── G. STOCK ADJUSTMENT & STOCK OPNAME ────────────────────────────────
        $adjItems = StockAdjustmentItem::with(['adjustment.warehouse', 'adjustment.createdBy'])
            ->where(function ($q) use ($sn) {
                $q->where('serial_numbers', 'like', '%' . $sn . '%')
                    ->orWhere('target_serial_number', $sn)
                    ->orWhere('target_items', 'like', '%' . $sn . '%');
            })
            ->get();

        foreach ($adjItems as $ai) {
            $adj = $ai->adjustment;
            if (!$adj) continue;

            // Pastikan exact match di JSON serial_numbers / target
            $allSnsInAdj = [];
            if (is_array($ai->serial_numbers)) {
                foreach ($ai->serial_numbers as $s) {
                    if (is_string($s)) $allSnsInAdj[] = strtolower(trim($s));
                }
            }
            if (!empty($ai->target_serial_number)) {
                $allSnsInAdj[] = strtolower(trim($ai->target_serial_number));
            }
            if (is_array($ai->target_items)) {
                foreach ($ai->target_items as $ti) {
                    if (!empty($ti['serial_number'])) {
                        $allSnsInAdj[] = strtolower(trim((string) $ti['serial_number']));
                    }
                }
            }
            if (!in_array(strtolower($sn), $allSnsInAdj, true)) {
                continue;
            }

            $adjStatus = strtoupper((string) ($adj->status ?? ''));
            $isCancelledAdj = in_array($adjStatus, ['REJECTED', 'CANCELLED'], true);
            $dir = strtoupper((string) ($ai->adjustment_type ?? 'OUT'));

            $events[] = [
                'id'              => 'adj-' . $ai->id,
                'group'           => $isCancelledAdj ? 'cancelled_draft' : 'warehouse',
                'type'            => $isCancelledAdj ? 'cancelled' : 'stock_adjustment',
                'stock_effect'    => $isCancelledAdj ? 'none' : ($dir === 'IN' ? 'in' : 'out'),
                'badge_label'     => 'STOCK ADJUSTMENT (' . $dir . ') • ' . ($adjStatus ?: 'DONE'),
                'theme'           => $isCancelledAdj ? 'rose' : 'slate',
                'title'           => 'Penyesuaian Stok (' . ($dir === 'IN' ? 'Masuk' : 'Keluar') . ')',
                'date'            => $adj->created_at ?? $ai->created_at ?? now(),
                'actor'           => $adj->createdBy?->name ?: 'Admin Gudang',
                'sub_actor'       => 'Gudang: ' . ($adj->warehouse?->name ?? '-'),
                'business_unit'   => null,
                'doc_number'      => $adj->adjustment_number ?? ('ADJ-' . $adj->id),
                'accurate_no'     => $adj->accurate_adjustment_no ?? null,
                'payment_badges'  => [$dir],
                'price_label'     => $ai->unit_cost > 0 ? 'Nilai Unit' : null,
                'price'           => $ai->unit_cost > 0 ? (float) $ai->unit_cost : null,
                'discount'        => 0.0,
                'hpp'             => (float) ($ai->unit_cost ?? 0),
                'profit'          => null,
                'is_strikethrough'=> $isCancelledAdj,
                'is_cancelled'    => $isCancelledAdj,
                'is_draft'        => false,
                'cancel_reason'   => $isCancelledAdj ? ($adj->notes ?? 'Pengajuan ditolak') : null,
                'notes'           => trim(($ai->item_notes ?: ($adj->notes ?? ''))),
                'doc_link'        => null,
                'icon'            => 'warehouse',
            ];
        }

        $opnameSerials = StockOpnameSerial::with(['stockOpname.warehouse', 'scannedByUser'])
            ->where('serial_number', $sn)
            ->orderByDesc('id')
            ->take(5)
            ->get();

        foreach ($opnameSerials as $os) {
            $opname = $os->stockOpname;
            $events[] = [
                'id'              => 'opname-' . $os->id,
                'group'           => 'warehouse',
                'type'            => 'stock_opname',
                'stock_effect'    => 'none',
                'badge_label'     => 'AUDIT STOCK OPNAME',
                'theme'           => 'slate',
                'title'           => 'Tercatat di Stock Opname ' . ($opname?->opname_number ?? '#' . $os->stock_opname_id),
                'date'            => $os->scanned_at ?? $os->created_at ?? now(),
                'actor'           => $os->scannedByUser?->name ?: 'Tim Opname',
                'sub_actor'       => 'Gudang: ' . ($opname?->warehouse?->name ?? '-'),
                'business_unit'   => null,
                'doc_number'      => $opname?->opname_number,
                'accurate_no'     => null,
                'payment_badges'  => $os->status ? [strtoupper((string) $os->status)] : [],
                'price_label'     => null,
                'price'           => null,
                'discount'        => 0.0,
                'hpp'             => 0.0,
                'profit'          => null,
                'is_strikethrough'=> false,
                'is_cancelled'    => false,
                'is_draft'        => false,
                'cancel_reason'   => null,
                'notes'           => 'Status scan opname: ' . ($os->status ?? 'tercatat'),
                'doc_link'        => null,
                'icon'            => 'warehouse',
            ];
        }

        // Urutkan kronologis ascending dulu untuk analisis siklus & anomali
        usort($events, function ($a, $b) {
            $ta = $a['date'] instanceof Carbon ? $a['date']->timestamp : strtotime((string) $a['date']);
            $tb = $b['date'] instanceof Carbon ? $b['date']->timestamp : strtotime((string) $b['date']);
            return $ta <=> $tb;
        });

        // ── H. STATUS GARANSI AKTIF ───────────────────────────────────────────
        $latestWarranty = Warranty::with(['policy', 'customer'])
            ->where('serial_number', $sn)
            ->orderByDesc('id')
            ->first();

        // ── I. DETEKSI ANOMALI & SUMMARY KPI ──────────────────────────────────
        $validSalesCount = collect($events)->whereIn('type', ['sale_completed', 'sale_pending', 'sale_legacy', 'warranty_replacement'])->count();
        $cancelledCount = collect($events)->where('is_cancelled', true)->count();
        $draftCount = collect($events)->where('is_draft', true)->count();
        $returnsCount = collect($events)->where('type', 'return_in')->count();
        $buybackCount = collect($events)->where('type', 'buyback')->count();
        $qcWarrantyCount = collect($events)->where('group', 'qc_warranty')->count();
        $warehouseCount = collect($events)->where('group', 'warehouse')->count();

        // Ambil peristiwa terakhir yang benar-benar memengaruhi kepemilikan/stok (valid, bukan cancelled/draft)
        $stockMovingEvents = collect($events)
            ->filter(fn($e) => $e['group'] === 'valid' && in_array($e['stock_effect'], ['in', 'out'], true))
            ->values();
        $latestStockEvent = $stockMovingEvents->last();

        $anomalies = [];
        if ($primaryProductSn && $latestStockEvent) {
            $masterStatus = strtolower((string) $primaryProductSn->status);
            if ($latestStockEvent['stock_effect'] === 'out' && $masterStatus === 'available') {
                $anomalies[] = [
                    'severity' => 'danger',
                    'title'    => 'Anomali Status Stok (Tercatat Terjual tapi Master Masih Available)',
                    'message'  => "Transaksi valid terakhir adalah \"{$latestStockEvent['title']}\" ({$latestStockEvent['doc_number']} - {$latestStockEvent['actor']}), namun status di master stok SN masih AVAILABLE.",
                ];
            } elseif ($latestStockEvent['stock_effect'] === 'in' && $masterStatus === 'sold') {
                $anomalies[] = [
                    'severity' => 'warning',
                    'title'    => 'Anomali Status Stok (Tidak Ada Penjualan Aktif tapi Master Masih Sold)',
                    'message'  => "Peristiwa stok valid terakhir adalah \"{$latestStockEvent['title']}\" (barang masuk/tersedia" . ($cancelledCount > 0 ? ", terdapat {$cancelledCount} transaksi dibatalkan" : '') . "), namun status master SN masih SOLD.",
                ];
            }
        }

        return [
            'sn'                 => $sn,
            'product_sn'         => $primaryProductSn,
            'all_product_sns'    => $allProductSns,
            'events'             => $events,
            'latest_stock_event' => $latestStockEvent,
            'latest_warranty'    => $latestWarranty,
            'anomalies'          => $anomalies,
            'summary'            => [
                'total_events'      => count($events),
                'valid_events'      => collect($events)->where('group', 'valid')->count(),
                'valid_sales_count' => $validSalesCount,
                'cancelled_count'   => $cancelledCount,
                'draft_count'       => $draftCount,
                'returns_count'     => $returnsCount,
                'buyback_count'     => $buybackCount,
                'qc_warranty_count' => $qcWarrantyCount,
                'warehouse_count'   => $warehouseCount,
            ],
        ];
    }

    protected function serialStringContainsExact(?string $serialString, string $needle): bool
    {
        if (empty($serialString)) {
            return false;
        }
        $target = strtolower(trim($needle));
        $parts = preg_split('/[\s,;]+/', (string) $serialString) ?: [];
        foreach ($parts as $p) {
            if (strtolower(trim($p)) === $target) {
                return true;
            }
        }
        return false;
    }

    protected function emptyResult(string $sn): array
    {
        return [
            'sn'                 => $sn,
            'product_sn'         => null,
            'all_product_sns'    => collect(),
            'events'             => [],
            'latest_stock_event' => null,
            'latest_warranty'    => null,
            'anomalies'          => [],
            'summary'            => [
                'total_events'      => 0,
                'valid_events'      => 0,
                'valid_sales_count' => 0,
                'cancelled_count'   => 0,
                'draft_count'       => 0,
                'returns_count'     => 0,
                'buyback_count'     => 0,
                'qc_warranty_count' => 0,
                'warehouse_count'   => 0,
            ],
        ];
    }
}
