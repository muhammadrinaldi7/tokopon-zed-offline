<?php

namespace Tests\Feature;

use App\Livewire\Pages\SellPhoneDetail;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\Employe;
use App\Models\Order;
use App\Models\SellPhone;
use App\Models\SellPhoneSalesLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SellPhoneDetailEditSalesTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu1;
    protected BusinessUnit $bu2;
    protected Branch $branchA;
    protected Branch $branchB;
    protected Employe $salesOld;
    protected Employe $salesNewSameBranch;
    protected Employe $salesAllBranchSameBu;
    protected Employe $salesOtherBranch;
    protected Employe $salesOtherBu;
    protected Employe $salesInactive;
    protected User $customer;
    protected User $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bu1 = BusinessUnit::firstOrCreate(
            ['code' => 'second'],
            ['name' => 'GSK Second', 'is_active' => true]
        );

        $this->bu2 = BusinessUnit::firstOrCreate(
            ['code' => 'syihab'],
            ['name' => 'Syihab', 'is_active' => true]
        );

        $this->branchA = Branch::create([
            'branch_id' => 101,
            'name' => 'Cabang Banjarbaru',
            'business_unit_id' => $this->bu1->id,
        ]);

        $this->branchB = Branch::create([
            'branch_id' => 102,
            'name' => 'Cabang Banjarmasin',
            'business_unit_id' => $this->bu1->id,
        ]);

        Permission::firstOrCreate(['name' => 'edit-order-salesman', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);

        $this->customer = User::factory()->create();
        $this->handler = User::factory()->create([
            'business_unit_id' => $this->bu1->id,
            'branch_id' => $this->branchA->id,
        ]);

        $this->salesOld = Employe::create([
            'employee_no' => 'EMP-001',
            'name' => 'Sales Lama',
            'is_active' => true,
            'business_unit_id' => $this->bu1->id,
            'branch_id' => $this->branchA->id,
        ]);

        $this->salesNewSameBranch = Employe::create([
            'employee_no' => 'EMP-002',
            'name' => 'Sales Baru Satu Cabang',
            'is_active' => true,
            'business_unit_id' => $this->bu1->id,
            'branch_id' => $this->branchA->id,
        ]);

        $this->salesAllBranchSameBu = Employe::create([
            'employee_no' => 'EMP-003',
            'name' => 'Sales Lintas Cabang BU1',
            'is_active' => true,
            'business_unit_id' => $this->bu1->id,
            'branch_id' => null,
        ]);

        $this->salesOtherBranch = Employe::create([
            'employee_no' => 'EMP-004',
            'name' => 'Sales Cabang Lain',
            'is_active' => true,
            'business_unit_id' => $this->bu1->id,
            'branch_id' => $this->branchB->id,
        ]);

        $this->salesOtherBu = Employe::create([
            'employee_no' => 'EMP-005',
            'name' => 'Sales BU Lain',
            'is_active' => true,
            'business_unit_id' => $this->bu2->id,
            'branch_id' => $this->branchA->id,
        ]);

        $this->salesInactive = Employe::create([
            'employee_no' => 'EMP-006',
            'name' => 'Sales Nonaktif',
            'is_active' => false,
            'business_unit_id' => $this->bu1->id,
            'branch_id' => $this->branchA->id,
        ]);
    }

    protected function makeSellPhone(array $overrides = []): SellPhone
    {
        return SellPhone::create(array_merge([
            'user_id' => $this->customer->id,
            'handled_by' => $this->handler->id,
            'sales_id' => $this->salesOld->id,
            'business_unit_id' => $this->bu1->id,
            'branch_id' => $this->branchA->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 13',
            'appraised_value' => 7000000,
            'status' => 'COMPLETED',
        ], $overrides));
    }

    public function test_user_with_permission_can_update_sales_on_completed_sell_phone_without_changing_linked_order(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('edit-order-salesman');

        $linkedOrder = Order::create([
            'user_id' => $this->customer->id,
            'sales_id' => $this->salesOld->id,
            'order_number' => 'TKP-TEST-001',
            'total_amount' => 10000000,
            'shipping_cost' => 0,
            'discount_amount' => 0,
            'grand_total' => 10000000,
            'order_status' => 'COMPLETED',
            'shipping_address_snapshot' => json_encode(['address' => 'Test']),
        ]);

        $sellPhone = $this->makeSellPhone([
            'is_trade_in' => true,
            'linked_order_id' => $linkedOrder->id,
        ]);

        $this->actingAs($actor);

        Livewire::test(SellPhoneDetail::class, ['sellPhone' => $sellPhone])
            ->assertSee('Ubah Sales')
            ->call('openEditSalesModal')
            ->assertSet('showEditSalesModal', true)
            ->call('selectNewSales', $this->salesNewSameBranch->id)
            ->set('editSalesNotes', 'Koreksi salah pilih sales')
            ->call('updateSalesperson')
            ->assertSet('showEditSalesModal', false)
            ->assertDispatched('toast', type: 'success');

        $this->assertEquals($this->salesNewSameBranch->id, $sellPhone->fresh()->sales_id);
        $this->assertEquals($this->salesOld->id, $linkedOrder->fresh()->sales_id);

        $this->assertDatabaseHas('sell_phone_sales_logs', [
            'sell_phone_id' => $sellPhone->id,
            'previous_sales_id' => $this->salesOld->id,
            'new_sales_id' => $this->salesNewSameBranch->id,
            'changed_by' => $actor->id,
            'notes' => 'Koreksi salah pilih sales',
        ]);
    }

    public function test_admin_role_can_update_sales_without_explicit_permission(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $sellPhone = $this->makeSellPhone();

        $this->actingAs($admin);

        Livewire::test(SellPhoneDetail::class, ['sellPhone' => $sellPhone])
            ->assertSee('Ubah Sales')
            ->call('openEditSalesModal')
            ->assertSet('showEditSalesModal', true)
            ->call('selectNewSales', $this->salesAllBranchSameBu->id)
            ->call('updateSalesperson')
            ->assertSet('showEditSalesModal', false)
            ->assertDispatched('toast', type: 'success');

        $this->assertEquals($this->salesAllBranchSameBu->id, $sellPhone->fresh()->sales_id);
        $this->assertDatabaseCount('sell_phone_sales_logs', 1);
    }

    public function test_unauthorized_user_cannot_open_modal_or_update_sales(): void
    {
        $user = User::factory()->create();
        $sellPhone = $this->makeSellPhone();

        $this->actingAs($user);

        Livewire::test(SellPhoneDetail::class, ['sellPhone' => $sellPhone])
            ->assertDontSee('Ubah Sales')
            ->call('openEditSalesModal')
            ->assertSet('showEditSalesModal', false)
            ->assertDispatched('toast', type: 'error')
            ->set('selectedNewSalesId', $this->salesNewSameBranch->id)
            ->call('updateSalesperson')
            ->assertDispatched('toast', type: 'error');

        $this->assertEquals($this->salesOld->id, $sellPhone->fresh()->sales_id);
        $this->assertDatabaseCount('sell_phone_sales_logs', 0);
    }

    public function test_non_completed_statuses_cannot_edit_sales(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('edit-order-salesman');
        $this->actingAs($actor);

        foreach (['PAYING', 'INSPECTING', 'CANCELLED'] as $status) {
            $sellPhone = $this->makeSellPhone(['status' => $status]);

            Livewire::test(SellPhoneDetail::class, ['sellPhone' => $sellPhone])
                ->assertDontSee('Ubah Sales')
                ->call('openEditSalesModal')
                ->assertSet('showEditSalesModal', false)
                ->assertDispatched('toast', type: 'error')
                ->set('selectedNewSalesId', $this->salesNewSameBranch->id)
                ->call('updateSalesperson')
                ->assertDispatched('toast', type: 'error');

            $this->assertEquals($this->salesOld->id, $sellPhone->fresh()->sales_id);
        }

        $this->assertDatabaseCount('sell_phone_sales_logs', 0);
    }

    public function test_sales_list_and_update_are_scoped_to_active_sales_in_same_bu_and_branch_or_null_branch(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('edit-order-salesman');
        $this->actingAs($actor);

        $sellPhone = $this->makeSellPhone();

        $component = Livewire::test(SellPhoneDetail::class, ['sellPhone' => $sellPhone])
            ->call('openEditSalesModal');

        $eligibleIds = $component->get('availableSalesList')->pluck('id')->all();

        $this->assertContains($this->salesOld->id, $eligibleIds);
        $this->assertContains($this->salesNewSameBranch->id, $eligibleIds);
        $this->assertContains($this->salesAllBranchSameBu->id, $eligibleIds);
        $this->assertNotContains($this->salesOtherBranch->id, $eligibleIds);
        $this->assertNotContains($this->salesOtherBu->id, $eligibleIds);
        $this->assertNotContains($this->salesInactive->id, $eligibleIds);

        foreach ([$this->salesOtherBranch, $this->salesOtherBu, $this->salesInactive] as $ineligible) {
            $component->set('selectedNewSalesId', $ineligible->id)
                ->call('updateSalesperson')
                ->assertDispatched('toast', type: 'error');

            $this->assertEquals($this->salesOld->id, $sellPhone->fresh()->sales_id);
        }

        $this->assertDatabaseCount('sell_phone_sales_logs', 0);
    }

    public function test_selecting_same_sales_does_not_create_duplicate_log(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('edit-order-salesman');
        $this->actingAs($actor);

        $sellPhone = $this->makeSellPhone();

        Livewire::test(SellPhoneDetail::class, ['sellPhone' => $sellPhone])
            ->call('openEditSalesModal')
            ->call('selectNewSales', $this->salesOld->id)
            ->call('updateSalesperson')
            ->assertDispatched('toast', type: 'warning');

        $this->assertEquals($this->salesOld->id, $sellPhone->fresh()->sales_id);
        $this->assertEquals(0, SellPhoneSalesLog::count());
    }
}
