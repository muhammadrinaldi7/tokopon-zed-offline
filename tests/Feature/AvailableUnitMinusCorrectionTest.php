<?php

namespace Tests\Feature;

use App\Exports\AvailableUnitMinusExport;
use App\Imports\AvailableUnitMinusImport;
use App\Livewire\Zoffline\Reporting\AvailableUnitMinusCorrection;
use App\Livewire\Zoffline\Reporting\Reporting;
use App\Models\BusinessUnit;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\SellPhoneMinusDescLog;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AvailableUnitMinusCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu1;
    protected BusinessUnit $bu2;
    protected Warehouse $whBu1A;
    protected Warehouse $whBu1B;
    protected Warehouse $whBu2;
    protected User $customer;
    protected User $adminBu1;
    protected User $superadmin;
    protected User $regularUser;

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

        $this->whBu1A = Warehouse::create([
            'name' => 'GSK Sultan Adam',
            'code' => 'GSK-SA',
            'business_unit_id' => $this->bu1->id,
        ]);

        $this->whBu1B = Warehouse::create([
            'name' => 'GSK Banjarbaru',
            'code' => 'GSK-BJB',
            'business_unit_id' => $this->bu1->id,
        ]);

        $this->whBu2 = Warehouse::create([
            'name' => 'Syihab Pusat',
            'code' => 'SYI-PST',
            'business_unit_id' => $this->bu2->id,
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        $this->customer = User::factory()->create();

        $this->adminBu1 = User::factory()->create([
            'business_unit_id' => $this->bu1->id,
            'warehouse_id' => $this->whBu1A->id,
        ]);
        $this->adminBu1->assignRole('admin');

        $this->superadmin = User::factory()->create([
            'business_unit_id' => $this->bu1->id,
            'warehouse_id' => $this->whBu1A->id,
        ]);
        $this->superadmin->assignRole('superadmin');

        $this->regularUser = User::factory()->create([
            'business_unit_id' => $this->bu1->id,
            'warehouse_id' => $this->whBu1A->id,
        ]);
        $this->regularUser->assignRole('user');
    }

    protected function makeUnit(array $spOverrides = [], array $snOverrides = []): array
    {
        $imei = $spOverrides['imei'] ?? ('3590000000' . random_int(10000, 99999));

        $sp = SellPhone::create(array_merge([
            'user_id' => $this->customer->id,
            'business_unit_id' => $this->bu1->id,
            'imei' => $imei,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 13 128GB',
            'appraised_value' => 7000000,
            'minus_desc' => 'Layar: Normal | Body: Lecet Ringan',
            'status' => 'COMPLETED',
        ], $spOverrides));

        $sn = ProductSerialNumber::create(array_merge([
            'serial_number' => $imei,
            'item_no' => 'SKU-IPH13-128',
            'status' => 'Available',
            'warehouse_id' => $this->whBu1A->id,
            'business_unit_id' => $sp->business_unit_id,
        ], $snOverrides));

        return [$sp, $sn];
    }

    public function test_non_admin_user_cannot_access_page_or_see_reporting_card(): void
    {
        $this->actingAs($this->regularUser);

        Livewire::test(Reporting::class)
            ->assertDontSee('Koreksi Catatan Minus Unit Available');

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->assertForbidden();
    }

    public function test_admin_sees_card_and_is_strictly_scoped_to_active_bu(): void
    {
        [$spBu1] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '351111111111111',
            'phone_model' => 'iPhone BU1 Unit',
        ]);

        [$spBu2] = $this->makeUnit([
            'business_unit_id' => $this->bu2->id,
            'imei' => '352222222222222',
            'phone_model' => 'Samsung BU2 Unit',
        ], [
            'warehouse_id' => $this->whBu2->id,
            'business_unit_id' => $this->bu2->id,
        ]);

        $this->actingAs($this->adminBu1);

        Livewire::test(Reporting::class)
            ->assertSee('Koreksi Catatan Minus Unit Available');

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->assertSee('iPhone BU1 Unit')
            ->assertDontSee('Samsung BU2 Unit')
            ->set('filterBuId', (string) $this->bu2->id)
            ->assertSee('iPhone BU1 Unit')
            ->assertDontSee('Samsung BU2 Unit')
            ->call('openEditModal', $spBu2->id)
            ->assertSet('showEditModal', false)
            ->assertDispatched('toast', type: 'error');

        $this->assertEquals('Layar: Normal | Body: Lecet Ringan', $spBu2->fresh()->minus_desc);
        $this->assertNotNull($spBu1);
    }

    public function test_superadmin_sees_all_bus_and_all_filters_work(): void
    {
        [$spBu1Old] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '351000000000001',
            'phone_model' => 'iPhone Lama Filled',
            'minus_desc' => 'Body mulus BH 90%',
        ], ['warehouse_id' => $this->whBu1A->id]);
        $spBu1Old->forceFill(['created_at' => '2026-11-10 10:00:00'])->saveQuietly();

        [$spBu1NewEmpty] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '351000000000002',
            'phone_model' => 'iPhone Baru Empty',
            'minus_desc' => null,
        ], ['warehouse_id' => $this->whBu1B->id]);
        $spBu1NewEmpty->forceFill(['created_at' => '2026-12-15 10:00:00'])->saveQuietly();

        [$spBu2] = $this->makeUnit([
            'business_unit_id' => $this->bu2->id,
            'imei' => '352000000000003',
            'phone_model' => 'Samsung BU2 Cross',
            'minus_desc' => 'Layar shadow tipis',
        ], ['warehouse_id' => $this->whBu2->id, 'business_unit_id' => null]); // null BU on PSN must still match!
        $spBu2->forceFill(['created_at' => '2026-12-20 10:00:00'])->saveQuietly();

        // Mark spBu1Old as edited
        SellPhoneMinusDescLog::create([
            'sell_phone_id' => $spBu1Old->id,
            'imei' => $spBu1Old->imei,
            'previous_minus_desc' => 'Lama',
            'new_minus_desc' => 'Body mulus BH 90%',
            'changed_by' => $this->superadmin->id,
            'source' => 'UI',
        ]);

        $this->actingAs($this->superadmin);

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->assertSee('iPhone Lama Filled')
            ->assertSee('iPhone Baru Empty')
            ->assertSee('Samsung BU2 Cross')
            ->set('filterBuId', (string) $this->bu2->id)
            ->assertSee('Samsung BU2 Cross')
            ->assertDontSee('iPhone Lama Filled')
            ->set('filterBuId', '')
            ->set('filterWarehouseId', (string) $this->whBu1B->id)
            ->assertSee('iPhone Baru Empty')
            ->assertDontSee('iPhone Lama Filled')
            ->set('filterWarehouseId', '')
            ->set('filterStartDate', '2026-12-01')
            ->set('filterEndDate', '2026-12-18')
            ->assertSee('iPhone Baru Empty')
            ->assertDontSee('iPhone Lama Filled')
            ->assertDontSee('Samsung BU2 Cross')
            ->set('filterStartDate', '')
            ->set('filterEndDate', '')
            ->set('filterMinusStatus', 'empty')
            ->assertSee('iPhone Baru Empty')
            ->assertDontSee('iPhone Lama Filled')
            ->set('filterMinusStatus', 'filled')
            ->assertSee('iPhone Lama Filled')
            ->assertDontSee('iPhone Baru Empty')
            ->set('filterMinusStatus', 'edited')
            ->assertSee('iPhone Lama Filled')
            ->assertDontSee('Samsung BU2 Cross')
            ->set('filterMinusStatus', '')
            ->set('search', 'shadow tipis')
            ->assertSee('Samsung BU2 Cross')
            ->assertDontSee('iPhone Lama Filled');
    }

    public function test_deduplicates_to_latest_completed_sell_phone_and_excludes_sold_sn(): void
    {
        $imei = '355555555555555';

        $older = SellPhone::create([
            'user_id' => $this->customer->id,
            'business_unit_id' => $this->bu1->id,
            'imei' => $imei,
            'phone_brand' => 'Apple',
            'phone_model' => 'OLD COMPLETED',
            'minus_desc' => 'Old desc',
            'status' => 'COMPLETED',
        ]);

        $latest = SellPhone::create([
            'user_id' => $this->customer->id,
            'business_unit_id' => $this->bu1->id,
            'imei' => $imei,
            'phone_brand' => 'Apple',
            'phone_model' => 'LATEST COMPLETED',
            'minus_desc' => 'Latest desc',
            'status' => 'COMPLETED',
        ]);

        SellPhone::create([
            'user_id' => $this->customer->id,
            'business_unit_id' => $this->bu1->id,
            'imei' => $imei,
            'phone_brand' => 'Apple',
            'phone_model' => 'NEWER CANCELLED',
            'minus_desc' => 'Cancelled desc',
            'status' => 'CANCELLED',
        ]);

        ProductSerialNumber::create([
            'serial_number' => $imei,
            'item_no' => 'SKU-DUP',
            'status' => 'Available',
            'warehouse_id' => $this->whBu1A->id,
            'business_unit_id' => $this->bu1->id,
        ]);

        [$soldSp] = $this->makeUnit([
            'imei' => '356666666666666',
            'phone_model' => 'SOLD UNIT HIDDEN',
        ], ['status' => 'Sold']);

        $this->actingAs($this->adminBu1);

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->assertSee('LATEST COMPLETED')
            ->assertDontSee('OLD COMPLETED')
            ->assertDontSee('NEWER CANCELLED')
            ->assertDontSee('SOLD UNIT HIDDEN')
            ->call('openEditModal', $older->id)
            ->assertSet('showEditModal', false)
            ->assertDispatched('toast', type: 'error');

        $this->assertNotNull($latest);
        $this->assertNotNull($soldSp);
    }

    public function test_inline_ui_edit_saves_log_and_skips_unchanged_text(): void
    {
        [$sp] = $this->makeUnit([
            'minus_desc' => 'Layar: Normal | Body: Lecet',
        ]);

        $this->actingAs($this->adminBu1);

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->call('openEditModal', $sp->id)
            ->assertSet('showEditModal', true)
            ->set('editMinusDesc', 'Layar: Normal | Body: Lecet')
            ->call('saveMinusDesc')
            ->assertDispatched('toast', type: 'warning')
            ->set('editMinusDesc', "Layar: Normal\nBH 87% Original")
            ->set('editNotes', 'Rapikan format')
            ->call('saveMinusDesc')
            ->assertSet('showEditModal', false)
            ->assertDispatched('toast', type: 'success');

        $this->assertSame("Layar: Normal\nBH 87% Original", $sp->fresh()->minus_desc);
        $this->assertDatabaseCount('sell_phone_minus_desc_logs', 1);
        $this->assertDatabaseHas('sell_phone_minus_desc_logs', [
            'sell_phone_id' => $sp->id,
            'previous_minus_desc' => 'Layar: Normal | Body: Lecet',
            'new_minus_desc' => "Layar: Normal\nBH 87% Original",
            'changed_by' => $this->adminBu1->id,
            'source' => 'UI',
            'notes' => 'Rapikan format',
        ]);
    }

    public function test_export_downloads_excel_respecting_filters(): void
    {
        Excel::fake();
        Excel::matchByRegex();

        [$spKeep] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '357777777777771',
            'phone_model' => 'Unit Exported',
            'minus_desc' => 'BH 89%',
        ]);

        $this->makeUnit([
            'business_unit_id' => $this->bu2->id,
            'imei' => '357777777777772',
            'phone_model' => 'Unit Excluded BU2',
        ], ['warehouse_id' => $this->whBu2->id]);

        $this->actingAs($this->adminBu1);

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->call('exportExcel');

        Excel::assertDownloaded('/^koreksi_minus_unit_available_.*\.xlsx$/', function (AvailableUnitMinusExport $export) use ($spKeep) {
            $rows = $export->array();
            return count($rows) === 1
                && $rows[0][0] === $spKeep->id
                && $rows[0][2] === '357777777777771'
                && $rows[0][10] === 'BH 89%';
        });
    }

    public function test_import_handles_id_fallback_imei_skip_clear_unchanged_sold_and_bu_scope(): void
    {
        [$spById] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '358000000000001',
            'minus_desc' => 'Lama 1',
        ]);

        [$spByImei] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '358000000000002',
            'minus_desc' => 'Lama 2',
        ]);

        [$spSkip] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '358000000000003',
            'minus_desc' => 'Tetap Ada',
        ]);

        [$spClear] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '358000000000004',
            'minus_desc' => 'Akan Dihapus',
        ]);

        [$spSame] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '358000000000005',
            'minus_desc' => 'Sudah Sama',
        ]);

        [$spSold] = $this->makeUnit([
            'business_unit_id' => $this->bu1->id,
            'imei' => '358000000000006',
            'minus_desc' => 'Terjual',
        ], ['status' => 'Sold']);

        [$spBu2] = $this->makeUnit([
            'business_unit_id' => $this->bu2->id,
            'imei' => '358000000000007',
            'minus_desc' => 'BU2 Asli',
        ], ['warehouse_id' => $this->whBu2->id]);

        // Admin BU1 import
        $adminImport = new AvailableUnitMinusImport($this->bu1->id, $this->adminBu1->id, 'Batch admin');
        $adminImport->collection(new Collection([
            ['sellphone_id' => "#SPL-{$spById->id}", 'imei_sn' => $spById->imei, 'minus_desc' => 'Baru 1'],
            ['sellphone_id' => '', 'imei_sn' => $spByImei->imei, 'minus_desc' => 'Baru 2 via IMEI'],
            ['sellphone_id' => $spSkip->id, 'imei_sn' => $spSkip->imei, 'minus_desc' => ''],
            ['sellphone_id' => $spClear->id, 'imei_sn' => $spClear->imei, 'minus_desc' => 'CLEAR'],
            ['sellphone_id' => $spSame->id, 'imei_sn' => $spSame->imei, 'minus_desc' => 'Sudah Sama'],
            ['sellphone_id' => $spSold->id, 'imei_sn' => $spSold->imei, 'minus_desc' => 'Tidak Boleh'],
            ['sellphone_id' => $spBu2->id, 'imei_sn' => $spBu2->imei, 'minus_desc' => 'Lintas BU Ditolak'],
        ]));

        $this->assertSame(3, $adminImport->updatedCount);
        $this->assertSame(1, $adminImport->unchangedCount);
        $this->assertSame(1, $adminImport->skippedCount);
        $this->assertSame(2, $adminImport->errorCount);

        $this->assertSame('Baru 1', $spById->fresh()->minus_desc);
        $this->assertSame('Baru 2 via IMEI', $spByImei->fresh()->minus_desc);
        $this->assertSame('Tetap Ada', $spSkip->fresh()->minus_desc);
        $this->assertNull($spClear->fresh()->minus_desc);
        $this->assertSame('Sudah Sama', $spSame->fresh()->minus_desc);
        $this->assertSame('Terjual', $spSold->fresh()->minus_desc);
        $this->assertSame('BU2 Asli', $spBu2->fresh()->minus_desc);
        $this->assertDatabaseCount('sell_phone_minus_desc_logs', 3);

        // Superadmin end-to-end real XLSX upload via Livewire can update BU2
        $xlsxContent = Excel::raw(
            new AvailableUnitMinusExport([
                [
                    $spBu2->id,
                    0,
                    $spBu2->imei,
                    $this->bu2->name,
                    $this->whBu2->name,
                    '2026-12-20',
                    'SKU-BU2',
                    'Samsung',
                    'S24',
                    9000000,
                    'Diperbarui Superadmin XLSX',
                ],
            ]),
            ExcelWriter::XLSX
        );

        $uploaded = UploadedFile::fake()->createWithContent('koreksi.xlsx', $xlsxContent);

        $this->actingAs($this->superadmin);

        Livewire::test(AvailableUnitMinusCorrection::class)
            ->call('openImportModal')
            ->set('importFile', $uploaded)
            ->set('importNotes', 'XLSX Superadmin')
            ->call('importExcel')
            ->assertDispatched('toast', type: 'success')
            ->assertSet('importSummary.updated', 1)
            ->assertSet('importSummary.errors', 0);

        $this->assertSame('Diperbarui Superadmin XLSX', $spBu2->fresh()->minus_desc);
        $this->assertDatabaseHas('sell_phone_minus_desc_logs', [
            'sell_phone_id' => $spBu2->id,
            'previous_minus_desc' => 'BU2 Asli',
            'new_minus_desc' => 'Diperbarui Superadmin XLSX',
            'changed_by' => $this->superadmin->id,
            'source' => 'IMPORT',
            'notes' => 'XLSX Superadmin',
        ]);
    }
}
