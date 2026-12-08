<?php

namespace Tests\Feature;

use App\Livewire\Admin\Promo\Form as PromoForm;
use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\Promo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PromoFormResetTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bu = BusinessUnit::create([
            'name' => 'Test BU',
            'code' => 'TBU',
            'is_active' => true,
        ]);

        $role = Role::create(['name' => 'admin']);
        $permission = Permission::create(['name' => 'manage-promos']);
        $role->givePermissionTo($permission);

        $this->admin = User::factory()->create([
            'business_unit_id' => $this->bu->id,
        ]);
        $this->admin->assignRole($role);

        ProductAccurate::create([
            'business_unit_id' => $this->bu->id,
            'item_no' => 'SKU-NEW-01',
            'name' => 'iPhone 16 Pro',
            'accurate_id' => 'ACC-01',
        ]);

        ProductAccurate::create([
            'business_unit_id' => $this->bu->id,
            'item_no' => 'SKU-BUNDLE-NEW',
            'name' => 'Charger 20W',
            'accurate_id' => 'ACC-02',
        ]);
    }

    public function test_reset_skus_and_reset_bundle_skus_clear_selections_and_sync_on_save(): void
    {
        $promo = Promo::create([
            'business_unit_id' => $this->bu->id,
            'name' => 'Promo Reset Test',
            'category' => 'internal',
            'accurate_account_no' => '40.02.003',
            'discount_type' => 'fixed',
            'discount_value' => 100000,
            'is_multiply' => false,
            'is_combinable' => true,
            'apply_to_all_items' => false,
            'is_bundle' => true,
            'bundle_discount_type' => 'fixed',
            'bundle_discount_value' => 50000,
            'is_active' => true,
        ]);

        $promo->skus()->createMany([
            ['sku' => 'SKU-OLD-01'],
            ['sku' => 'SKU-OLD-02'],
        ]);

        $promo->bundleSkus()->createMany([
            ['sku' => 'BUNDLE-OLD-01'],
            ['sku' => 'BUNDLE-OLD-02'],
        ]);

        $component = Livewire::actingAs($this->admin)
            ->test(PromoForm::class, ['promo' => $promo])
            ->assertCount('selected_skus', 2)
            ->assertCount('selected_bundle_skus', 2)
            ->assertSee('Reset Semua (2)')
            ->set('search_sku', 'iPhone')
            ->set('search_bundle_sku', 'Charger')
            ->call('resetSkus')
            ->assertSet('selected_skus', [])
            ->assertSet('search_sku', '')
            ->assertSet('sku_search_results', [])
            ->call('resetBundleSkus')
            ->assertSet('selected_bundle_skus', [])
            ->assertSet('search_bundle_sku', '')
            ->assertSet('bundle_sku_search_results', [])
            ->assertDontSee('Reset Semua (');

        // Tambah item baru lalu simpan -> SKU lama harus terhapus dan diganti SKU baru
        $component->call('addSku', 'SKU-NEW-01', 'iPhone 16 Pro')
            ->call('addBundleSku', 'SKU-BUNDLE-NEW', 'Charger 20W')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.promos.index'));

        $this->assertDatabaseMissing('promo_skus', ['promo_id' => $promo->id, 'sku' => 'SKU-OLD-01']);
        $this->assertDatabaseMissing('promo_skus', ['promo_id' => $promo->id, 'sku' => 'SKU-OLD-02']);
        $this->assertDatabaseHas('promo_skus', ['promo_id' => $promo->id, 'sku' => 'SKU-NEW-01']);

        $this->assertDatabaseMissing('promo_bundle_skus', ['promo_id' => $promo->id, 'sku' => 'BUNDLE-OLD-01']);
        $this->assertDatabaseMissing('promo_bundle_skus', ['promo_id' => $promo->id, 'sku' => 'BUNDLE-OLD-02']);
        $this->assertDatabaseHas('promo_bundle_skus', ['promo_id' => $promo->id, 'sku' => 'SKU-BUNDLE-NEW']);
    }
}
