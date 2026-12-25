<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CrmWaFollowUpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class QontakWebhookController extends Controller
{
    /**
     * Terima webhook Mekari Qontak Omnichannel (mis. qontak.chat.room.created / pesan masuk)
     * dan sinkronkan qontak_room_id secara otomatis berdasarkan nomor HP customer.
     */
    public function handle(Request $request, CrmWaFollowUpService $service): JsonResponse
    {
        $cfg = $service->getConfig();
        $expectedToken = trim((string) ($cfg['webhook_token'] ?? ''));

        if ($expectedToken !== '') {
            $incomingToken = (string) (
                $request->query('token')
                ?: $request->header('X-Qontak-Webhook-Token')
                ?: $request->bearerToken()
                ?: ''
            );

            if ($incomingToken === '' || !hash_equals($expectedToken, $incomingToken)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid webhook token.',
                ], 401);
            }
        }

        $payload = $request->all();
        if (empty($payload)) {
            return response()->json([
                'success' => true,
                'message' => 'Qontak webhook endpoint ready.',
            ]);
        }

        $result = $service->syncRoomFromWebhookPayload($payload);
        Log::info('Qontak webhook processed', $result);

        return response()->json([
            'success' => true,
            ...$result,
        ]);
    }
}
