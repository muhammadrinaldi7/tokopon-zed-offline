<?php

namespace App\Observers;

use App\Jobs\SendTokoponBridgeWebhookJob;
use App\Models\ProductAccurate;
use App\Models\WarehouseStock;
use App\Services\TokoponBridgeWebhookService;
use Illuminate\Support\Facades\Log;

class WarehouseStockObserver
{
    /**
     * Handle the WarehouseStock "saved" event.
     * This covers both created and updated events.
     */
    public function saved(WarehouseStock $warehouseStock): void
    {
        $this->syncProductAccurateStock($warehouseStock);
        $this->dispatchBridgeInventoryDelta($warehouseStock, false);
    }

    /**
     * Handle the WarehouseStock "deleted" event.
     */
    public function deleted(WarehouseStock $warehouseStock): void
    {
        $this->syncProductAccurateStock($warehouseStock);
        $this->dispatchBridgeInventoryDelta($warehouseStock, true);
    }

    /**
     * Sinkronisasikan total seluruh stok gudang ke field stock master ProductAccurate
     */
    private function syncProductAccurateStock(WarehouseStock $warehouseStock): void
    {
        // Hanya proses jika variant_type adalah ProductAccurate
        if ($warehouseStock->variant_type === ProductAccurate::class) {
            
            // Hitung akumulasi total stok dari semua gudang untuk varian ini
            $totalStock = WarehouseStock::where('variant_id', $warehouseStock->variant_id)
                ->where('variant_type', $warehouseStock->variant_type)
                ->sum('stock');

            // Cari produk master dan update stock globalnya jika berubah
            $productAccurate = ProductAccurate::find($warehouseStock->variant_id);
            
            if ($productAccurate && $productAccurate->stock != $totalStock) {
                // Update tanpa memicu observer (jika ProductAccurate punya observer kedepannya)
                // Menggunakan saveQuietly / sekadar update langsung
                $productAccurate->stock = $totalStock;
                $productAccurate->saveQuietly();
            }
        }
    }

    /**
     * Dorong delta stok gudang ke Tokopon Core melalui queue job (no-op bila bridge belum dikonfigurasi).
     */
    private function dispatchBridgeInventoryDelta(WarehouseStock $warehouseStock, bool $deleted): void
    {
        if (!in_array($warehouseStock->variant_type, [ProductAccurate::class, 'App\\Models\\ProductAccurate', 'ProductAccurate'], true)) {
            return;
        }

        try {
            if (!app(TokoponBridgeWebhookService::class)->isConfigured()) {
                return;
            }

            dispatch(SendTokoponBridgeWebhookJob::forInventoryDelta([[
                'external_product_id' => (string) $warehouseStock->variant_id,
                'warehouse_id' => (int) $warehouseStock->warehouse_id,
                'branch_code' => 'WH-' . $warehouseStock->warehouse_id,
                'stock' => $deleted ? 0 : max(0, (int) ($warehouseStock->stock ?? 0)),
                'deleted' => $deleted,
            ]]));
        } catch (\Throwable $e) {
            Log::warning(
                "Gagal menjadwalkan webhook inventory delta Tokopon Bridge untuk SKU #{$warehouseStock->variant_id}: " . $e->getMessage()
            );
        }
    }
}
