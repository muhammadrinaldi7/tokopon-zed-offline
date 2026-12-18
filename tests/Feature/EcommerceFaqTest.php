<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\EcommerceFaq;
use App\Models\User;
use Database\Seeders\EcommerceFaqSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EcommerceFaqTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_inserts_23_default_faqs_idempotently(): void
    {
        $this->seed(EcommerceFaqSeeder::class);
        $this->assertSame(23, EcommerceFaq::count());

        // Jalankan ulang tidak boleh menduplikasi baris
        $this->seed(EcommerceFaqSeeder::class);
        $this->assertSame(23, EcommerceFaq::count());
    }

    public function test_public_catalog_faq_endpoint_filters_active_business_unit_category_and_search(): void
    {
        config([
            'api_security.require_client_key' => true,
            'api_security.client_keys' => ['faq-test-key'],
        ]);

        $buSyihab = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            ['name' => 'Syihab Store', 'is_active' => true, 'is_visible_mobile' => true]
        );
        $buSecond = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            ['name' => 'GSK Second', 'is_active' => true, 'is_visible_mobile' => true]
        );

        $this->seed(EcommerceFaqSeeder::class);

        // Tambah FAQ khusus BU 2 dan 1 FAQ nonaktif
        EcommerceFaq::create([
            'business_unit_id' => $buSecond->id,
            'category' => EcommerceFaq::CATEGORY_TUKAR_TAMBAH,
            'question' => 'Khusus GSK Store saja?',
            'answer' => 'Ya, khusus GSK.',
            'sort_order' => 99,
            'is_active' => true,
        ]);

        EcommerceFaq::create([
            'business_unit_id' => null,
            'category' => EcommerceFaq::CATEGORY_UMUM,
            'question' => 'FAQ nonaktif rahasia?',
            'answer' => 'Tidak boleh tampil.',
            'sort_order' => 100,
            'is_active' => false,
        ]);

        $res = $this->withHeaders(['X-Client-Key' => 'faq-test-key'])
            ->getJson('/api/v1/catalog/faqs?business_unit_id=' . $buSyihab->id);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(23, 'data');

        $searchRes = $this->withHeaders(['X-Client-Key' => 'faq-test-key'])
            ->getJson('/api/v1/mobile/faqs?category=second_imei&search=IMEI');

        $searchRes->assertOk()
            ->assertJsonPath('success', true);

        $questions = collect($searchRes->json('data'))->pluck('question')->all();
        $this->assertContains('Apakah IMEI sudah terdaftar?', $questions);
        $this->assertNotContains('FAQ nonaktif rahasia?', $questions);
    }

    public function test_crm_admin_can_manage_and_reorder_faqs(): void
    {
        $role = Role::firstOrCreate(['name' => 'superadmin']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user);

        // 1. Seed defaults via endpoint CRM
        $this->post(route('crm.faqs.seed-defaults'))
            ->assertRedirect();
        $this->assertSame(23, EcommerceFaq::count());

        // 2. Create custom FAQ
        $this->post(route('crm.faqs.store'), [
            'category' => EcommerceFaq::CATEGORY_UMUM,
            'question' => 'Jam buka gerai Syihab Store?',
            'answer' => 'Setiap hari pukul 09.00 - 22.00 WITA.',
            'is_featured' => true,
            'is_active' => true,
        ])->assertRedirect();

        $faq = EcommerceFaq::where('question', 'Jam buka gerai Syihab Store?')->firstOrFail();

        // 3. Toggle active & featured
        $this->postJson(route('crm.faqs.toggle-active', $faq))
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->postJson(route('crm.faqs.toggle-featured', $faq))
            ->assertOk()
            ->assertJsonPath('is_featured', false);

        // 4. Reorder
        $this->postJson(route('crm.faqs.reorder'), [
            'orders' => [
                ['id' => $faq->id, 'sort_order' => 1],
            ],
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1, $faq->fresh()->sort_order);

        // 5. Delete
        $this->delete(route('crm.faqs.destroy', $faq))
            ->assertRedirect();
        $this->assertDatabaseMissing('ecommerce_faqs', ['id' => $faq->id]);
    }
}
