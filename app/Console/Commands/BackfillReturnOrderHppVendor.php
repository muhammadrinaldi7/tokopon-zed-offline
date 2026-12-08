<?php

namespace App\Console\Commands;

use App\Models\OrderItem;
use App\Services\OrderHppResolverService;
use Illuminate\Console\Command;

class BackfillReturnOrderHppVendor extends Command
{
    protected $signature = 'return:backfill-hpp-vendor
        {--dry-run : Preview perubahan tanpa menyimpan ke database}
        {--only-missing : Hanya update item yang unit_hpp <= 0, total_hpp positif, atau vendor_name kosong}
        {--force-all : Re-resolve semua item retur (qty < 0)}';

    protected $description = 'Backfill unit_hpp, total_hpp (negatif), dan vendor_name pada order item retur (qty < 0) dari riwayat penjualan/SN/PO.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $forceAll = (bool) $this->option('force-all');

        $this->info($dryRun
            ? '=== [DRY-RUN] Backfill Vendor & HPP Order Retur Minus ==='
            : '=== Backfill Vendor & HPP Order Retur Minus ===');

        $items = OrderItem::with(['order', 'variant'])
            ->where('qty', '<', 0)
            ->whereHas('order', function ($q) {
                $q->where('order_status', '!=', 'CANCELLED');
            })
            ->orderBy('id')
            ->get();

        $totalChecked = $items->count();
        $candidates = 0;
        $updated = 0;
        $stillMissing = 0;
        $samples = [];

        foreach ($items as $item) {
            $oldUnitHpp = (float) ($item->unit_hpp ?? 0);
            $oldTotalHpp = (float) ($item->total_hpp ?? 0);
            $rawVendor = $item->getRawOriginal('vendor_name');
            $hasValidVendor = !empty($rawVendor) && $rawVendor !== 'Vendor tidak ditemukan';

            $needsUpdate = $forceAll
                || $oldUnitHpp <= 0
                || !$hasValidVendor
                || ($oldUnitHpp > 0 && $oldTotalHpp > 0);

            if (!$needsUpdate) {
                continue;
            }

            $candidates++;

            $resolved = OrderHppResolverService::resolve(
                $item->variant,
                $item->serial_number,
                $item->order?->business_unit_id,
                $item->qty,
                true
            );

            $newUnitHpp = ($forceAll || $oldUnitHpp <= 0)
                ? (float) ($resolved['unit_hpp'] ?? 0)
                : $oldUnitHpp;

            $newVendor = ($forceAll || !$hasValidVendor)
                ? ($resolved['vendor_name'] ?? null)
                : $rawVendor;

            $newTotalHpp = $newUnitHpp > 0
                ? -round(abs($newUnitHpp) * abs((float) $item->qty), 2)
                : 0.0;

            if ($newUnitHpp <= 0 || empty($newVendor)) {
                $stillMissing++;
            }

            $changed = abs($newUnitHpp - $oldUnitHpp) > 0.01
                || abs($newTotalHpp - $oldTotalHpp) > 0.01
                || $newVendor !== $rawVendor;

            if ($changed) {
                if (!$dryRun) {
                    $item->unit_hpp = $newUnitHpp;
                    $item->total_hpp = $newTotalHpp;
                    $item->vendor_name = $newVendor;
                    $item->save();
                }
                $updated++;

                if (count($samples) < 15) {
                    $samples[] = [
                        $item->id,
                        $item->order?->order_number ?? '-',
                        $item->serial_number ?: '-',
                        number_format($oldUnitHpp, 0, ',', '.') . ' -> ' . number_format($newUnitHpp, 0, ',', '.'),
                        number_format($oldTotalHpp, 0, ',', '.') . ' -> ' . number_format($newTotalHpp, 0, ',', '.'),
                        ($rawVendor ?: '(kosong)') . ' -> ' . ($newVendor ?: '(kosong)'),
                    ];
                }
            }
        }

        if (!empty($samples)) {
            $this->table(
                ['Item ID', 'Order No', 'SN', 'Unit HPP', 'Total HPP', 'Vendor'],
                $samples
            );
        }

        $this->line("Total OrderItem retur (non-cancelled) : {$totalChecked}");
        $this->line("Kandidat diperiksa                    : {$candidates}");
        $this->info(($dryRun ? 'Akan diperbarui                       : ' : 'Berhasil diperbarui                   : ') . $updated);
        if ($stillMissing > 0) {
            $this->warn("Masih belum lengkap HPP/Vendor        : {$stillMissing}");
        }

        return self::SUCCESS;
    }
}
