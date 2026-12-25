<?php

namespace Tests\Feature;

use App\Exports\SalesUnitDetailReportExport;
use App\Livewire\Zoffline\Reporting\SalesReport;
use App\Models\BusinessUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\Promo;
use App\Models\SellPhone;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportUnitDetailTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $businessUnit;
    protected User $user;
    protected ProductAccurate $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->businessUnit = BusinessUnit::firstOrCreate(
            ['code' => 'second'],
            ['name' => 'GSK Second', 'is_active' => true, 'requires_inbound_qc' => true]
        );

        $this->user = User::factory()->create([
            'business_unit_id' => $this->businessUnit->id,
        ]);

        $this->product = ProductAccurate::create([
            'accurate_id' => 'ACC-TEST-MULTI-IMEI',
            'database_source' => 'second',
            'item_no' => 'IPH15-2ND-128',
            'name' => 'iPhone 15 128GB Second',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'proyek' => 'INTER',
            'base_price' => 11000000,
            'base_cost' => 9900000,
            'has_sn' => true,
            'business_unit_id' => $this->businessUnit->id,
        ]);
    }

    public function test_unit_detail_tab_unrolls_multi_imei_item_with_exact_vendor_hpp_and_reconciliation(): void
    {
        $this->actingAs($this->user);

        $vendorA = Vendor::create([
            'vendor_no' => 'VND-A',
            'vendor_name' => 'Supplier Alpha',
            'database_source' => 'second',
        ]);
        $vendorB = Vendor::create([
            'vendor_no' => 'VND-B',
            'vendor_name' => 'Supplier Beta',
            'database_source' => 'second',
        ]);

        $imeis = [
            '351111111111101', // Vendor A @ 10.000.000
            '351111111111102', // Vendor A @ 10.000.000
            '351111111111103', // Vendor B @ 10.200.000
            '351111111111104', // Vendor B @ 10.200.000
            '351111111111105', // Buyback Customer Budi @ 9.800.000
        ];

        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->businessUnit->id,
            'serial_number' => $imeis[0],
            'vendor_id' => $vendorA->id,
            'hpp' => 10000000,
            'status' => 'Unavailable',
        ]);
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->businessUnit->id,
            'serial_number' => $imeis[1],
            'vendor_id' => $vendorA->id,
            'hpp' => 10000000,
            'status' => 'Unavailable',
        ]);
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->businessUnit->id,
            'serial_number' => $imeis[2],
            'vendor_id' => $vendorB->id,
            'hpp' => 10200000,
            'status' => 'Unavailable',
        ]);
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->businessUnit->id,
            'serial_number' => $imeis[3],
            'vendor_id' => $vendorB->id,
            'hpp' => 10200000,
            'status' => 'Unavailable',
        ]);
        ProductSerialNumber::create([
            'item_no' => $this->product->item_no,
            'product_accurate_id' => $this->product->id,
            'business_unit_id' => $this->businessUnit->id,
            'serial_number' => $imeis[4],
            'hpp' => 9800000,
            'status' => 'Unavailable',
        ]);

        SellPhone::create([
            'user_id' => $this->user->id,
            'handled_by' => $this->user->id,
            'business_unit_id' => $this->businessUnit->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 15 128GB',
            'imei' => $imeis[4],
            'bank_account_name' => 'Budi Santoso',
            'status' => 'COMPLETED',
            'appraised_value' => 9800000,
        ]);

        $order = Order::create([
            'business_unit_id' => $this->businessUnit->id,
            'user_id' => $this->user->id,
            'order_number' => 'POS-MULTI-001',
            'order_date' => now()->format('Y-m-d'),
            'total_amount' => 55000000,
            'discount_amount' => 500000,
            'coupon_code' => 'HEMAT100',
            'coupon_discount_amount' => 100000,
            'loyalty_discount_amount' => 50000,
            'grand_total' => 54100000,
            'order_status' => 'COMPLETED',
            'order_channel' => 'POS',
            'shipping_address_snapshot' => ['store' => 'GSK Cabang Banjarmasin'],
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $this->product->id,
            'product_variant_type' => ProductAccurate::class,
            'product_name' => $this->product->name,
            'serial_number' => implode(', ', $imeis),
            'vendor_name' => 'Supplier Alpha, Supplier Beta, Customer: Budi Santoso',
            'qty' => 5,
            'price_at_checkout' => 11000000,
            'subtotal' => 55000000,
            'discount_amount' => 500000,
            'promo_discount_amount' => 250000,
            'unit_hpp' => 10040000,
            'total_hpp' => 50200000,
        ]);

        $promo = Promo::create([
            'name' => 'Promo Weekend',
            'category' => 'internal',
            'discount_type' => 'fixed',
            'discount_value' => 250000,
            'is_active' => true,
        ]);

        $item->promos()->attach($promo->id, [
            'discount_amount' => 250000,
        ]);

        $pm = PaymentMethod::create([
            'name' => 'EDC BCA',
            'business_unit_id' => $this->businessUnit->id,
            'mdr_percentage' => 1.00,
            'is_active' => true,
        ]);

        OrderPayment::create([
            'order_id' => $order->id,
            'payment_method_id' => $pm->id,
            'amount' => 54100000,
            'status' => 'PAID',
        ]);

        // Retur 1 unit IMEI dari Supplier Beta
        $returnOrder = Order::create([
            'business_unit_id' => $this->businessUnit->id,
            'user_id' => $this->user->id,
            'order_number' => 'RET-MULTI-001',
            'order_date' => now()->format('Y-m-d'),
            'total_amount' => -11000000,
            'discount_amount' => 0,
            'coupon_discount_amount' => 0,
            'loyalty_discount_amount' => 0,
            'grand_total' => -11000000,
            'order_status' => 'COMPLETED',
            'order_channel' => 'POS',
            'shipping_address_snapshot' => ['store' => 'GSK Cabang Banjarmasin'],
        ]);

        OrderItem::create([
            'order_id' => $returnOrder->id,
            'product_variant_id' => $this->product->id,
            'product_variant_type' => ProductAccurate::class,
            'product_name' => $this->product->name,
            'serial_number' => $imeis[2],
            'vendor_name' => 'Supplier Beta',
            'qty' => -1,
            'price_at_checkout' => 11000000,
            'subtotal' => -11000000,
            'discount_amount' => 0,
            'promo_discount_amount' => 0,
            'unit_hpp' => 10200000,
            'total_hpp' => -10200000,
        ]);

        $component = new SalesReport();
        $component->startDate = now()->subDay()->format('Y-m-d');
        $component->endDate = now()->addDay()->format('Y-m-d');
        $component->businessUnitFilter = (string) $this->businessUnit->id;
        $component->activeTab = 'unit_details';

        $reflection = new \ReflectionClass($component);
        $streamMethod = $reflection->getMethod('streamUnitDetailItems');
        $streamMethod->setAccessible(true);
        $formatMethod = $reflection->getMethod('formatUnitDetailExportRow');
        $formatMethod->setAccessible(true);

        $allUnits = [];
        $streamMethod->invoke($component, function (array $u) use (&$allUnits) {
            $allUnits[] = $u;
        });

        // 5 baris penjualan + 1 baris retur = 6 baris
        $this->assertCount(6, $allUnits);

        $saleUnits = array_values(array_filter($allUnits, fn($u) => $u['order_number'] === 'POS-MULTI-001'));
        $returnUnits = array_values(array_filter($allUnits, fn($u) => $u['order_number'] === 'RET-MULTI-001'));

        $this->assertCount(5, $saleUnits);
        $this->assertCount(1, $returnUnits);

        // Cek rekonsiliasi tepat Rp 0 selisih untuk 5 unit penjualan
        $this->assertEquals(54100000.0, array_sum(array_column($saleUnits, 'net_sales')));
        $this->assertEquals(50200000.0, array_sum(array_column($saleUnits, 'total_hpp')));
        $this->assertEquals(3900000.0, array_sum(array_column($saleUnits, 'margin')));
        $this->assertEquals(541000.0, array_sum(array_column($saleUnits, 'mdr')));
        $this->assertEquals(3359000.0, array_sum(array_column($saleUnits, 'net_profit_after_mdr')));

        $byImei = [];
        foreach ($saleUnits as $su) {
            $byImei[$su['imei']] = $su;
        }
        $this->assertSame('Supplier Alpha', $byImei[$imeis[0]]['vendor']);
        $this->assertEquals(10000000.0, $byImei[$imeis[0]]['total_hpp']);
        $this->assertSame('Supplier Beta', $byImei[$imeis[2]]['vendor']);
        $this->assertEquals(10200000.0, $byImei[$imeis[2]]['total_hpp']);
        $this->assertSame('Customer: Budi Santoso', $byImei[$imeis[4]]['vendor']);
        $this->assertEquals(9800000.0, $byImei[$imeis[4]]['total_hpp']);

        // Cek retur tanda negatif & pembalikan margin akurat
        $retRow = $returnUnits[0];
        $this->assertEquals(-1, $retRow['qty']);
        $this->assertEquals(-11000000.0, $retRow['net_sales']);
        $this->assertEquals(10200000.0, $retRow['unit_hpp']);
        $this->assertEquals(-10200000.0, $retRow['total_hpp']);
        $this->assertEquals(-800000.0, $retRow['margin']);

        // Cek jumlah kolom export = jumlah headings (34)
        $exportRow = $formatMethod->invoke($component, $saleUnits[0]);
        $export = new SalesUnitDetailReportExport([$exportRow]);
        $this->assertCount(34, $export->headings());
        $this->assertCount(count($export->headings()), $exportRow);

        // Filter vendor hanya menampilkan IMEI milik vendor terkait (2 jual + 1 retur = 3 baris)
        $component->vendorFilter = 'Supplier Beta';
        $betaUnits = [];
        $streamMethod->invoke($component, function (array $u) use (&$betaUnits) {
            $betaUnits[] = $u;
        });
        $this->assertCount(3, $betaUnits);

        // Search per IMEI tunggal mengembalikan tepat baris IMEI tersebut
        $component->vendorFilter = '';
        $component->search = $imeis[4];
        $searchedUnits = [];
        $streamMethod->invoke($component, function (array $u) use (&$searchedUnits) {
            $searchedUnits[] = $u;
        });
        $this->assertCount(1, $searchedUnits);
        $this->assertSame($imeis[4], $searchedUnits[0]['imei']);

        // Cek perbaikan Tab 2 (vendorSummary) menghitung qty per IMEI asli (Alpha: 2, Beta: 2-1=1, Budi: 1)
        $component->search = '';
        $vendorSummary = collect($component->vendorSummary)->keyBy('vendor_name');
        $this->assertEquals(2.0, (float) $vendorSummary['Supplier Alpha']['qty']);
        $this->assertEquals(1.0, (float) $vendorSummary['Supplier Beta']['qty']);
        $this->assertEquals(1.0, (float) $vendorSummary['Customer: Budi Santoso']['qty']);
    }
}
