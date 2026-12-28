<?php

namespace App\Jobs;

use App\Models\DeviceInspection;
use App\Models\Order;
use App\Services\TokoponBridgeWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SendTokoponBridgeWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(
        public string $type,
        public array $data = [],
        public ?string $idempotencyKey = null
    ) {}

    /**
     * Exponential backoff (detik) saat Tokopon Core lambat / restart / mengembalikan 5xx.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 180, 300];
    }

    public static function forOrderFulfillment(int $orderId, ?string $idempotencyKey = null): self
    {
        return new self('order_fulfillment', ['order_id' => $orderId], $idempotencyKey);
    }

    public static function forInventoryDelta(array $changes, ?string $idempotencyKey = null): self
    {
        return new self('inventory_delta', ['changes' => array_values($changes)], $idempotencyKey);
    }

    public static function forInspectionCompleted(
        int $inspectionId,
        ?string $bookingCode = null,
        ?string $idempotencyKey = null
    ): self {
        return new self(
            'inspection_completed',
            [
                'inspection_id' => $inspectionId,
                'booking_code' => $bookingCode,
            ],
            $idempotencyKey
        );
    }

    public function handle(TokoponBridgeWebhookService $webhookService): void
    {
        if (!$webhookService->isConfigured()) {
            return;
        }

        $result = match ($this->type) {
            'order_fulfillment' => $this->handleOrderFulfillment($webhookService),
            'inventory_delta' => $webhookService->pushInventoryDelta(
                (array) ($this->data['changes'] ?? []),
                $this->idempotencyKey
            ),
            'inspection_completed' => $this->handleInspectionCompleted($webhookService),
            default => $this->handleUnknownType(),
        };

        if (empty($result['skipped']) && empty($result['sent'])) {
            $detail = isset($result['status'])
                ? 'HTTP ' . $result['status']
                : (string) ($result['error'] ?? 'unknown error');

            throw new RuntimeException(
                "Webhook Tokopon Bridge ({$this->type}) gagal terkirim ({$detail})."
            );
        }
    }

    protected function handleOrderFulfillment(TokoponBridgeWebhookService $webhookService): array
    {
        $orderId = (int) ($this->data['order_id'] ?? 0);
        if ($orderId <= 0) {
            return ['sent' => false, 'skipped' => true, 'reason' => 'invalid_order_id'];
        }

        $order = Order::find($orderId);
        if (!$order) {
            return ['sent' => false, 'skipped' => true, 'reason' => 'order_not_found'];
        }

        return $webhookService->pushOrderFulfillmentUpdate($order, $this->idempotencyKey);
    }

    protected function handleInspectionCompleted(TokoponBridgeWebhookService $webhookService): array
    {
        $inspectionId = (int) ($this->data['inspection_id'] ?? 0);
        if ($inspectionId <= 0) {
            return ['sent' => false, 'skipped' => true, 'reason' => 'invalid_inspection_id'];
        }

        $inspection = DeviceInspection::find($inspectionId);
        if (!$inspection) {
            return ['sent' => false, 'skipped' => true, 'reason' => 'inspection_not_found'];
        }

        $bookingCode = isset($this->data['booking_code']) ? (string) $this->data['booking_code'] : null;

        return $webhookService->pushInspectionCompleted($inspection, $bookingCode, $this->idempotencyKey);
    }

    protected function handleUnknownType(): array
    {
        Log::warning('[SendTokoponBridgeWebhookJob] Tipe webhook tidak dikenal.', [
            'type' => $this->type,
            'idempotency_key' => $this->idempotencyKey,
        ]);

        return ['sent' => false, 'skipped' => true, 'reason' => 'unknown_type'];
    }
}
