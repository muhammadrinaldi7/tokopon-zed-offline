<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaylaterSimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicPaylaterController extends Controller
{
    public function __construct(
        private readonly PaylaterSimulationService $paylaterService,
    ) {
    }

    /**
     * Daftar channel PayLater yang didukung beserta batas nominal & tenornya.
     *
     * URL: GET /api/v1/public/paylater/channels
     */
    public function channels(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'channels' => $this->paylaterService->getSupportedChannels(),
        ]);
    }

    /**
     * Simulasi cicilan PayLater multi-provider (ID_KREDIVO, ID_AKULAKU, ID_INDODANA).
     *
     * URL: GET /api/v1/public/paylater/simulate?amount=10000000&channel_code=ID_AKULAKU
     *      GET /api/v1/public/paylater/simulate?amount=10000000 (semua channel)
     */
    public function simulate(Request $request): JsonResponse
    {
        $amount = (float) $request->query('amount', 0);
        $itemName = (string) $request->query('item_name', 'Smartphone Syihab Store');

        if ($amount <= 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter amount wajib disertakan dan harus lebih besar dari 0.',
            ], 422);
        }

        $rawSelector = $request->query('channel_code')
            ?? $request->query('channel')
            ?? $request->query('channels');

        [$requestedChannels, $isExplicitSingle, $invalidChannel] = $this->parseChannelSelector($rawSelector);

        if ($invalidChannel !== null) {
            return response()->json([
                'status' => 'error',
                'message' => "Channel PayLater '{$invalidChannel}' tidak valid. Pilihan yang tersedia: "
                    . implode(', ', PaylaterSimulationService::SUPPORTED_CHANNELS) . '.',
            ], 422);
        }

        $simulatedChannels = $this->paylaterService->simulateMultiple($requestedChannels, $amount, $itemName);

        $payload = [
            'status' => 'success',
            'amount' => $amount,
            'formatted_amount' => $this->paylaterService->formatRupiah($amount),
            'channels' => $simulatedChannels,
            'providers' => array_values($simulatedChannels),
        ];

        if ($isExplicitSingle && count($simulatedChannels) === 1) {
            $single = reset($simulatedChannels);
            $payload['channel_code'] = $single['channel_code'];
            $payload['provider_name'] = $single['provider_name'];
            $payload['source'] = $single['source'];
            $payload['is_estimated'] = $single['is_estimated'];
            $payload['payments'] = $single['payments'];
        }

        return response()->json($payload);
    }

    /**
     * Parse input channel_code / channel / channels menjadi daftar channel valid.
     *
     * @return array{0: array<int, string>, 1: bool, 2: ?string}
     */
    private function parseChannelSelector(mixed $rawSelector): array
    {
        if ($rawSelector === null) {
            return [PaylaterSimulationService::SUPPORTED_CHANNELS, false, null];
        }

        $parts = is_array($rawSelector)
            ? $rawSelector
            : explode(',', (string) $rawSelector);

        $cleaned = [];
        foreach ($parts as $part) {
            $trimmed = trim((string) $part);
            if ($trimmed !== '') {
                $cleaned[] = $trimmed;
            }
        }

        if (empty($cleaned)) {
            return [PaylaterSimulationService::SUPPORTED_CHANNELS, false, null];
        }

        if (count($cleaned) === 1 && strtoupper($cleaned[0]) === 'ALL') {
            return [PaylaterSimulationService::SUPPORTED_CHANNELS, false, null];
        }

        $normalized = [];
        foreach ($cleaned as $item) {
            if (!$this->paylaterService->isValidChannel($item)) {
                return [[], false, $item];
            }
            $normalized[] = $this->paylaterService->normalizeChannelCode($item);
        }

        $unique = array_values(array_unique($normalized));

        return [$unique, count($unique) === 1, null];
    }
}
