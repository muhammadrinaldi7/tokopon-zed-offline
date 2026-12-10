<?php

namespace Tests\Feature;

use App\Livewire\Zoffline\Warehouse\SecondUnitPricing;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\BusinessUnit;
use App\Models\PaymentMethod;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\SerialNumberSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SecondUnitPerImeiPricingTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $syihabBu;
    protected BusinessUnit $secondBu;
    protected Warehouse $warehouseA;
    protected Warehouse $warehouseB;
    protected Warehouse $syihabWarehouse;
    protected ProductAccurate $product;
    protected User $customer;
    protected PaymentMethod $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $managePricePermission = Permission::firstOrCreate([
            'name' => 'manage-second-unit-price',
            'guard_name' => 'web',
        ]);

        $flGskRole = Role::firstOrCreate(['name' => 'fl_gsk', 'guard_name' => 'web']);
        $bmGskRole = Role::firstOrCreate(['name' => 'bm_gsk', 'guard_name' => 'web']);
        $flGskRole->givePermissionTo($managePricePermission);
        $bmGskRole->givePermissionTo($managePricePermission);

        // Migration 2026_06_11_094238 sudah menanamkan BU 'syihab' dan 'second'
        $this->syihabBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab',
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
                'requires_inbound_qc' => true,
            ]
        );

        $this->warehouseA = Warehouse::create([
            'warehouse_id' => 9001,
            'name' => 'GSK Cabang Banjarmasin',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 1,
        ]);

        $this->warehouseB = Warehouse::create([
            'warehouse_id' => 9002,
            'name' => 'GSK Cabang Banjarbaru',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarbaru',
            'fulfillment_priority' => 2,
        ]);

        $this->syihabWarehouse = Warehouse::create([
            'warehouse_id' => 9003,
            'name' => 'Syihab Pusat',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
        ]);

        $this->product = ProductAccurate::create([
            'accurate_id' => 'ACC-IPH15-2ND-01',
            'database_source' => 'second',
            'item_no' => 'IPH15-2ND-128',
            'name' => 'HP 2ND IPHONE 15 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 11500000,
            'stock' => 3,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $this->warehouseA->id,
            'variant_id' => $this->product->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 3,
        ]);

        $this->customer = User::create([
            'name' => 'Customer Second Test',
            'email' => 'customer.second@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);

        UserProfile::create([
            'user_id' => $this->customer->id,
            'full_name' => 'Customer Second Test',
            'phone_number' => '081234567890',
            'address' => 'Jl. Ahmad Yani KM 5 Banjarmasin',
        ]);

        $this->paymentMethod = PaymentMethod::create([
            'name' => 'BCA Transfer Second',
            'bank_name' => 'BCA',
            'account_number' => '8881234567',
            'account_owner' => 'PT GSK Second',
            'business_unit_id' => $this->secondBu->id,
            'is_active' => true,
            'is_visible_mobile' => true,
        ]);
    }

    public function test_unpriced_second_units_are_held_back_from_catalog_units_mode2_and_checkout(): void
    {
        $unpricedSn = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '351111111111111',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        // Mode 1: listing produk menahan SKU karena 0 unit ber-harga
        $listResp = $this->getJson('/api/v1/catalog/products?business_unit_id=' . $this->secondBu->id);
        $listResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');

        // Mode 1: detail SKU mengembalikan 404 jika belum ada unit siap jual
        $this->getJson('/api/v1/catalog/products/' . $this->product->id)
            ->assertStatus(404);

        // Mode 1: daftar unit (/units) tidak menampilkan unit yang sell_price = null
        $this->getJson('/api/v1/catalog/products/' . $this->product->id . '/units')
            ->assertStatus(200)
            ->assertJsonPath('total_units', 0)
            ->assertJsonCount(0, 'data');

        // Mode 2: katalog flat per IMEI & detail unit mengembalikan kosong / 404
        $this->getJson('/api/v1/catalog/second-units?business_unit_id=' . $this->secondBu->id)
            ->assertStatus(200)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/catalog/second-units/' . $unpricedSn->id)
            ->assertStatus(404);

        // Checkout online: ditolak jika unit belum memiliki sell_price
        $checkoutResp = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/orders/checkout', [
                'business_unit_id' => $this->secondBu->id,
                'payment_method_id' => $this->paymentMethod->id,
                'fulfillment_type' => 'DELIVERY',
                'shipping_cost' => 0,
                'shipping_address' => [
                    'name' => 'Customer Second Test',
                    'phone' => '081234567890',
                    'address' => 'Jl. Ahmad Yani KM 5',
                    'city' => 'Banjarmasin',
                ],
                'items' => [
                    [
                        'product_accurate_id' => $this->product->id,
                        'qty' => 1,
                        'unit_id' => $unpricedSn->id,
                    ],
                ],
            ]);

        $checkoutResp->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_mode1_grouped_sku_exposes_min_max_varied_price_label_and_per_unit_prices(): void
    {
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '352222222222221',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => 11200000,
        ]);

        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '352222222222222',
            'status' => 'Available',
            'hpp' => 10200000,
            'sell_price' => 11800000,
        ]);

        // Unit ke-3 belum diisi harganya -> ditahan, tidak masuk hitungan stok atau min/max harga
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '352222222222223',
            'status' => 'Available',
            'hpp' => 10100000,
            'sell_price' => null,
        ]);

        $resp = $this->getJson('/api/v1/catalog/products?business_unit_id=' . $this->secondBu->id);
        $resp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->product->id)
            ->assertJsonPath('data.0.stock', 2)
            ->assertJsonPath('data.0.price', 11200000)
            ->assertJsonPath('data.0.min_price', 11200000)
            ->assertJsonPath('data.0.max_price', 11800000)
            ->assertJsonPath('data.0.has_varied_price', true)
            ->assertJsonPath('data.0.price_label', 'Mulai dari Rp 11.200.000')
            ->assertJsonPath('data.0.requires_unit_selection', true);

        $unitsResp = $this->getJson('/api/v1/catalog/products/' . $this->product->id . '/units');
        $unitsResp->assertStatus(200)
            ->assertJsonPath('total_units', 2)
            ->assertJsonCount(2, 'data');

        $returnedPrices = collect($unitsResp->json('data'))->pluck('price')->map(fn($p) => (int) $p)->sort()->values()->all();
        $this->assertSame([11200000, 11800000], $returnedPrices);
    }

    public function test_mode2_flat_per_imei_endpoints_list_filter_and_show_individual_units(): void
    {
        $sn1 = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '353333333333331',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => 11200000,
            'price_notes' => 'BH 86% lecet bezel tipis',
        ]);

        $sn2 = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '353333333333332',
            'status' => 'Available',
            'hpp' => 10500000,
            'sell_price' => 11800000,
            'price_notes' => 'Mulus BH 96% fullset',
        ]);

        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '353333333333333',
            'status' => 'Available',
            'hpp' => 10100000,
            'sell_price' => null,
        ]);

        // Listing semua unit siap tayang (hanya 2 yang sudah diset harga)
        $listResp = $this->getJson('/api/v1/catalog/second-units?business_unit_id=' . $this->secondBu->id);
        $listResp->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data');

        // Filter min_price = 11.5jt hanya mengembalikan unit Rp 11.8jt
        $filteredResp = $this->getJson('/api/v1/catalog/second-units?business_unit_id=' . $this->secondBu->id . '&min_price=11500000');
        $filteredResp->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.unit_id', $sn2->id)
            ->assertJsonPath('data.0.price', 11800000);

        // Detail unit Mode 2 (catalog & mobile) via prefix UNIT-{id} dan numeric id
        $this->getJson('/api/v1/catalog/second-units/UNIT-' . $sn1->id)
            ->assertStatus(200)
            ->assertJsonPath('data.unit_id', $sn1->id)
            ->assertJsonPath('data.price', 11200000)
            ->assertJsonPath('data.checkout_payload.product_accurate_id', $this->product->id)
            ->assertJsonPath('data.checkout_payload.unit_id', $sn1->id)
            ->assertJsonPath('data.checkout_payload.qty', 1);

        $this->getJson('/api/v1/mobile/second-units/' . $sn1->id)
            ->assertStatus(200)
            ->assertJsonPath('data.unit_id', $sn1->id)
            ->assertJsonPath('data.price', 11200000);
    }

    public function test_online_checkout_charges_per_imei_sell_price_locks_sn_and_requires_unit_id_when_varied(): void
    {
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '354444444444441',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => 11200000,
        ]);

        $sn2 = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '354444444444442',
            'status' => 'Available',
            'hpp' => 10500000,
            'sell_price' => 11800000,
        ]);

        $basePayload = [
            'business_unit_id' => $this->secondBu->id,
            'payment_method_id' => $this->paymentMethod->id,
            'fulfillment_type' => 'DELIVERY',
            'shipping_cost' => 0,
            'shipping_address' => [
                'name' => 'Customer Second Test',
                'phone' => '081234567890',
                'address' => 'Jl. Ahmad Yani KM 5',
                'city' => 'Banjarmasin',
            ],
        ];

        // 1. Tanpa unit_id pada SKU berharga variatif -> ditolak
        $noUnitResp = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/orders/checkout', array_merge($basePayload, [
                'items' => [
                    [
                        'product_accurate_id' => $this->product->id,
                        'qty' => 1,
                    ],
                ],
            ]));

        $noUnitResp->assertStatus(422)
            ->assertJsonPath('success', false);

        // 2. Dengan unit_id SN2 -> tagihan menggunakan sell_price SN2 (11.800.000), mengabaikan base_price SKU (11.500.000) & harga client
        $successResp = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/orders/checkout', array_merge($basePayload, [
                'items' => [
                    [
                        'product_accurate_id' => $this->product->id,
                        'qty' => 1,
                        'unit_id' => $sn2->id,
                        'price' => 1000000, // manipulasi harga sisi client harus diabaikan
                    ],
                ],
            ]));

        $successResp->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.grand_total', 11800000);

        $this->assertSame('Reserved', $sn2->fresh()->status);

        $orderId = $successResp->json('data.order_id');
        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_variant_id' => $this->product->id,
            'price_at_checkout' => 11800000,
            'serial_number' => $sn2->serial_number,
        ]);
    }

    public function test_second_unit_pricing_livewire_enforces_isolation_blocks_below_hpp_and_applies_on_approval(): void
    {
        $bmRole = Role::where('name', 'bm_gsk')->firstOrFail();

        ApprovalRule::create([
            'business_unit_id' => $this->secondBu->id,
            'module' => 'UNIT_BELOW_HPP_PRICE',
            'level' => 1,
            'role_id' => $bmRole->id,
            'min_amount' => 0,
        ]);

        $flUser = User::create([
            'name' => 'FL GSK Banjarmasin',
            'email' => 'fl.bjm@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $flUser->assignRole('fl_gsk');

        $snWhA = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '355555555555551',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        // SN di cabang lain (warehouseB) & BU lain (syihabBu) tidak boleh bisa diakses FL Banjarmasin
        $snWhB = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseB->id,
            'serial_number' => '355555555555552',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $syihabProduct = ProductAccurate::create([
            'accurate_id' => 'ACC-SYB-01',
            'database_source' => 'syihab',
            'item_no' => 'SYB-IPH15-NEW',
            'name' => 'iPhone 15 Baru',
            'base_price' => 13000000,
            'stock' => 1,
            'has_sn' => true,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $snOtherBu = ProductSerialNumber::create([
            'item_no' => $syihabProduct->item_no,
            'product_accurate_id' => $syihabProduct->id,
            'business_unit_id' => $this->syihabBu->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'serial_number' => '355555555555553',
            'status' => 'Available',
            'hpp' => 11500000,
            'sell_price' => null,
        ]);

        $component = Livewire::actingAs($flUser)
            ->test(SecondUnitPricing::class)
            ->assertStatus(200)
            ->assertSee($snWhA->serial_number)
            ->assertDontSee($snWhB->serial_number)
            ->assertDontSee($snOtherBu->serial_number);

        // Upaya akses SN gudang lain atau BU lain ditolak
        $component->call('openPriceModal', $snWhB->id)
            ->assertSet('showPriceModal', false)
            ->assertSet('editingSnId', null)
            ->assertDispatched('toast');

        $component->call('openPriceModal', $snOtherBu->id)
            ->assertSet('showPriceModal', false)
            ->assertSet('editingSnId', null);

        // Simpan langsung harga valid (>= HPP) -> berhasil
        $component->call('openPriceModal', $snWhA->id)
            ->assertSet('showPriceModal', true)
            ->set('editSellPrice', '10800000')
            ->set('editPriceNotes', 'Fisik mulus 95%')
            ->call('saveUnitPrice')
            ->assertHasNoErrors();

        $this->assertEquals(10800000.0, (float) $snWhA->fresh()->sell_price);

        // Upaya simpan langsung di bawah HPP -> ditolak dan munculkan kotak approval
        $component->call('openPriceModal', $snWhA->id)
            ->set('editSellPrice', '9500000')
            ->call('saveUnitPrice')
            ->assertHasErrors(['editSellPrice'])
            ->assertSet('showBelowHppApprovalBox', true);

        $this->assertEquals(10800000.0, (float) $snWhA->fresh()->sell_price);

        // Ajukan approval jual di bawah HPP
        $component->set('approvalReason', 'Cuci gudang unit aging 45 hari')
            ->call('submitBelowHppApproval')
            ->assertHasNoErrors();

        $approval = ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $snWhA->id)
            ->where('request_type', 'UNIT_BELOW_HPP_PRICE')
            ->latest('id')
            ->first();

        $this->assertNotNull($approval);
        $this->assertSame('PENDING', $approval->status);
        $this->assertEquals($this->secondBu->id, (int) $approval->business_unit_id);

        // Simulasikan persetujuan final -> handler otomatis menerapkan proposed_sell_price ke sell_price
        $approval->update(['status' => 'APPROVED']);
        $approval->executeAction();

        $this->assertEquals(9500000.0, (float) $snWhA->fresh()->sell_price);
        $this->assertSame('COMPLETED', $approval->fresh()->status);
    }

    public function test_sell_phone_target_sell_price_auto_applies_on_serial_number_sync_only_when_not_below_hpp(): void
    {
        $handler = User::create([
            'name' => 'FL Handler',
            'email' => 'handler.sync@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);

        Vendor::create([
            'vendor_no' => 'GSK_CUST_UMUM',
            'vendor_name' => 'CUSTOMER UMUM',
            'database_source' => 'second',
        ]);

        // Kasus A: target_sell_price >= appraised_value -> otomatis mengisi sell_price saat sync SN
        $imeiValid = '356789012345671';
        SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $handler->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $imeiValid,
            'status' => 'COMPLETED',
            'appraised_value' => 9000000,
            'target_sell_price' => 10500000,
        ]);

        $snValid = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => $imeiValid,
            'status' => 'Available',
            'hpp' => 0,
            'sell_price' => null,
        ]);

        // Kasus B: target_sell_price < appraised_value -> HPP tetap tersinkron, sell_price tetap null (ditahan)
        $imeiBelowHpp = '356789012345672';
        SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $handler->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $imeiBelowHpp,
            'status' => 'COMPLETED',
            'appraised_value' => 9800000,
            'target_sell_price' => 9200000,
        ]);

        $snBelowHpp = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => $imeiBelowHpp,
            'status' => 'Available',
            'hpp' => 0,
            'sell_price' => null,
        ]);

        $syncService = app(SerialNumberSyncService::class);
        $syncService->syncSingleSerialNumber($snValid->id);
        $syncService->syncSingleSerialNumber($snBelowHpp->id);

        $this->assertEquals(9000000.0, (float) $snValid->fresh()->hpp);
        $this->assertEquals(10500000.0, (float) $snValid->fresh()->sell_price);
        $this->assertEquals($handler->id, (int) $snValid->fresh()->sell_price_updated_by);

        $this->assertEquals(9800000.0, (float) $snBelowHpp->fresh()->hpp);
        $this->assertNull($snBelowHpp->fresh()->sell_price);
    }
}
