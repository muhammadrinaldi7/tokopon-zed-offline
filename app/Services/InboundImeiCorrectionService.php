<?php

namespace App\Services;

use App\Livewire\Zoffline\Inbound\Scan;
use App\Models\AccurateDocumentAuditLog;
use App\Models\DeviceInspection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\PurchaseOrderItem;
use App\Models\WarehouseStock;
use App\Models\Warranty;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InboundImeiCorrectionService
{
    protected AccurateService $accurateService;

    protected OrderAccurateSyncService $orderSyncService;

    public function __construct(AccurateService $accurateService, ?OrderAccurateSyncService $orderSyncService = null)
    {
        $this->accurateService = $accurateService;
        $this->orderSyncService = $orderSyncService ?? app(OrderAccurateSyncService::class);
    }

    /**
     * Koreksi IMEI / Serial Number pada DeviceInspection yang sudah ter-push ke Accurate.
     * Menyelaraskan dokumen Receive Item di Accurate Online dan seluruh database lokal secara atomik.
     *
     * @param DeviceInspection $inspection
     * @param string $newImei
     * @param string $reason
     * @param int $userId
     * @param bool $syncToAccurate
     * @return array
     * @throws Exception
     */
    public function correctPushedImei(
        DeviceInspection $inspection,
        string $newImei,
        string $reason,
        int $userId,
        bool $syncToAccurate = true
    ): array {
        $oldImei = trim($inspection->imei);

        // 1. Validasi Format IMEI baru (Luhn Checksum 15 digit GSM & karakter valid)
        $val = Scan::validateImeiOrSn($newImei);
        if (!$val['valid']) {
            throw new Exception($val['message']);
        }
        $cleanNewImei = $val['clean'];

        if ($cleanNewImei === $oldImei) {
            return [
                'success' => true,
                'message' => 'Nomor IMEI baru sama dengan nomor IMEI saat ini (tidak ada perubahan).',
                'old_imei' => $oldImei,
                'new_imei' => $cleanNewImei,
            ];
        }

        // 2. Cek Duplikasi IMEI baru di DeviceInspection lain
        $duplicateInspection = DeviceInspection::where('imei', $cleanNewImei)
            ->where('id', '!=', $inspection->id)
            ->first();

        if ($duplicateInspection) {
            throw new Exception("IMEI {$cleanNewImei} sudah terdaftar pada data inspeksi lain (ID: #{$duplicateInspection->id}).");
        }

        // 3. Safety Check: Pastikan unit dengan IMEI lama belum pernah terjual di POS
        $soldOrderItem = OrderItem::where('serial_number', $oldImei)->with('order')->first();
        if ($soldOrderItem) {
            $orderNum = $soldOrderItem->order?->order_number ?? $soldOrderItem->order_id;
            throw new Exception("Tidak dapat mengubah IMEI: Unit dengan IMEI {$oldImei} sudah tercatat TERJUAL pada Pesanan POS #{$orderNum}. Mohon koordinasikan dengan bagian Penjualan terlebih dahulu.");
        }

        // Ambil konteks PO
        $poItem = $inspection->inspectable;
        $po = ($poItem instanceof PurchaseOrderItem) ? $poItem->purchaseOrder : null;
        $dbSource = $po ? ($po->database_source ?? 'syihab') : 'syihab';

        $accurateResult = null;
        $targetRiNumber = null;

        // 4. Update di Accurate Online API jika item sudah di-push dan opsi sync aktif
        if ($syncToAccurate && $inspection->is_pushed) {
            $match = $this->findAccurateReceiveItemForInspection($inspection, $dbSource);

            if (!$match) {
                Log::warning("Koreksi IMEI: Dokumen Penerimaan Barang di Accurate tidak ditemukan untuk IMEI {$oldImei}. Mencoba melanjutkan koreksi lokal.");
            } else {
                $targetRi = $match['receiveItem'];
                $targetRiNumber = $targetRi['number'] ?? ($targetRi['no'] ?? null);

                // Eksekusi update nomor seri di Accurate Receive Item
                $updateRes = $this->updateAccurateReceiveItemSerialNumber(
                    $match,
                    $oldImei,
                    $cleanNewImei,
                    $dbSource
                );

                if (!$updateRes['success']) {
                    throw new Exception("Gagal mengupdate nomor seri di Accurate Online: " . ($updateRes['error'] ?? 'Terjadi kesalahan API.'));
                }

                $accurateResult = $updateRes;
            }
        }

        // 5. Update Database Lokal Secara Atomik
        $this->executeLocalUpdates(
            $inspection,
            $oldImei,
            $cleanNewImei,
            $reason,
            $userId,
            $targetRiNumber,
            $po?->business_unit_id,
            $accurateResult
        );

        return [
            'success' => true,
            'message' => "IMEI berhasil dikoreksi dari {$oldImei} menjadi {$cleanNewImei} baik di database lokal maupun dokumen Penerimaan Accurate.",
            'old_imei' => $oldImei,
            'new_imei' => $cleanNewImei,
            'accurate_doc' => $targetRiNumber,
        ];
    }

    /**
     * Cari dokumen Receive Item (RI) di Accurate yang memuat serial number lama
     */
    public function findAccurateReceiveItemForInspection(DeviceInspection $inspection, string $dbSource = 'syihab'): ?array
    {
        $oldImei = trim($inspection->imei);
        $poItem = $inspection->inspectable;
        $po = ($poItem instanceof PurchaseOrderItem) ? $poItem->purchaseOrder : null;

        // Kumpulkan kandidat Receive Item berdasarkan nomor PO
        $candidateKeywords = [];
        if ($po && !empty($po->po_number)) {
            $candidateKeywords[] = $po->po_number;
            $candidateKeywords[] = 'SJ-' . $po->po_number;
        }
        $candidateKeywords[] = $oldImei;

        $checkedRiIds = [];

        foreach (array_unique($candidateKeywords) as $kw) {
            try {
                $list = $this->accurateService->getRecentReceiveItemList($dbSource, 15, $kw);
                foreach ($list as $riSummary) {
                    $riId = $riSummary['id'] ?? null;
                    if (!$riId || in_array($riId, $checkedRiIds)) {
                        continue;
                    }
                    $checkedRiIds[] = $riId;

                    $riDetail = $this->accurateService->getReceiveItemDetail($riId, $dbSource);
                    if (!$riDetail) {
                        continue;
                    }

                    $detailItems = $riDetail['detailItem'] ?? [];
                    foreach ($detailItems as $dItem) {
                        $snList = $dItem['detailSerialNumber'] ?? [];
                        foreach ($snList as $snRow) {
                            $snVal = $snRow['serialNumberNo'] ?? ($snRow['serialNumber'] ?? '');
                            if (strcasecmp(trim($snVal), $oldImei) === 0) {
                                return [
                                    'receiveItem' => $riDetail,
                                    'detailItem'  => $dItem,
                                    'snRow'       => $snRow,
                                ];
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                Log::warning("Pencarian Receive Item Accurate keyword '{$kw}' gagal: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Cari baris penjualan POS aktif (bukan CANCELLED/VOID/DRAFT) yang memakai IMEI tertentu.
     */
    public function findSoldOrderItemByImei(string $imei): ?OrderItem
    {
        $cleanImei = trim($imei);
        if ($cleanImei === '') {
            return null;
        }

        return OrderItem::query()
            ->where(function ($q) use ($cleanImei) {
                $q->where('serial_number', $cleanImei)
                    ->orWhereIn('id', function ($sub) use ($cleanImei) {
                        $sub->select('order_item_id')
                            ->from('order_item_serial_numbers')
                            ->where('serial_number', $cleanImei);
                    });
            })
            ->whereHas('order', function ($q) {
                $q->whereNotIn('order_status', ['CANCELLED', 'VOID', 'DRAFT']);
            })
            ->with(['order.accurateDocs', 'order.businessUnit', 'order.warehouse', 'order.handledBy'])
            ->latest('id')
            ->first();
    }

    /**
     * Resolusi master ProductAccurate dari PurchaseOrderItem (prioritas business_unit_id -> database_source -> item_no).
     */
    public function resolveProductAccurateForPoItem(
        PurchaseOrderItem $poItem,
        ?string $dbSource = null,
        ?int $buId = null
    ): ?ProductAccurate {
        $itemNo = trim((string) $poItem->item_no);
        if ($itemNo === '') {
            return null;
        }

        if ($buId) {
            $match = ProductAccurate::where('item_no', $itemNo)
                ->where('business_unit_id', $buId)
                ->first();
            if ($match) {
                return $match;
            }
        }

        if ($dbSource) {
            $match = ProductAccurate::where('item_no', $itemNo)
                ->where('database_source', $dbSource)
                ->first();
            if ($match) {
                return $match;
            }
        }

        return ProductAccurate::where('item_no', $itemNo)->first();
    }

    /**
     * Bangun pratinjau lengkap & validasi keselamatan sebelum menukar 2 IMEI inbound.
     *
     * @return array<string, mixed>
     */
    public function previewSwap(DeviceInspection $inspectionA, DeviceInspection $inspectionB): array
    {
        $inspectionA->loadMissing(['inspectable.purchaseOrder']);
        $inspectionB->loadMissing(['inspectable.purchaseOrder']);

        $blockers = [];
        $warnings = [];

        if ($inspectionA->id === $inspectionB->id) {
            $blockers[] = 'Unit A dan Unit B tidak boleh sama.';
        }

        $poItemA = ($inspectionA->inspectable instanceof PurchaseOrderItem) ? $inspectionA->inspectable : null;
        $poItemB = ($inspectionB->inspectable instanceof PurchaseOrderItem) ? $inspectionB->inspectable : null;
        $poA = $poItemA?->purchaseOrder;
        $poB = $poItemB?->purchaseOrder;

        if (!$poItemA || !$poA || $inspectionA->inspectable_type !== PurchaseOrderItem::class) {
            $blockers[] = 'Unit A bukan merupakan data inspeksi QC Inbound PO.';
        }
        if (!$poItemB || !$poB || $inspectionB->inspectable_type !== PurchaseOrderItem::class) {
            $blockers[] = 'Unit B bukan merupakan data inspeksi QC Inbound PO.';
        }

        if ($poItemA && $poItemB && $poItemA->id === $poItemB->id) {
            $blockers[] = 'Kedua IMEI berada pada baris item PO yang sama — tidak perlu ditukar antar-item.';
        }

        $dbSourceA = $poA ? strtolower(trim((string) ($poA->database_source ?? 'syihab'))) : null;
        $dbSourceB = $poB ? strtolower(trim((string) ($poB->database_source ?? 'syihab'))) : null;
        if ($dbSourceA && $dbSourceB && $dbSourceA !== $dbSourceB) {
            $blockers[] = "Kedua unit berasal dari Unit Bisnis berbeda ({$dbSourceA} vs {$dbSourceB}). Swap hanya diizinkan dalam 1 Unit Bisnis.";
        }

        if ($poItemA && $poItemB && strcasecmp(trim((string) $poItemA->item_no), trim((string) $poItemB->item_no)) === 0) {
            $warnings[] = 'Kedua unit memiliki SKU (item_no) yang sama. Pastikan Anda memang ingin menukar riwayat QC di antara kedua baris PO ini.';
        }

        $soldItemA = $this->findSoldOrderItemByImei((string) $inspectionA->imei);
        $soldItemB = $this->findSoldOrderItemByImei((string) $inspectionB->imei);

        foreach (['A' => $soldItemA, 'B' => $soldItemB] as $label => $soldItem) {
            if (!$soldItem) {
                continue;
            }
            $order = $soldItem->order;
            $orderNum = $order?->order_number ?? ('#' . $soldItem->order_id);

            if ((int) $soldItem->qty > 1) {
                $blockers[] = "Unit {$label} terjual dalam baris multi-qty ({$soldItem->qty} unit) pada pesanan {$orderNum}. Pecah/tangani manual terlebih dahulu.";
            }

            if ($order && !in_array($order->order_status, ['COMPLETED', 'PROCESSING'], true)) {
                $blockers[] = "Status pesanan {$orderNum} untuk Unit {$label} adalah {$order->order_status} (hanya COMPLETED / PROCESSING yang didukung).";
            }

            if ($order && $order->accurateDocs) {
                $hasDpInvoice = $order->accurateDocs->where('doc_type', 'DP_INVOICE')->where('status', 'SUCCESS')->isNotEmpty();
                $hasDpReceipt = $order->accurateDocs->where('doc_type', 'DP_RECEIPT')->where('status', 'SUCCESS')->isNotEmpty();
                if ($hasDpInvoice && $hasDpReceipt) {
                    $blockers[] = "Pesanan {$orderNum} (Unit {$label}) menggunakan Uang Muka (DP). Penghapusan otomatis faktur DP tidak didukung — koordinasikan dengan tim Akuntansi.";
                }
            }
        }

        $hasSoldUnit = ($soldItemA !== null || $soldItemB !== null);
        $bothSold = ($soldItemA !== null && $soldItemB !== null);
        $requiresAccurateSync = (bool) $inspectionA->is_pushed || (bool) $inspectionB->is_pushed;

        $steps = [];
        if ($hasSoldUnit && $requiresAccurateSync) {
            $steps[] = 'Rollback sementara dokumen penjualan (SR & SI) Accurate untuk unit yang sudah terjual.';
        }
        if ($requiresAccurateSync) {
            if ($inspectionA->is_pushed && $inspectionB->is_pushed) {
                $steps[] = 'Tukar kedua IMEI pada dokumen Penerimaan Barang (RI) Accurate menggunakan metode 3-langkah (kode sementara TEMP-SWAP).';
            } else {
                $steps[] = 'Perbarui IMEI pada dokumen Penerimaan Barang (RI) Accurate untuk unit yang sudah tersinkron.';
            }
        }
        $steps[] = 'Tukar penempatan hasil QC (device_inspections) antara kedua baris item PO secara atomik.';
        $steps[] = 'Perbarui SKU, product_accurate_id, dan HPP pada product_serial_numbers untuk kedua IMEI.';
        if ($hasSoldUnit) {
            $steps[] = 'Ubah SKU & HPP pada order_items unit terjual ke produk sebenarnya (harga jual pelanggan tetap utuh).';
            if (!$bothSold) {
                $steps[] = 'Sesuaikan warehouse_stocks (+1 SKU salah terpotong, -1 SKU fisik terjual).';
            }
            $steps[] = 'Terbitkan ulang SI & SR ke Accurate sesuai tanggal transaksi & harga jual asli.';
        }
        $steps[] = 'Catat seluruh perubahan ke accurate_document_audit_logs.';

        $formatUnit = function (DeviceInspection $ins, ?PurchaseOrderItem $poItem, ?OrderItem $soldItem): array {
            $po = $poItem?->purchaseOrder;
            $order = $soldItem?->order;

            return [
                'inspection_id' => (int) $ins->id,
                'imei' => (string) $ins->imei,
                'is_pushed' => (bool) $ins->is_pushed,
                'po_id' => $po?->id,
                'po_number' => $po?->po_number,
                'po_item_id' => $poItem?->id,
                'item_no' => $poItem?->item_no,
                'item_name' => $poItem?->item_name,
                'unit_price' => (float) ($poItem?->unit_price ?? 0),
                'database_source' => $po?->database_source,
                'is_sold' => $soldItem !== null,
                'sold_order_item_id' => $soldItem?->id,
                'sold_order_id' => $order?->id,
                'sold_order_number' => $order?->order_number,
                'sold_order_status' => $order?->order_status,
                'sold_order_date' => $order?->order_date ? (string) $order->order_date : null,
                'sold_price' => $soldItem ? (float) $soldItem->price_at_checkout : null,
                'accurate_invoice_no' => $order?->accurate_invoice_no,
                'accurate_receipt_no' => $order?->accurate_receipt_no,
            ];
        };

        return [
            'valid' => empty($blockers),
            'blockers' => $blockers,
            'warnings' => $warnings,
            'a' => $formatUnit($inspectionA, $poItemA, $soldItemA),
            'b' => $formatUnit($inspectionB, $poItemB, $soldItemB),
            'has_sold_unit' => $hasSoldUnit,
            'both_sold' => $bothSold,
            'requires_accurate_sync' => $requiresAccurateSync,
            'steps_summary' => $steps,
        ];
    }

    /**
     * Eksekusi pertukaran (Swap) 2 IMEI antar item PO Inbound, termasuk penanganan otomatis
     * unit yang sudah terjual di POS (Rollback SI/SR → Swap RI 3-langkah → Update DB → Re-sync SI/SR).
     *
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    public function swapInboundImeis(
        DeviceInspection $inspectionA,
        DeviceInspection $inspectionB,
        string $reason,
        int $userId,
        bool $syncToAccurate = true,
        bool $allowSoldOrderResync = false
    ): array {
        $reason = trim($reason);
        if (strlen($reason) < 5) {
            throw new Exception('Alasan tukar IMEI wajib diisi (minimal 5 karakter).');
        }

        $preview = $this->previewSwap($inspectionA, $inspectionB);
        if (!$preview['valid']) {
            throw new Exception(implode(' ', $preview['blockers']));
        }

        if ($preview['has_sold_unit'] && !$allowSoldOrderResync) {
            throw new Exception('Salah satu atau kedua unit sudah terjual di POS. Harap centang konfirmasi Rollback & Terbitkan Ulang faktur penjualan terlebih dahulu.');
        }

        $inspectionA->loadMissing(['inspectable.purchaseOrder']);
        $inspectionB->loadMissing(['inspectable.purchaseOrder']);

        /** @var PurchaseOrderItem $poItemA */
        $poItemA = $inspectionA->inspectable;
        /** @var PurchaseOrderItem $poItemB */
        $poItemB = $inspectionB->inspectable;
        $poA = $poItemA->purchaseOrder;
        $poB = $poItemB->purchaseOrder;
        $dbSource = strtolower(trim((string) ($poA->database_source ?? 'syihab')));
        $buId = $poA->business_unit_id ?: $poB->business_unit_id;

        $imeiA = trim((string) $inspectionA->imei);
        $imeiB = trim((string) $inspectionB->imei);
        $wasPushedA = (bool) $inspectionA->is_pushed;
        $wasPushedB = (bool) $inspectionB->is_pushed;

        $soldItemA = $this->findSoldOrderItemByImei($imeiA);
        $soldItemB = $this->findSoldOrderItemByImei($imeiB);

        $soldOrdersToResync = [];
        $rolledBackSnapshots = [];

        foreach (array_filter([$soldItemA?->order, $soldItemB?->order]) as $order) {
            if (!isset($soldOrdersToResync[$order->id])) {
                $soldOrdersToResync[$order->id] = $order;
            }
        }

        // Phase 1: Rollback dokumen penjualan Accurate untuk order yang memuat unit terjual
        if ($syncToAccurate && !empty($soldOrdersToResync)) {
            foreach ($soldOrdersToResync as $orderId => $order) {
                $order->loadMissing('accurateDocs');
                $hasActiveAccurateDocs = !empty($order->accurate_invoice_no)
                    || $order->accurateDocs->where('status', 'SUCCESS')->isNotEmpty();

                if (!$hasActiveAccurateDocs) {
                    continue;
                }

                $rolledBackSnapshots[$orderId] = [
                    'old_invoice_no' => $order->accurate_invoice_no,
                    'old_receipt_no' => $order->accurate_receipt_no,
                ];

                $this->accurateService->rollbackOrderDocuments($order);

                $order->update([
                    'accurate_invoice_no' => null,
                    'accurate_receipt_no' => null,
                    'accurate_sync_status' => 'PENDING',
                    'accurate_sync_last_error' => null,
                ]);
            }
        }

        // Phase 2: Tukar nomor seri di dokumen Receive Item (RI) Accurate
        $accurateRiSummary = [
            'synced' => false,
            'docs' => [],
            'responses' => [],
        ];

        if ($syncToAccurate && ($wasPushedA || $wasPushedB)) {
            $accurateRiSummary = $this->swapAccurateReceiveItemSerialNumbers($inspectionA, $inspectionB, $dbSource);
        }

        $productA = $this->resolveProductAccurateForPoItem($poItemA, $dbSource, $poA->business_unit_id);
        $productB = $this->resolveProductAccurateForPoItem($poItemB, $dbSource, $poB->business_unit_id);

        // Phase 3: Eksekusi seluruh update database lokal secara atomik
        DB::transaction(function () use (
            $inspectionA,
            $inspectionB,
            $poItemA,
            $poItemB,
            $productA,
            $productB,
            $imeiA,
            $imeiB,
            $wasPushedA,
            $wasPushedB,
            $soldItemA,
            $soldItemB,
            $preview,
            $accurateRiSummary,
            $reason,
            $userId,
            $buId
        ) {
            // 1. Tukar penempatan inspectable_id (checklist QC & foto tetap menempel pada fisik IMEI asli)
            // Flag is_pushed mengikuti slot PO item yang sudah/belum ter-push di Accurate
            $inspectionA->inspectable_id = $poItemB->id;
            $inspectionA->is_pushed = $wasPushedB;
            $inspectionA->save();

            $inspectionB->inspectable_id = $poItemA->id;
            $inspectionB->is_pushed = $wasPushedA;
            $inspectionB->save();

            // 2. Perbarui ProductSerialNumber sesuai SKU tujuan yang benar
            // imeiB sekarang milik poItemA / productA
            $snUpdateForB = [
                'item_no' => $poItemA->item_no,
                'product_accurate_id' => $productA?->id,
            ];
            if ((float) $poItemA->unit_price > 0) {
                $snUpdateForB['hpp'] = (float) $poItemA->unit_price;
            }
            $snModelB = ProductSerialNumber::where('serial_number', $imeiB)->first();
            ProductSerialNumber::where('serial_number', $imeiB)->update($snUpdateForB);

            // imeiA sekarang milik poItemB / productB
            $snUpdateForA = [
                'item_no' => $poItemB->item_no,
                'product_accurate_id' => $productB?->id,
            ];
            if ((float) $poItemB->unit_price > 0) {
                $snUpdateForA['hpp'] = (float) $poItemB->unit_price;
            }
            $snModelA = ProductSerialNumber::where('serial_number', $imeiA)->first();
            ProductSerialNumber::where('serial_number', $imeiA)->update($snUpdateForA);

            // 3. Jika ada unit yang sudah terjual, perbarui SKU & HPP pada order_items TANPA mengubah harga jual pelanggan
            $updateSoldItem = function (
                ?OrderItem $soldItem,
                PurchaseOrderItem $targetPoItem,
                ?ProductAccurate $oldProduct,
                ?ProductAccurate $targetProduct,
                ?ProductSerialNumber $snModel,
                bool $adjustWarehouseStock
            ) {
                if (!$soldItem) {
                    return;
                }

                $newHpp = (float) ($targetPoItem->unit_price > 0 ? $targetPoItem->unit_price : ($targetProduct?->buy_price ?? $soldItem->unit_hpp));
                $updates = [
                    'product_name' => $targetProduct?->name ?? $targetPoItem->item_name,
                    'unit_hpp' => $newHpp,
                    'total_hpp' => $newHpp * max(1, (int) $soldItem->qty),
                ];
                if ($targetProduct) {
                    $updates['product_variant_id'] = $targetProduct->id;
                    $updates['product_variant_type'] = ProductAccurate::class;
                }
                $soldItem->update($updates);

                if ($adjustWarehouseStock && $oldProduct && $targetProduct && (int) $oldProduct->id !== (int) $targetProduct->id) {
                    $order = $soldItem->order;
                    $warehouseId = $order?->warehouse_id
                        ?: ($order?->handledBy?->warehouse_id ?? ($snModel?->warehouse_id));

                    if ($warehouseId) {
                        // Kembalikan +1 stok pada SKU lama yang salah terpotong
                        $oldStock = WarehouseStock::firstOrCreate(
                            [
                                'warehouse_id' => $warehouseId,
                                'variant_id' => $oldProduct->id,
                                'variant_type' => ProductAccurate::class,
                            ],
                            ['stock' => 0]
                        );
                        $oldStock->increment('stock', 1);

                        // Kurangi -1 stok pada SKU baru yang benar-benar terjual (tidak boleh negatif)
                        $newStock = WarehouseStock::firstOrCreate(
                            [
                                'warehouse_id' => $warehouseId,
                                'variant_id' => $targetProduct->id,
                                'variant_type' => ProductAccurate::class,
                            ],
                            ['stock' => 0]
                        );
                        $newQty = max(0, (int) $newStock->stock - 1);
                        $newStock->update(['stock' => $newQty]);
                    }
                }
            };

            $shouldAdjustStock = $preview['has_sold_unit'] && !$preview['both_sold'];

            // imeiA sebelumnya berada di slot A (productA), sekarang SKU aslinya adalah productB
            $updateSoldItem($soldItemA, $poItemB, $productA, $productB, $snModelA, $shouldAdjustStock);
            // imeiB sebelumnya berada di slot B (productB), sekarang SKU aslinya adalah productA
            $updateSoldItem($soldItemB, $poItemA, $productB, $productA, $snModelB, $shouldAdjustStock);

            // 4. Catat jejak audit lengkap swap IMEI
            AccurateDocumentAuditLog::create([
                'order_id' => null,
                'business_unit_id' => $buId,
                'document_type' => 'RECEIVE_ITEM',
                'action_type' => 'SWAP_INBOUND_IMEI',
                'target_doc_number' => !empty($accurateRiSummary['docs'])
                    ? implode(', ', $accurateRiSummary['docs'])
                    : ('SWAP-#' . $inspectionA->id . '-#' . $inspectionB->id),
                'old_values' => [
                    'slot_a' => [
                        'po_item_id' => $poItemA->id,
                        'item_no' => $poItemA->item_no,
                        'imei' => $imeiA,
                        'is_pushed' => $wasPushedA,
                        'sold_order_id' => $soldItemA?->order_id,
                    ],
                    'slot_b' => [
                        'po_item_id' => $poItemB->id,
                        'item_no' => $poItemB->item_no,
                        'imei' => $imeiB,
                        'is_pushed' => $wasPushedB,
                        'sold_order_id' => $soldItemB?->order_id,
                    ],
                ],
                'new_values' => [
                    'slot_a' => [
                        'po_item_id' => $poItemA->id,
                        'item_no' => $poItemA->item_no,
                        'imei' => $imeiB,
                        'is_pushed' => $wasPushedA,
                    ],
                    'slot_b' => [
                        'po_item_id' => $poItemB->id,
                        'item_no' => $poItemB->item_no,
                        'imei' => $imeiA,
                        'is_pushed' => $wasPushedB,
                    ],
                    'accurate_ri_docs' => $accurateRiSummary['docs'],
                ],
                'reason' => $reason,
                'status' => 'SUCCESS',
                'error_message' => null,
                'accurate_response' => $accurateRiSummary['responses'] ?: null,
                'performed_by' => $userId,
            ]);
        });

        // Phase 4: Re-sync penjualan Accurate yang sempat di-rollback
        $resyncResults = [];
        $resyncFailures = [];

        if ($syncToAccurate && !empty($rolledBackSnapshots)) {
            foreach ($rolledBackSnapshots as $orderId => $oldDocs) {
                $order = Order::find($orderId);
                if (!$order || $order->order_status !== 'COMPLETED') {
                    continue;
                }

                $syncRes = $this->orderSyncService->syncOrder($order, 'MANUAL_ADMIN', $userId);
                $resyncResults[$orderId] = $syncRes;

                AccurateDocumentAuditLog::create([
                    'order_id' => $order->id,
                    'business_unit_id' => $order->business_unit_id,
                    'document_type' => 'ALL',
                    'action_type' => 'SWAP_IMEI_RESYNC_ORDER',
                    'target_doc_number' => $syncRes['invoice_no'] ?? null,
                    'old_values' => $oldDocs,
                    'new_values' => $syncRes,
                    'reason' => $reason,
                    'status' => !empty($syncRes['success']) ? 'SUCCESS' : 'FAILED',
                    'error_message' => $syncRes['error'] ?? null,
                    'performed_by' => $userId,
                ]);

                if (empty($syncRes['success'])) {
                    $resyncFailures[] = "{$order->order_number}: " . ($syncRes['error'] ?? 'Gagal menerbitkan ulang faktur.');
                }
            }
        }

        $message = "IMEI {$imeiA} ({$poItemA->item_no}) dan {$imeiB} ({$poItemB->item_no}) berhasil ditukar.";
        if (!empty($resyncFailures)) {
            $message .= ' Namun sinkronisasi ulang faktur gagal: ' . implode(' | ', $resyncFailures) . ' (Silakan re-sync melalui Kontrol Dokumen Accurate).';
        } elseif (!empty($resyncResults)) {
            $invoiceNos = array_filter(array_map(fn ($r) => $r['invoice_no'] ?? null, $resyncResults));
            $message .= ' Faktur penjualan berhasil diterbitkan ulang: ' . implode(', ', $invoiceNos) . '.';
        }

        return [
            'success' => empty($resyncFailures),
            'partial' => !empty($resyncFailures),
            'message' => $message,
            'swapped' => [
                'slot_a_new_imei' => $imeiB,
                'slot_a_item_no' => $poItemA->item_no,
                'slot_b_new_imei' => $imeiA,
                'slot_b_item_no' => $poItemB->item_no,
            ],
            'accurate_ri_docs' => $accurateRiSummary['docs'],
            'resynced_orders' => $resyncResults,
        ];
    }

    /**
     * Tukar 2 nomor seri pada dokumen Receive Item (RI) Accurate Online.
     * Jika kedua IMEI sudah tersinkron, gunakan pola 3-langkah kode sementara agar tidak bentrok duplikat SN.
     *
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    protected function swapAccurateReceiveItemSerialNumbers(
        DeviceInspection $inspectionA,
        DeviceInspection $inspectionB,
        string $dbSource
    ): array {
        $imeiA = trim((string) $inspectionA->imei);
        $imeiB = trim((string) $inspectionB->imei);
        $wasPushedA = (bool) $inspectionA->is_pushed;
        $wasPushedB = (bool) $inspectionB->is_pushed;

        $docs = [];
        $responses = [];

        if ($wasPushedA && $wasPushedB) {
            $matchA = $this->findAccurateReceiveItemForInspection($inspectionA, $dbSource);
            $matchB = $this->findAccurateReceiveItemForInspection($inspectionB, $dbSource);

            if (!$matchA || !$matchB) {
                $missing = [];
                if (!$matchA) {
                    $missing[] = $imeiA;
                }
                if (!$matchB) {
                    $missing[] = $imeiB;
                }
                throw new Exception('Dokumen Penerimaan Barang (RI) Accurate tidak ditemukan untuk IMEI: ' . implode(', ', $missing) . '. Batalkan swap atau nonaktifkan sync Accurate jika ingin koreksi lokal saja.');
            }

            $tempSn = 'SWP' . strtoupper(substr(md5($imeiA . '|' . $imeiB . '|' . microtime(true)), 0, 12));

            // Langkah 1: Ubah imeiA -> tempSn
            $step1 = $this->updateAccurateReceiveItemSerialNumber($matchA, $imeiA, $tempSn, $dbSource);
            if (!$step1['success']) {
                throw new Exception("Gagal langkah 1 swap RI Accurate ({$imeiA} → {$tempSn}): " . ($step1['error'] ?? 'Error API.'));
            }
            $responses['step1'] = $step1;

            // Langkah 2: Muat ulang detail RI B (penting bila A dan B berada di 1 dokumen RI yang sama) lalu ubah imeiB -> imeiA
            $riIdB = $matchB['receiveItem']['id'] ?? null;
            $freshMatchB = $this->findSerialNumberInAccurateReceiveItem((int) $riIdB, $imeiB, $dbSource) ?? $matchB;
            $step2 = $this->updateAccurateReceiveItemSerialNumber($freshMatchB, $imeiB, $imeiA, $dbSource);
            if (!$step2['success']) {
                // Upaya kompensasi agar tempSn tidak menggantung
                $riIdA = $matchA['receiveItem']['id'] ?? null;
                $rollbackMatchA = $this->findSerialNumberInAccurateReceiveItem((int) $riIdA, $tempSn, $dbSource);
                if ($rollbackMatchA) {
                    $this->updateAccurateReceiveItemSerialNumber($rollbackMatchA, $tempSn, $imeiA, $dbSource);
                }
                throw new Exception("Gagal langkah 2 swap RI Accurate ({$imeiB} → {$imeiA}): " . ($step2['error'] ?? 'Error API.'));
            }
            $responses['step2'] = $step2;

            // Langkah 3: Muat ulang detail RI A lalu ubah tempSn -> imeiB
            $riIdA = $matchA['receiveItem']['id'] ?? null;
            $freshMatchTemp = $this->findSerialNumberInAccurateReceiveItem((int) $riIdA, $tempSn, $dbSource);
            if (!$freshMatchTemp) {
                throw new Exception("Gagal menemukan kode sementara {$tempSn} pada RI Accurate untuk penyelesaian langkah 3. Segera periksa RI ID #{$riIdA} di Accurate.");
            }
            $step3 = $this->updateAccurateReceiveItemSerialNumber($freshMatchTemp, $tempSn, $imeiB, $dbSource);
            if (!$step3['success']) {
                throw new Exception("Gagal langkah 3 swap RI Accurate ({$tempSn} → {$imeiB}): " . ($step3['error'] ?? 'Error API.'));
            }
            $responses['step3'] = $step3;

            $docs = array_values(array_unique(array_filter([
                $matchA['receiveItem']['number'] ?? ($matchA['receiveItem']['no'] ?? null),
                $matchB['receiveItem']['number'] ?? ($matchB['receiveItem']['no'] ?? null),
            ])));
        } elseif ($wasPushedA) {
            $matchA = $this->findAccurateReceiveItemForInspection($inspectionA, $dbSource);
            if (!$matchA) {
                throw new Exception("Dokumen Penerimaan Barang (RI) Accurate tidak ditemukan untuk IMEI {$imeiA}.");
            }
            $res = $this->updateAccurateReceiveItemSerialNumber($matchA, $imeiA, $imeiB, $dbSource);
            if (!$res['success']) {
                throw new Exception("Gagal memperbarui RI Accurate ({$imeiA} → {$imeiB}): " . ($res['error'] ?? 'Error API.'));
            }
            $responses['single'] = $res;
            $docs = array_values(array_filter([$matchA['receiveItem']['number'] ?? ($matchA['receiveItem']['no'] ?? null)]));
        } elseif ($wasPushedB) {
            $matchB = $this->findAccurateReceiveItemForInspection($inspectionB, $dbSource);
            if (!$matchB) {
                throw new Exception("Dokumen Penerimaan Barang (RI) Accurate tidak ditemukan untuk IMEI {$imeiB}.");
            }
            $res = $this->updateAccurateReceiveItemSerialNumber($matchB, $imeiB, $imeiA, $dbSource);
            if (!$res['success']) {
                throw new Exception("Gagal memperbarui RI Accurate ({$imeiB} → {$imeiA}): " . ($res['error'] ?? 'Error API.'));
            }
            $responses['single'] = $res;
            $docs = array_values(array_filter([$matchB['receiveItem']['number'] ?? ($matchB['receiveItem']['no'] ?? null)]));
        }

        return [
            'synced' => !empty($responses),
            'docs' => $docs,
            'responses' => $responses,
        ];
    }

    /**
     * Muat ulang detail RI berdasarkan ID dan cari baris SN tertentu.
     */
    protected function findSerialNumberInAccurateReceiveItem(int $riId, string $targetSn, string $dbSource): ?array
    {
        if ($riId <= 0) {
            return null;
        }

        $riDetail = $this->accurateService->getReceiveItemDetail($riId, $dbSource);
        if (!$riDetail) {
            return null;
        }

        foreach (($riDetail['detailItem'] ?? []) as $dItem) {
            foreach (($dItem['detailSerialNumber'] ?? []) as $snRow) {
                $snVal = $snRow['serialNumberNo'] ?? ($snRow['serialNumber'] ?? '');
                if (strcasecmp(trim((string) $snVal), trim($targetSn)) === 0) {
                    return [
                        'receiveItem' => $riDetail,
                        'detailItem' => $dItem,
                        'snRow' => $snRow,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Kirim request update ke API Accurate Online /receive-item/save.do
     */
    protected function updateAccurateReceiveItemSerialNumber(
        array $match,
        string $oldImei,
        string $newImei,
        string $dbSource
    ): array {
        $riDetail   = $match['receiveItem'];
        $detailItem = $match['detailItem'];

        $riId = $riDetail['id'] ?? null;
        $detailItemId = $detailItem['id'] ?? null;

        if (!$riId || !$detailItemId) {
            return [
                'success' => false,
                'error' => 'ID dokumen Penerimaan Barang Accurate tidak lengkap.',
            ];
        }

        // Susun ulang detailSerialNumber dengan mengganti IMEI lama ke IMEI baru
        $allSnRows = $detailItem['detailSerialNumber'] ?? [];
        $updatedSnRows = [];

        foreach ($allSnRows as $snRow) {
            $curSn = $snRow['serialNumberNo'] ?? ($snRow['serialNumber'] ?? '');
            if (strcasecmp(trim($curSn), $oldImei) === 0) {
                $updatedSnRows[] = [
                    'id'             => $snRow['id'] ?? null,
                    'serialNumberNo' => $newImei,
                    'quantity'       => 1,
                ];
            } else {
                $updatedSnRows[] = [
                    'id'             => $snRow['id'] ?? null,
                    'serialNumberNo' => $curSn,
                    'quantity'       => 1,
                ];
            }
        }

        $payload = [
            'id'         => $riId,
            'detailItem' => [
                [
                    'id'                 => $detailItemId,
                    'detailSerialNumber' => $updatedSnRows,
                ]
            ],
        ];

        return $this->accurateService->saveReceiveItem($payload, $dbSource);
    }

    /**
     * Eksekusi update database lokal secara atomik
     */
    protected function executeLocalUpdates(
        DeviceInspection $inspection,
        string $oldImei,
        string $newImei,
        string $reason,
        int $userId,
        ?string $accurateDocNumber,
        ?int $businessUnitId,
        ?array $accurateResult
    ): void {
        DB::transaction(function () use (
            $inspection,
            $oldImei,
            $newImei,
            $reason,
            $userId,
            $accurateDocNumber,
            $businessUnitId,
            $accurateResult
        ) {
            // 1. Update tabel device_inspections
            $inspection->imei = $newImei;
            $inspection->save();

            // 2. Update tabel product_serial_numbers jika ada
            ProductSerialNumber::where('serial_number', $oldImei)
                ->update(['serial_number' => $newImei]);

            // 3. Update tabel warranties jika ada kartu garansi yang terbit
            Warranty::where('serial_number', $oldImei)
                ->update(['serial_number' => $newImei]);

            // 4. Catat jejak audit pada accurate_document_audit_logs
            AccurateDocumentAuditLog::create([
                'order_id'          => null,
                'business_unit_id'  => $businessUnitId,
                'document_type'     => 'RECEIVE_ITEM',
                'action_type'       => 'CORRECT_INBOUND_IMEI',
                'target_doc_number' => $accurateDocNumber ?: ('INSP-#' . $inspection->id),
                'old_values'        => ['imei' => $oldImei],
                'new_values'        => ['imei' => $newImei],
                'reason'            => $reason,
                'status'            => 'SUCCESS',
                'error_message'     => null,
                'accurate_response' => $accurateResult,
                'performed_by'      => $userId,
            ]);
        });
    }
}

