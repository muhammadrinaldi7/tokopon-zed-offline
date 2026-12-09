<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MigrateMediaDisk extends Command
{
    protected $signature = 'media:migrate-disk
        {--from=r2 : Disk sumber (misal: r2 atau public)}
        {--to=public : Disk tujuan (misal: public atau r2)}
        {--model= : Filter nama model dipisah koma (misal: SellPhone,DeviceInspection)}
        {--limit=0 : Batasi jumlah record media per run (0 = semua)}
        {--dry-run : Simulasi tanpa menyalin file atau mengubah database}
        {--delete-source : Hapus file di disk sumber setelah salin & verifikasi sukses}';

    protected $description = 'Pindahkan file media Spatie (beserta conversions) antar disk secara aman dengan verifikasi ukuran byte.';

    protected const MODEL_ALIASES = [
        'SellPhone' => \App\Models\SellPhone::class,
        'DeviceInspection' => \App\Models\DeviceInspection::class,
        'TradeIn' => \App\Models\TradeIn::class,
        'OrderPayment' => \App\Models\OrderPayment::class,
        'Message' => \App\Models\Message::class,
        'User' => \App\Models\User::class,
        'Product' => \App\Models\Product::class,
        'ProductAccurate' => \App\Models\ProductAccurate::class,
        'ProductVariant' => \App\Models\ProductVariant::class,
        'SecondProduct' => \App\Models\SecondProduct::class,
        'SecondProductVariant' => \App\Models\SecondProductVariant::class,
        'Brand' => \App\Models\Brand::class,
        'BusinessUnit' => \App\Models\BusinessUnit::class,
    ];

    public function handle(): int
    {
        $from = trim((string) $this->option('from'));
        $to = trim((string) $this->option('to'));
        $modelOption = trim((string) $this->option('model'));
        $limit = max(0, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');
        $deleteSource = (bool) $this->option('delete-source');

        $configuredDisks = array_keys((array) config('filesystems.disks', []));
        if (!in_array($from, $configuredDisks, true)) {
            $this->error("Disk sumber '{$from}' tidak terdaftar di config/filesystems.php.");
            return self::FAILURE;
        }
        if (!in_array($to, $configuredDisks, true)) {
            $this->error("Disk tujuan '{$to}' tidak terdaftar di config/filesystems.php.");
            return self::FAILURE;
        }
        if ($from === $to) {
            $this->error("Disk sumber dan disk tujuan tidak boleh sama ('{$from}').");
            return self::FAILURE;
        }

        $modelClasses = [];
        if ($modelOption !== '') {
            foreach (array_filter(array_map('trim', explode(',', $modelOption))) as $rawModel) {
                $resolved = self::MODEL_ALIASES[$rawModel] ?? $rawModel;
                if (!class_exists($resolved)) {
                    $this->warn("Model '{$rawModel}' tidak dikenali dan akan diabaikan.");
                    continue;
                }
                $modelClasses[] = $resolved;
            }
            if (empty($modelClasses)) {
                $this->error('Tidak ada model valid pada parameter --model.');
                return self::FAILURE;
            }
        }

        $query = Media::query()->where('disk', $from)->orderBy('id');
        if (!empty($modelClasses)) {
            $query->whereIn('model_type', $modelClasses);
        }

        $totalMatched = (clone $query)->count();
        $totalBytes = (int) (clone $query)->sum('size');

        $this->info($dryRun
            ? "=== [DRY-RUN] Migrasi Media: {$from} -> {$to} ==="
            : "=== Migrasi Media: {$from} -> {$to} ===");
        $this->line('Filter Model : ' . (!empty($modelClasses) ? implode(', ', $modelClasses) : 'Semua Model'));
        $this->line("Total Media  : {$totalMatched} file (~" . $this->formatBytes($totalBytes) . ')');
        if ($limit > 0) {
            $this->line("Limit Batch  : {$limit} file");
        }
        $this->line('Hapus Sumber : ' . ($deleteSource ? 'YA (setelah verifikasi sukses)' : 'TIDAK (simpan sebagai backup)'));

        if ($totalMatched === 0) {
            $this->info('Tidak ada media yang perlu dimigrasi.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $breakdown = (clone $query)
                ->selectRaw('model_type, COUNT(*) as total_files, COALESCE(SUM(size), 0) as total_size')
                ->groupBy('model_type')
                ->get()
                ->map(fn($row) => [
                    class_basename($row->model_type),
                    (int) $row->total_files,
                    $this->formatBytes((int) $row->total_size),
                ])
                ->toArray();

            if (!empty($breakdown)) {
                $this->table(['Model', 'Jumlah File', 'Perkiraan Ukuran'], $breakdown);
            }

            $this->info('[DRY-RUN] Selesai. Tidak ada file atau record DB yang diubah.');
            return self::SUCCESS;
        }

        $sourceDisk = Storage::disk($from);
        $destDisk = Storage::disk($to);

        $migrated = 0;
        $missing = 0;
        $failed = 0;
        $deletedCount = 0;
        $processed = 0;

        $batchQuery = (clone $query);
        if ($limit > 0) {
            $batchQuery->limit($limit);
        }

        $mediaItems = $batchQuery->get();
        $bar = $this->output->createProgressBar($mediaItems->count());
        $bar->start();

        foreach ($mediaItems as $media) {
            $processed++;
            try {
                $pathsToCopy = [];
                $mainRelPath = ltrim($media->getPathRelativeToRoot(), '/');
                if ($mainRelPath !== '') {
                    $pathsToCopy[] = $mainRelPath;
                }

                // Sertakan seluruh generated conversions jika ada
                $generatedConversions = $media->getGeneratedConversions();
                foreach ($generatedConversions as $conversionName => $isGenerated) {
                    if ($isGenerated) {
                        $convRelPath = ltrim($media->getPathRelativeToRoot((string) $conversionName), '/');
                        if ($convRelPath !== '' && $convRelPath !== $mainRelPath) {
                            $pathsToCopy[] = $convRelPath;
                        }
                    }
                }

                $pathsToCopy = array_values(array_unique($pathsToCopy));
                if (empty($pathsToCopy) || !$sourceDisk->exists($mainRelPath)) {
                    $missing++;
                    Log::warning("media:migrate-disk missing source file for Media #{$media->id}: {$mainRelPath}");
                    $bar->advance();
                    continue;
                }

                $copiedPaths = [];
                $copyOk = true;
                foreach ($pathsToCopy as $relPath) {
                    if (!$sourceDisk->exists($relPath)) {
                        // Conversion yang opsional tidak ada di sumber dilewati tanpa menggagalkan file utama
                        continue;
                    }

                    if (!$this->copyAndVerify($sourceDisk, $destDisk, $relPath)) {
                        $copyOk = false;
                        break;
                    }
                    $copiedPaths[] = $relPath;
                }

                if (!$copyOk) {
                    $failed++;
                    Log::error("media:migrate-disk copy verification failed for Media #{$media->id} ({$mainRelPath})");
                    $bar->advance();
                    continue;
                }

                $media->disk = $to;
                if ($media->conversions_disk === $from || empty($media->conversions_disk)) {
                    $media->conversions_disk = $to;
                }
                $media->save();

                $migrated++;

                if ($deleteSource) {
                    foreach ($copiedPaths as $relPath) {
                        if ($sourceDisk->delete($relPath)) {
                            $deletedCount++;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error("media:migrate-disk exception on Media #{$media->id}: " . $e->getMessage());
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Diproses', 'Berhasil Migrasi', 'Hilang di Sumber', 'Gagal Verifikasi', 'Dihapus dari Sumber'],
            [[$processed, $migrated, $missing, $failed, $deletedCount]]
        );

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function copyAndVerify($sourceDisk, $destDisk, string $relPath): bool
    {
        $sourceSize = $sourceDisk->size($relPath);

        $stream = $sourceDisk->readStream($relPath);
        if (!is_resource($stream)) {
            return false;
        }

        try {
            $written = $destDisk->put($relPath, $stream, ['visibility' => 'public']);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (!$written || !$destDisk->exists($relPath)) {
            return false;
        }

        $destSize = $destDisk->size($relPath);
        if ($sourceSize !== null && $sourceSize > 0) {
            return $destSize === $sourceSize;
        }

        return $destSize > 0;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }
}
