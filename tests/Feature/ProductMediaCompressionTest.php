<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Services\BannerImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class ProductMediaCompressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['media-library.disk_name' => 'public']);
        Storage::fake('public');
    }

    public function test_compress_uploaded_file_converts_large_png_to_smaller_webp_preserving_transparency(): void
    {
        // Buat PNG besar 1800x1800 dengan background transparan + kotak solid di tengah
        $img = imagecreatetruecolor(1800, 1800);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefilledrectangle($img, 0, 0, 1800, 1800, $transparent);

        $solid = imagecolorallocatealpha($img, 200, 80, 40, 0);
        imagefilledrectangle($img, 400, 400, 1400, 1400, $solid);

        $tmpFile = storage_path('framework/testing_big_product.png');
        imagepng($img, $tmpFile, 0); // uncompressed PNG agar besar & jelas terukur hematnya
        imagedestroy($img);

        $origSize = filesize($tmpFile);
        $uploaded = new UploadedFile($tmpFile, 'iPhone 17 Pro Orange.png', 'image/png', null, true);

        $prepared = app(BannerImageService::class)->compressUploadedFileToTemp($uploaded, 1400, 1400, 82);
        try {
            $this->assertTrue($prepared['is_temp']);
            $this->assertStringEndsWith('.webp', $prepared['file_name']);
            $this->assertFileExists($prepared['path']);
            $this->assertLessThan($origSize, filesize($prepared['path']));

            // Verifikasi dimensi di-resize ke max 1400x1400 & pixel pojok tetap transparan
            $webpImg = imagecreatefromwebp($prepared['path']);
            $this->assertSame(1400, imagesx($webpImg));
            $this->assertSame(1400, imagesy($webpImg));
            $cornerAlpha = (imagecolorat($webpImg, 5, 5) >> 24) & 0x7F;
            $this->assertGreaterThan(100, $cornerAlpha, 'Pojok gambar WebP harus tetap transparan.');
            imagedestroy($webpImg);
        } finally {
            if (!empty($prepared['is_temp']) && is_file($prepared['path'])) {
                @unlink($prepared['path']);
            }
            @unlink($tmpFile);
        }
    }

    public function test_compress_existing_product_media_command_dry_run_and_apply(): void
    {
        $bu = BusinessUnit::where('code', 'syihab')->first()
            ?? BusinessUnit::create(['code' => 'syihab', 'name' => 'Syihab', 'is_active' => true]);

        $product = ProductAccurate::create([
            'accurate_id' => 'CMP-PROD-1',
            'database_source' => 'syihab',
            'item_no' => 'CMP-001',
            'name' => 'HP IPHONE 17 TEST',
            'base_price' => 20000000,
            'stock' => 1,
            'business_unit_id' => $bu->id,
        ]);

        // Buat file PNG besar di Storage::fake('public') & insert baris media langsung (aman dari quirk sandbox)
        $img = imagecreatetruecolor(1800, 1800);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefilledrectangle($img, 0, 0, 1800, 1800, $transparent);
        $blue = imagecolorallocatealpha($img, 40, 100, 220, 0);
        imagefilledrectangle($img, 300, 300, 1500, 1500, $blue);

        ob_start();
        imagepng($img, null, 0);
        $pngBytes = ob_get_clean();
        imagedestroy($img);

        $mediaId = DB::table('media')->insertGetId([
            'model_type' => ProductAccurate::class,
            'model_id' => $product->id,
            'uuid' => (string) Str::uuid(),
            'collection_name' => 'cover',
            'name' => 'hero-photo',
            'file_name' => 'hero-photo.png',
            'mime_type' => 'image/png',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => strlen($pngBytes),
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'order_column' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $oldPath = "products/{$product->id}/{$mediaId}/hero-photo.png";
        $newPath = "products/{$product->id}/{$mediaId}/hero-photo.webp";
        Storage::disk('public')->put($oldPath, $pngBytes);

        // 1. Dry-run tidak mengubah disk maupun DB
        $this->artisan('products:compress-media', ['--dry-run' => true, '--min-kb' => 0])
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('public')->exists($oldPath));
        $this->assertFalse(Storage::disk('public')->exists($newPath));
        $this->assertSame('hero-photo.png', Media::find($mediaId)->file_name);

        // 2. Eksekusi nyata mengonversi ke WebP, update DB, & hapus file lama
        $this->artisan('products:compress-media', ['--min-kb' => 0])
            ->assertExitCode(0);

        $this->assertFalse(Storage::disk('public')->exists($oldPath));
        $this->assertTrue(Storage::disk('public')->exists($newPath));

        $updatedMedia = Media::find($mediaId);
        $this->assertSame('hero-photo.webp', $updatedMedia->file_name);
        $this->assertSame('image/webp', $updatedMedia->mime_type);
        $this->assertLessThan(strlen($pngBytes), (int) $updatedMedia->size);

        // 3. Eksekusi kedua aman (skip file WebP yang sudah kecil)
        $this->artisan('products:compress-media', ['--min-kb' => 500])
            ->assertExitCode(0);
    }
}
