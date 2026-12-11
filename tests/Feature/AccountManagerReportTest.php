<?php

namespace Tests\Feature;

use App\Livewire\Zoffline\Reporting\AccountManagerReport;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\MarketingPromo;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductAccurate;
use App\Models\Promo;
use App\Models\User;
use App\Services\MarketingPromoAnalysisService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountManagerReportTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu;
    protected User $user;
    protected Branch $branchA;
    protected Branch $branchB;
    protected ProductAccurate $hpProduct;
    protected ProductAccurate $accProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bu = BusinessUnit::create([
            'name' => 'Unit Utama',
            'code' => 'UU',
            'is_active' => true,
        ]);

        $this->branchA = Branch::create([
            'name' => 'Cabang Alpha',
            'business_unit_id' => $this->bu->id,
        ]);

        $this->branchB = Branch::create([
            'name' => 'Cabang Beta',
            'business_unit_id' => $this->bu->id,
        ]);

        $role = Role::create(['name' => 'admin']);
        $viewPerm = Permission::create(['name' => 'view-reporting']);
        $managePromosPerm = Permission::create(['name' => 'manage-promos']);
        $role->givePermissionTo([$viewPerm, $managePromosPerm]);

        $this->user = User::factory()->create([
            'email' => 'am@test.com',
            'business_unit_id' => $this->bu->id,
        ]);
        $this->user->assignRole($role);

        $this->hpProduct = ProductAccurate::create([
            'item_no' => 'HP-001',
            'name' => 'iPhone 15 128GB - Black',
            'accurate_id' => 'ACC-HP-001',
            'brandName' => 'Apple',
            'categoryName' => 'HP NEW',
            'business_unit_id' => $this->bu->id,
        ]);

        $this->accProduct = ProductAccurate::create([
            'item_no' => 'ACC-001',
            'name' => 'Case Silicone iPhone 15',
            'accurate_id' => 'ACC-CASE-001',
            'brandName' => 'Apple',
            'categoryName' => 'AKSESORIS',
            'business_unit_id' => $this->bu->id,
        ]);
    }

    private function createOrderWithItem(
        string $orderNumber,
        string $date,
        ProductAccurate $product,
        int $qty,
        float $price,
        string $branchName = 'Cabang Alpha',
        ?Promo $promo = null,
        float $promoDiscount = 0.0
    ): Order {
        $subtotal = $qty * $price;
        $order = Order::create([
            'order_number' => $orderNumber,
            'business_unit_id' => $this->bu->id,
            'user_id' => $this->user->id,
            'order_status' => 'COMPLETED',
            'order_date' => $date,
            'total_amount' => $subtotal,
            'grand_total' => $subtotal - $promoDiscount,
            'shipping_address_snapshot' => ['store' => $branchName],
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_name' => $product->name,
            'qty' => $qty,
            'price_at_checkout' => $price,
            'subtotal' => $subtotal,
            'promo_discount_amount' => $promoDiscount,
            'product_variant_type' => ProductAccurate::class,
            'product_variant_id' => $product->id,
        ]);

        if ($promo && $promoDiscount > 0) {
            $order->promos()->attach($promo->id, ['discount_applied' => $promoDiscount]);
            $item->promos()->attach($promo->id, [
                'discount_amount' => $promoDiscount,
                'serial_number' => 'SN-' . $orderNumber,
                'vendor_name' => 'Apple',
            ]);
        }

        return $order;
    }

    public function test_marketing_promo_custom_range_override_and_reset(): void
    {
        $service = app(MarketingPromoAnalysisService::class);

        $promo = MarketingPromo::create([
            'name' => 'IG Promo iPhone',
            'business_unit_id' => $this->bu->id,
            'posted_at' => '2026-12-05',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-07',
            'scope' => 'sku',
            'created_by' => $this->user->id,
        ]);
        $promo->skus()->create(['product_accurate_id' => $this->hpProduct->id]);

        // Default before: Dec 2..4 (3 days), Default promo: Dec 5..7 (3 days)
        $this->createOrderWithItem('ORD-DEF-B1', '2026-12-03', $this->hpProduct, 1, 10000000);
        $this->createOrderWithItem('ORD-DEF-P1', '2026-12-06', $this->hpProduct, 2, 10000000);

        // Extra orders for non-adjacent custom range & overlapping range
        $this->createOrderWithItem('ORD-CUST-1', '2026-11-10', $this->hpProduct, 4, 10000000);
        $this->createOrderWithItem('ORD-CUST-2', '2026-11-11', $this->hpProduct, 1, 10000000);

        $refToday = Carbon::parse('2026-12-10');

        $defaultAnalysis = $service->analyze($promo, null, $refToday);
        $this->assertFalse($defaultAnalysis['periods']['is_custom']);
        $this->assertSame(1, $defaultAnalysis['totals']['qty_before']);
        $this->assertSame(2, $defaultAnalysis['totals']['qty_promo']);

        // Custom range: unequal days & reversed/overlapping check
        $customAnalysis = $service->analyze($promo, null, $refToday, [
            'before_start' => '2026-11-10',
            'before_end' => '2026-11-11',
            'promo_start' => '2026-11-11',
            'promo_end' => '2026-12-07',
        ]);
        $this->assertTrue($customAnalysis['periods']['is_custom']);
        $this->assertSame(2, $customAnalysis['periods']['before_days']);
        $this->assertSame(27, $customAnalysis['periods']['promo_days']);
        // 4 + 1 = 5 in before; 1 (Nov 11 overlap) + 1 (Dec 3) + 2 (Dec 6) = 4 in promo
        $this->assertSame(5, $customAnalysis['totals']['qty_before']);
        $this->assertSame(4, $customAnalysis['totals']['qty_promo']);

        // Invalid range: before_end < before_start
        $invalidAnalysis = $service->analyze($promo, null, $refToday, [
            'before_start' => '2026-11-15',
            'before_end' => '2026-11-10',
            'promo_start' => '2026-12-05',
            'promo_end' => '2026-12-07',
        ]);
        $this->assertSame('CUSTOM_INVALID', $invalidAnalysis['periods']['status']);
        $this->assertSame(0, $invalidAnalysis['periods']['days']);
    }

    public function test_real_promo_analysis_includes_all_categories_and_tracks_pos_usage(): void
    {
        $service = app(MarketingPromoAnalysisService::class);

        $realPromo = Promo::create([
            'name' => 'Promo Paket Akhir Tahun',
            'code' => 'YE2026',
            'business_unit_id' => $this->bu->id,
            'category' => 'internal',
            'discount_type' => 'fixed',
            'discount_value' => 100000,
            'start_date' => '2026-12-05 00:00:00',
            'end_date' => '2026-12-07 23:59:59',
            'is_active' => true,
            'apply_to_all_items' => false,
        ]);
        $realPromo->skus()->create(['sku' => $this->hpProduct->item_no]);
        $realPromo->skus()->create(['sku' => $this->accProduct->item_no]);

        // Before period (Dec 2..4): 1 HP + 2 Accessories
        $this->createOrderWithItem('ORD-R-B1', '2026-12-02', $this->hpProduct, 1, 10000000);
        $this->createOrderWithItem('ORD-R-B2', '2026-12-03', $this->accProduct, 2, 200000);

        // Promo period (Dec 5..7):
        // - 2 HP without promo at cashier
        $this->createOrderWithItem('ORD-R-P1', '2026-12-05', $this->hpProduct, 2, 10000000);
        // - 1 Accessory WITH promo at cashier (discount 100k)
        $this->createOrderWithItem('ORD-R-P2', '2026-12-06', $this->accProduct, 1, 200000, 'Cabang Alpha', $realPromo, 100000);

        $analysis = $service->analyzeRealPromo($realPromo, null, Carbon::parse('2026-12-10'));

        $this->assertSame('real', $analysis['promo_type']);
        $this->assertSame('PROMO SELESAI', $analysis['periods']['status']);
        // Includes both HP NEW and AKSESORIS categories
        $this->assertCount(2, $analysis['rows']);
        $this->assertSame(3, $analysis['totals']['qty_before']);
        $this->assertSame(3, $analysis['totals']['qty_promo']);
        $this->assertSame(10400000.0, $analysis['totals']['amount_before']);
        $this->assertSame(20100000.0, $analysis['totals']['amount_promo']);

        // POS usage reflects only the order that actually claimed the promo
        $this->assertSame(1, $analysis['promo_usage']['orders_count']);
        $this->assertSame(1, $analysis['promo_usage']['claimed_qty']);
        $this->assertSame(100000.0, $analysis['promo_usage']['total_discount']);
        $this->assertSame(100000.0, $analysis['promo_usage']['claimed_amount']);
    }

    public function test_real_promo_apply_to_all_items_and_branch_restriction(): void
    {
        $service = app(MarketingPromoAnalysisService::class);

        $realPromo = Promo::create([
            'name' => 'Promo Khusus Cabang Alpha',
            'code' => 'ALPHAONLY',
            'business_unit_id' => $this->bu->id,
            'category' => 'internal',
            'discount_type' => 'fixed',
            'discount_value' => 50000,
            'start_date' => '2026-12-05 00:00:00',
            'end_date' => '2026-12-06 23:59:59',
            'is_active' => true,
            'apply_to_all_items' => true,
        ]);
        $realPromo->branches()->attach($this->branchA->id);

        // Before: Dec 3..4
        $this->createOrderWithItem('ORD-BR-A1', '2026-12-04', $this->accProduct, 2, 150000, 'Cabang Alpha');
        $this->createOrderWithItem('ORD-BR-B1', '2026-12-04', $this->accProduct, 5, 150000, 'Cabang Beta');

        // Promo: Dec 5..6
        $this->createOrderWithItem('ORD-BR-A2', '2026-12-05', $this->hpProduct, 1, 10000000, 'Cabang Alpha', $realPromo, 50000);
        $this->createOrderWithItem('ORD-BR-B2', '2026-12-05', $this->hpProduct, 3, 10000000, 'Cabang Beta', $realPromo, 50000);

        // Without explicit branch filter, should restrict to Cabang Alpha
        $analysis = $service->analyzeRealPromo($realPromo, null, Carbon::parse('2026-12-10'));
        $this->assertSame(['Cabang Alpha'], $analysis['promo_branches']);
        $this->assertSame(2, $analysis['totals']['qty_before']);
        $this->assertSame(1, $analysis['totals']['qty_promo']);
        $this->assertSame(1, $analysis['promo_usage']['orders_count']);
    }

    public function test_real_promo_without_schedule_can_be_analyzed_with_custom_range(): void
    {
        $service = app(MarketingPromoAnalysisService::class);

        $realPromo = Promo::create([
            'name' => 'Promo Tanpa Jadwal',
            'code' => 'NOJADWAL',
            'business_unit_id' => $this->bu->id,
            'category' => 'internal',
            'discount_type' => 'fixed',
            'discount_value' => 25000,
            'start_date' => null,
            'end_date' => null,
            'is_active' => true,
            'apply_to_all_items' => true,
        ]);

        $this->createOrderWithItem('ORD-NJ-1', '2026-12-01', $this->accProduct, 2, 100000);
        $this->createOrderWithItem('ORD-NJ-2', '2026-12-05', $this->accProduct, 5, 100000, 'Cabang Alpha', $realPromo, 25000);

        $default = $service->analyzeRealPromo($realPromo, null, Carbon::parse('2026-12-10'));
        $this->assertSame('TANPA JADWAL', $default['periods']['status']);
        $this->assertSame(0, $default['periods']['days']);

        $custom = $service->analyzeRealPromo($realPromo, null, Carbon::parse('2026-12-10'), [
            'before_start' => '2026-12-01',
            'before_end' => '2026-12-02',
            'promo_start' => '2026-12-05',
            'promo_end' => '2026-12-06',
        ]);
        $this->assertSame('CUSTOM RANGE', $custom['periods']['status']);
        $this->assertSame(2, $custom['totals']['qty_before']);
        $this->assertSame(5, $custom['totals']['qty_promo']);
        $this->assertSame(25000.0, $custom['promo_usage']['total_discount']);
    }

    public function test_livewire_account_manager_report_tabs_custom_range_and_excel_export(): void
    {
        $igPromo = MarketingPromo::create([
            'name' => 'IG Campaign Test',
            'business_unit_id' => $this->bu->id,
            'posted_at' => '2026-12-05',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-07',
            'scope' => 'sku',
            'created_by' => $this->user->id,
        ]);
        $igPromo->skus()->create(['product_accurate_id' => $this->hpProduct->id]);

        $realPromo = Promo::create([
            'name' => 'POS Promo Test',
            'code' => 'POSTEST',
            'business_unit_id' => $this->bu->id,
            'category' => 'internal',
            'discount_type' => 'fixed',
            'discount_value' => 50000,
            'start_date' => '2026-12-05 00:00:00',
            'end_date' => '2026-12-07 23:59:59',
            'is_active' => true,
            'apply_to_all_items' => true,
        ]);

        $this->createOrderWithItem('ORD-LW-1', '2026-12-03', $this->hpProduct, 1, 10000000);
        $this->createOrderWithItem('ORD-LW-2', '2026-12-06', $this->hpProduct, 2, 10000000, 'Cabang Alpha', $realPromo, 50000);

        $response = $this->actingAs($this->user)->get(route('reporting.account-manager'));
        $response->assertStatus(200);

        $component = Livewire::actingAs($this->user)
            ->test(AccountManagerReport::class)
            ->assertSet('activeTab', 'ig')
            ->assertSet('showPromoList', true)
            ->assertSee('Daftar Promo IG')
            ->call('togglePromoList')
            ->assertSet('showPromoList', false)
            ->call('enableCustomRange')
            ->assertSet('useCustomRange', true)
            ->set('customBeforeStart', '2026-12-02')
            ->set('customBeforeEnd', '2026-12-04')
            ->set('customPromoStart', '2026-12-05')
            ->set('customPromoEnd', '2026-12-07')
            ->call('applyCustomRange')
            ->assertSet('customRangeError', null)
            ->call('exportExcel')
            ->assertFileDownloaded('analisis_promo_ig_ig-campaign-test_' . now()->format('Ymd') . '.xlsx')
            ->call('resetCustomRange')
            ->assertSet('useCustomRange', false)
            ->call('switchTab', 'real')
            ->assertSet('activeTab', 'real')
            ->assertSee('Daftar Promo Riil (POS)')
            ->assertSee('Realisasi Pemakaian Promo di Kasir (POS)')
            ->set('promoSearch', 'POSTEST')
            ->assertSee('POS Promo Test')
            ->call('enableCustomRange')
            ->call('applyCustomRange')
            ->call('exportExcel')
            ->assertFileDownloaded('analisis_promo_riil_pos-promo-test_' . now()->format('Ymd') . '.xlsx');

        $this->assertNotNull($component);
    }
}
