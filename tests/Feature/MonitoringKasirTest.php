<?php

namespace Tests\Feature;

use App\Livewire\Zoffline\Reporting\MonitoringKasir;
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

class MonitoringKasirTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu2;
    protected Branch $branchA;
    protected Branch $branchB;
    protected User $monitor1;
    protected User $monitor2;
    protected User $monitorOtherBranch;
    protected User $kasirFl;
    protected PaymentMethod $cashMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bu2 = BusinessUnit::create([
            'id' => 2,
            'name' => 'Offline BU',
            'code' => 'OFF',
            'is_active' => true,
        ]);

        $this->branchA = Branch::create([
            'business_unit_id' => 2,
            'name' => 'Cabang Banjarmasin',
            'code' => 'BJM',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'business_unit_id' => 2,
            'name' => 'Cabang Banjarbaru',
            'code' => 'BJB',
            'is_active' => true,
        ]);

        $perm = Permission::create(['name' => 'monitoring-kasir']);
        $role = Role::create(['name' => 'cash-monitor']);
        $role->givePermissionTo($perm);

        $this->monitor1 = User::factory()->create([
            'name' => 'Penerima Ani',
            'business_unit_id' => 2,
            'branch_id' => $this->branchA->id,
        ]);
        $this->monitor1->assignRole($role);

        $this->monitor2 = User::factory()->create([
            'name' => 'Penerima Bima',
            'business_unit_id' => 2,
            'branch_id' => $this->branchA->id,
        ]);
        $this->monitor2->assignRole($role);

        $this->monitorOtherBranch = User::factory()->create([
            'name' => 'Penerima Cabang Lain',
            'business_unit_id' => 2,
            'branch_id' => $this->branchB->id,
        ]);
        $this->monitorOtherBranch->assignRole($role);

        $this->kasirFl = User::factory()->create([
            'name' => 'FL Rian',
            'business_unit_id' => 2,
            'branch_id' => $this->branchA->id,
        ]);

        $this->cashMethod = PaymentMethod::create([
            'name' => 'Tunai',
            'category' => 'CASH',
            'business_unit_id' => 2,
            'is_active' => true,
        ]);
    }

    private function createCashOrder(array $overrides = [], float $cashAmount = 100000): Order
    {
        $order = Order::create(array_merge([
            'order_number' => 'POS-' . uniqid(),
            'business_unit_id' => 2,
            'branch_id' => $this->branchA->id,
            'user_id' => $this->monitor1->id,
            'handled_by' => $this->kasirFl->id,
            'order_date' => today()->format('Y-m-d'),
            'total_amount' => $cashAmount,
            'grand_total' => $cashAmount,
            'order_status' => 'COMPLETED',
            'shipping_address_snapshot' => ['store' => 'Cabang Banjarmasin'],
        ], $overrides));

        OrderPayment::create([
            'order_id' => $order->id,
            'payment_method_id' => $this->cashMethod->id,
            'amount' => $cashAmount,
        ]);

        return $order;
    }

    public function test_monitoring_by_recap_queries_settlements_by_branch_and_settlement_date_with_grand_total(): void
    {
        // 1. Order hari ini disettle hari ini oleh Penerima Ani (150k)
        $orderTodayAni = $this->createCashOrder(['order_number' => 'POS-TODAY-1'], 150000);
        OrderCashSettlement::create([
            'order_id' => $orderTodayAni->id,
            'handled_by' => $this->kasirFl->id,
            'nominal_tunai' => 150000,
            'nominal_settle' => 150000,
            'selisih' => 0,
            'monitoring_by' => $this->monitor1->id,
            'status' => 'settled',
        ]);

        // 2. Order kemarin yang baru disettle HARI INI oleh Penerima Ani (200k, kurang 5k -> 195k)
        $orderYestSettledToday = $this->createCashOrder([
            'order_number' => 'POS-YEST-SETTLED-TODAY',
            'order_date' => now()->subDay()->format('Y-m-d'),
        ], 200000);
        OrderCashSettlement::create([
            'order_id' => $orderYestSettledToday->id,
            'handled_by' => $this->kasirFl->id,
            'nominal_tunai' => 200000,
            'nominal_settle' => 195000,
            'selisih' => -5000,
            'monitoring_by' => $this->monitor1->id,
            'status' => 'settled',
        ]);

        // 3. Order hari ini disettle hari ini oleh Penerima Bima (100k)
        $orderTodayBima = $this->createCashOrder(['order_number' => 'POS-TODAY-2'], 100000);
        OrderCashSettlement::create([
            'order_id' => $orderTodayBima->id,
            'handled_by' => $this->kasirFl->id,
            'nominal_tunai' => 100000,
            'nominal_settle' => 100000,
            'selisih' => 0,
            'monitoring_by' => $this->monitor2->id,
            'status' => 'settled',
        ]);

        // 4. Settlement KEMARIN di cabang yang sama (tidak boleh ikut rekap tanggal setor hari ini)
        $orderYestSettledYest = $this->createCashOrder([
            'order_number' => 'POS-YEST-OLD',
            'order_date' => now()->subDay()->format('Y-m-d'),
        ], 500000);
        $oldSettlement = OrderCashSettlement::create([
            'order_id' => $orderYestSettledYest->id,
            'handled_by' => $this->kasirFl->id,
            'nominal_tunai' => 500000,
            'nominal_settle' => 500000,
            'selisih' => 0,
            'monitoring_by' => $this->monitor1->id,
            'status' => 'settled',
        ]);
        $oldSettlement->timestamps = false;
        $oldSettlement->created_at = now()->subDay();
        $oldSettlement->updated_at = now()->subDay();
        $oldSettlement->save();

        // 5. Settlement HARI INI di Cabang B (tidak boleh bocor ke Cabang A)
        $orderOtherBranch = $this->createCashOrder([
            'order_number' => 'POS-BJB-1',
            'branch_id' => $this->branchB->id,
        ], 900000);
        OrderCashSettlement::create([
            'order_id' => $orderOtherBranch->id,
            'handled_by' => $this->kasirFl->id,
            'nominal_tunai' => 900000,
            'nominal_settle' => 900000,
            'selisih' => 0,
            'monitoring_by' => $this->monitorOtherBranch->id,
            'status' => 'settled',
        ]);

        Livewire::actingAs($this->monitor1)
            ->test(MonitoringKasir::class)
            ->assertSee('Rekap Penerimaan per Monitoring By (Hari Ini)')
            ->assertSee('Penerima Ani')
            ->assertSee('345.000')
            ->assertSee('Penerima Bima')
            ->assertSee('100.000')
            ->assertSee('445.000')
            ->assertDontSee('Penerima Cabang Lain')
            ->assertViewHas('monitoringRecap', function (array $recap) {
                return count($recap) === 2
                    && $recap[0]['nama'] === 'Penerima Ani'
                    && $recap[0]['jumlah_struk'] === 2
                    && $recap[0]['total_settle'] === 345000.0
                    && $recap[1]['nama'] === 'Penerima Bima'
                    && $recap[1]['jumlah_struk'] === 1
                    && $recap[1]['total_settle'] === 100000.0;
            })
            ->assertViewHas('monitoringGrandTotal', function (array $grandTotal) {
                return $grandTotal['jumlah_struk'] === 3
                    && $grandTotal['total_tunai'] === 450000.0
                    && $grandTotal['total_settle'] === 445000.0;
            });
    }

    public function test_settling_order_in_modal_updates_monitoring_recap_and_grand_total(): void
    {
        $order = $this->createCashOrder(['order_number' => 'POS-NEW-SETTLE'], 250000);

        Livewire::actingAs($this->monitor2)
            ->test(MonitoringKasir::class)
            ->assertViewHas('monitoringGrandTotal', fn (array $g) => $g['total_settle'] === 0)
            ->call('openModalDetail', $this->kasirFl->id)
            ->set("formSettle.{$order->id}", '250.000')
            ->call('terimaSettlement', $order->id)
            ->assertViewHas('monitoringRecap', function (array $recap) {
                return count($recap) === 1
                    && $recap[0]['nama'] === 'Penerima Bima'
                    && $recap[0]['total_settle'] === 250000.0;
            })
            ->assertViewHas('monitoringGrandTotal', function (array $g) {
                return $g['jumlah_struk'] === 1 && $g['total_settle'] === 250000.0;
            });
    }
}
