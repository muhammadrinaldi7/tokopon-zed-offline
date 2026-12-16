<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaylaterSimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicKredivoController extends Controller
{
    public function __construct(
        private readonly PaylaterSimulationService $paylaterService,
    ) {
    }

    /**
     * Endpoint Simulasi Cicilan Kredivo & PayLater Publik (Web & Mobile).
     *
     * URL: GET /api/v1/public/kredivo/simulate?amount=10000000
     *      GET /api/v1/public/kredivo/simulate?amount=10000000&channel=ID_INDODANA
     */
    public function simulate(Request $request): JsonResponse
    {
        $amount = (float) $request->query('amount', 0);
        $itemName = (string) $request->query('item_name', 'Smartphone Syihab Store');

        if ($amount <= 0) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Parameter amount wajib disertakan dan harus lebih besar dari 0.',
            ], 422);
        }

        $rawChannel = $request->query('channel_code') ?? $request->query('channel');
        $channel = PaylaterSimulationService::CHANNEL_KREDIVO;

        if ($rawChannel !== null && trim((string) $rawChannel) !== '') {
            if (!$this->paylaterService->isValidChannel((string) $rawChannel)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => "Channel PayLater '{$rawChannel}' tidak valid. Pilihan yang tersedia: "
                        . implode(', ', PaylaterSimulationService::SUPPORTED_CHANNELS) . '.',
                ], 422);
            }
            $channel = $this->paylaterService->normalizeChannelCode((string) $rawChannel);
        }

        $result = $this->paylaterService->simulateChannel($channel, $amount, $itemName);

        return response()->json([
            'status'           => 'success',
            'amount'           => $amount,
            'formatted_amount' => $this->paylaterService->formatRupiah($amount),
            'channel_code'     => $result['channel_code'],
            'provider_name'    => $result['provider_name'],
            'source'           => $result['source'],
            'is_estimated'     => $result['is_estimated'],
            'payments'         => $result['payments'],
        ]);
    }
}
