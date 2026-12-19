<?php

namespace Tests\Feature;

use App\Livewire\Zoffline\SellPhone\History;
use App\Livewire\Zoffline\Warehouse\SecondUnitPricing;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\Branch;
use App\Models\BusinessUnit;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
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

        $this->syihabBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab',
                'is_active' => true,
            ]
        );

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'is_active' => true,
                'requires_inbound_qc' => true,
            ]
        );

        $this->warehouseA = Warehouse::create([
            'warehouse_id' => 9001,
            'name' => 'GSK Cabang Banjarmasin',
            'business_unit_id' => $this->secondBu->id,
            'city' => 'Banjarmasin',
        ]);

        $this->warehouseB = Warehouse::create([
            'warehouse_id' => 9002,
            'name' => 'GSK Cabang Banjarbaru',
            'business_unit_id' => $this->secondBu->id,
            'city' => 'Banjarbaru',
        ]);

        $this->syihabWarehouse = Warehouse::create([
            'warehouse_id' => 9003,
            'name' => 'Syihab Pusat',
            'business_unit_id' => $this->syihabBu->id,
            'city' => 'Banjarmasin',
        ]);

        $this->product = ProductAccurate::create([
            'accurate_id' => 'ACC-IPH15-2ND-01',
            'database_source' => 'second',
            'item_no' => 'IPH15-2ND-128',
            'name' => 'HP 2ND IPHONE 15 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'proyek' => 'INTER',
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
    }

    public function test_product_serial_number_effective_sell_price_and_priced_scope(): void
    {
        $unpriced = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '351111111111111',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $priced = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '351111111111112',
            'status' => 'Available',
            'hpp' => 10200000,
            'sell_price' => 12100000,
        ]);

        $this->assertFalse($unpriced->hasCustomSellPrice());
        $this->assertEquals(11500000.0, $unpriced->effective_sell_price);

        $this->assertTrue($priced->hasCustomSellPrice());
        $this->assertEquals(12100000.0, $priced->effective_sell_price);

        $onlineReadyIds = ProductSerialNumber::pricedForOnline()->pluck('id')->all();
        $this->assertSame([$priced->id], $onlineReadyIds);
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

    public function test_sell_phone_history_can_set_target_and_active_imei_sell_price(): void
    {
        $flUser = User::create([
            'name' => 'FL History Tester',
            'email' => 'fl.history@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $flUser->assignRole('fl_gsk');

        $sellPhone = SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $flUser->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => '357890123456789',
            'status' => 'COMPLETED',
            'appraised_value' => 9500000,
        ]);

        $sn = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => $sellPhone->imei,
            'status' => 'Available',
            'hpp' => 9500000,
            'sell_price' => null,
        ]);

        Livewire::actingAs($flUser)
            ->test(History::class)
            ->call('openTargetPriceModal', $sellPhone->id)
            ->assertSet('showTargetPriceModal', true)
            ->set('editingTargetSellPrice', '11350000')
            ->set('editingPriceNotes', 'Mulus BH 96%')
            ->call('saveTargetSellPrice')
            ->assertHasNoErrors();

        $this->assertEquals(11350000.0, (float) $sellPhone->fresh()->target_sell_price);
        $this->assertEquals(11350000.0, (float) $sn->fresh()->sell_price);
        $this->assertSame('Mulus BH 96%', $sn->fresh()->price_notes);
    }

    public function test_non_second_business_unit_strictly_uses_product_accurate_price_and_blocks_per_imei_pricing(): void
    {
        $syihabProduct = ProductAccurate::create([
            'accurate_id' => 'ACC-SYB-NEW-01',
            'database_source' => 'syihab',
            'item_no' => 'SYB-IPH16-NEW',
            'name' => 'iPhone 16 Baru 128GB',
            'base_price' => 14500000,
            'stock' => 2,
            'has_sn' => true,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        // Meski kolom sell_price di DB terisi manual, unit non-Second tetap harus memakai base_price ProductAccurate
        $syihabSn = ProductSerialNumber::create([
            'item_no' => $syihabProduct->item_no,
            'product_accurate_id' => $syihabProduct->id,
            'business_unit_id' => $this->syihabBu->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'serial_number' => '358888888888881',
            'status' => 'Available',
            'hpp' => 13000000,
            'sell_price' => 9999999,
        ]);

        $this->assertFalse($this->syihabBu->isSecondUnitBu());
        $this->assertTrue($this->secondBu->isSecondUnitBu());
        $this->assertFalse($syihabSn->supportsPerImeiPricing());
        $this->assertFalse($syihabSn->hasCustomSellPrice());
        $this->assertEquals(14500000.0, $syihabSn->effective_sell_price);
        $this->assertEmpty(ProductSerialNumber::pricedForOnline()->where('id', $syihabSn->id)->get());

        // User FL unit bisnis Syihab tidak boleh bisa mengakses Kontrol Harga Unit (403)
        $flSyihabRole = Role::firstOrCreate(['name' => 'fl', 'guard_name' => 'web']);
        $flSyihabRole->givePermissionTo('manage-second-unit-price');

        $syihabFl = User::create([
            'name' => 'FL Syihab Test',
            'email' => 'fl.syihab@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->syihabBu->id,
            'warehouse_id' => $this->syihabWarehouse->id,
        ]);
        $syihabFl->assignRole($flSyihabRole);

        Livewire::actingAs($syihabFl)
            ->test(SecondUnitPricing::class)
            ->assertStatus(403);

        // History pembelian BU Syihab menolak penyimpanan harga jual per-IMEI
        $syihabSellPhone = SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $syihabFl->id,
            'business_unit_id' => $this->syihabBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 16 Baru 128GB',
            'imei' => '358888888888882',
            'status' => 'COMPLETED',
            'appraised_value' => 13000000,
            'target_sell_price' => 15000000,
        ]);

        Livewire::actingAs($syihabFl)
            ->test(History::class)
            ->call('openTargetPriceModal', $syihabSellPhone->id)
            ->assertSet('showTargetPriceModal', false)
            ->assertDispatched('toast');

        // SerialNumberSyncService tidak boleh mengisi sell_price untuk BU non-Second
        $syihabSn2 = ProductSerialNumber::create([
            'item_no' => $syihabProduct->item_no,
            'product_accurate_id' => $syihabProduct->id,
            'business_unit_id' => $this->syihabBu->id,
            'warehouse_id' => $this->syihabWarehouse->id,
            'serial_number' => $syihabSellPhone->imei,
            'status' => 'Available',
            'hpp' => 0,
            'sell_price' => null,
        ]);

        app(SerialNumberSyncService::class)->syncSingleSerialNumber($syihabSn2->id);
        $this->assertNull($syihabSn2->fresh()->sell_price);
    }

    public function test_second_unit_pricing_defaults_to_logged_in_store_and_resolves_branch_for_fl(): void
    {
        $snWhA = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '359999999999991',
            'status' => 'Available',
            'hpp' => 10000000,
        ]);

        $snWhB = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseB->id,
            'serial_number' => '359999999999992',
            'status' => 'Available',
            'hpp' => 10000000,
        ]);

        // 1. BM yang login di Cabang Banjarmasin (warehouseA) default melihat stok tokonya dahulu, tapi tetap bisa pindah ke Semua Gudang
        $bmUser = User::create([
            'name' => 'BM GSK BJM',
            'email' => 'bm.bjm@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $bmUser->assignRole('bm_gsk');

        Livewire::actingAs($bmUser)
            ->test(SecondUnitPricing::class)
            ->assertSet('filterWarehouseId', (string) $this->warehouseA->id)
            ->assertSee($snWhA->serial_number)
            ->assertDontSee($snWhB->serial_number)
            ->call('showAllWarehouses')
            ->assertSet('filterWarehouseId', '')
            ->assertSee($snWhA->serial_number)
            ->assertSee($snWhB->serial_number)
            ->call('useMyWarehouse')
            ->assertSet('filterWarehouseId', (string) $this->warehouseA->id)
            ->assertDontSee($snWhB->serial_number);

        // 2. FL tanpa warehouse_id tetapi memiliki branch_id ("Banjarbaru") otomatis terkunci ke warehouseB ("GSK Cabang Banjarbaru")
        $branchBjb = Branch::create([
            'name' => 'Banjarbaru',
            'business_unit_id' => $this->secondBu->id,
        ]);

        $flBranchOnly = User::create([
            'name' => 'FL Branch Only',
            'email' => 'fl.bjb@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'branch_id' => $branchBjb->id,
            'warehouse_id' => null,
        ]);
        $flBranchOnly->assignRole('fl_gsk');

        Livewire::actingAs($flBranchOnly)
            ->test(SecondUnitPricing::class)
            ->assertSet('filterWarehouseId', (string) $this->warehouseB->id)
            ->assertSee($snWhB->serial_number)
            ->assertDontSee($snWhA->serial_number)
            ->set('filterWarehouseId', '')
            ->assertSet('filterWarehouseId', (string) $this->warehouseB->id);
    }

    public function test_second_unit_pricing_excel_export_and_import_enforces_scope_and_hpp_guardrails(): void
    {
        $flUser = User::create([
            'name' => 'FL Export Import',
            'email' => 'fl.exim@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $flUser->assignRole('fl_gsk');

        $snValid = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '357777777777771',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $snKeepUnchanged = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '357777777777772',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => 11200000,
        ]);

        $snBelowHpp = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '357777777777773',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $snOtherWh = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseB->id,
            'serial_number' => '357777777777774',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $flUser->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $snValid->serial_number,
            'status' => 'COMPLETED',
            'appraised_value' => 10000000,
        ]);

        // 1. Export Excel hanya memunculkan stok gudang FL (warehouseA), tidak menyertakan warehouseB
        $component = Livewire::actingAs($flUser)
            ->test(SecondUnitPricing::class)
            ->call('setTab', 'all');

        // Verifikasi filter Proyek di komponen & struktur kolom export (Proyek di kolom F)
        $component->set('filterProyek', 'INTER')
            ->assertSee($snValid->serial_number)
            ->set('filterProyek', 'RESMI')
            ->assertDontSee($snValid->serial_number)
            ->set('filterProyek', '');

        $exportTemplate = new \App\Exports\SecondUnitPricingExport([]);
        $this->assertSame('Proyek', $exportTemplate->headings()[5]);
        $this->assertArrayHasKey('J', $exportTemplate->columnFormats());
        $this->assertArrayHasKey('K', $exportTemplate->columnFormats());
        $this->assertArrayHasKey('L', $exportTemplate->columnFormats());

        $downloadResp = $component->call('exportExcel');
        $downloadResp->assertFileDownloaded();

        $csvContent = implode("\n", [
            'ID SN,IMEI / SN,SKU Accurate,Nama Produk,Merek,Proyek,Gudang / Toko,Kondisi QC & Minus,Umur Stok (Hari),HPP (Modal),Harga Accurate,Harga Jual IMEI,Catatan Harga',
            "{$snValid->id},{$snValid->serial_number},{$this->product->item_no},HP 2ND IPHONE 15 128GB,APPLE,INTER,GSK Cabang Banjarmasin,-,1,10000000,11500000,11400000,Mulus BH 96%",
            "{$snKeepUnchanged->id},{$snKeepUnchanged->serial_number},{$this->product->item_no},HP 2ND IPHONE 15 128GB,APPLE,INTER,GSK Cabang Banjarmasin,-,1,10000000,11500000,,",
            "{$snBelowHpp->id},{$snBelowHpp->serial_number},{$this->product->item_no},HP 2ND IPHONE 15 128GB,APPLE,INTER,GSK Cabang Banjarmasin,-,1,10000000,11500000,9500000,Coba di bawah HPP",
            "{$snOtherWh->id},{$snOtherWh->serial_number},{$this->product->item_no},HP 2ND IPHONE 15 128GB,APPLE,INTER,GSK Cabang Banjarbaru,-,1,10000000,11500000,11600000,Gudang lain",
        ]);

        $uploadedCsv = UploadedFile::fake()->createWithContent('update_harga_imei.csv', $csvContent);

        $component->call('openImportModal')
            ->assertSet('showImportModal', true)
            ->set('importFile', $uploadedCsv)
            ->call('importExcel')
            ->assertHasNoErrors()
            ->assertSet('importSummary.updated', 1)
            ->assertSet('importSummary.skipped', 1)
            ->assertSet('importSummary.below_hpp', 1)
            ->assertSet('importSummary.errors', 1);

        // SN valid terupdate beserta catatan & target_sell_price SellPhone
        $this->assertEquals(11400000.0, (float) $snValid->fresh()->sell_price);
        $this->assertSame('Mulus BH 96%', $snValid->fresh()->price_notes);
        $this->assertEquals(11400000, (int) SellPhone::where('imei', $snValid->serial_number)->value('target_sell_price'));

        // Baris kosong tidak menimpa harga eksisting
        $this->assertEquals(11200000.0, (float) $snKeepUnchanged->fresh()->sell_price);

        // Baris di bawah HPP & gudang lain tetap null (diblokir)
        $this->assertNull($snBelowHpp->fresh()->sell_price);
        $this->assertNull($snOtherWh->fresh()->sell_price);

        // 2. Uji mengembalikan harga ke Belum Diset: via modal clearUnitPrice(), History::clearTargetSellPrice(), dan kata kunci RESET di Import
        $component->call('openPriceModal', $snValid->id)
            ->assertSet('editingHasCustomPrice', true)
            ->call('clearUnitPrice')
            ->assertSet('showPriceModal', false);

        $this->assertNull($snValid->fresh()->sell_price);
        $this->assertNull($snValid->fresh()->price_notes);
        $this->assertFalse($snValid->fresh()->hasCustomSellPrice());
        $this->assertNull(SellPhone::where('imei', $snValid->serial_number)->value('target_sell_price'));

        // Import dengan kata kunci RESET untuk $snKeepUnchanged
        $resetCsv = implode("\n", [
            'ID SN,IMEI / SN,Harga Jual IMEI,Catatan Harga',
            "{$snKeepUnchanged->id},{$snKeepUnchanged->serial_number},RESET,",
        ]);
        $component->call('openImportModal')
            ->set('importFile', UploadedFile::fake()->createWithContent('reset_harga.csv', $resetCsv))
            ->call('importExcel')
            ->assertSet('importSummary.reset', 1);

        $this->assertNull($snKeepUnchanged->fresh()->sell_price);
        $this->assertFalse($snKeepUnchanged->fresh()->hasCustomSellPrice());

        // Uji reset lewat SellPhone History modal
        $snHistory = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '357777777777779',
            'status' => 'Available',
            'hpp' => 9500000,
            'sell_price' => 11100000,
        ]);
        $sellHistory = SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $flUser->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $snHistory->serial_number,
            'status' => 'COMPLETED',
            'appraised_value' => 9500000,
            'target_sell_price' => 11100000,
        ]);

        Livewire::actingAs($flUser)
            ->test(History::class)
            ->call('openTargetPriceModal', $sellHistory->id)
            ->assertSet('editingHasCustomPrice', true)
            ->call('clearTargetSellPrice')
            ->assertSet('showTargetPriceModal', false);

        $this->assertNull($snHistory->fresh()->sell_price);
        $this->assertNull($sellHistory->fresh()->target_sell_price);
    }

    public function test_second_unit_pricing_import_skips_unchanged_rows_blocks_zero_hpp_and_parses_prices_safely(): void
    {
        $flUser = User::create([
            'name' => 'FL Guardrail Tester',
            'email' => 'fl.guard@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $flUser->assignRole('fl_gsk');

        $bmUser = User::create([
            'name' => 'BM Guardrail Tester',
            'email' => 'bm.guard@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $bmUser->assignRole('bm_gsk');

        $oldTimestamp = now()->subDays(2)->startOfMinute();

        $snUnchanged = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '356666666666661',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => 11200000,
            'price_notes' => 'Catatan sama',
            'sell_price_updated_by' => $bmUser->id,
            'sell_price_updated_at' => $oldTimestamp,
        ]);

        $snZeroHpp = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '356666666666662',
            'status' => 'Available',
            'hpp' => 0,
            'sell_price' => null,
        ]);

        $snDecimalPrice = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '356666666666663',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $snInvalidNegative = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '356666666666664',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $snInvalidText = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '356666666666665',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $csvContent = implode("\n", [
            'ID SN,IMEI / SN,Harga Jual IMEI,Catatan Harga',
            "{$snUnchanged->id},{$snUnchanged->serial_number},11200000,Catatan sama",
            "{$snZeroHpp->id},{$snZeroHpp->serial_number},10500000,HPP belum sinkron",
            "{$snDecimalPrice->id},{$snDecimalPrice->serial_number},11450000.50,Harga desimal",
            "{$snInvalidNegative->id},{$snInvalidNegative->serial_number},-10500000,Negatif",
            "{$snInvalidText->id},{$snInvalidText->serial_number},11jt,Salah format",
        ]);

        // 1. Frontliner mencoba mematikan importBlockZeroHpp -> tetap diblokir untuk unit ber-HPP 0
        Livewire::actingAs($flUser)
            ->test(SecondUnitPricing::class)
            ->call('openImportModal')
            ->set('importBlockZeroHpp', false)
            ->set('importFile', UploadedFile::fake()->createWithContent('guardrails.csv', $csvContent))
            ->call('importExcel')
            ->assertHasNoErrors()
            ->assertSet('importSummary.updated', 1)
            ->assertSet('importSummary.skipped', 1)
            ->assertSet('importSummary.unchanged', 1)
            ->assertSet('importSummary.below_hpp', 1)
            ->assertSet('importSummary.missing_hpp', 1)
            ->assertSet('importSummary.errors', 2);

        // Baris unchanged tidak mengubah histori user maupun timestamp sebelumnya
        $freshUnchanged = $snUnchanged->fresh();
        $this->assertEquals($bmUser->id, (int) $freshUnchanged->sell_price_updated_by);
        $this->assertTrue($oldTimestamp->equalTo($freshUnchanged->sell_price_updated_at));

        // Desimal 11450000.50 ter-parse bulat menjadi 11450001 (bukan 1145000050)
        $this->assertEquals(11450001.0, (float) $snDecimalPrice->fresh()->sell_price);

        // Unit HPP 0 dan harga invalid tetap null
        $this->assertNull($snZeroHpp->fresh()->sell_price);
        $this->assertNull($snInvalidNegative->fresh()->sell_price);
        $this->assertNull($snInvalidText->fresh()->sell_price);

        // 2. Role cross-warehouse (BM) dapat secara eksplisit mengizinkan unit HPP 0 saat checkbox dimatikan
        $zeroHppCsv = implode("\n", [
            'ID SN,IMEI / SN,Harga Jual IMEI,Catatan Harga',
            "{$snZeroHpp->id},{$snZeroHpp->serial_number},10500000,Diizinkan BM",
        ]);

        Livewire::actingAs($bmUser)
            ->test(SecondUnitPricing::class)
            ->call('openImportModal')
            ->set('importBlockZeroHpp', false)
            ->set('importFile', UploadedFile::fake()->createWithContent('bm_zero_hpp.csv', $zeroHppCsv))
            ->call('importExcel')
            ->assertHasNoErrors()
            ->assertSet('importSummary.updated', 1)
            ->assertSet('importSummary.missing_hpp', 0);

        $this->assertEquals(10500000.0, (float) $snZeroHpp->fresh()->sell_price);
    }

    public function test_unit_sell_price_approval_rule_enforces_approval_for_fl_above_hpp_locks_fl_import_and_bypasses_for_bm(): void
    {
        $bmRole = Role::where('name', 'bm_gsk')->firstOrFail();

        ApprovalRule::create([
            'business_unit_id' => $this->secondBu->id,
            'module' => 'UNIT_SELL_PRICE',
            'level' => 1,
            'role_id' => $bmRole->id,
            'min_amount' => 0,
            'max_amount' => null,
        ]);

        $flUser = User::create([
            'name' => 'FL Approval Rule',
            'email' => 'fl.unitprice.rule@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $flUser->assignRole('fl_gsk');

        $bmUser = User::create([
            'name' => 'BM Approval Bypass',
            'email' => 'bm.unitprice.rule@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
        ]);
        $bmUser->assignRole('bm_gsk');

        // Unit 1: FL setting harga via SecondUnitPricing (>= HPP) -> wajib ApprovalRule UNIT_SELL_PRICE
        $sn = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '357777777777771',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $sellPhone1 = SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $flUser->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $sn->serial_number,
            'status' => 'COMPLETED',
            'appraised_value' => 10000000,
            'target_sell_price' => null,
        ]);

        Livewire::actingAs($flUser)
            ->test(SecondUnitPricing::class)
            ->call('openPriceModal', $sn->id)
            ->set('editSellPrice', '11500000')
            ->set('editPriceNotes', 'Mulus BH 96%')
            ->call('saveUnitPrice')
            ->assertHasNoErrors();

        $this->assertNull($sn->fresh()->sell_price);

        $approval = ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn->id)
            ->where('request_type', 'UNIT_SELL_PRICE')
            ->latest('id')
            ->first();

        $this->assertNotNull($approval);
        $this->assertSame('PENDING', $approval->status);
        $this->assertEquals(11500000.0, (float) $approval->total_amount);

        // Simulasikan approve -> sell_price aktif dan target_sell_price SellPhone ikut tersinkron
        $approval->update(['status' => 'APPROVED', 'current_level' => 1]);
        $approval->executeAction();

        $this->assertEquals(11500000.0, (float) $sn->fresh()->sell_price);
        $this->assertSame('Mulus BH 96%', $sn->fresh()->price_notes);
        $this->assertEquals(11500000, (int) $sellPhone1->fresh()->target_sell_price);

        // Unit 2: FL setting harga via SellPhone\History (>= HPP) -> tetap melalui approval, tidak langsung aktif
        $sn2 = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => '357777777777772',
            'status' => 'Available',
            'hpp' => 10000000,
            'sell_price' => null,
        ]);

        $sellPhone2 = SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $flUser->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $sn2->serial_number,
            'status' => 'COMPLETED',
            'appraised_value' => 10000000,
            'target_sell_price' => null,
        ]);

        Livewire::actingAs($flUser)
            ->test(History::class)
            ->call('openTargetPriceModal', $sellPhone2->id)
            ->set('editingTargetSellPrice', '11800000')
            ->call('saveTargetSellPrice')
            ->assertHasNoErrors();

        $this->assertEquals(11800000, (int) $sellPhone2->fresh()->target_sell_price);
        $this->assertNull($sn2->fresh()->sell_price);

        $pendingFromHistory = ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn2->id)
            ->where('request_type', 'UNIT_SELL_PRICE')
            ->where('status', 'PENDING')
            ->latest('id')
            ->first();
        $this->assertNotNull($pendingFromHistory);

        // FL diblokir membuka/menjalankan Import Excel saat aturan UNIT_SELL_PRICE aktif
        $csvContent = implode("\n", [
            'ID SN,IMEI / SN,Harga Jual IMEI,Catatan Harga',
            "{$sn2->id},{$sn2->serial_number},11900000,Bypass FL",
        ]);

        Livewire::actingAs($flUser)
            ->test(SecondUnitPricing::class)
            ->call('openImportModal')
            ->assertSet('showImportModal', false)
            ->set('importFile', UploadedFile::fake()->createWithContent('fl_locked.csv', $csvContent))
            ->call('importExcel')
            ->assertSet('importSummary', null);

        $this->assertNull($sn2->fresh()->sell_price);

        // BM bypass approval saat menetapkan harga >= HPP & otomatis membatalkan pending lama
        Livewire::actingAs($bmUser)
            ->test(SecondUnitPricing::class)
            ->call('openPriceModal', $sn2->id)
            ->set('editSellPrice', '12000000')
            ->call('saveUnitPrice')
            ->assertHasNoErrors();

        $this->assertEquals(12000000.0, (float) $sn2->fresh()->sell_price);
        $this->assertSame('REJECTED', $pendingFromHistory->fresh()->status);

        // Unit 3: SerialNumberSyncService tidak langsung mengaktifkan target_sell_price FL saat aturan aktif
        Vendor::create([
            'vendor_no' => 'GSK_CUST_UMUM_RULE',
            'vendor_name' => 'CUSTOMER UMUM RULE',
            'database_source' => 'second',
        ]);

        $sellPhone3 = SellPhone::create([
            'user_id' => $this->customer->id,
            'handled_by' => $flUser->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => '357777777777773',
            'status' => 'COMPLETED',
            'appraised_value' => 10000000,
            'target_sell_price' => 11600000,
        ]);

        $sn3 = ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouseA->id,
            'serial_number' => $sellPhone3->imei,
            'status' => 'Available',
            'hpp' => 0,
            'sell_price' => null,
        ]);

        $syncService = app(SerialNumberSyncService::class);
        $syncService->syncSingleSerialNumber($sn3->id);
        $syncService->syncSingleSerialNumber($sn3->id);

        $this->assertEquals(10000000.0, (float) $sn3->fresh()->hpp);
        $this->assertNull($sn3->fresh()->sell_price);

        $pendingFromSyncCount = ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
            ->where('approvable_id', $sn3->id)
            ->where('request_type', 'UNIT_SELL_PRICE')
            ->where('status', 'PENDING')
            ->count();
        $this->assertEquals(1, $pendingFromSyncCount);
    }
}
