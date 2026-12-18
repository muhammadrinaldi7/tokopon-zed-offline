<?php

namespace App\Console\Commands;

use App\Services\BrandCapitalSyncService;
use Illuminate\Console\Command;

class SyncBrandCapitalAccurateCommand extends Command
{
    protected $signature = 'brand-capital:sync-accurate
        {--bu=1 : Business Unit ID (default 1 = Syihab)}
        {--proyek=SJU : Nama proyek produk (default SJU)}
        {--date= : Tanggal cut-off historis (YYYY-MM-DD, default hari ini)}
        {--force : Paksa tarik ulang detail semua faktur meskipun nominal tidak berubah}';

    protected $description = 'Sinkronisasi Piutang (Sales Invoice) & Hutang (Purchase Invoice) dari Accurate termasuk histori pelunasan untuk cut-off tanggal.';

    public function handle(BrandCapitalSyncService $syncService): int
    {
        $buId = (int) $this->option('bu');
        $proyek = strtoupper(trim((string) $this->option('proyek')));
        $cutoffDate = $this->option('date') ?: now()->toDateString();
        $force = (bool) $this->option('force');

        $this->info("Memulai sinkronisasi Accurate untuk BU #{$buId} (Proyek: {$proyek}, Cut-Off: {$cutoffDate})...");

        try {
            $stats = $syncService->sync($buId, $proyek, $cutoffDate, $force);

            $this->table(
                ['Metrik', 'Nilai'],
                [
                    ['Business Unit', $stats['business_unit']],
                    ['Tanggal Cut-Off', $stats['cutoff_date']],
                    ['Faktur Piutang (Unpaid / Paid > Cut-Off)', $stats['receivable_count']],
                    ['Faktur Hutang (Unpaid / Paid > Cut-Off)', $stats['payable_count']],
                    ['Detail Faktur Ditarik', $stats['details_fetched']],
                    ['Faktur Lunas Diperbarui', $stats['settled_updated']],
                    ['Faktur Dilewati (Unchanged)', $stats['skipped_unchanged']],
                    ['Snapshot Stok Non-SN SAB', $stats['non_sn_stock_skipped'] ? 'Cached' : ($stats['non_sn_stock_synced'] ?? 0) . ' SKU'],
                    ['Jumlah Error', count($stats['errors'])],
                    ['Waktu Sinkronisasi', $stats['synced_at']],
                ]
            );

            if (!empty($stats['errors'])) {
                $this->warn('Terdapat beberapa error saat menarik detail faktur:');
                foreach (array_slice($stats['errors'], 0, 10) as $err) {
                    $this->line(" - {$err}");
                }
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Sinkronisasi gagal: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
