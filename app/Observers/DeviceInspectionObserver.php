<?php

namespace App\Observers;

use App\Jobs\SendTokoponBridgeWebhookJob;
use App\Models\DeviceInspection;
use App\Services\TokoponBridgeWebhookService;
use Illuminate\Support\Facades\Log;

class DeviceInspectionObserver
{
    public function saved(DeviceInspection $inspection): void
    {
        if (trim((string) $inspection->imei) === '') {
            return;
        }

        try {
            if (!app(TokoponBridgeWebhookService::class)->isConfigured()) {
                return;
            }

            dispatch(SendTokoponBridgeWebhookJob::forInspectionCompleted((int) $inspection->id));
        } catch (\Throwable $e) {
            Log::warning(
                "Gagal menjadwalkan webhook inspection Tokopon Bridge untuk inspection #{$inspection->id}: " . $e->getMessage()
            );
        }
    }
}
