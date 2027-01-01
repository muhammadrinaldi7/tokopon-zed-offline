<?php

namespace Tests\Feature;

use App\Http\Controllers\Crm\ProductCurationController;
use App\Jobs\SendTokoponBridgeWebhookJob;
use App\Jobs\SyncOrderToAccurateJob;
use App\Jobs\SyncSalesOrderToAccurateJob;
use App\Models\BusinessUnit;
use App\Models\BuybackDevice;
use App\Models\BuybackTier;
use App\Models\DeviceInspection;
use App\Models\EcommerceProductExclusion;
use App\Models\OnlineStockReservation;
use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\TokoponBridgeFeeSummary;
use App\Models\TokoponBridgeOrderLink;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\MobileOrderService;
use App\Services\OnlineStockService;
use App\Services\SettingService;
use App\Services\TokoponBridgeWebhookService;
use App\Support\TokoponBridgeSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TokoponMarketplaceBridgeTest extends TestCase
{
    use RefreshDatabase;

    private string $primaryKeyId = 'zedpos-primary';

    private string $primarySecret = 'test-primary-secret-key-2026';

    private string $secondaryKeyId = 'zedpos-secondary';

    private string $secondarySecret = 'test-secondary-secret-key-2026';

    private BusinessUnit $syihabBu;

    private BusinessUnit $secondBu;

    private Warehouse $syihabWarehouse;

    private Warehouse $secondWarehouse;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        EcommerceCatalogExclusionService::clearCache();

        config([
            'services.tokopon_bridge.enabled' => true,
            'services.tokopon_bridge.key_id' => $this->primaryKeyId,
            'services.tokopon_bridge.secret' => $this->primarySecret,
            'services.tokopon_bridge.secondary_key_id' => $this->secondaryKeyId,
            'services.tokopon_bridge.secondary_secret' => $this->secondarySecret,
            'services.tokopon_bridge.imei_pepper' => 'test-imei-pepper-2026',
            'services.tokopon_bridge.timestamp_tolerance_seconds' => 300,
            'services.tokopon_bridge.core_webhook_url' => '',
        ]);

        $this->syihabBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'BARU',
            ]
        );

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'SECOND',
            ]
        );

        $this->syihabWarehouse = Warehouse::create([
            'warehouse_id' => 9101,
            'name' => 'Syihab Banjarmasin',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 1,
        ]);

        $this->secondWarehouse = Warehouse::create([
            'warehouse_id' => 9102,
            'name' => 'GSK Banjarbaru',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarbaru',
            'fulfillment_priority' => 1,
        ]);
    }

    private function signedHeaders(
        string $method,
        string $pathWithQuery,
        string $rawBody = '',
        ?string $keyId = null,
        ?string $secret = null,
        ?int $timestamp = null,
        ?string $idempotencyKey = null
    ): array {
        $ts = $timestamp ?? time();
        $kId = $keyId ?? $this->primaryKeyId;
        $sec = $secret ?? $this->primarySecret;

        $headers = [
            'X-Tokopon-Key-Id' => $kId,
            'X-Tokopon-Timestamp' => (string) $ts,
            'X-Tokopon-Signature' => TokoponBridgeSigner::sign($sec, $ts, $method, $pathWithQuery, $rawBody),
            'Accept' => 'application/json',
        ];

        if ($idempotencyKey !== null) {
            $headers['X-Tokopon-Idempotency-Key'] = $idempotencyKey;
        }

        return $headers;
    }

    public function test_bridge_signature_authentication_enforces_fail_closed_anti_replay_and_key_rotation(): void
    {
        // 1. Fail-closed 503 bila TOKOPON_BRIDGE_SECRET kosong
        config([
            'services.tokopon_bridge.secret' => '',
            'services.tokopon_bridge.secondary_secret' => '',
        ]);
        $this->getJson('/api/v1/bridge/health')
            ->assertStatus(503)
            ->assertJsonPath('code', 'BRIDGE_UNCONFIGURED');

        // Pulihkan secret
        config([
            'services.tokopon_bridge.secret' => $this->primarySecret,
            'services.tokopon_bridge.secondary_secret' => $this->secondarySecret,
        ]);

        // 2. Signature salah -> 401
        $this->getJson('/api/v1/bridge/health', [
            'X-Tokopon-Key-Id' => $this->primaryKeyId,
            'X-Tokopon-Timestamp' => (string) time(),
            'X-Tokopon-Signature' => 'deadbeef',
        ])->assertStatus(401)->assertJsonPath('code', 'BRIDGE_INVALID_SIGNATURE');

        // 3. Timestamp kedaluwarsa -> 401
        $expiredTs = time() - 600;
        $this->getJson('/api/v1/bridge/health', $this->signedHeaders('GET', '/api/v1/bridge/health', '', null, null, $expiredTs))
            ->assertStatus(401)
            ->assertJsonPath('code', 'BRIDGE_TIMESTAMP_EXPIRED');

        // 4. Cross-endpoint signature replay -> 401
        $healthHeaders = $this->signedHeaders('GET', '/api/v1/bridge/health');
        $this->getJson('/api/v1/bridge/branches', $healthHeaders)
            ->assertStatus(401)
            ->assertJsonPath('code', 'BRIDGE_INVALID_SIGNATURE');

        // 5. Primary key valid -> 200
        $this->getJson('/api/v1/bridge/health', $healthHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('service', 'zedpos-1p-bridge');

        // 6. Rotated secondary key valid -> 200
        $secondaryHeaders = $this->signedHeaders(
            'GET',
            '/api/v1/bridge/branches',
            '',
            $this->secondaryKeyId,
            $this->secondarySecret
        );
        $this->getJson('/api/v1/bridge/branches', $secondaryHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.warehouses');
    }

    public function test_catalog_second_units_and_buyback_feeds_mask_imei_and_apply_guards(): void
    {
        $inspector = User::factory()->create();

        $newPhone = ProductAccurate::create([
            'accurate_id' => 'BRG-NEW-1',
            'database_source' => 'syihab',
            'item_no' => 'S25FE-256-BLK',
            'name' => 'SAMSUNG S25 FE 8/256GB BLACK',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'os' => 'ANDROID',
            'base_price' => 11999000,
            'buy_price' => 8500000,
            'stock' => 4,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        WarehouseStock::create([
            'variant_type' => ProductAccurate::class,
            'variant_id' => $newPhone->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'stock' => 4,
        ]);

        $demoPhone = ProductAccurate::create([
            'accurate_id' => 'BRG-LDU-1',
            'database_source' => 'syihab',
            'item_no' => 'S25FE-LDU',
            'name' => 'SAMSUNG S25 FE LDU DEMO UNIT',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 5000000,
            'buy_price' => 3000000,
            'stock' => 1,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $excludedPhone = ProductAccurate::create([
            'accurate_id' => 'BRG-EXCL-1',
            'database_source' => 'syihab',
            'item_no' => 'IPH15-BDL',
            'name' => 'IPHONE 15 128GB BUNDLING',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 13000000,
            'buy_price' => 9000000,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        EcommerceProductExclusion::create([
            'business_unit_id' => null,
            'rule_type' => EcommerceProductExclusion::TYPE_KEYWORD,
            'match_field' => 'name',
            'keyword' => 'BUNDLING',
            'is_active' => true,
        ]);
        EcommerceCatalogExclusionService::clearCache();

        $secondSku = ProductAccurate::create([
            'accurate_id' => 'BRG-2ND-1',
            'database_source' => 'second',
            'item_no' => 'IPH14-128-MID-2ND',
            'name' => 'IPHONE 14 128GB MIDNIGHT HP 2ND',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'os' => 'IOS',
            'base_price' => 9500000,
            'buy_price' => 7500000,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $rawImei = '356789012345678';
        $sn = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'serial_number' => $rawImei,
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Available',
            'sell_price' => 9200000,
        ]);

        DeviceInspection::create([
            'imei' => $rawImei,
            'label' => 'QC Etalase',
            'checklist_results' => [
                ['name' => 'LCD', 'type' => 'boolean', 'value' => true],
                ['name' => 'Battery Health', 'type' => 'text', 'value' => '91%'],
            ],
            'passed_count' => 2,
            'failed_count' => 0,
            'total_items' => 2,
            'verdict' => 'pass',
            'inspected_by' => $inspector->id,
            'inspected_at' => now(),
        ]);

        $tier = BuybackTier::create([
            'name' => 'Flagship IOS',
            'rules' => [
                'Fisik' => [
                    ['name' => 'Lecet Halus', 'type' => 'fixed', 'value' => 250000],
                ],
            ],
        ]);
        BuybackDevice::create([
            'buyback_tier_id' => $tier->id,
            'os_name' => 'IOS',
            'category_name' => 'HP SECOND',
            'brand_name' => 'APPLE',
            'is_active' => true,
        ]);

        // 1. Produk feed: LDU & BUNDLING harus tersaring, ATP produk baru = 4
        $productsRes = $this->getJson('/api/v1/bridge/catalog/products', $this->signedHeaders('GET', '/api/v1/bridge/catalog/products'));
        $productsRes->assertOk()->assertJsonPath('success', true);
        $productIds = array_column($productsRes->json('data'), 'external_product_id');
        $this->assertContains((string) $newPhone->id, $productIds);
        $this->assertContains((string) $secondSku->id, $productIds);
        $this->assertNotContains((string) $demoPhone->id, $productIds);
        $this->assertNotContains((string) $excludedPhone->id, $productIds);

        $newRow = collect($productsRes->json('data'))->firstWhere('external_product_id', (string) $newPhone->id);
        $this->assertSame(4, $newRow['stock_atp_delivery']);

        // 2. Second units feed: IMEI asli TIDAK boleh bocor, hanya imei_hash + imei_last4 + qc_verified=true
        $secondRes = $this->getJson('/api/v1/bridge/catalog/second-units', $this->signedHeaders('GET', '/api/v1/bridge/catalog/second-units'));
        $secondRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.external_unit_id', (string) $sn->id)
            ->assertJsonPath('data.0.imei_hash', TokoponBridgeSigner::hashImei($rawImei))
            ->assertJsonPath('data.0.imei_last4', '5678')
            ->assertJsonPath('data.0.qc_verified', true);
        $this->assertStringNotContainsString($rawImei, $secondRes->getContent());

        // 3. Buyback reference models feed
        $buybackRes = $this->getJson('/api/v1/bridge/buyback/reference-models', $this->signedHeaders('GET', '/api/v1/bridge/buyback/reference-models'));
        $buybackRes->assertOk()
            ->assertJsonPath('success', true);
        $buybackModel = collect($buybackRes->json('data.models'))->firstWhere('external_ref_id', (string) $secondSku->id);
        $this->assertNotNull($buybackModel);
        $this->assertSame($tier->id, $buybackModel['buyback_tier_id']);
        $this->assertSame(7500000, $buybackModel['instant_buyback_price']);
        $this->assertCount(1, $buybackRes->json('data.tiers'));
    }

    public function test_1p_order_intake_is_idempotent_reserves_sn_masks_before_fulfill_pushes_webhook_and_records_fee_summary(): void
    {
        Queue::fake();
        Http::fake([
            'https://core.tokopon.test/*' => Http::response(['ok' => true], 200),
        ]);

        config([
            'services.tokopon_bridge.core_webhook_url' => 'https://core.tokopon.test',
        ]);

        $secondSku = ProductAccurate::create([
            'accurate_id' => 'BRG-ORD-2ND',
            'database_source' => 'second',
            'item_no' => 'IPH15-256-2ND',
            'name' => 'IPHONE 15 256GB HP 2ND',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 11000000,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $rawImei = '351112223334445';
        $sn = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'serial_number' => $rawImei,
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Available',
            'sell_price' => 10800000,
        ]);

        $payload = [
            'seller_order_id' => '9b2d3c44-84b7-4e11-a210-1a2b3c4d5e6f',
            'order_number' => 'TP-1P-20261228-0001',
            'business_unit_ref' => 'BU-' . $this->secondBu->id,
            'fulfillment_type' => 'DELIVERY',
            'customer' => [
                'name' => 'Budi Santoso',
                'phone' => '081234567890',
                'email' => 'budi@example.com',
            ],
            'shipping_address' => [
                'address' => 'Jl. A. Yani Km 33',
                'city' => 'Banjarbaru',
                'postal_code' => '70714',
            ],
            'paid_at' => '2026-12-28T10:00:00+08:00',
            'payment_ref' => 'xnd_inv_bridge_001',
            'items' => [
                [
                    'external_product_id' => (string) $secondSku->id,
                    'external_unit_id' => (string) $sn->id,
                    'qty' => 1,
                    'unit_price' => 10800000,
                    'discount' => 0,
                ],
            ],
            'shipping_cost' => 35000,
            'seller_discount' => 0,
            'grand_total' => 10835000,
        ];

        $rawBody = (string) json_encode($payload);
        $idemKey = 'idem-order-9b2d3c44';
        $headers = $this->signedHeaders('POST', '/api/v1/bridge/orders/1p', $rawBody, null, null, null, $idemKey);

        // 1. Order intake pertama -> 201 Created
        $createRes = $this->call('POST', '/api/v1/bridge/orders/1p', [], [], [], $this->transformHeadersToServerVars(array_merge($headers, ['CONTENT_TYPE' => 'application/json'])), $rawBody);
        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('idempotent_replay', false)
            ->assertJsonPath('data.order_channel', 'MOBILE_APP')
            ->assertJsonPath('data.order_status', 'PROCESSING')
            ->assertJsonPath('data.items.0.imei_last4_list.0', '4445')
            ->assertJsonPath('data.items.0.serial_numbers', []);
        $this->assertStringNotContainsString($rawImei, $createRes->getContent());

        // SN terkunci & reservasi aktif tanpa expiry
        $this->assertSame('Reserved', $sn->fresh()->status);
        $this->assertSame(1, OnlineStockReservation::where('product_serial_number_id', $sn->id)->where('status', 'ACTIVE')->whereNull('expires_at')->count());
        Queue::assertPushed(SyncSalesOrderToAccurateJob::class, 1);

        // 2. Retry idempotent -> 200 OK tanpa membuat order duplikat
        $replayRes = $this->call('POST', '/api/v1/bridge/orders/1p', [], [], [], $this->transformHeadersToServerVars(array_merge($headers, ['CONTENT_TYPE' => 'application/json'])), $rawBody);
        $replayRes->assertOk()->assertJsonPath('idempotent_replay', true);
        $this->assertSame(1, TokoponBridgeOrderLink::count());
        $this->assertSame(1, Order::count());

        // 3. GET sebelum fulfillment: IMEI utuh masih disembunyikan
        $showPath = '/api/v1/bridge/orders/1p/' . $payload['seller_order_id'];
        $beforeFulfill = $this->getJson($showPath, $this->signedHeaders('GET', $showPath));
        $beforeFulfill->assertOk()
            ->assertJsonPath('data.items.0.serial_numbers', []);
        $this->assertStringNotContainsString($rawImei, $beforeFulfill->getContent());

        // 4. Jalankan fulfillOrder -> push webhook ke Tokopon Core & buka SN utuh pada status COMPLETED
        $order = Order::firstOrFail();
        $actor = User::factory()->create();
        app(MobileOrderService::class)->fulfillOrder($order, $actor, [
            'warehouse_id' => $this->secondWarehouse->id,
            'courier_company' => 'JNE',
            'courier_type' => 'REG',
            'tracking_number' => 'JNE123456789',
        ]);

        Queue::assertPushed(SyncOrderToAccurateJob::class, 1);
        Queue::assertPushed(SendTokoponBridgeWebhookJob::class, function (SendTokoponBridgeWebhookJob $job) use ($order) {
            return $job->type === 'order_fulfillment'
                && (int) ($job->data['order_id'] ?? 0) === (int) $order->id;
        });

        // Jalankan job webhook yang masuk antrian untuk memverifikasi payload HTTP HMAC
        $pushedWebhookJob = Queue::pushed(SendTokoponBridgeWebhookJob::class)
            ->first(fn (SendTokoponBridgeWebhookJob $job) => $job->type === 'order_fulfillment');
        $this->assertNotNull($pushedWebhookJob);
        $pushedWebhookJob->handle(app(TokoponBridgeWebhookService::class));

        Http::assertSent(function ($request) use ($payload) {
            return str_contains($request->url(), '/webhooks/zedpos/inventory')
                && $request->hasHeader('X-Tokopon-Signature')
                && ($request->data()['event'] ?? null) === 'order.1p.fulfilled'
                && ($request->data()['external_seller_order_id'] ?? null) === $payload['seller_order_id']
                && ($request->data()['shipping']['tracking_number'] ?? null) === 'JNE123456789';
        });

        $afterFulfill = $this->getJson($showPath, $this->signedHeaders('GET', $showPath));
        $afterFulfill->assertOk()
            ->assertJsonPath('data.order_status', 'COMPLETED')
            ->assertJsonPath('data.items.0.serial_numbers.0', $rawImei);

        // 5. Rekap harian komisi platform (idempotent & TIDAK menambah baris tabel orders)
        $feePayload = [
            'summary_date' => '2026-12-28',
            'currency' => 'IDR',
            'merchant_commission_total' => 250000,
            'buyer_service_fee_total' => 40000,
            'ad_boost_revenue_total' => 100000,
            'o2o_qc_fee_total' => 50000,
            'settled_orders_count' => 8,
            'breakdown' => ['3p_orders' => 5, 'boost_packages' => 3],
        ];
        $feeBody = (string) json_encode($feePayload);
        $feeHeaders = $this->signedHeaders('POST', '/api/v1/bridge/finance/daily-fee-summary', $feeBody, null, null, null, 'fee-2026-12-28');

        $feeRes = $this->call('POST', '/api/v1/bridge/finance/daily-fee-summary', [], [], [], $this->transformHeadersToServerVars(array_merge($feeHeaders, ['CONTENT_TYPE' => 'application/json'])), $feeBody);
        $feeRes->assertStatus(201)
            ->assertJsonPath('idempotent_replay', false)
            ->assertJsonPath('data.gross_platform_revenue', 440000);

        $feeReplay = $this->call('POST', '/api/v1/bridge/finance/daily-fee-summary', [], [], [], $this->transformHeadersToServerVars(array_merge($feeHeaders, ['CONTENT_TYPE' => 'application/json'])), $feeBody);
        $feeReplay->assertOk()->assertJsonPath('idempotent_replay', true);

        // Tanggal sama dengan idempotency_key berbeda -> wajib 409 Conflict (cegah silent ignore saat revisi)
        $conflictHeaders = $this->signedHeaders('POST', '/api/v1/bridge/finance/daily-fee-summary', $feeBody, null, null, null, 'fee-2026-12-28-rev2');
        $feeConflict = $this->call('POST', '/api/v1/bridge/finance/daily-fee-summary', [], [], [], $this->transformHeadersToServerVars(array_merge($conflictHeaders, ['CONTENT_TYPE' => 'application/json'])), $feeBody);
        $feeConflict->assertStatus(409)
            ->assertJsonPath('code', 'BRIDGE_FEE_SUMMARY_DATE_CONFLICT');

        $this->assertSame(1, TokoponBridgeFeeSummary::count());
        $this->assertSame(1, Order::count());
    }

    public function test_in_stock_only_sql_pagination_multi_qty_second_reservation_and_expired_sn_release(): void
    {
        Queue::fake();

        // 1. Produk non-SN stok 0 vs stok 3 -> in_stock_only=true wajib mengembalikan meta.total akurat di SQL
        $zeroStock = ProductAccurate::create([
            'accurate_id' => 'BRG-ZERO-1',
            'database_source' => 'syihab',
            'item_no' => 'SKU-ZERO',
            'name' => 'HP BARU STOK KOSONG',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 3000000,
            'stock' => 0,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $inStockNew = ProductAccurate::create([
            'accurate_id' => 'BRG-INSTOCK-1',
            'database_source' => 'syihab',
            'item_no' => 'SKU-READY',
            'name' => 'HP BARU READY STOK',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 4500000,
            'stock' => 3,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        WarehouseStock::create([
            'variant_type' => ProductAccurate::class,
            'variant_id' => $inStockNew->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'stock' => 3,
        ]);

        $pathInStock = '/api/v1/bridge/catalog/products?in_stock_only=true&per_page=1&business_unit_id=' . $this->syihabBu->id;
        $inStockRes = $this->getJson($pathInStock, $this->signedHeaders('GET', $pathInStock));
        $inStockRes->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.external_product_id', (string) $inStockNew->id);
        $this->assertNotSame((string) $zeroStock->id, $inStockRes->json('data.0.external_product_id'));

        // 2. Order 1P produk second ber-SN qty = 2 tanpa external_unit_id -> kedua SN wajib Reserved
        $secondSku = ProductAccurate::create([
            'accurate_id' => 'BRG-MULTI-2ND',
            'database_source' => 'second',
            'item_no' => 'IPH13-128-2ND-M',
            'name' => 'IPHONE 13 128GB HP 2ND',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 8000000,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $sn1 = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'serial_number' => '350000000000101',
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Available',
            'sell_price' => 7900000,
        ]);
        $sn2 = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'serial_number' => '350000000000102',
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Available',
            'sell_price' => 7900000,
        ]);

        $payload = [
            'seller_order_id' => 'multi-qty-2nd-0001',
            'order_number' => 'TP-1P-20261228-0002',
            'business_unit_ref' => 'BU-' . $this->secondBu->id,
            'fulfillment_type' => 'DELIVERY',
            'customer' => [
                'name' => 'Siti Aminah',
                'phone' => '081200001111',
                'email' => 'siti@example.com',
            ],
            'shipping_address' => [
                'address' => 'Jl. Lambung Mangkurat',
                'city' => 'Banjarmasin',
                'postal_code' => '70111',
            ],
            'paid_at' => '2026-12-28T11:00:00+08:00',
            'payment_ref' => 'xnd_inv_multi_002',
            'items' => [
                [
                    'external_product_id' => (string) $secondSku->id,
                    'external_unit_id' => null,
                    'qty' => 2,
                    'unit_price' => 7900000,
                    'discount' => 0,
                ],
            ],
            'shipping_cost' => 25000,
            'seller_discount' => 0,
            'grand_total' => 15825000,
        ];

        $rawBody = (string) json_encode($payload);
        $headers = $this->signedHeaders('POST', '/api/v1/bridge/orders/1p', $rawBody, null, null, null, 'idem-multi-qty-2nd-0001');
        $orderRes = $this->call('POST', '/api/v1/bridge/orders/1p', [], [], [], $this->transformHeadersToServerVars(array_merge($headers, ['CONTENT_TYPE' => 'application/json'])), $rawBody);
        $orderRes->assertStatus(201);

        $this->assertSame('Reserved', $sn1->fresh()->status);
        $this->assertSame('Reserved', $sn2->fresh()->status);
        $this->assertSame(
            2,
            OnlineStockReservation::whereIn('product_serial_number_id', [$sn1->id, $sn2->id])
                ->where('status', 'ACTIVE')
                ->count()
        );

        // Kedua SN tidak boleh muncul lagi di feed second-units available
        $feedPath = '/api/v1/bridge/catalog/second-units?product_accurate_id=' . $secondSku->id;
        $feedRes = $this->getJson($feedPath, $this->signedHeaders('GET', $feedPath));
        $feedRes->assertOk()->assertJsonCount(0, 'data');

        // 3. Expired reservation pada SN Reserved -> wajib pulih ke Available & menyentuh updated_at
        $snExpired = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'serial_number' => '350000000000103',
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Reserved',
            'sell_price' => 7800000,
        ]);
        $oldTimestamp = now()->subHours(2);
        ProductSerialNumber::whereKey($snExpired->id)->update(['updated_at' => $oldTimestamp]);

        OnlineStockReservation::create([
            'order_id' => Order::firstOrFail()->id,
            'product_accurate_id' => $secondSku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'product_serial_number_id' => $snExpired->id,
            'qty' => 1,
            'status' => 'ACTIVE',
            'expires_at' => now()->subMinutes(5),
        ]);

        $released = app(OnlineStockService::class)->releaseExpiredReservations();
        $this->assertSame(1, $released);
        $snExpiredFresh = $snExpired->fresh();
        $this->assertSame('Available', $snExpiredFresh->status);
        $this->assertTrue($snExpiredFresh->updated_at->gt($oldTimestamp));
    }

    public function test_bridge_catalog_respects_crm_curation_sql_in_stock_pagination_and_pushes_exclusion_webhook(): void
    {
        Http::fake([
            'https://core.tokopon.test/*' => Http::response(['success' => true], 200),
        ]);
        config([
            'services.tokopon_bridge.core_webhook_url' => 'https://core.tokopon.test',
        ]);

        $hiddenBu = BusinessUnit::updateOrCreate(
            ['code' => 'internal_only'],
            [
                'name' => 'Internal Gudang',
                'is_active' => true,
                'is_visible_mobile' => false,
                'mobile_category' => 'BARU',
            ]
        );

        Warehouse::create([
            'warehouse_id' => 9199,
            'name' => 'Gudang Hidden',
            'business_unit_id' => $hiddenBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 9,
        ]);

        $hiddenBuProduct = ProductAccurate::create([
            'accurate_id' => 'BRG-HIDDEN-BU',
            'database_source' => 'internal',
            'item_no' => 'HIDDEN-01',
            'name' => 'IPHONE 15 INTERNAL ONLY',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12000000,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $hiddenBu->id,
        ]);

        $allowedProduct = ProductAccurate::create([
            'accurate_id' => 'BRG-CURATED-OK',
            'database_source' => 'syihab',
            'item_no' => 'AP-16-128',
            'name' => 'IPHONE 16 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 14999000,
            'stock' => 3,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'variant_type' => ProductAccurate::class,
            'variant_id' => $allowedProduct->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'stock' => 3,
        ]);

        $zeroPriceProduct = ProductAccurate::create([
            'accurate_id' => 'BRG-ZERO-PRICE',
            'database_source' => 'syihab',
            'item_no' => 'AP-ZERO-01',
            'name' => 'IPHONE 16 TANPA HARGA',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 0,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'variant_type' => ProductAccurate::class,
            'variant_id' => $zeroPriceProduct->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'stock' => 2,
        ]);

        $outOfStockProduct = ProductAccurate::create([
            'accurate_id' => 'BRG-OOS',
            'database_source' => 'syihab',
            'item_no' => 'AP-OOS-01',
            'name' => 'IPHONE 15 PRO HABIS',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 18000000,
            'stock' => 0,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $blockedBrandProduct = ProductAccurate::create([
            'accurate_id' => 'BRG-BRAND-OFF',
            'database_source' => 'syihab',
            'item_no' => 'XM-14-256',
            'name' => 'XIAOMI 14 256GB',
            'brandName' => 'XIAOMI',
            'categoryName' => 'HANDPHONE',
            'base_price' => 9999000,
            'stock' => 4,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'variant_type' => ProductAccurate::class,
            'variant_id' => $blockedBrandProduct->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'stock' => 4,
        ]);

        $blockedCatProduct = ProductAccurate::create([
            'accurate_id' => 'BRG-CAT-OFF',
            'database_source' => 'syihab',
            'item_no' => 'AP-ACC-01',
            'name' => 'APPLE CHARGER 20W',
            'brandName' => 'APPLE',
            'categoryName' => 'ACCESSORIES',
            'base_price' => 450000,
            'stock' => 5,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'variant_type' => ProductAccurate::class,
            'variant_id' => $blockedCatProduct->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'stock' => 5,
        ]);

        $settings = app(SettingService::class);
        $settings->set("ecommerce_active_categories_{$this->syihabBu->id}", ['HANDPHONE'], 'json');
        $settings->set("ecommerce_active_brands_{$this->syihabBu->id}", ['APPLE'], 'json');
        $settings->set("ecommerce_active_categories_{$this->secondBu->id}", ['HP SECOND'], 'json');
        $settings->set("ecommerce_active_brands_{$this->secondBu->id}", ['APPLE'], 'json');

        $allowedSecond = ProductAccurate::create([
            'accurate_id' => 'BRG-2ND-OK',
            'database_source' => 'second',
            'item_no' => 'AP-2ND-OK',
            'name' => 'IPHONE 14 HP 2ND',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 8500000,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);
        ProductSerialNumber::create([
            'product_accurate_id' => $allowedSecond->id,
            'item_no' => $allowedSecond->item_no,
            'serial_number' => '356700000000001',
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Available',
            'sell_price' => 8500000,
        ]);

        $blockedSecond = ProductAccurate::create([
            'accurate_id' => 'BRG-2ND-OFF',
            'database_source' => 'second',
            'item_no' => 'SS-2ND-OFF',
            'name' => 'SAMSUNG S23 HP 2ND',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HP SECOND',
            'base_price' => 7500000,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);
        ProductSerialNumber::create([
            'product_accurate_id' => $blockedSecond->id,
            'item_no' => $blockedSecond->item_no,
            'serial_number' => '356700000000002',
            'warehouse_id' => $this->secondWarehouse->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'Available',
            'sell_price' => 7500000,
        ]);

        // 1. /branches hanya mengembalikan BU dengan is_visible_mobile = true
        $branchesRes = $this->getJson('/api/v1/bridge/branches', $this->signedHeaders('GET', '/api/v1/bridge/branches'));
        $branchesRes->assertOk();
        $branchBuIds = array_column($branchesRes->json('data.business_units'), 'id');
        $this->assertContains($this->syihabBu->id, $branchBuIds);
        $this->assertNotContains($hiddenBu->id, $branchBuIds);

        // 2. /catalog/products menghormati kurasi CRM + base_price > 0 + in_stock_only di level SQL
        $inStockPath = '/api/v1/bridge/catalog/products?in_stock_only=1&per_page=1';
        $curatedRes = $this->getJson($inStockPath, $this->signedHeaders('GET', $inStockPath));
        $curatedRes->assertOk()
            ->assertJsonPath('meta.respect_curation', true)
            ->assertJsonPath('meta.total', 2);

        $allCuratedPath = '/api/v1/bridge/catalog/products?in_stock_only=1&per_page=50';
        $allCuratedRes = $this->getJson($allCuratedPath, $this->signedHeaders('GET', $allCuratedPath));
        $allCuratedRes->assertOk();
        $ids = array_column($allCuratedRes->json('data'), 'external_product_id');
        $this->assertContains((string) $allowedProduct->id, $ids);
        $this->assertContains((string) $allowedSecond->id, $ids);
        $this->assertNotContains((string) $hiddenBuProduct->id, $ids);
        $this->assertNotContains((string) $zeroPriceProduct->id, $ids);
        $this->assertNotContains((string) $outOfStockProduct->id, $ids);
        $this->assertNotContains((string) $blockedBrandProduct->id, $ids);
        $this->assertNotContains((string) $blockedCatProduct->id, $ids);

        // 3. /catalog/second-units menghormati kurasi CRM
        $secondRes = $this->getJson('/api/v1/bridge/catalog/second-units', $this->signedHeaders('GET', '/api/v1/bridge/catalog/second-units'));
        $secondRes->assertOk()
            ->assertJsonPath('meta.respect_curation', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.external_product_id', (string) $allowedSecond->id);

        // 4. respect_curation=0 melewati filter BU/kategori/merek/harga
        $bypassPath = '/api/v1/bridge/catalog/products?respect_curation=0&per_page=50';
        $bypassRes = $this->getJson($bypassPath, $this->signedHeaders('GET', $bypassPath));
        $bypassRes->assertOk()->assertJsonPath('meta.respect_curation', false);
        $bypassIds = array_column($bypassRes->json('data'), 'external_product_id');
        $this->assertContains((string) $hiddenBuProduct->id, $bypassIds);
        $this->assertContains((string) $blockedBrandProduct->id, $bypassIds);
        $this->assertContains((string) $blockedCatProduct->id, $bypassIds);
        $this->assertContains((string) $zeroPriceProduct->id, $bypassIds);

        // 5. Toggle exclusion di ProductCurationController mengirim webhook inventory.delta bertanda tangan
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $req = Request::create("/crm/products/{$allowedProduct->id}/toggle-exclusion", 'POST', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $toggleRes = app(ProductCurationController::class)->toggleProductExclusion($req, $allowedProduct);
        $this->assertSame(200, $toggleRes->getStatusCode());

        Http::assertSent(function ($request) use ($allowedProduct) {
            $body = $request->data();

            return str_contains($request->url(), '/webhooks/zedpos/inventory')
                && $request->hasHeader('X-Tokopon-Signature')
                && ($body['event'] ?? null) === 'inventory.delta'
                && ($body['changes'][0]['external_product_id'] ?? null) === (string) $allowedProduct->id
                && ($body['changes'][0]['deleted'] ?? null) === true;
        });
    }
}
