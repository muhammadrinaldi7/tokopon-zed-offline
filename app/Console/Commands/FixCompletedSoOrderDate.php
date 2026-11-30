<?php

namespace App\Console\Commands;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixCompletedSoOrderDate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'orders:fix-so-order-date
                            {--month= : Bulan target format YYYY-MM (default: bulan berjalan)}
                            {--all-channels : Periksa semua channel transaksi (default: khusus transaksi SO)}
                            {--dry-run : Simulasi/preview saja tanpa mengubah data di database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Perbaiki orders.order_date yang berbeda dengan tanggal updated_at untuk transaksi bulan ini yang sudah COMPLETED (khusus SO).';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $monthInput = $this->option('month') ?: now()->format('Y-m');
        $allChannels = (bool) $this->option('all-channels');
        $isDryRun = (bool) $this->option('dry-run');

        try {
            $monthStart = Carbon::createFromFormat('Y-m', $monthInput)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
        } catch (\Throwable $e) {
            $this->error("Format --month tidak valid ('{$monthInput}'). Gunakan format YYYY-MM, contoh: " . now()->format('Y-m'));
            return Command::FAILURE;
        }

        $this->info('=== PERBAIKAN ORDER_DATE TRANSAKSI COMPLETED (MENGIKUTI UPDATED_AT) ===');
        $this->info("Periode Bulan : {$monthStart->format('Y-m')} ({$monthStart->format('d/m/Y')} - {$monthEnd->format('d/m/Y')})");
        $this->info('Scope Channel : ' . ($allChannels ? 'Semua Channel' : 'Khusus Sales Order (SO)'));
        if ($isDryRun) {
            $this->warn('MODE DRY-RUN  : Hanya preview, tidak ada perubahan yang disimpan ke database.');
        }

        $query = Order::query()
            ->whereIn(DB::raw('UPPER(order_status)'), ['COMPLETED'])
            ->whereNotNull('updated_at')
            ->where(function ($q) use ($monthStart, $monthEnd) {
                $q->whereBetween('updated_at', [$monthStart, $monthEnd])
                  ->orWhereBetween('order_date', [$monthStart->toDateString(), $monthEnd->toDateString()]);
            })
            ->where(function ($q) {
                $q->whereNull('order_date')
                  ->orWhereRaw('DATE(order_date) != DATE(updated_at)');
            });

        if (!$allChannels) {
            $query->where(function ($q) {
                $q->where('order_channel', 'SO')
                  ->orWhere('order_number', 'like', 'SO-%');
            });
        }

        $orders = $query->orderBy('updated_at', 'desc')->get();

        if ($orders->isEmpty()) {
            $this->info('Tidak ditemukan transaksi COMPLETED dengan order_date berbeda dari updated_at pada periode ini.');
            return Command::SUCCESS;
        }

        $rows = [];
        $updatedCount = 0;

        foreach ($orders as $order) {
            $oldDate = $order->order_date ? Carbon::parse($order->order_date)->format('Y-m-d') : '-';
            $newDate = $order->updated_at->format('Y-m-d');

            if ($isDryRun) {
                $statusLabel = '<comment>AKAN DIUBAH</comment>';
            } else {
                // Update langsung via query builder agar updated_at tidak ikut berubah
                DB::table('orders')
                    ->where('id', $order->id)
                    ->update(['order_date' => $newDate]);

                $updatedCount++;
                $statusLabel = '<info>DIPERBAIKI</info>';
            }

            $rows[] = [
                $order->id,
                $order->order_number,
                $order->order_channel ?: '-',
                $oldDate,
                $newDate,
                $order->updated_at->format('Y-m-d H:i:s'),
                $statusLabel,
            ];
        }

        $this->table(
            ['ID', 'No. Pesanan', 'Channel', 'order_date (Lama)', 'order_date (Baru)', 'updated_at', 'Status'],
            $rows
        );

        $this->newLine();
        if ($isDryRun) {
            $this->warn("Total ditemukan: {$orders->count()} transaksi. Jalankan tanpa --dry-run untuk mengeksekusi perbaikan.");
        } else {
            $this->info("Berhasil memperbaiki {$updatedCount} transaksi (updated_at asli tetap dipertahankan).");
        }

        return Command::SUCCESS;
    }
}
