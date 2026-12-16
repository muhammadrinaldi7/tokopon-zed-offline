<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\DeviceInspection;
use App\Models\Message;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CsChatProductImeiTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $secondBu;
    protected BusinessUnit $retailBu;
    protected Warehouse $secondWh;
    protected Warehouse $retailWh;
    protected User $csUser;
    protected User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $roleCs = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $roleCs->givePermissionTo($permChat);

        $this->retailBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'mobile_category' => 'RETAIL',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'mobile_category' => 'SECOND',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->retailWh = Warehouse::create([
            'warehouse_id' => 7001,
            'name' => 'Syihab Veteran',
            'business_unit_id' => $this->retailBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->secondWh = Warehouse::create([
            'warehouse_id' => 7002,
            'name' => 'GSK Second Veteran',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->csUser = User::create([
            'name' => 'CS Support Test',
            'email' => 'cs.test@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
        ]);
        $this->csUser->assignRole($roleCs);

        $this->customerUser = User::create([
            'name' => 'Pelanggan Test',
            'email' => 'customer.test@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
    }

    public function test_customer_chat_masks_imei_and_uses_effective_second_sell_price_without_id_collision(): void
    {
        Event::fake([MessageSent::class]);

        // Produk reguler dengan ID lebih kecil agar memverifikasi tidak ada tabrakan unit_id -> product_accurate_id
        $decoyRetail = ProductAccurate::create([
            'accurate_id' => 'ACC-CHAT-REG-1',
            'database_source' => 'syihab',
            'item_no' => 'REG-001',
            'name' => 'Casing Transparan Reguler',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 50000,
            'has_sn' => false,
        ]);

        $secondSku = ProductAccurate::create([
            'accurate_id' => 'ACC-CHAT-SEC-1',
            'database_source' => 'second',
            'item_no' => 'SEC-IP13-128',
            'name' => 'HP 2ND iPhone 13 128GB Midnight',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 1000000, // sengaja berbeda dari harga per-IMEI di web!
            'has_sn' => true,
        ]);

        // Buat unit SN dengan sell_price per IMEI yang berbeda dari base_price SKU
        $sn = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'serial_number' => '356789101112345',
            'status' => 'Available',
            'base_price' => 1000000,
            'sell_price' => 7450000,
            'price_notes' => 'Mulus BH 92%',
        ]);

        DeviceInspection::create([
            'inspectable_type' => ProductSerialNumber::class,
            'inspectable_id' => $sn->id,
            'imei' => '356789101112345',
            'inspected_by' => $this->csUser->id,
            'checklist_results' => [
                ['name' => 'Battery Health', 'category' => 'Baterai', 'type' => 'text', 'value' => '92'],
            ],
            'inspected_at' => now(),
        ]);

        // Customer memulai chat dari halaman detail unit Second (mengirim unit_id, bahkan jika product_id sempat keliru)
        $initResp = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson('/api/chat/init', [
                'unit_id' => $sn->id,
                'product_id' => $decoyRetail->id,
            ]);

        $initResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.product.id', $secondSku->id)
            ->assertJsonPath('data.product.unit_id', $sn->id)
            ->assertJsonPath('data.product.unit_code', 'UNIT-' . $sn->id)
            ->assertJsonPath('data.product.masked_imei', '****2345')
            ->assertJsonPath('data.product.price', 7450000)
            ->assertJsonPath('data.product.formatted_price', 'Rp 7.450.000')
            ->assertJsonMissing(['imei' => '356789101112345']);

        $convId = $initResp->json('data.conversation_id');
        $this->assertArrayNotHasKey('imei', $initResp->json('data.product'));

        // Customer mengirim pesan dengan menautkan unit_id spesifik
        $sendResp = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/mobile/chat/conversations/{$convId}/messages", [
                'message' => 'Kak unit ini masih ready?',
                'unit_id' => $sn->id,
            ]);

        $sendResp->assertStatus(201)
            ->assertJsonPath('data.product.id', $secondSku->id)
            ->assertJsonPath('data.product.unit_id', $sn->id)
            ->assertJsonPath('data.product.masked_imei', '****2345')
            ->assertJsonPath('data.product.formatted_price', 'Rp 7.450.000');
        $this->assertArrayNotHasKey('imei', $sendResp->json('data.product'));
        $this->assertArrayNotHasKey('imei', $sendResp->json('data.metadata.product_snapshot') ?? []);

        // Verifikasi WebSocket broadcast ke channel customer TIDAK membocorkan IMEI penuh
        Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($sn) {
            return ($event->product['unit_id'] ?? null) === $sn->id
                && ($event->product['masked_imei'] ?? null) === '****2345'
                && !array_key_exists('imei', $event->product ?? [])
                && !array_key_exists('imei', $event->metadata['product_snapshot'] ?? []);
        });

        // Customer mengambil riwayat pesan via API publik -> IMEI tetap disensor, harga tetap sesuai web
        $histResp = $this->actingAs($this->customerUser, 'sanctum')
            ->getJson("/api/v1/mobile/chat/conversations/{$convId}/messages");

        $histResp->assertStatus(200);
        $msgWithProd = collect($histResp->json('data'))->first(fn($m) => !empty($m['product']));
        $this->assertNotNull($msgWithProd);
        $this->assertSame('****2345', $msgWithProd['product']['masked_imei']);
        $this->assertSame('Rp 7.450.000', $msgWithProd['product']['formatted_price']);
        $this->assertArrayNotHasKey('imei', $msgWithProd['product']);
    }

    public function test_cs_crm_sees_full_imei_and_syncs_conversation_context_and_grouped_price(): void
    {
        $secondSku = ProductAccurate::create([
            'accurate_id' => 'ACC-CHAT-SEC-2',
            'database_source' => 'second',
            'item_no' => 'SEC-IP14-128',
            'name' => 'HP 2ND iPhone 14 128GB Purple',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 0,
            'has_sn' => true,
        ]);

        $unit1 = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'serial_number' => '351111222233444',
            'status' => 'Available',
            'sell_price' => 8200000,
            'price_notes' => 'Fullset box',
        ]);

        $unit2 = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'serial_number' => '359999888877666',
            'status' => 'Available',
            'sell_price' => 8750000,
            'price_notes' => 'Like new BH 98%',
        ]);

        WarehouseStock::create([
            'variant_id' => $secondSku->id,
            'variant_type' => ProductAccurate::class,
            'warehouse_id' => $this->secondWh->id,
            'stock' => 2,
        ]);

        // 1. Cek pencarian Product Picker mode SKU -> harga tampil "Mulai dari Rp 8.200.000" (bukan Rp 0 base_price)
        $skuSearch = $this->actingAs($this->csUser)
            ->getJson('/crm/chat/search-products?mode=sku&q=iPhone+14');
        $skuSearch->assertStatus(200);
        $foundSku = collect($skuSearch->json())->firstWhere('id', $secondSku->id);
        $this->assertNotNull($foundSku);
        $this->assertSame('Mulai dari Rp 8.200.000', $foundSku['formatted_price']);

        // 2. Cek pencarian Product Picker mode Unit Second berdasarkan IMEI -> IMEI penuh tampil untuk CS
        $unitSearch = $this->actingAs($this->csUser)
            ->getJson('/crm/chat/search-products?mode=unit&q=888877666');
        $unitSearch->assertStatus(200);
        $foundUnit = collect($unitSearch->json())->firstWhere('unit_id', $unit2->id);
        $this->assertNotNull($foundUnit);
        $this->assertSame('359999888877666', $foundUnit['imei']);
        $this->assertSame('****7666', $foundUnit['masked_imei']);
        $this->assertSame('Rp 8.750.000', $foundUnit['formatted_price']);

        // 3. CS mengirim rekomendasi unit2 ke percakapan yang awalnya membahas produk lain di BU yang sama
        $conv = Conversation::create([
            'user_id' => $this->customerUser->id,
            'business_unit_id' => $this->secondBu->id,
            'product_accurate_id' => $secondSku->id,
            'status' => 'open',
        ]);

        $csSendResp = $this->actingAs($this->csUser)
            ->postJson("/crm/chat/{$conv->id}/send", [
                'message' => 'Ini unit yang BH 98% kak',
                'product_accurate_id' => $secondSku->id,
                'unit_id' => $unit2->id,
            ]);

        $csSendResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.product.unit_id', $unit2->id)
            ->assertJsonPath('message.product.imei', '359999888877666')
            ->assertJsonPath('message.product.masked_imei', '****7666')
            ->assertJsonPath('message.product.formatted_price', 'Rp 8.750.000');

        // Konteks percakapan ikut tersinkron ke unit2 terbaru
        $conv->refresh();
        $this->assertSame($unit2->id, (int) $conv->product_serial_number_id);

        // 4. CS endpoint unit-info (dipakai WS hydration) mengembalikan IMEI penuh
        $unitInfoResp = $this->actingAs($this->csUser)
            ->getJson("/crm/chat/unit-info/{$unit1->id}");
        $unitInfoResp->assertStatus(200)
            ->assertJsonPath('product.imei', '351111222233444')
            ->assertJsonPath('product.formatted_price', 'Rp 8.200.000');

        // Customer biasa (non-CS) ditolak mengakses /crm/chat/unit-info/{id}
        $this->actingAs($this->customerUser)
            ->getJson("/crm/chat/unit-info/{$unit1->id}")
            ->assertStatus(403);
    }

    public function test_crm_active_conversation_exposes_full_imei_from_init_and_unit_code_in_message(): void
    {
        $secondSku = ProductAccurate::create([
            'accurate_id' => 'ACC-CHAT-SEC-3',
            'database_source' => 'second',
            'item_no' => 'SEC-IP15-128',
            'name' => 'HP 2ND iPhone 15 128GB Black',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 0,
            'has_sn' => true,
        ]);

        $unit = ProductSerialNumber::create([
            'product_accurate_id' => $secondSku->id,
            'item_no' => $secondSku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'serial_number' => '357778889990001',
            'status' => 'Available',
            'sell_price' => 10500000,
        ]);

        // 1. Customer init chat dengan unit_id saja lalu mengirim pesan teks biasa
        $initResp = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson('/api/chat/init', [
                'unit_id' => $unit->id,
            ]);
        $initResp->assertStatus(200);
        $convId = $initResp->json('data.conversation_id');

        // Cek halaman /crm/chat mengirim activeConversation.product lengkap dengan IMEI penuh ke CS
        $crmPage = $this->actingAs($this->csUser)->get("/crm/chat?active={$convId}");
        $crmPage->assertStatus(200);
        $activeConvProp = $crmPage->original->getData()['page']['props']['activeConversation'];
        $this->assertSame($unit->id, $activeConvProp['product']['unit_id']);
        $this->assertSame('UNIT-' . $unit->id, $activeConvProp['product']['unit_code']);
        $this->assertSame('357778889990001', $activeConvProp['product']['imei']);
        $this->assertSame('Rp 10.500.000', $activeConvProp['product']['price']);

        // 2. Customer hanya menulis kode UNIT-xxx di teks pesan tanpa kirim parameter unit_id
        $conv2 = Conversation::create([
            'user_id' => $this->customerUser->id,
            'business_unit_id' => $this->secondBu->id,
            'status' => 'open',
        ]);

        $textUnitResp = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/mobile/chat/conversations/{$conv2->id}/messages", [
                'message' => "Halo kak, untuk UNIT-{$unit->id} ini apakah masih ready?",
            ]);
        $textUnitResp->assertStatus(201)
            ->assertJsonPath('data.product.unit_id', $unit->id)
            ->assertJsonPath('data.product.masked_imei', '****0001')
            ->assertJsonPath('data.product.formatted_price', 'Rp 10.500.000');
        $this->assertArrayNotHasKey('imei', $textUnitResp->json('data.product'));
    }
}
