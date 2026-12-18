<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicSitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_sitemap_xml_contains_static_routes_and_active_products_and_bypasses_client_key(): void
    {
        Cache::flush();
        config([
            'app.storefront_url' => 'https://syihabstore.id',
            'api_security.require_client_key' => true,
            'api_security.client_keys' => ['secret-key'],
        ]);

        $buNew = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $buSecond = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $whNew = Warehouse::create([
            'warehouse_id' => 9301,
            'business_unit_id' => $buNew->id,
            'name' => 'Syihab Banjarbaru',
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $whSecond = Warehouse::create([
            'warehouse_id' => 9302,
            'business_unit_id' => $buSecond->id,
            'name' => 'GSK Banjarbaru',
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        // 1. Produk reguler in-stock -> harus muncul
        $inStockRegular = ProductAccurate::create([
            'accurate_id' => 'ACC-SITEMAP-1',
            'database_source' => 'syihab',
            'item_no' => 'SM-REG-1',
            'name' => 'IPHONE 15 128GB BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'base_price' => 11999000,
            'stock' => 2,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $buNew->id,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $whNew->id,
            'variant_id' => $inStockRegular->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 2,
        ]);

        // 2. Produk second ber-IMEI harga diset -> harus muncul
        $pricedSecond = ProductAccurate::create([
            'accurate_id' => 'ACC-SITEMAP-2',
            'database_source' => 'second',
            'item_no' => 'SM-SEC-1',
            'name' => 'HP 2ND IPHONE 14 PRO 256GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 0,
            'stock' => 1,
            'has_sn' => true,
            'is_addon' => false,
            'business_unit_id' => $buSecond->id,
        ]);

        ProductSerialNumber::create([
            'product_accurate_id' => $pricedSecond->id,
            'business_unit_id' => $buSecond->id,
            'warehouse_id' => $whSecond->id,
            'serial_number' => '351234567890123',
            'item_no' => $pricedSecond->item_no,
            'status' => 'Available',
            'hpp' => 9500000,
            'sell_price' => 10900000,
        ]);

        // 3. Produk kosong stok -> TIDAK boleh muncul
        $outOfStock = ProductAccurate::create([
            'accurate_id' => 'ACC-SITEMAP-3',
            'database_source' => 'syihab',
            'item_no' => 'SM-OOS-1',
            'name' => 'IPHONE KOSONG STOK',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'base_price' => 9999000,
            'stock' => 0,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $buNew->id,
        ]);

        // 4. Add-on in-stock -> TIDAK boleh muncul
        $addonProduct = ProductAccurate::create([
            'accurate_id' => 'ACC-SITEMAP-4',
            'database_source' => 'syihab',
            'item_no' => 'SM-ADDON-1',
            'name' => 'TEMPERED GLASS ADDON',
            'brandName' => 'ACCESSORIES',
            'categoryName' => 'ADDON',
            'base_price' => 150000,
            'stock' => 10,
            'has_sn' => false,
            'is_addon' => true,
            'business_unit_id' => $buNew->id,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $whNew->id,
            'variant_id' => $addonProduct->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 10,
        ]);

        $response = $this->get('/api/v1/public/sitemap.xml');

        $response->assertStatus(200);
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xmlContent = $response->getContent();
        $parsed = simplexml_load_string($xmlContent);
        $this->assertNotFalse($parsed, 'Sitemap XML harus valid.');

        $locs = [];
        foreach ($parsed->url as $urlNode) {
            $locs[] = (string) $urlNode->loc;
        }

        $this->assertContains('https://syihabstore.id/', $locs);
        $this->assertContains('https://syihabstore.id/katalog', $locs);
        $this->assertContains('https://syihabstore.id/tukartambah', $locs);
        $this->assertContains('https://syihabstore.id/simulasi-kredit', $locs);
        $this->assertContains('https://syihabstore.id/kontak', $locs);
        $this->assertContains('https://syihabstore.id/produk/' . $inStockRegular->id, $locs);
        $this->assertContains('https://syihabstore.id/produk/' . $pricedSecond->id, $locs);
        $this->assertNotContains('https://syihabstore.id/produk/' . $outOfStock->id, $locs);
        $this->assertNotContains('https://syihabstore.id/produk/' . $addonProduct->id, $locs);
    }
}
