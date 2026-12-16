<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\DeviceInspection;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SecondUnitShowcaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductDetailQcPhotosTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $secondBu;
    protected Warehouse $warehouse;
    protected User $inspector;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media-library.disk_name' => 'public']);

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'mobile_category' => 'SECOND',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->warehouse = Warehouse::create([
            'warehouse_id' => 8801,
            'name' => 'GSK Second Veteran',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->inspector = User::create([
            'name' => 'Teknisi QC Test',
            'email' => 'qc.photo.test@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
    }

    public function test_detail_apis_attach_only_four_side_qc_photos_separately_for_tagged_and_legacy_records(): void
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'ACC-QC-PHOTO-1',
            'database_source' => 'second',
            'item_no' => 'SEC-IP14P-256',
            'name' => 'HP 2ND iPhone 14 Pro 256GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 11000000,
            'has_sn' => true,
        ]);

        // Cover master SKU harus tetap terpisah di `images`, tidak tercampur oleh show()
        $fakeCover = UploadedFile::fake()->image('sku-cover.jpg', 10, 10);
        $sku->addMedia($fakeCover->getRealPath())
            ->usingFileName('sku-cover.jpg')
            ->toMediaCollection('cover');

        // Unit 1: format baru yang punya custom property `position` (disimpan acak urutannya + 2 posisi ekstra)
        $unitTagged = ProductSerialNumber::create([
            'product_accurate_id' => $sku->id,
            'item_no' => $sku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouse->id,
            'serial_number' => '351000200030001',
            'status' => 'Available',
            'sell_price' => 11200000,
        ]);

        $insTagged = DeviceInspection::create([
            'inspectable_type' => ProductSerialNumber::class,
            'inspectable_id' => $unitTagged->id,
            'imei' => $unitTagged->serial_number,
            'inspected_by' => $this->inspector->id,
            'verdict' => 'pass',
            'checklist_results' => [],
            'inspected_at' => now(),
        ]);

        foreach ([
            ['file' => 'atas.jpg', 'position' => 'atas', 'label' => 'Sisi Atas'],
            ['file' => 'kanan.jpg', 'position' => 'kanan', 'label' => 'Sisi Kanan'],
            ['file' => 'depan.jpg', 'position' => 'depan', 'label' => 'Tampak Depan'],
            ['file' => 'kelengkapan.jpg', 'position' => 'kelengkapan', 'label' => 'Kelengkapan'],
            ['file' => 'kiri.jpg', 'position' => 'kiri', 'label' => 'Sisi Kiri'],
            ['file' => 'belakang.jpg', 'position' => 'belakang', 'label' => 'Tampak Belakang'],
        ] as $entry) {
            $insTagged->addMediaFromString('img-' . $entry['position'])
                ->usingFileName($entry['file'])
                ->withCustomProperties(['position' => $entry['position'], 'label' => $entry['label']])
                ->toMediaCollection('qc_photos');
        }

        // Unit 2: format QC lama tanpa custom property `position` (8 foto berurutan 1..8)
        $unitLegacy = ProductSerialNumber::create([
            'product_accurate_id' => $sku->id,
            'item_no' => $sku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouse->id,
            'serial_number' => '351000200030002',
            'status' => 'Available',
            'sell_price' => 11500000,
        ]);

        $insLegacy = DeviceInspection::create([
            'inspectable_type' => ProductSerialNumber::class,
            'inspectable_id' => $unitLegacy->id,
            'imei' => $unitLegacy->serial_number,
            'inspected_by' => $this->inspector->id,
            'verdict' => 'pass',
            'checklist_results' => [],
            'inspected_at' => now(),
        ]);

        foreach ([
            'legacy-1-depan.jpg',
            'legacy-2-belakang.jpg',
            'legacy-3-kiri.jpg',
            'legacy-4-kanan.jpg',
            'legacy-5-atas.jpg',
            'legacy-6-bawah.jpg',
        ] as $fileName) {
            $insLegacy->addMediaFromString('img-' . $fileName)
                ->usingFileName($fileName)
                ->toMediaCollection('qc_photos');
        }

        // 1. Cek GET /api/v1/catalog/products/{id} (show): `images` tetap master SKU, `qc_photos` & `qc_photo_items` terpisah & hanya 4 foto!
        $showResp = $this->getJson("/api/v1/catalog/products/{$sku->id}");
        $showResp->assertStatus(200)
            ->assertJsonCount(1, 'data.images')
            ->assertJsonCount(4, 'data.qc_photos')
            ->assertJsonCount(4, 'data.qc_photo_items');

        $this->assertStringContainsString('sku-cover.jpg', $showResp->json('data.images.0'));
        $this->assertSame(
            ['depan', 'belakang', 'kiri', 'kanan'],
            array_column($showResp->json('data.qc_photo_items'), 'position')
        );
        $this->assertStringContainsString('depan.jpg', $showResp->json('data.qc_photos.0'));
        $this->assertStringContainsString('belakang.jpg', $showResp->json('data.qc_photos.1'));
        $this->assertStringContainsString('kiri.jpg', $showResp->json('data.qc_photos.2'));
        $this->assertStringContainsString('kanan.jpg', $showResp->json('data.qc_photos.3'));

        // Pastikan available_units_preview juga hanya membawa 4 foto QC
        $previewUnits = collect($showResp->json('data.available_units_preview'));
        $this->assertCount(4, $previewUnits->firstWhere('unit_id', $unitTagged->id)['qc_photos']);
        $this->assertCount(4, $previewUnits->firstWhere('unit_id', $unitLegacy->id)['qc_photos']);

        // 2. Cek GET /api/v1/catalog/second-units/{unitId} untuk unit tagged (6 foto -> hanya 4 sisi)
        $unitResp1 = $this->getJson("/api/v1/catalog/second-units/{$unitTagged->id}");
        $unitResp1->assertStatus(200)
            ->assertJsonCount(4, 'data.qc.qc_photos')
            ->assertJsonCount(4, 'data.qc.qc_photo_items')
            ->assertJsonCount(4, 'data.qc_photos')
            ->assertJsonCount(4, 'data.qc_photo_items');
        $this->assertSame(
            ['depan', 'belakang', 'kiri', 'kanan'],
            array_column($unitResp1->json('data.qc_photo_items'), 'position')
        );

        // 3. Cek GET /api/v1/catalog/second-units/{unitId} untuk unit legacy (6 foto tanpa custom property -> ambil 4 urutan pertama)
        $unitResp2 = $this->getJson("/api/v1/catalog/second-units/{$unitLegacy->id}");
        $unitResp2->assertStatus(200)
            ->assertJsonCount(4, 'data.qc.qc_photos')
            ->assertJsonCount(4, 'data.qc_photos');
        $this->assertStringContainsString('legacy-1-depan.jpg', $unitResp2->json('data.qc_photos.0'));
        $this->assertStringContainsString('legacy-4-kanan.jpg', $unitResp2->json('data.qc_photos.3'));

        // 4. Pastikan admin internal (limitFourSides: false) tetap mendapat semua 6 foto
        $adminProfile = app(SecondUnitShowcaseService::class)->formatInspectionForCustomer($insTagged, null, false);
        $this->assertCount(6, $adminProfile['qc_photos']);
    }

    public function test_sellphone_photos_fallback_and_external_zedpos_media_url_rewrite(): void
    {
        config(['services.zedpos.media_url' => 'https://zedpos.syihabstore.id']);

        $sku = ProductAccurate::create([
            'accurate_id' => 'ACC-QC-SELLPHONE-1',
            'database_source' => 'second',
            'item_no' => 'SEC-IP13-SELL',
            'name' => 'HP 2ND iPhone 13 128GB Blue',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 7000000,
            'has_sn' => true,
        ]);

        $unit = ProductSerialNumber::create([
            'product_accurate_id' => $sku->id,
            'item_no' => $sku->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->warehouse->id,
            'serial_number' => '358888777766661',
            'status' => 'Available',
            'sell_price' => 7250000,
        ]);

        $sellPhone = SellPhone::create([
            'user_id' => $this->inspector->id,
            'handled_by' => $this->inspector->id,
            'business_unit_id' => $this->secondBu->id,
            'phone_brand' => 'Apple',
            'phone_model' => 'iPhone 13 128GB',
            'imei' => $unit->serial_number,
            'status' => 'COMPLETED',
            'appraised_value' => 6000000,
        ]);

        // DeviceInspection dari SellPhone tidak punya qc_photos (foto disimpan ke SellPhone.photos)
        DeviceInspection::create([
            'inspectable_type' => SellPhone::class,
            'inspectable_id' => $sellPhone->id,
            'imei' => $unit->serial_number,
            'inspected_by' => $this->inspector->id,
            'verdict' => 'pass',
            'checklist_results' => [],
            'inspected_at' => now(),
        ]);

        foreach ([
            ['file' => 'sp-depan.jpg', 'position' => 'depan', 'label' => 'Tampak Depan'],
            ['file' => 'sp-belakang.jpg', 'position' => 'belakang', 'label' => 'Tampak Belakang'],
            ['file' => 'sp-kiri.jpg', 'position' => 'kiri', 'label' => 'Samping Kiri'],
            ['file' => 'sp-kanan.jpg', 'position' => 'kanan', 'label' => 'Samping Kanan'],
            ['file' => 'sp-atas.jpg', 'position' => 'atas', 'label' => 'Tampak Atas'],
            ['file' => 'sp-box.jpg', 'position' => 'box', 'label' => 'Box Belakang'],
        ] as $entry) {
            $sellPhone->addMediaFromString('sp-' . $entry['position'])
                ->usingFileName($entry['file'])
                ->withCustomProperties(['position' => $entry['position'], 'label' => $entry['label']])
                ->toMediaCollection('photos');
        }

        $showResp = $this->getJson("/api/v1/catalog/products/{$sku->id}");
        $showResp->assertStatus(200)
            ->assertJsonCount(4, 'data.qc_photos')
            ->assertJsonCount(4, 'data.qc_photo_items');

        $this->assertSame(
            ['depan', 'belakang', 'kiri', 'kanan'],
            array_column($showResp->json('data.qc_photo_items'), 'position')
        );
        $this->assertStringStartsWith('https://zedpos.syihabstore.id/storage/', $showResp->json('data.qc_photos.0'));
        $this->assertStringContainsString('sp-depan.jpg', $showResp->json('data.qc_photos.0'));

        $unitResp = $this->getJson("/api/v1/catalog/second-units/{$unit->id}");
        $unitResp->assertStatus(200)
            ->assertJsonCount(4, 'data.qc_photos')
            ->assertJsonCount(4, 'data.qc.qc_photos');
        $this->assertStringStartsWith('https://zedpos.syihabstore.id/storage/', $unitResp->json('data.qc_photos.0'));
    }
}
