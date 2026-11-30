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
    protected $description = 'Perbaiki orders.order_date transaksi COMPLETED bulan ini mengikuti tanggal Faktur Accurate (SALES_INVOICE) / pelunasan SO (ORD-SO-POS), bukan semata updated_at.';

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

        $this->info('=== PERBAIKAN ORDER_DATE TRANSAKSI COMPLETED ===');
        $this->info("Periode Bulan : {$monthStart->format('Y-m')} ({$monthStart->format('d/m/Y')} - {$monthEnd->format('d/m/Y')})");
        $this->info('Scope Channel : ' . ($allChannels ? 'Semua Channel' : 'Khusus Sales Order (SO)'));
        $this->info('Prioritas Tgl : 1) SALES_INVOICE created_at  2) Payment ORD-SO-POS created_at  3) Fallback updated_at');
        if ($isDryRun) {
            $this->warn('MODE DRY-RUN  : Hanya preview, tidak ada perubahan yang disimpan ke database.');
        }

        $query = Order::with(['accurateDocs', 'payments'])
            ->whereIn(DB::raw('UPPER(order_status)'), ['COMPLETED'])
            ->where(function ($q) use ($monthStart, $monthEnd) {
                $q->whereBetween('updated_at', [$monthStart, $monthEnd])
                  ->orWhereBetween('order_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                  ->orWhereHas('accurateDocs', function ($dq) use ($monthStart, $monthEnd) {
                      $dq->where('doc_type', 'SALES_INVOICE')
                         ->where('status', 'SUCCESS')
                         ->whereBetween('created_at', [$monthStart, $monthEnd]);
                  });
            });

        if (!$allChannels) {
            $query->where(function ($q) {
                $q->where('order_channel', 'SO')
                  ->orWhere('order_number', 'like', 'SO-%');
            });
        }

        $orders = $query->orderBy('id', 'desc')->get();

        $rows = [];
        $foundCount = 0;
        $updatedCount = 0;

        foreach ($orders as $order) {
            [$targetDate, $sourceLabel] = $this->resolveSettlementDate($order);

            if (!$targetDate) {
                continue;
            }

            // Pastikan targetDate memang berada di bulan target (atau order_date saat ini di bulan target)
            $oldDate = $order->order_date ? Carbon::parse($order->order_date)->format('Y-m-d') : null;
            $newDate = $targetDate->format('Y-m-d');

            if ($oldDate === $newDate) {
                continue;
            }

            $foundCount++;

            if ($isDryRun) {
                $statusLabel = '<comment>AKAN DIUBAH</comment>';
            } else {
                // Update langsung via query builder agar updated_at asli tidak berubah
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
                $oldDate ?: '-',
                $newDate,
                $sourceLabel,
                $statusLabel,
            ];
        }

        if ($foundCount === 0) {
            $this->info('Tidak ditemukan transaksi COMPLETED dengan order_date yang perlu diperbaiki pada periode ini.');
            return Command::SUCCESS;
        }

        $this->table(
            ['ID', 'No. Pesanan', 'Channel', 'order_date (Lama)', 'order_date (Baru)', 'Sumber Tanggal', 'Status'],
            $rows
        );

        $this->newLine();
        if ($isDryRun) {
            $this->warn("Total ditemukan: {$foundCount} transaksi. Jalankan tanpa --dry-run untuk mengeksekusi perbaikan.");
        } else {
            $this->info("Berhasil memperbaiki {$updatedCount} transaksi (updated_at asli tetap dipertahankan).");
        }

        return Command::SUCCESS;
    }

    /**
     * Menentukan tanggal pelunasan paling akurat (immutabel, tidak terpengaruh pencairan finance / kirim ulang WA):
     * 1. Dokumen SALES_INVOICE (SUCCESS) di order_accurate_docs -> created_at
     * 2. Pembayaran pelunasan SO (ORD-SO-POS-...) di order_payments -> created_at
     * 3. Fallback terakhir -> orders.updated_at
     *
     * @return array{0: ?Carbon, 1: string}
     */
    private function resolveSettlementDate(Order $order): array
    {
        // 1. Prioritas 1: Waktu pembuatan dokumen Faktur Penjualan (SALES_INVOICE) di Accurate
        $siDoc = $order->accurateDocs
            ->where('doc_type', 'SALES_INVOICE')
            ->where('status', 'SUCCESS')
            ->sortBy('id')
            ->first();

        if ($siDoc && $siDoc->created_at) {
            return [$siDoc->created_at->copy(), 'SALES_INVOICE (' . $siDoc->doc_number . ')'];
        }

        // 2. Prioritas 2: Waktu pencatatan pembayaran pelunasan SO di POS (berlaku juga untuk Finance yang paid_at awalnya null)
        $soPayment = $order->payments
            ->filter(fn($p) => str_starts_with((string) $p->xendit_external_id, 'ORD-SO-POS-'))
            ->sortBy('id')
            ->first();

        if ($soPayment && $soPayment->created_at) {
            return [$soPayment->created_at->copy(), 'PAYMENT ORD-SO-POS'];
        }

        // 3. Fallback terakhir: updated_at
        if ($order->updated_at) {
            return [$order->updated_at->copy(), 'FALLBACK updated_at'];
        }

        return [null, '-'];
    }
}
