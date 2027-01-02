<?php

namespace Tests\Feature;

use App\Livewire\Admin\Employe\EmployeManage;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\Employe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminEmployeManageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private BusinessUnit $buSyihab;

    private BusinessUnit $buSecond;

    private Branch $branchBjm;

    private Branch $branchBjb;

    private Branch $branchSecond;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'manage-users', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo('manage-users');

        $this->buSyihab = BusinessUnit::create([
            'code' => 'syihab',
            'name' => 'Syihab Store',
            'is_active' => true,
        ]);
        $this->buSecond = BusinessUnit::create([
            'code' => 'second',
            'name' => 'GSK Second',
            'is_active' => true,
        ]);

        $this->branchBjm = Branch::create([
            'business_unit_id' => $this->buSyihab->id,
            'branch_id' => 101,
            'name' => 'Banjarmasin',
        ]);
        $this->branchBjb = Branch::create([
            'business_unit_id' => $this->buSyihab->id,
            'branch_id' => 102,
            'name' => 'Banjarbaru',
        ]);
        $this->branchSecond = Branch::create([
            'business_unit_id' => $this->buSecond->id,
            'branch_id' => 201,
            'name' => 'GSK Banjarbaru',
        ]);
    }

    public function test_admin_can_edit_employee_and_roll_branch_with_optional_user_sync(): void
    {
        $posUser = User::factory()->create([
            'business_unit_id' => $this->buSyihab->id,
            'branch_id' => $this->branchBjm->id,
        ]);

        $employee = Employe::create([
            'accurate_employee_id' => 5001,
            'employee_no' => 'EMP-001',
            'name' => 'Rudi Sales',
            'position' => 'Sales',
            'is_active' => true,
            'business_unit_id' => $this->buSyihab->id,
            'branch_id' => $this->branchBjm->id,
            'user_id' => $posUser->id,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(EmployeManage::class)
            ->call('editUser', $employee->id)
            ->assertSet('isEditModalOpen', true)
            ->assertSet('editBranchId', (string) $this->branchBjm->id)
            ->set('editBranchId', (string) $this->branchBjb->id)
            ->set('editPosition', 'Senior Sales')
            ->set('editIsActive', false)
            ->set('syncLinkedUserBranch', true)
            ->call('saveEmployee')
            ->assertHasNoErrors()
            ->assertSet('isEditModalOpen', false);

        $freshEmp = $employee->fresh();
        $this->assertSame($this->branchBjb->id, (int) $freshEmp->branch_id);
        $this->assertSame('Senior Sales', $freshEmp->position);
        $this->assertFalse((bool) $freshEmp->is_active);

        $freshUser = $posUser->fresh();
        $this->assertSame($this->branchBjb->id, (int) $freshUser->branch_id);
        $this->assertSame($this->buSyihab->id, (int) $freshUser->business_unit_id);
    }

    public function test_branch_must_match_business_unit_and_can_be_cleared_to_cross_branch(): void
    {
        $employee = Employe::create([
            'accurate_employee_id' => 5002,
            'employee_no' => 'EMP-002',
            'name' => 'Andi Sales',
            'position' => 'Sales',
            'is_active' => true,
            'business_unit_id' => $this->buSyihab->id,
            'branch_id' => $this->branchBjm->id,
        ]);

        $this->actingAs($this->admin);

        // Cabang dari BU berbeda harus ditolak
        Livewire::test(EmployeManage::class)
            ->call('editUser', $employee->id)
            ->set('editBranchId', (string) $this->branchSecond->id)
            ->call('saveEmployee')
            ->assertHasErrors(['editBranchId']);

        // Mengosongkan cabang -> null (Lintas Cabang)
        Livewire::test(EmployeManage::class)
            ->call('editUser', $employee->id)
            ->set('editBranchId', '')
            ->call('saveEmployee')
            ->assertHasNoErrors();

        $this->assertNull($employee->fresh()->branch_id);
    }
}
