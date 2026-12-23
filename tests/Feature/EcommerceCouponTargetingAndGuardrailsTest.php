<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\EcommerceCoupon;
use App\Models\EcommerceFlashSale;
use App\Models\EcommerceFlashSaleItem;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductAccurate;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EcommerceCouponTargetingAndGuardrailsTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu;
    protected Warehouse $warehouse;
    protected PaymentMethod $paymentMethod;
    protected User $admin;
    protected User $customer;
    protected ProductAccurate $applePhone;
    protected ProductAccurate $samsungPhone;
    protected ProductAccurate $accessory;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $manageVoucherPerm = Permission::firstOrCreate(['name' => 'manage-vouchers', 'guard_name' => 'web']);
        $quickVoucherPerm = Permission::firstOrCreate(['name' => 'create-cs-quick-voucher', 'guard_name' => 'web']);
        $accessCsChatPerm = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'voucher_tester', 'guard_name' => 'web']);
        $role->givePermissionTo([$manageVoucherPerm, $quickVoucherPerm, $accessCsChatPerm]);

        $this->bu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'BARU',
            ]
        );

        $this->warehouse = Warehouse::create([
            'warehouse_id' => 9301,
            'name' => 'Syihab Banjarmasin',
            'business_unit_id' => $this->bu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
        ]);

        $this->paymentMethod = PaymentMethod::create([
            'name' => 'BCA Syihab',
            'bank_name' => 'BCA',
            'account_number' => '1122334455',
            'account_owner' => 'PT Syihab',
            'business_unit_id' => $this->bu->id,
            'is_active' => true,
            'is_visible_mobile' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Admin Voucher',
            'email' => 'admin.voucher@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->bu->id,
        ]);
        $this->admin->assignRole($role);

        $this->customer = User::create([
            'name' => 'Customer Voucher',
            'email' => 'customer.voucher@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        UserProfile::create([
            'user_id' => $this->customer->id,
            'full_name' => 'Customer Voucher',
            'phone_number' => '081200001111',
            'address' => 'Jl. Lambung Mangkurat',
        ]);

        $this->applePhone = ProductAccurate::create([
            'accurate_id' => 'V-APL-1',
            'database_source' => 'syihab',
            'item_no' => 'APL-IPH16',
            'name' => 'HP IPHONE 16 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 15000000,
            'stock' => 5,
            'has_sn' => false,
            'business_unit_id' => $this->bu->id,
        ]);

        $this->samsungPhone = ProductAccurate::create([
            'accurate_id' => 'V-SAM-1',
            'database_source' => 'syihab',
            'item_no' => 'SAM-S25',
            'name' => 'HP SAMSUNG S25 256GB',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 10000000,
            'stock' => 5,
            'has_sn' => false,
            'business_unit_id' => $this->bu->id,
        ]);

        $this->accessory = ProductAccurate::create([
            'accurate_id' => 'V-ACC-1',
            'database_source' => 'syihab',
            'item_no' => 'ACC-CHG-20W',
            'name' => 'CHARGER 20W ORIGINAL',
            'brandName' => 'APPLE',
            'categoryName' => 'AKSESORIS',
            'base_price' => 500000,
            'stock' => 10,
            'has_sn' => false,
            'business_unit_id' => $this->bu->id,
        ]);

        foreach ([$this->applePhone, $this->samsungPhone, $this->accessory] as $p) {
            WarehouseStock::create([
                'warehouse_id' => $this->warehouse->id,
                'variant_id' => $p->id,
                'variant_type' => ProductAccurate::class,
                'stock' => $p->stock,
            ]);
        }
    }

    public function test_private_and_cs_quick_vouchers_are_hidden_from_public_list_but_valid_by_code(): void
    {
        EcommerceCoupon::create([
            'code' => 'PUBLIC100',
            'title' => 'Promo Publik',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 100000,
            'min_purchase_amount' => 500000,
            'is_active' => true,
            'is_public' => true,
            'source' => EcommerceCoupon::SOURCE_MARKETING,
        ]);

        // Generate quick voucher via CS endpoint (PERCENTAGE 10% juga harus didukung!)
        $quickResp = $this->actingAs($this->admin)
            ->postJson('/crm/chat/quick-voucher', [
                'discount_type' => 'PERCENTAGE',
                'discount_amount' => 10,
                'min_order_amount' => 100000,
                'title' => 'Deal Khusus WA',
            ]);

        $quickResp->assertStatus(200)
            ->assertJsonPath('success', true);

        $csCode = $quickResp->json('coupon.code');
        $csCoupon = EcommerceCoupon::where('code', $csCode)->firstOrFail();
        $this->assertFalse((bool) $csCoupon->is_public);
        $this->assertSame(EcommerceCoupon::SOURCE_CS_QUICK, $csCoupon->source);
        $this->assertFalse((bool) $csCoupon->allow_stack_flash_sale);

        // Daftar publik hanya menampilkan PUBLIC100
        $availResp = $this->getJson('/api/v1/mobile/coupons/available?subtotal=2000000');
        $availResp->assertStatus(200);
        $codes = collect($availResp->json('data'))->pluck('code')->all();
        $this->assertContains('PUBLIC100', $codes);
        $this->assertNotContains($csCode, $codes);

        // Namun jika customer mengetik kode rahasia CS di /validate, tetap valid!
        $validateResp = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/coupons/validate', [
                'code' => $csCode,
                'subtotal' => 1000000,
            ]);

        $validateResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.discount_amount', 100000);
    }

    public function test_brand_category_and_product_scopes_calculate_discount_only_on_eligible_subtotal(): void
    {
        EcommerceCoupon::create([
            'code' => 'SAMSUNGPCT',
            'title' => 'Diskon 10% Samsung',
            'type' => EcommerceCoupon::TYPE_PRODUCT_PERCENT,
            'discount_value' => 10,
            'min_purchase_amount' => 1000000,
            'is_active' => true,
            'is_public' => true,
            'scope_type' => EcommerceCoupon::SCOPE_BRANDS,
            'scope_values' => ['SAMSUNG'],
        ]);

        EcommerceCoupon::create([
            'code' => 'AKSESORIS50',
            'title' => 'Potongan Aksesoris 50rb',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 50000,
            'min_purchase_amount' => 200000,
            'is_active' => true,
            'is_public' => true,
            'scope_type' => EcommerceCoupon::SCOPE_CATEGORIES,
            'scope_values' => ['AKSESORIS'],
        ]);

        EcommerceCoupon::create([
            'code' => 'ONLYSKU',
            'title' => 'Khusus SKU Apple iPhone 16',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 200000,
            'min_purchase_amount' => 0,
            'is_active' => true,
            'is_public' => true,
            'scope_type' => EcommerceCoupon::SCOPE_PRODUCTS,
            'scope_values' => [$this->applePhone->id],
        ]);

        // 1. Keranjang hanya Apple -> ditolak kupon Samsung
        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'SAMSUNGPCT',
            'subtotal' => 15000000,
            'items' => [['product_id' => $this->applePhone->id, 'qty' => 1, 'subtotal' => 15000000]],
        ])->assertStatus(422)->assertJsonPath('success', false);

        // 2. Keranjang campuran Apple (15jt) + Samsung (10jt) -> 10% dihitung HANYA dari Samsung (1jt, bukan 2.5jt)
        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'SAMSUNGPCT',
            'subtotal' => 25000000,
            'items' => [
                ['product_id' => $this->applePhone->id, 'qty' => 1, 'subtotal' => 15000000],
                ['product_id' => $this->samsungPhone->id, 'qty' => 1, 'subtotal' => 10000000],
            ],
        ])->assertStatus(200)
            ->assertJsonPath('data.discount_amount', 1000000);

        // 3. Kategori AKSESORIS cocok
        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'AKSESORIS50',
            'subtotal' => 500000,
            'items' => [['product_id' => $this->accessory->id, 'qty' => 1, 'subtotal' => 500000]],
        ])->assertStatus(200)->assertJsonPath('data.discount_amount', 50000);

        // 4. Produk SKU spesifik menolak Samsung, menerima Apple iPhone 16
        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'ONLYSKU',
            'subtotal' => 10000000,
            'items' => [['product_id' => $this->samsungPhone->id, 'qty' => 1, 'subtotal' => 10000000]],
        ])->assertStatus(422);

        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'ONLYSKU',
            'subtotal' => 15000000,
            'items' => [['product_id' => $this->applePhone->id, 'qty' => 1, 'subtotal' => 15000000]],
        ])->assertStatus(200)->assertJsonPath('data.discount_amount', 200000);
    }

    public function test_flash_sale_anti_stacking_enforced_in_validate_and_checkout(): void
    {
        $fs = EcommerceFlashSale::create([
            'title' => 'FS Live',
            'business_unit_id' => $this->bu->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHours(2),
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $fs->id,
            'product_accurate_id' => $this->samsungPhone->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 9200000,
            'original_price' => 10000000,
            'quota_stock' => 5,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        EcommerceCoupon::create([
            'code' => 'NOSTACK',
            'title' => 'Tidak Bisa Gabung FS',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 300000,
            'min_purchase_amount' => 1000000,
            'is_active' => true,
            'is_public' => true,
            'allow_stack_flash_sale' => false,
        ]);

        EcommerceCoupon::create([
            'code' => 'CANSTACK',
            'title' => 'Boleh Gabung FS',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 100000,
            'min_purchase_amount' => 1000000,
            'is_active' => true,
            'is_public' => true,
            'allow_stack_flash_sale' => true,
        ]);

        // Validate menolak NOSTACK pada item Flash Sale, menerima CANSTACK
        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'NOSTACK',
            'subtotal' => 9200000,
            'items' => [['product_id' => $this->samsungPhone->id, 'qty' => 1, 'subtotal' => 9200000]],
        ])->assertStatus(422);

        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'CANSTACK',
            'subtotal' => 9200000,
            'items' => [['product_id' => $this->samsungPhone->id, 'qty' => 1, 'subtotal' => 9200000]],
        ])->assertStatus(200)->assertJsonPath('data.discount_amount', 100000);

        // Checkout juga menolak NOSTACK untuk produk Flash Sale
        $baseCheckout = [
            'business_unit_id' => $this->bu->id,
            'payment_method_id' => $this->paymentMethod->id,
            'fulfillment_type' => 'DELIVERY',
            'shipping_cost' => 0,
            'shipping_address' => [
                'name' => 'Customer Voucher',
                'phone' => '081200001111',
                'address' => 'Jl. Ahmad Yani',
                'city' => 'Banjarmasin',
            ],
            'items' => [['product_accurate_id' => $this->samsungPhone->id, 'qty' => 1]],
        ];

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/orders/checkout', array_merge($baseCheckout, ['coupon_code' => 'NOSTACK']))
            ->assertStatus(422);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/orders/checkout', array_merge($baseCheckout, ['coupon_code' => 'CANSTACK']))
            ->assertStatus(201)
            ->assertJsonPath('data.coupon_discount_amount', 100000);
    }

    public function test_fulfillment_scope_and_first_order_only_are_enforced(): void
    {
        EcommerceCoupon::create([
            'code' => 'PICKUPONLY',
            'title' => 'Khusus Ambil Toko',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 100000,
            'min_purchase_amount' => 500000,
            'is_active' => true,
            'is_public' => true,
            'fulfillment_scope' => EcommerceCoupon::FULFILLMENT_PICKUP,
        ]);

        EcommerceCoupon::create([
            'code' => 'NEWBIE50',
            'title' => 'Khusus Pembeli Pertama',
            'type' => EcommerceCoupon::TYPE_PRODUCT_FIXED,
            'discount_value' => 50000,
            'min_purchase_amount' => 200000,
            'is_active' => true,
            'is_public' => true,
            'first_order_only' => true,
        ]);

        // PickupOnly ditolak saat DELIVERY, diterima saat PICK_UP
        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'PICKUPONLY',
            'subtotal' => 1000000,
            'fulfillment_type' => 'DELIVERY',
        ])->assertStatus(422);

        $this->postJson('/api/v1/mobile/coupons/validate', [
            'code' => 'PICKUPONLY',
            'subtotal' => 1000000,
            'fulfillment_type' => 'PICK_UP',
        ])->assertStatus(200);

        // Customer belum punya order -> NEWBIE50 valid
        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/coupons/validate', [
                'code' => 'NEWBIE50',
                'subtotal' => 500000,
            ])->assertStatus(200);

        // Buat 1 order aktif/selesai untuk customer -> NEWBIE50 ditolak
        Order::create([
            'business_unit_id' => $this->bu->id,
            'user_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_number' => 'ORD-PRIOR-001',
            'order_date' => now()->format('Y-m-d'),
            'total_amount' => 500000,
            'shipping_cost' => 0,
            'discount_amount' => 0,
            'grand_total' => 500000,
            'order_status' => 'COMPLETED',
            'fulfillment_type' => 'DELIVERY',
            'order_channel' => 'MOBILE_APP',
            'shipping_address_snapshot' => [
                'name' => 'Customer Voucher',
                'phone' => '081200001111',
                'address' => 'Jl. Ahmad Yani',
                'city' => 'Banjarmasin',
            ],
        ]);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/mobile/coupons/validate', [
                'code' => 'NEWBIE50',
                'subtotal' => 500000,
            ])->assertStatus(422);
    }

    public function test_crm_voucher_controller_rejects_percent_over_100_and_persists_targeting(): void
    {
        // Reject discount_value > 100 on PERCENT type
        $this->actingAs($this->admin)
            ->post('/crm/vouchers', [
                'code' => 'BADPCT',
                'title' => 'Salah Input',
                'type' => EcommerceCoupon::TYPE_PRODUCT_PERCENT,
                'discount_value' => 150,
            ])
            ->assertSessionHasErrors(['discount_value']);

        // Valid create with targeting & guardrails
        $this->actingAs($this->admin)
            ->post('/crm/vouchers', [
                'code' => 'VIPBRAND',
                'title' => 'Promo VIP Samsung',
                'type' => EcommerceCoupon::TYPE_PRODUCT_PERCENT,
                'discount_value' => 15,
                'max_discount_amount' => 500000,
                'min_purchase_amount' => 2000000,
                'is_active' => true,
                'is_public' => false,
                'scope_type' => EcommerceCoupon::SCOPE_BRANDS,
                'scope_values' => ['SAMSUNG'],
                'allow_stack_flash_sale' => false,
                'fulfillment_scope' => EcommerceCoupon::FULFILLMENT_PICKUP,
                'first_order_only' => true,
            ])
            ->assertSessionHasNoErrors();

        $saved = EcommerceCoupon::where('code', 'VIPBRAND')->firstOrFail();
        $this->assertFalse((bool) $saved->is_public);
        $this->assertSame(EcommerceCoupon::SOURCE_MARKETING, $saved->source);
        $this->assertSame(EcommerceCoupon::SCOPE_BRANDS, $saved->scope_type);
        $this->assertSame(['SAMSUNG'], $saved->scope_values);
        $this->assertFalse((bool) $saved->allow_stack_flash_sale);
        $this->assertSame(EcommerceCoupon::FULFILLMENT_PICKUP, $saved->fulfillment_scope);
        $this->assertTrue((bool) $saved->first_order_only);
    }
}
