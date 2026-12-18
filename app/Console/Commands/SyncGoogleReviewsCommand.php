<?php

namespace App\Console\Commands;

use App\Services\GoogleReviewService;
use Illuminate\Console\Command;

class SyncGoogleReviewsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'google-reviews:sync
                            {--force : Paksa sinkron ulang mengabaikan batas TTL cache}
                            {--place_id= : Sinkron satu Place ID tertentu}
                            {--bu= : Filter business_unit_id tertentu}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi rating dan ulasan terbaru dari Google Places API (New) untuk semua cabang aktif';

    /**
     * Execute the console command.
     */
    public function handle(GoogleReviewService $googleReviewService): int
    {
        $force = (bool) $this->option('force');
        $placeId = $this->option('place_id') ? (string) $this->option('place_id') : null;
        $buId = is_numeric($this->option('bu')) ? (int) $this->option('bu') : null;

        if (!$force && !$googleReviewService->isAutoSyncEnabled()) {
            $this->info('Sinkronisasi otomatis Google Reviews sedang dinonaktifkan di pengaturan CRM.');

            return self::SUCCESS;
        }

        $apiKeyInfo = $googleReviewService->getApiKeyInfo();
        if (empty($apiKeyInfo['key'])) {
            $this->warn('GOOGLE_PLACES_API_KEY belum dikonfigurasi (.env atau Pengaturan CRM). Sinkronisasi dilewati.');

            return self::SUCCESS;
        }

        $summary = $googleReviewService->syncAllActive($force, $buId, $placeId);

        $rows = array_map(fn (array $loc) => [
            $loc['location_id'] ?? '-',
            $loc['location_name'] ?? '-',
            !empty($loc['skipped']) ? 'SKIPPED' : (!empty($loc['success']) ? 'OK' : 'ERROR'),
            $loc['rating'] ?? '-',
            $loc['user_rating_count'] ?? '-',
            $loc['reviews_upserted'] ?? 0,
            $loc['message'] ?? '-',
        ], $summary['locations'] ?? []);

        if (!empty($rows)) {
            $this->table(
                ['ID', 'Cabang', 'Status', 'Rating', 'Total Google', 'Ulasan Upsert', 'Keterangan'],
                $rows
            );
        }

        $this->info(sprintf(
            'Selesai: %d berhasil, %d dilewati, %d gagal, %d ulasan diperbarui.',
            $summary['synced'] ?? 0,
            $summary['skipped'] ?? 0,
            $summary['failed'] ?? 0,
            $summary['reviews_upserted'] ?? 0
        ));

        return self::SUCCESS;
    }
}
