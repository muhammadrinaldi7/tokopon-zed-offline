<?php

namespace App\Services;

use App\Models\DeviceInspection;
use App\Models\Order;
use App\Models\TokoponBridgeOrderLink;
use App\Support\TokoponBridgeSigner;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TokoponBridgeWebhookService
{
    public function isConfigured(): bool
    {
        $cfg = (array) config('services.tokopon_bridge', []);

        return (bool) ($cfg['enabled'] ?? true)
            && trim((string) ($cfg['core_webhook_url'] ?? '')) !== ''
            && trim((string) ($cfg['secret'] ?? '')) !== '';
    }

    /**
     * Kirim webhook POST bertanda tangan HMAC-SHA256 ke `tokopon-core`.
     * Aman dipanggil kapan saja — akan standby (no-op) jika `TOKOPON_CORE_WEBHOOK_URL` belum diisi.
     */
    public function sendSignedWebhook(string $endpointPath, array $payload, ?string $idempotencyKey = null): array
    {
        if (!$this->isConfigured()) {
            return [
                'sent' => false,
                'skipped' => true,
                'reason' => 'not_configured',
            ];
        }

        $cfg = (array) config('services.tokopon_bridge', []);
        $baseUrl = rtrim(trim((string) $cfg['core_webhook_url']), '/');
        $normalizedEndpoint = '/' . ltrim(trim($endpointPath), '/');
        $targetUrl = $baseUrl . $normalizedEndpoint;

        $parsedPath = (string) (parse_url($targetUrl, PHP_URL_PATH) ?: $normalizedEndpoint);
        $parsedQuery = (string) (parse_url($targetUrl, PHP_URL_QUERY) ?: '');
        $pathWithQuery = $parsedQuery !== '' ? ($parsedPath . '?' . $parsedQuery) : $parsedPath;

        $rawBody = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = time();
        $keyId = trim((string) ($cfg['key_id'] ?? 'zedpos-primary')) ?: 'zedpos-primary';
        $secret = trim((string) $cfg['secret']);
        $idemKey = $idempotencyKey ?: (string) Str::uuid();
        $signature = TokoponBridgeSigner::sign($secret, $timestamp, 'POST', $pathWithQuery, $rawBody);
        $timeout = max(3, (int) ($cfg['webhook_timeout_seconds'] ?? 15));

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-Tokopon-Key-Id' => $keyId,
                    'X-Tokopon-Timestamp' => (string) $timestamp,
                    'X-Tokopon-Idempotency-Key' => $idemKey,
                    'X-Tokopon-Signature' => $signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post($targetUrl);

            if (!$response->successful()) {
                Log::warning('[TokoponBridgeWebhook] Webhook ditolak oleh Tokopon Core.', [
                    'url' => $targetUrl,
                    'status' => $response->status(),
                    'idempotency_key' => $idemKey,
                    'body' => substr($response->body(), 0, 500),
                ]);
            }

            return [
                'sent' => $response->successful(),
                'skipped' => false,
                'status' => $response->status(),
                'idempotency_key' => $idemKey,
            ];
        } catch (\Throwable $e) {
            Log::warning('[TokoponBridgeWebhook] Gagal mengirim webhook ke Tokopon Core: ' . $e->getMessage(), [
                'url' => $targetUrl,
                'idempotency_key' => $idemKey,
            ]);

            return [
                'sent' => false,
                'skipped' => false,
                'error' => $e->getMessage(),
                'idempotency_key' => $idemKey,
            ];
        }
    }

    /**
     * Dorong perubahan delta stok/harga SKU ke Tokopon Core.
     */
    public function pushInventoryDelta(array $changes, ?string $idempotencyKey = null): array
    {
        return $this->sendSignedWebhook('/webhooks/zedpos/inventory', [
            'event' => 'inventory.delta',
            'emitted_at' => now()->toIso8601String(),
            'changes' => array_values($changes),
        ], $idempotencyKey);
    }

    /**
     * Dorong perubahan kurasi tampil/sembunyi 1 SKU dari CRM ke Tokopon Core.
     */
    public function pushProductCurationChange(
        int $productAccurateId,
        bool $excluded,
        int $stock = 0,
        ?string $branchCode = null,
        ?string $idempotencyKey = null
    ): array {
        $action = $excluded ? 'hide' : 'show';

        return $this->pushInventoryDelta([[
            'external_product_id' => (string) $productAccurateId,
            'branch_code' => $branchCode,
            'stock' => $excluded ? 0 : max(0, $stock),
            'deleted' => $excluded,
        ]], $idempotencyKey ?: "curation-prod-{$productAccurateId}-{$action}-" . time());
    }

    /**
     * Dorong status fulfillment, resi pengiriman, dan SN aktual khusus untuk order 1P yang berasal dari Tokopon Core.
     */
    public function pushOrderFulfillmentUpdate(Order $order, ?string $idempotencyKey = null): array
    {
        if (!$this->isConfigured()) {
            return ['sent' => false, 'skipped' => true, 'reason' => 'not_configured'];
        }

        $link = TokoponBridgeOrderLink::where('order_id', $order->id)->first();
        if (!$link) {
            return ['sent' => false, 'skipped' => true, 'reason' => 'not_bridge_order'];
        }

        $order->loadMissing(['items', 'shipping', 'warehouse']);
        $isCompleted = strtoupper((string) $order->order_status) === 'COMPLETED';

        $items = $order->items->map(function ($item) use ($isCompleted) {
            $rawSns = !empty($item->serial_number)
                ? array_values(array_filter(array_map('trim', explode(',', (string) $item->serial_number))))
                : [];

            return [
                'external_product_id' => (string) $item->product_variant_id,
                'qty' => (int) $item->qty,
                'imei_hashes' => array_values(array_filter(array_map([TokoponBridgeSigner::class, 'hashImei'], $rawSns))),
                'imei_last4' => array_values(array_filter(array_map([TokoponBridgeSigner::class, 'extractImeiLast4'], $rawSns))),
                'serial_numbers' => $isCompleted ? $rawSns : [],
            ];
        })->values()->all();

        $payload = [
            'event' => 'order.1p.fulfilled',
            'emitted_at' => now()->toIso8601String(),
            'external_seller_order_id' => $link->external_seller_order_id,
            'external_order_number' => $link->external_order_number,
            'zedpos_order_id' => (int) $order->id,
            'zedpos_order_number' => (string) $order->order_number,
            'order_status' => (string) $order->order_status,
            'fulfillment_status' => $order->fulfillment_status,
            'accurate_so_number' => $order->accurate_so_number,
            'warehouse_code' => $order->warehouse_id ? ('WH-' . $order->warehouse_id) : null,
            'shipping' => $order->shipping ? [
                'courier_company' => $order->shipping->courier_company,
                'courier_type' => $order->shipping->courier_type,
                'tracking_number' => $order->shipping->tracking_number,
                'status' => $order->shipping->status,
            ] : null,
            'items' => $items,
        ];

        return $this->sendSignedWebhook(
            '/webhooks/zedpos/inventory',
            $payload,
            $idempotencyKey ?: ('fulfill-' . $order->id . '-' . ($order->updated_at?->timestamp ?? time()))
        );
    }

    /**
     * Dorong hasil inspeksi QC cabang (`DeviceInspection`) ke Tokopon Core untuk mengaktifkan badge `qc_verified`.
     */
    public function pushInspectionCompleted(
        DeviceInspection $inspection,
        ?string $bookingCode = null,
        ?string $idempotencyKey = null
    ): array {
        $payload = [
            'event' => 'inspection.completed',
            'emitted_at' => now()->toIso8601String(),
            'zedpos_inspection_id' => (string) $inspection->id,
            'booking_code' => $bookingCode,
            'imei_hash' => TokoponBridgeSigner::hashImei((string) $inspection->imei),
            'imei_last4' => TokoponBridgeSigner::extractImeiLast4((string) $inspection->imei),
            'passed_count' => (int) ($inspection->passed_count ?? 0),
            'failed_count' => (int) ($inspection->failed_count ?? 0),
            'total_items' => (int) ($inspection->total_items ?? 0),
            'inspected_at' => $inspection->inspected_at?->toIso8601String(),
            'inspector_notes' => $inspection->inspector_notes,
        ];

        return $this->sendSignedWebhook(
            '/webhooks/zedpos/inspection-completed',
            $payload,
            $idempotencyKey ?: ('insp-' . $inspection->id)
        );
    }
}
