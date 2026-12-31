<?php

namespace Tests\Feature;

use App\Models\AccurateDocumentAuditLog;
use App\Models\BusinessUnit;
use App\Models\DeviceInspection;
use App\Models\Order;
use App\Models\OrderAccurateDoc;
use App\Models\OrderItem;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\AccurateService;
use App\Services\InboundImeiCorrectionService;
use App\Services\OrderAccurateSyncService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class InboundImeiSwapTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private BusinessUnit $bu;

    private Warehouse $warehouse;

    private ProductAccurate $iphone128;

    private ProductAccurate $iphone256;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create();
        $this->bu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
            ]
        );
        $this->warehouse = Warehouse::create([
            'warehouse_id' => 9201,
            'name' => 'Syihab Banjarbaru',
            'business_unit_id' => $this->bu->id,
        ]);

        $this->iphone128 = ProductAccurate::create([
            'accurate_id' => 'ACC-IP13-128',
            'database_source' => 'syihab',
            'item_no' => 'IP13-128',
            'name' => 'iPhone 13 128GB',
            'base_price' => 10000000,
            'buy_price' => 8500000,
            'stock' => 1,
            'has_sn' => true,
            'business_unit_id' => $this->bu->id,
        ]);

        $this->iphone256 = ProductAccurate::create([
            'accurate_id' => 'ACC-IP13-256',
            'database_source' => 'syihab',
            'item_no' => 'IP13-256',
            'name' => 'iPhone 13 256GB',
            'base_price' => 11500000,
            'buy_price' => 9800000,
            'stock' => 0,
            'has_sn' => true,
            'business_unit_id' => $this->bu->id,
        ]);
    }

    public function test_unsold_local_swap_moves_inspections_updates_sn_and_logs_audit(): void
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-SWAP-001',
            'database_source' => 'syihab',
            'business_unit_id' => $this->bu->id,
            'status' => 'PARTIAL',
        ]);

        $item128 = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'item_no' => 'IP13-128',
            'item_name' => 'iPhone 13 128GB',
            'has_sn' => true,
            'unit_price' => 8500000,
            'quantity_ordered' => 1,
            'quantity_received' => 1,
            'quantity_pushed' => 0,
        ]);

        $item256 = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'item_no' => 'IP13-256',
            'item_name' => 'iPhone 13 256GB',
            'has_sn' => true,
            'unit_price' => 9800000,
            'quantity_ordered' => 1,
            'quantity_received' => 1,
            'quantity_pushed' => 0,
        ]);

        // Tertukar: AACC masuk ke 128GB, AABB masuk ke 256GB
        $insIn128 = DeviceInspection::create([
            'inspectable_type' => PurchaseOrderItem::class,
            'inspectable_id' => $item128->id,
            'imei' => 'AACC',
            'is_pushed' => false,
            'verdict' => 'PASSED',
            'inspected_by' => $this->actor->id,
        ]);
        $insIn256 = DeviceInspection::create([
            'inspectable_type' => PurchaseOrderItem::class,
            'inspectable_id' => $item256->id,
            'imei' => 'AABB',
            'is_pushed' => false,
            'verdict' => 'PASSED',
            'inspected_by' => $this->actor->id,
        ]);

        $snAacc = ProductSerialNumber::create([
            'product_accurate_id' => $this->iphone128->id,
            'item_no' => 'IP13-128',
            'serial_number' => 'AACC',
            'warehouse_id' => $this->warehouse->id,
            'business_unit_id' => $this->bu->id,
            'status' => 'Available',
            'hpp' => 8500000,
        ]);
        $snAabb = ProductSerialNumber::create([
            'product_accurate_id' => $this->iphone256->id,
            'item_no' => 'IP13-256',
            'serial_number' => 'AABB',
            'warehouse_id' => $this->warehouse->id,
            'business_unit_id' => $this->bu->id,
            'status' => 'Available',
            'hpp' => 9800000,
        ]);

        $accurateMock = Mockery::mock(AccurateService::class);
        $syncMock = Mockery::mock(OrderAccurateSyncService::class);
        $service = new InboundImeiCorrectionService($accurateMock, $syncMock);

        $res = $service->swapInboundImeis(
            $insIn128,
            $insIn256,
            'Tertukar scan IMEI antara 128GB dan 256GB saat QC inbound',
            $this->actor->id,
            true,
            false
        );

        $this->assertTrue($res['success']);
        $this->assertSame($item256->id, $insIn128->fresh()->inspectable_id);
        $this->assertSame($item128->id, $insIn256->fresh()->inspectable_id);

        $this->assertSame('IP13-256', $snAacc->fresh()->item_no);
        $this->assertSame($this->iphone256->id, $snAacc->fresh()->product_accurate_id);
        $this->assertEquals(9800000.0, (float) $snAacc->fresh()->hpp);

        $this->assertSame('IP13-128', $snAabb->fresh()->item_no);
        $this->assertSame($this->iphone128->id, $snAabb->fresh()->product_accurate_id);
        $this->assertEquals(8500000.0, (float) $snAabb->fresh()->hpp);

        $this->assertSame(
            1,
            AccurateDocumentAuditLog::where('action_type', 'SWAP_INBOUND_IMEI')->count()
        );
    }

    public function test_pushed_and_sold_swap_rolls_back_swaps_ri_updates_order_and_stock_then_resyncs(): void
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-SWAP-SOLD',
            'database_source' => 'syihab',
            'business_unit_id' => $this->bu->id,
            'status' => 'COMPLETED',
        ]);

        $item128 = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'item_no' => 'IP13-128',
            'item_name' => 'iPhone 13 128GB',
            'has_sn' => true,
            'unit_price' => 8500000,
            'quantity_ordered' => 1,
            'quantity_received' => 1,
            'quantity_pushed' => 1,
        ]);

        $item256 = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'item_no' => 'IP13-256',
            'item_name' => 'iPhone 13 256GB',
            'has_sn' => true,
            'unit_price' => 9800000,
            'quantity_ordered' => 1,
            'quantity_received' => 1,
            'quantity_pushed' => 1,
        ]);

        $ins128 = DeviceInspection::create([
            'inspectable_type' => PurchaseOrderItem::class,
            'inspectable_id' => $item128->id,
            'imei' => 'AACC',
            'is_pushed' => true,
            'verdict' => 'PASSED',
            'inspected_by' => $this->actor->id,
        ]);
        $ins256 = DeviceInspection::create([
            'inspectable_type' => PurchaseOrderItem::class,
            'inspectable_id' => $item256->id,
            'imei' => 'AABB',
            'is_pushed' => true,
            'verdict' => 'PASSED',
            'inspected_by' => $this->actor->id,
        ]);

        ProductSerialNumber::create([
            'product_accurate_id' => $this->iphone128->id,
            'item_no' => 'IP13-128',
            'serial_number' => 'AACC',
            'warehouse_id' => $this->warehouse->id,
            'business_unit_id' => $this->bu->id,
            'status' => 'Available',
            'hpp' => 8500000,
        ]);
        ProductSerialNumber::create([
            'product_accurate_id' => $this->iphone256->id,
            'item_no' => 'IP13-256',
            'serial_number' => 'AABB',
            'warehouse_id' => $this->warehouse->id,
            'business_unit_id' => $this->bu->id,
            'status' => 'Sold',
            'hpp' => 9800000,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $this->warehouse->id,
            'variant_id' => $this->iphone128->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 1,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->warehouse->id,
            'variant_id' => $this->iphone256->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 0,
        ]);

        $order = Order::create([
            'business_unit_id' => $this->bu->id,
            'user_id' => $this->actor->id,
            'warehouse_id' => $this->warehouse->id,
            'order_number' => 'POS-20261231-0001',
            'order_date' => '2026-12-30',
            'total_amount' => 10000000,
            'grand_total' => 10000000,
            'order_status' => 'COMPLETED',
            'accurate_invoice_no' => 'SI.2026.12.001',
            'accurate_receipt_no' => 'SR.2026.12.001',
            'accurate_sync_status' => 'SYNCED',
        ]);
        OrderAccurateDoc::create([
            'order_id' => $order->id,
            'doc_type' => 'SALES_INVOICE',
            'accurate_id' => 111,
            'doc_number' => 'SI.2026.12.001',
            'status' => 'SUCCESS',
        ]);
        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $this->iphone256->id,
            'product_variant_type' => ProductAccurate::class,
            'product_name' => 'iPhone 13 256GB',
            'qty' => 1,
            'unit_hpp' => 9800000,
            'total_hpp' => 9800000,
            'price_at_checkout' => 10000000,
            'subtotal' => 10000000,
            'serial_number' => 'AABB',
        ]);

        // 1. Tolak jika allowSoldOrderResync = false
        $guardService = new InboundImeiCorrectionService(
            Mockery::mock(AccurateService::class),
            Mockery::mock(OrderAccurateSyncService::class)
        );
        try {
            $guardService->swapInboundImeis($ins128, $ins256, 'Tukar IMEI unit terjual', $this->actor->id, true, false);
            $this->fail('Seharusnya gagal ketika allowSoldOrderResync = false.');
        } catch (Exception $e) {
            $this->assertStringContainsString('konfirmasi', strtolower($e->getMessage()));
        }

        // 2. Simulasi state RI di memori untuk 3-step temp-SN swap
        $riState = [
            'id' => 501,
            'number' => 'RI.2026.12.001',
            'detailItem' => [
                [
                    'id' => 601,
                    'detailSerialNumber' => [['id' => 701, 'serialNumberNo' => 'AACC', 'quantity' => 1]],
                ],
                [
                    'id' => 602,
                    'detailSerialNumber' => [['id' => 702, 'serialNumberNo' => 'AABB', 'quantity' => 1]],
                ],
            ],
        ];

        $accurateMock = Mockery::mock(AccurateService::class);
        $accurateMock->shouldReceive('rollbackOrderDocuments')
            ->once()
            ->with(Mockery::on(fn ($o) => $o->id === $order->id));

        $accurateMock->shouldReceive('getRecentReceiveItemList')
            ->andReturn([['id' => 501, 'number' => 'RI.2026.12.001']]);

        $accurateMock->shouldReceive('getReceiveItemDetail')
            ->andReturnUsing(function () use (&$riState) {
                return $riState;
            });

        $accurateMock->shouldReceive('saveReceiveItem')
            ->times(3)
            ->andReturnUsing(function (array $payload) use (&$riState) {
                $dItemId = $payload['detailItem'][0]['id'];
                $newSnRows = $payload['detailItem'][0]['detailSerialNumber'];
                foreach ($riState['detailItem'] as &$d) {
                    if ($d['id'] === $dItemId) {
                        $d['detailSerialNumber'] = $newSnRows;
                    }
                }

                return ['success' => true, 'data' => ['id' => 501]];
            });

        $syncMock = Mockery::mock(OrderAccurateSyncService::class);
        $syncMock->shouldReceive('syncOrder')
            ->once()
            ->andReturn([
                'success' => true,
                'invoice_no' => 'SI.2026.12.002',
                'receipt_no' => 'SR.2026.12.002',
            ]);

        $service = new InboundImeiCorrectionService($accurateMock, $syncMock);
        $res = $service->swapInboundImeis(
            $ins128,
            $ins256,
            'Tukar IMEI tertukar salah satunya sudah terjual',
            $this->actor->id,
            true,
            true
        );

        $this->assertTrue($res['success']);
        // Pastikan RI akhir sudah tertukar: slot 128GB = AABB, slot 256GB = AACC
        $this->assertSame('AABB', $riState['detailItem'][0]['detailSerialNumber'][0]['serialNumberNo']);
        $this->assertSame('AACC', $riState['detailItem'][1]['detailSerialNumber'][0]['serialNumberNo']);

        // Order item berubah ke 128GB & HPP 8.5jt, tapi harga jual tetap 10jt
        $orderItemFresh = $orderItem->fresh();
        $this->assertSame($this->iphone128->id, (int) $orderItemFresh->product_variant_id);
        $this->assertSame('iPhone 13 128GB', $orderItemFresh->product_name);
        $this->assertEquals(8500000.0, (float) $orderItemFresh->unit_hpp);
        $this->assertEquals(10000000.0, (float) $orderItemFresh->price_at_checkout);

        // Warehouse stock disesuaikan (+1 256GB, -1 128GB)
        $stock128 = WarehouseStock::where('warehouse_id', $this->warehouse->id)->where('variant_id', $this->iphone128->id)->value('stock');
        $stock256 = WarehouseStock::where('warehouse_id', $this->warehouse->id)->where('variant_id', $this->iphone256->id)->value('stock');
        $this->assertSame(0, (int) $stock128);
        $this->assertSame(1, (int) $stock256);

        $this->assertSame(1, AccurateDocumentAuditLog::where('action_type', 'SWAP_INBOUND_IMEI')->count());
        $this->assertSame(1, AccurateDocumentAuditLog::where('action_type', 'SWAP_IMEI_RESYNC_ORDER')->count());
    }

    public function test_preview_blocks_multi_qty_order_item_and_cross_bu_swap(): void
    {
        $otherBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            ['name' => 'GSK Second', 'is_active' => true]
        );

        $poA = PurchaseOrder::create([
            'po_number' => 'PO-BU-A',
            'database_source' => 'syihab',
            'business_unit_id' => $this->bu->id,
            'status' => 'PARTIAL',
        ]);
        $poB = PurchaseOrder::create([
            'po_number' => 'PO-BU-B',
            'database_source' => 'second',
            'business_unit_id' => $otherBu->id,
            'status' => 'PARTIAL',
        ]);

        $itemA = PurchaseOrderItem::create([
            'purchase_order_id' => $poA->id,
            'item_no' => 'IP13-128',
            'item_name' => 'iPhone 13 128GB',
            'has_sn' => true,
            'unit_price' => 8500000,
            'quantity_ordered' => 1,
            'quantity_received' => 1,
        ]);
        $itemB = PurchaseOrderItem::create([
            'purchase_order_id' => $poB->id,
            'item_no' => 'IP13-256',
            'item_name' => 'iPhone 13 256GB',
            'has_sn' => true,
            'unit_price' => 9800000,
            'quantity_ordered' => 1,
            'quantity_received' => 1,
        ]);

        $insA = DeviceInspection::create([
            'inspectable_type' => PurchaseOrderItem::class,
            'inspectable_id' => $itemA->id,
            'imei' => '111122223333444',
            'verdict' => 'PASSED',
            'inspected_by' => $this->actor->id,
        ]);
        $insB = DeviceInspection::create([
            'inspectable_type' => PurchaseOrderItem::class,
            'inspectable_id' => $itemB->id,
            'imei' => '555566667777888',
            'verdict' => 'PASSED',
            'inspected_by' => $this->actor->id,
        ]);

        $service = new InboundImeiCorrectionService(
            Mockery::mock(AccurateService::class),
            Mockery::mock(OrderAccurateSyncService::class)
        );
        $preview = $service->previewSwap($insA, $insB);
        $this->assertFalse($preview['valid']);
        $this->assertNotEmpty($preview['blockers']);

        // Multi-qty blocker
        $order = Order::create([
            'business_unit_id' => $this->bu->id,
            'user_id' => $this->actor->id,
            'order_number' => 'POS-MULTI-01',
            'order_date' => '2026-12-30',
            'total_amount' => 20000000,
            'grand_total' => 20000000,
            'order_status' => 'COMPLETED',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $this->iphone128->id,
            'product_variant_type' => ProductAccurate::class,
            'product_name' => 'iPhone 13 128GB',
            'qty' => 2,
            'price_at_checkout' => 10000000,
            'subtotal' => 20000000,
            'serial_number' => '111122223333444',
        ]);

        $previewMulti = $service->previewSwap($insA, $insB);
        $this->assertFalse($previewMulti['valid']);
        $this->assertTrue(collect($previewMulti['blockers'])->contains(fn ($msg) => str_contains($msg, 'multi-qty')));
    }
}
