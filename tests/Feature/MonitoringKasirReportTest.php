<?php

namespace Tests\Feature;

use App\Exports\MonitoringKasirExport;
use App\Livewire\Zoffline\Reporting\MonitoringKasirReport;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\Order;
use App\Models\OrderCashSettlement;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MonitoringKasirReportTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu1;
    protected BusinessUnit $bu2;
    protected Branch $branch2;
    protected User $viewer;
    protected User $settler;
    protected User $kasirA;
    protected User $kasirB;
    protected PaymentMethod $cashMethod;
    protected PaymentMethod $qrisMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bu1 = BusinessUnit::create([
            'id' => 1,
            'name' => 'Online BU',
            'code' => 'ONL',
            'is_active' => true,
        ]);

        $this->bu2 = BusinessUnit::create([
            'id' => 2,
            'name' => 'Offline BU',
            'code' => 'OFF',
            'is_active' => true,
        ]);

        $this->branch2 = Branch::create([
            'business_unit_id' => 2,
            'name' => 'Cabang Banjarmasin',
            'code' => 'BJM',
            'is_active' => true,
        ]);

        $permReport = Permission::create(['name' => 'report-monitoring-kasir']);
        $permSettle = Permission::create(['name' => 'monitoring-kasir']);

        $viewerRole = Role::create(['name' => 'report-viewer']);
        $viewerRole->givePermissionTo($permReport);

        $settlerRole = Role::create(['name' => 'cash-monitor']);
        $settlerRole->givePermissionTo([$permReport, $permSettle]);

        $this->viewer = User::factory()->create([
            'name' => 'Viewer Audit',
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
        ]);
        $this->viewer->assignRole($viewerRole);

        $this->settler = User::factory()->create([
            'name' => 'Admin Monitor',
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
        ]);
        $this->settler->assignRole($settlerRole);

        $this->kasirA = User::factory()->create([
            'name' => 'Kasir Andi',
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
        ]);

        $this->kasirB = User::factory()->create([
            'name' => 'Kasir Budi',
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
        ]);

        $this->cashMethod = PaymentMethod::create([
            'name' => 'Tunai',
            'category' => 'CASH',
            'business_unit_id' => 2,
            'is_active' => true,
        ]);

        $this->qrisMethod = PaymentMethod::create([
            'name' => 'QRIS',
            'category' => 'EWALLET',
            'business_unit_id' => 2,
            'is_active' => true,
        ]);
    }

    private function createCashOrder(array $overrides = [], ?float $cashAmount = 100000): Order
    {
        $order = Order::create(array_merge([
            'order_number' => 'POS-' . uniqid(),
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
            'user_id' => $this->viewer->id,
            'handled_by' => $this->kasirA->id,
            'order_date' => now()->subDay()->format('Y-m-d'),
            'total_amount' => $cashAmount ?? 100000,
            'grand_total' => $cashAmount ?? 100000,
            'order_status' => 'COMPLETED',
            'shipping_address_snapshot' => ['store' => 'Cabang Banjarmasin'],
        ], $overrides));

        if ($cashAmount !== null) {
            OrderPayment::create([
                'order_id' => $order->id,
                'payment_method_id' => $this->cashMethod->id,
                'amount' => $cashAmount,
            ]);
        }

        return $order;
    }

    public function test_unsettled_cash_detection_restricts_to_bu2_excludes_invalid_and_splits_payments(): void
    {
        $yesterday = now()->subDay()->format('Y-m-d');

        // 1. Valid unsettled split-payment order yesterday for Kasir A in BU 2 (150k Cash + 50k QRIS)
        $orderValid = $this->createCashOrder([
            'order_number' => 'POS-YEST-001',
            'handled_by' => $this->kasirA->id,
            'order_date' => $yesterday,
            'total_amount' => 200000,
            'grand_total' => 200000,
        ], 150000);
        OrderPayment::create([
            'order_id' => $orderValid->id,
            'payment_method_id' => $this->qrisMethod->id,
            'amount' => 50000,
        ]);

        // 2. Valid unsettled cash order yesterday for Kasir B in BU 2 (100k Cash)
        $this->createCashOrder([
            'order_number' => 'POS-YEST-002',
            'handled_by' => $this->kasirB->id,
            'order_date' => $yesterday,
        ], 100000);

        // 3. BU 1 order (must be excluded)
        $this->createCashOrder([
            'order_number' => 'ONL-YEST-001',
            'business_unit_id' => 1,
            'branch_id' => null,
            'order_date' => $yesterday,
        ], 300000);

        // 4. Cancelled order (must be excluded)
        $this->createCashOrder([
            'order_number' => 'POS-YEST-CANCEL',
            'order_date' => $yesterday,
            'order_status' => 'CANCELLED',
        ], 50000);

        // 5. Pending cancellation order (must be excluded)
        $orderPendingCancel = $this->createCashOrder([
            'order_number' => 'POS-YEST-PEND',
            'order_date' => $yesterday,
        ], 80000);
        ApprovalRequest::create([
            'approvable_type' => Order::class,
            'approvable_id' => $orderPendingCancel->id,
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
            'request_type' => 'ORDER_CANCELLATION',
            'status' => 'PENDING',
            'requested_by' => $this->kasirA->id,
        ]);

        // Test initial page (today) shows alert for past unsettled (2 orders, 250k)
        $component = Livewire::actingAs($this->settler)
            ->test(MonitoringKasirReport::class)
            ->assertSee('Ada 2 struk tunai dari hari')
            ->assertSee('250.000')
            ->call('focusPastUnsettled')
            ->assertSet('activeTab', 'unsettled')
            ->assertSet('dateRange', 'custom')
            ->assertSet('startDate', $yesterday)
            ->assertSet('endDate', $yesterday)
            ->assertSee('Kasir Andi')
            ->assertSee('Kasir Budi')
            ->assertSee('150.000')
            ->assertSee('100.000');

        // Filter by Kasir A
        $component->set('kasirFilter', (string) $this->kasirA->id)
            ->assertSee('Kasir Andi')
            ->assertSee('150.000')
            ->assertDontSee('100.000')
            ->assertViewHas('unsettledGroups', function ($groups) {
                return $groups->total() === 1
                    && $groups->first()->kasir_name === 'Kasir Andi';
            });
    }

    public function test_viewer_without_monitoring_kasir_permission_cannot_settle(): void
    {
        $yesterday = now()->subDay()->format('Y-m-d');

        $order = $this->createCashOrder([
            'order_number' => 'POS-YEST-003',
            'order_date' => $yesterday,
        ], 120000);

        Livewire::actingAs($this->viewer)
            ->test(MonitoringKasirReport::class)
            ->call('setActiveTab', 'unsettled')
            ->set('dateRange', 'yesterday')
            ->call('openUnsettledDetail', $yesterday, $this->branch2->id, $this->kasirA->id)
            ->assertSet('showUnsettledModal', true)
            ->assertSee('Butuh izin monitoring-kasir')
            ->call('terimaSettlement', $order->id)
            ->assertDispatched('toast');

        $this->assertDatabaseCount('order_cash_settlements', 0);
    }

    public function test_authorized_user_can_settle_per_receipt_from_report(): void
    {
        $yesterday = now()->subDay()->format('Y-m-d');

        $order = $this->createCashOrder([
            'order_number' => 'POS-YEST-004',
            'order_date' => $yesterday,
        ], 200000);

        Livewire::actingAs($this->settler)
            ->test(MonitoringKasirReport::class)
            ->call('focusPastUnsettled')
            ->call('openUnsettledDetail', $yesterday, $this->branch2->id, $this->kasirA->id)
            ->assertSet('showUnsettledModal', true)
            ->assertSee('POS-YEST-004')
            ->set("formSettle.{$order->id}", '195.000')
            ->call('terimaSettlement', $order->id)
            ->assertSet('showUnsettledModal', false);

        $this->assertDatabaseHas('order_cash_settlements', [
            'order_id' => $order->id,
            'handled_by' => $this->kasirA->id,
            'nominal_tunai' => 200000,
            'nominal_settle' => 195000,
            'selisih' => -5000,
            'monitoring_by' => $this->settler->id,
            'status' => 'settled',
        ]);
    }

    public function test_export_query_supports_unsettled_and_kasir_filter(): void
    {
        $yesterday = now()->subDay()->format('Y-m-d');

        $this->createCashOrder([
            'order_number' => 'POS-EXP-A',
            'handled_by' => $this->kasirA->id,
            'order_date' => $yesterday,
        ], 90000);

        $this->createCashOrder([
            'order_number' => 'POS-EXP-B',
            'handled_by' => $this->kasirB->id,
            'order_date' => $yesterday,
        ], 75000);

        $export = new MonitoringKasirExport([
            'tab' => 'unsettled',
            'startDate' => $yesterday,
            'endDate' => $yesterday,
            'branchFilter' => '',
            'kasirFilter' => (string) $this->kasirA->id,
            'search' => '',
        ]);

        $rows = $export->query()->get();
        $this->assertCount(1, $rows);
        $this->assertSame('POS-EXP-A', $rows->first()->order_number);

        $mapped = $export->map($rows->first());
        $this->assertSame('BELUM SETTLE', $mapped[9]);
        $this->assertSame(90000.0, $mapped[6]);
    }

    public function test_monitoring_by_selection_filters_operational_staff_by_branch_and_saves_selected_user(): void
    {
        $yesterday = now()->subDay()->format('Y-m-d');

        $otherBranch = Branch::create([
            'business_unit_id' => 2,
            'name' => 'Cabang Banjarbaru',
            'code' => 'BJB',
            'is_active' => true,
        ]);

        $spvRole = Role::create(['name' => 'spv']);
        $customerRole = Role::create(['name' => 'customer']);

        $staffSameBranch = User::factory()->create([
            'name' => 'SPV Citra',
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
        ]);
        $staffSameBranch->assignRole($spvRole);

        $staffHeadOffice = User::factory()->create([
            'name' => 'Finance Pusat',
            'business_unit_id' => 2,
            'branch_id' => null,
        ]);
        $staffHeadOffice->assignRole($spvRole);

        $staffOtherBranch = User::factory()->create([
            'name' => 'SPV Cabang Lain',
            'business_unit_id' => 2,
            'branch_id' => $otherBranch->id,
        ]);
        $staffOtherBranch->assignRole($spvRole);

        $customerUser = User::factory()->create([
            'name' => 'Customer Umum',
            'business_unit_id' => 2,
            'branch_id' => $this->branch2->id,
        ]);
        $customerUser->assignRole($customerRole);

        $order = $this->createCashOrder([
            'order_number' => 'POS-MON-001',
            'order_date' => $yesterday,
        ], 175000);

        $component = Livewire::actingAs($this->settler)
            ->test(MonitoringKasirReport::class)
            ->call('focusPastUnsettled')
            ->call('openUnsettledDetail', $yesterday, $this->branch2->id, $this->kasirA->id)
            ->assertSet('selectedMonitoringBy', $this->settler->id)
            ->assertViewHas('availableMonitoringUsers', function (array $users) use ($staffSameBranch, $staffHeadOffice, $staffOtherBranch, $customerUser) {
                $ids = collect($users)->pluck('id')->all();
                return in_array($staffSameBranch->id, $ids, true)
                    && in_array($staffHeadOffice->id, $ids, true)
                    && !in_array($staffOtherBranch->id, $ids, true)
                    && !in_array($customerUser->id, $ids, true);
            });

        // Customer / staff cabang lain ditolak jika dipaksa masuk ke selectedMonitoringBy
        $component->set('selectedMonitoringBy', $customerUser->id)
            ->call('terimaSettlement', $order->id)
            ->assertDispatched('toast');
        $this->assertDatabaseCount('order_cash_settlements', 0);

        // Pilih SPV Citra sebagai monitoring_by lalu settle
        $component->set('selectedMonitoringBy', $staffSameBranch->id)
            ->call('terimaSettlement', $order->id)
            ->assertSet('showUnsettledModal', false);

        $this->assertDatabaseHas('order_cash_settlements', [
            'order_id' => $order->id,
            'monitoring_by' => $staffSameBranch->id,
            'nominal_tunai' => 175000,
            'nominal_settle' => 175000,
            'selisih' => 0,
        ]);

        // Nama SPV Citra tampil di tab Sudah Settle
        $component->call('setActiveTab', 'settled')
            ->set('dateRange', 'today')
            ->assertSee('SPV Citra');
    }

    public function test_return_transactions_and_negative_payments_are_excluded_from_unsettled_and_settlement(): void
    {
        $yesterday = now()->subDay()->format('Y-m-d');

        // 1. Transaksi penjualan cash normal kemarin (harus tetap muncul)
        $this->createCashOrder([
            'order_number' => 'POS-NORMAL-001',
            'order_date' => $yesterday,
        ], 250000);

        // 2. Transaksi retur Accurate (seperti RET-ACC-GSK-SRT.2026.11.00039 bernilai minus)
        $accurateReturn = $this->createCashOrder([
            'order_number' => 'RET-ACC-GSK-SRT.2026.11.00039',
            'accurate_invoice_no' => 'SRT.2026.11.00039',
            'order_channel' => 'ACCURATE_SYNC',
            'order_date' => $yesterday,
            'total_amount' => -10299000,
            'grand_total' => -10299000,
        ], -10299000);

        // 3. Transaksi retur garansi POS (RET-CLM-... bernilai minus)
        $warrantyReturn = $this->createCashOrder([
            'order_number' => 'RET-CLM-20261202-001',
            'order_channel' => 'POS',
            'order_date' => $yesterday,
            'total_amount' => -5000000,
            'grand_total' => -5000000,
        ], -5000000);

        // 4. Transaksi berstatus RETURNED
        $returnedOrder = $this->createCashOrder([
            'order_number' => 'POS-RET-STATUS-001',
            'order_status' => 'RETURNED',
            'order_date' => $yesterday,
        ], 100000);

        $component = Livewire::actingAs($this->settler)
            ->test(MonitoringKasirReport::class)
            ->assertSee('Ada 1 struk tunai dari hari')
            ->assertSee('250.000')
            ->call('focusPastUnsettled')
            ->assertViewHas('unsettledGroups', function ($groups) {
                return $groups->total() === 1
                    && (int) $groups->first()->total_struk === 1
                    && (float) $groups->first()->total_tunai === 250000.0;
            })
            ->call('openUnsettledDetail', $yesterday, $this->branch2->id, $this->kasirA->id)
            ->assertSee('POS-NORMAL-001')
            ->assertDontSee('RET-ACC-GSK-SRT.2026.11.00039')
            ->assertDontSee('RET-CLM-20261202-001')
            ->assertDontSee('POS-RET-STATUS-001');

        // Panggil terimaSettlement langsung ke order retur harus ditolak
        $component->call('terimaSettlement', $accurateReturn->id)
            ->call('terimaSettlement', $warrantyReturn->id)
            ->call('terimaSettlement', $returnedOrder->id);
        $this->assertDatabaseCount('order_cash_settlements', 0);

        // Export unsettled hanya mengembalikan order penjualan normal
        $export = new MonitoringKasirExport([
            'tab' => 'unsettled',
            'startDate' => $yesterday,
            'endDate' => $yesterday,
            'branchFilter' => '',
            'kasirFilter' => '',
            'search' => '',
        ]);
        $rows = $export->query()->get();
        $this->assertCount(1, $rows);
        $this->assertSame('POS-NORMAL-001', $rows->first()->order_number);
    }
}
