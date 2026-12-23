<?php

namespace App\Console\Commands;

use App\Models\ProductAccurate;
use App\Services\BannerImageService;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CompressExistingProductMediaCommand extends Command
{
    protected $signature = 'products:compress-media
        {--dry-run : Simulasi tanpa mengubah file di storage atau database}
        {--limit=0 : Batasi jumlah media yang diproses (0 = semua)}
        {--min-kb=120 : Skip file WebP yang ukurannya sudah di bawah nilai ini (KB)}
        {--max-dim=1400 : Batas maksimal lebar/tinggi gambar (px)}
        {--quality=82 : Kualitas kompresi WebP (1-100)}
        {--product-id= : Proses hanya 1 product_accurate_id tertentu}';

    protected $description = 'Kompres foto cover & galeri katalog produk yang sudah terunggah ke format WebP proporsional (aman untuk R2 & local).';

    public function handle(BannerImageService $imageService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));
        $minBytes = max(0, (int) $this->option('min-kb')) * 1024;
        $maxDim = max(300, (int) $this->option('max-dim'));
        $quality = max(1, min(100, (int) $this->option('quality')));
        $productId = $this->option('product-id');

        $query = Media::query()
            ->whereIn('model_type', [ProductAccurate::class, 'App\\Models\\ProductAccurate', 'ProductAccurate'])
            ->whereIn('collection_name', ['cover', 'gallery'])
            ->orderBy('id');

        if (is_numeric($productId) && (int) $productId > 0) {
            $query->where('model_id', (int) $productId);
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $items = $query->get();

        if ($items->isEmpty()) {
            $this->info('Tidak ada media foto produk yang ditemukan.');
            return self::SUCCESS;
        }

        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Memeriksa {$items->count()} media foto produk (max {$maxDim}px, WebP q={$quality})...");

        $stats = [
            'processed' => 0,
            'compressed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'saved_bytes' => 0,
        ];

        foreach ($items as $media) {
            $stats['processed']++;
            $oldFileName = (string) $media->file_name;
            $ext = strtolower((string) pathinfo($oldFileName, PATHINFO_EXTENSION));

            if (in_array($ext, ['svg', 'gif'], true)) {
                $stats['skipped']++;
                continue;
            }

            $diskName = (string) ($media->disk ?: config('media-library.disk_name', 'public'));
            $disk = Storage::disk($diskName);
            $oldRelPath = ltrim(str_replace('\\', '/', $media->getPathRelativeToRoot()), '/');

            if (!$disk->exists($oldRelPath)) {
                $this->warn("Skip #{$media->id}: file tidak ditemukan di disk {$diskName} ({$oldRelPath})");
                $stats['failed']++;
                continue;
            }

            $rawBytes = $disk->get($oldRelPath);
            if ($rawBytes === null || $rawBytes === '') {
                $this->warn("Skip #{$media->id}: gagal membaca isi file ({$oldRelPath})");
                $stats['failed']++;
                continue;
            }

            $origSize = strlen($rawBytes);
            if ($ext === 'webp' && $origSize < $minBytes) {
                $stats['skipped']++;
                continue;
            }

            $compressed = $imageService->compressRawBytesToWebpTemp(
                $rawBytes,
                $oldFileName,
                $maxDim,
                $maxDim,
                $quality
            );

            if (!$compressed) {
                $this->warn("Skip #{$media->id}: gagal kompres gambar ({$oldFileName})");
                $stats['failed']++;
                continue;
            }

            $tmpPath = $compressed['path'];
            try {
                $newSize = (int) $compressed['size'];

                // Jangan ganti jika tidak lebih kecil dan tidak di-resize
                if (!$compressed['was_resized'] && $newSize >= $origSize) {
                    $stats['skipped']++;
                    continue;
                }

                // Jika file sudah WebP dan ukuran baru tidak lebih kecil, skip
                if ($ext === 'webp' && $newSize >= $origSize) {
                    $stats['skipped']++;
                    continue;
                }

                // Pertahankan nama dasar file asli agar path Spatie conversions/ ({base}-thumb.jpg) tetap sinkron
                $oldBase = (string) pathinfo($oldFileName, PATHINFO_FILENAME);
                $newFileName = ($oldBase !== '' ? $oldBase : 'image') . '.webp';
                $dir = trim(str_replace('\\', '/', dirname($oldRelPath)), '/.');
                $newRelPath = ($dir !== '' ? $dir . '/' : '') . $newFileName;
                $saved = max(0, $origSize - $newSize);

                if ($dryRun) {
                    $this->line(sprintf(
                        '[DRY-RUN] #%d %s -> %s (%s -> %s, hemat %s)',
                        $media->id,
                        $oldRelPath,
                        $newRelPath,
                        $this->formatBytes($origSize),
                        $this->formatBytes($newSize),
                        $this->formatBytes($saved)
                    ));
                    $stats['compressed']++;
                    $stats['saved_bytes'] += $saved;
                    continue;
                }

                $uploaded = $disk->putFileAs($dir, new File($tmpPath), $newFileName);
                if (!$uploaded) {
                    $this->warn("Gagal upload WebP untuk media #{$media->id} ({$newRelPath})");
                    $stats['failed']++;
                    continue;
                }

                $media->update([
                    'file_name' => $newFileName,
                    'mime_type' => 'image/webp',
                    'size' => $newSize,
                ]);

                if ($newRelPath !== $oldRelPath && $disk->exists($oldRelPath)) {
                    $disk->delete($oldRelPath);
                }

                $this->line(sprintf(
                    'OK #%d %s -> %s (%s -> %s, hemat %s)',
                    $media->id,
                    $oldFileName,
                    $newFileName,
                    $this->formatBytes($origSize),
                    $this->formatBytes($newSize),
                    $this->formatBytes($saved)
                ));

                $stats['compressed']++;
                $stats['saved_bytes'] += $saved;
            } finally {
                if ($tmpPath && is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }

        $this->newLine();
        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Diperiksa', (string) $stats['processed']],
                ['Dikompres' . ($dryRun ? ' (Simulasi)' : ''), (string) $stats['compressed']],
                ['Dilewati (sudah optimal/skip)', (string) $stats['skipped']],
                ['Gagal', (string) $stats['failed']],
                ['Total Hemat Storage', $this->formatBytes($stats['saved_bytes'])],
            ]
        );

        return self::SUCCESS;
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
