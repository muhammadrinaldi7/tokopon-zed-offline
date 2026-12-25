<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\CrmLeadActivity;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CrmWaFollowUpService
{
    public const MODE_MEKARI_WEB = 'mekari_web';

    public const MODE_MEKARI_API = 'mekari_api';

    public const MODE_WA_WEB = 'wa_web';

    public const VALID_MODES = [
        self::MODE_MEKARI_WEB,
        self::MODE_MEKARI_API,
        self::MODE_WA_WEB,
    ];

    public const DEFAULT_MEKARI_INBOX_URL = 'https://chat.qontak.com/inbox-v2';

    public function __construct(
        private readonly SettingService $settingService,
    ) {}

    /**
     * Ambil konfigurasi Hybrid Follow-Up WA untuk tim CC/CS.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $hasSettings = Schema::hasTable('settings');
        $rawMode = $hasSettings
            ? (string) $this->settingService->get('crm_wa_followup_mode', self::MODE_MEKARI_WEB)
            : self::MODE_MEKARI_WEB;

        $mode = in_array($rawMode, self::VALID_MODES, true) ? $rawMode : self::MODE_MEKARI_WEB;

        $inboxUrl = $hasSettings
            ? trim((string) $this->settingService->get('crm_mekari_inbox_url', self::DEFAULT_MEKARI_INBOX_URL))
            : self::DEFAULT_MEKARI_INBOX_URL;
        if ($inboxUrl === '') {
            $inboxUrl = self::DEFAULT_MEKARI_INBOX_URL;
        }

        $followupTemplateId = $hasSettings
            ? trim((string) $this->settingService->get('crm_mekari_followup_template_id', ''))
            : '';

        $customChannelId = $hasSettings
            ? trim((string) $this->settingService->get('crm_mekari_channel_integration_id', ''))
            : '';

        $defaultChannelId = trim((string) (config('services.qontak.integration_id') ?: ''));
        $effectiveChannelId = $customChannelId !== '' ? $customChannelId : $defaultChannelId;

        $clientId = trim((string) (config('services.qontak.client_id') ?: ''));
        $clientSecret = trim((string) (config('services.qontak.client_secret') ?: ''));
        $hasCredentials = $clientId !== '' && $clientSecret !== '';

        return [
            'mode' => $mode,
            'mekari_inbox_url' => rtrim($inboxUrl, '/'),
            'followup_template_id' => $followupTemplateId,
            'channel_integration_id' => $customChannelId,
            'default_channel_id' => $defaultChannelId,
            'effective_channel_id' => $effectiveChannelId,
            'has_qontak_credentials' => $hasCredentials,
            'can_send_api' => $hasCredentials && $followupTemplateId !== '' && $effectiveChannelId !== '',
        ];
    }

    public function normalizePhone(?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        $clean = preg_replace('/[^0-9]/', '', (string) $phone);
        if (!$clean) {
            return null;
        }

        if (str_starts_with($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '62' . $clean;
        }

        return strlen($clean) >= 9 ? $clean : null;
    }

    public function buildMekariInboxUrl(?string $qontakRoomId = null, ?array $config = null): string
    {
        $cfg = $config ?? $this->getConfig();
        $base = rtrim((string) ($cfg['mekari_inbox_url'] ?? self::DEFAULT_MEKARI_INBOX_URL), '/');
        $roomId = trim((string) ($qontakRoomId ?? ''));

        if ($roomId === '') {
            return $base;
        }

        if (str_contains(strtolower($base), '/inbox-v2') || str_contains($base, '?')) {
            $parts = parse_url($base);
            $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
            $host = $parts['host'] ?? '';
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            $path = $parts['path'] ?? '';
            $query = [];
            if (isset($parts['query']) && $parts['query'] !== '') {
                parse_str($parts['query'], $query);
            }
            $query['room'] = $roomId;
            $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

            return "{$scheme}{$host}{$port}{$path}?{$queryString}";
        }

        return "{$base}/" . rawurlencode($roomId);
    }

    /**
     * Rakit payload unified follow-up WA untuk ChatStream, Customer360Drawer, dan Pipeline.
     *
     * @return array<string, mixed>|null
     */
    public function buildFollowUpPayload(
        ?string $phone,
        string $customerName,
        ?string $csName = null,
        ?string $productName = null,
        ?string $qontakRoomId = null,
        ?array $config = null
    ): ?array {
        $cleanPhone = $this->normalizePhone($phone);
        if (!$cleanPhone) {
            return null;
        }

        $cfg = $config ?? $this->getConfig();
        $safeCustomer = trim($customerName) !== '' ? trim($customerName) : 'Pelanggan';
        $safeCs = trim((string) ($csName ?: 'Admin CS Syihab Store'));

        $draftText = "Halo {$safeCustomer}, saya {$safeCs} dari Syihab Store.";
        $topic = trim((string) ($productName ?? ''));
        if ($topic !== '') {
            $draftText .= " Terkait pertanyaan Anda mengenai produk *{$topic}*:";
        }

        return [
            'phone' => $cleanPhone,
            'customerName' => $safeCustomer,
            'csName' => $safeCs,
            'topic' => $topic !== '' ? $topic : 'Konsultasi produk Syihab Store',
            'draftText' => $draftText,
            'mode' => $cfg['mode'],
            'mekariInboxUrl' => $this->buildMekariInboxUrl($qontakRoomId, $cfg),
            'mekariBaseUrl' => $cfg['mekari_inbox_url'],
            'qontakRoomId' => $qontakRoomId ? trim($qontakRoomId) : null,
            'waWebUrl' => 'https://wa.me/' . $cleanPhone . '?text=' . rawurlencode($draftText),
            'canSendMekariApi' => (bool) $cfg['can_send_api'],
            'canLookupMekariRoom' => (bool) $cfg['has_qontak_credentials'],
        ];
    }

    /**
     * Bangun header HMAC-SHA256 standar Mekari API Gateway.
     *
     * @return array<string, string>
     */
    protected function buildHmacHeaders(string $method, string $url): array
    {
        $parsedUrl = parse_url($url);
        $path = $parsedUrl['path'] ?? '';
        $query = isset($parsedUrl['query']) && $parsedUrl['query'] !== '' ? '?' . $parsedUrl['query'] : '';
        $endpoint = $path . $query;
        $clientId = trim((string) config('services.qontak.client_id'));
        $clientSecret = trim((string) config('services.qontak.client_secret'));

        $dateString = gmdate('D, d M Y H:i:s') . ' GMT';
        $requestLine = strtoupper($method) . " {$endpoint} HTTP/1.1";
        $stringToSign = "date: {$dateString}\n{$requestLine}";
        $signature = base64_encode(hash_hmac('sha256', $stringToSign, $clientSecret, true));

        return [
            'Authorization' => "hmac username=\"{$clientId}\", algorithm=\"hmac-sha256\", headers=\"date request-line\", signature=\"{$signature}\"",
            'Date' => $dateString,
            'X-Idempotency-Key' => (string) Str::uuid(),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    /**
     * Tentukan endpoint Rooms Mekari Qontak berdasarkan host QONTAK_API_URL.
     */
    protected function resolveRoomsApiUrl(): string
    {
        $apiUrl = trim((string) config('services.qontak.api_url', 'https://api.mekari.com/qontak/chat/v1/broadcasts/whatsapp/direct'));
        if (!preg_match('~^(?:f|ht)tps?://~i', $apiUrl)) {
            $apiUrl = 'https://' . $apiUrl;
        }

        $parsed = parse_url($apiUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? 'api.mekari.com';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

        return "{$scheme}://{$host}{$port}/qontak/chat/v1/rooms";
    }

    /**
     * Cari room_id Mekari Qontak yang sudah ada berdasarkan nomor HP (0 biaya template).
     */
    public function lookupMekariRoomIdByPhone(?string $phone, ?Conversation $conversation = null, ?array $config = null): ?string
    {
        if ($conversation && is_string($conversation->qontak_room_id) && trim($conversation->qontak_room_id) !== '') {
            return trim($conversation->qontak_room_id);
        }

        $cleanPhone = $this->normalizePhone($phone);
        $cfg = $config ?? $this->getConfig();
        if (!$cleanPhone || empty($cfg['has_qontak_credentials'])) {
            return null;
        }

        $fullUrl = $this->resolveRoomsApiUrl() . '?search=' . rawurlencode($cleanPhone) . '&limit=10';

        try {
            $response = Http::withHeaders($this->buildHmacHeaders('GET', $fullUrl))
                ->timeout(6)
                ->get($fullUrl);

            if (!$response->successful()) {
                return null;
            }

            $data = $response->json('data');
            if (is_array($data) && isset($data['id']) && is_string($data['id'])) {
                $rooms = [$data];
            } elseif (is_array($data)) {
                $rooms = $data;
            } else {
                $rooms = [];
            }

            $matchedActive = null;
            $matchedAny = null;

            foreach ($rooms as $room) {
                if (!is_array($room)) {
                    continue;
                }
                $roomId = $room['id'] ?? null;
                if (!is_string($roomId) || trim($roomId) === '') {
                    continue;
                }

                $candidatePhone = $this->normalizePhone(
                    $room['account_uniq_id'] ?? $room['phone'] ?? data_get($room, 'customer.phone')
                );

                if ($candidatePhone !== $cleanPhone) {
                    continue;
                }

                $status = strtolower((string) ($room['status'] ?? ''));
                if ($status !== 'resolved' && $matchedActive === null) {
                    $matchedActive = trim($roomId);
                }
                if ($matchedAny === null) {
                    $matchedAny = trim($roomId);
                }
            }

            $matchedRoomId = $matchedActive ?? $matchedAny;
            if ($matchedRoomId !== null) {
                if ($conversation && Schema::hasColumn('conversations', 'qontak_room_id')) {
                    $conversation->update(['qontak_room_id' => $matchedRoomId]);
                }

                return $matchedRoomId;
            }
        } catch (\Throwable $e) {
            Log::info('Mekari Room Lookup fallback: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Ekstrak room_id dari response Mekari Qontak direct broadcast / omnichannel.
     *
     * @param  array<string, mixed>|null  $responseBody
     */
    protected function extractRoomId(?array $responseBody): ?string
    {
        if (!$responseBody) {
            return null;
        }

        $candidates = [
            data_get($responseBody, 'data.room_id'),
            data_get($responseBody, 'data.chat_room_id'),
            data_get($responseBody, 'data.room.id'),
            data_get($responseBody, 'data.id'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    /**
     * Kirim pesan template follow-up WhatsApp melalui API Mekari Qontak.
     *
     * @return array{success: bool, status: int, message: string, room_id: ?string, open_url: string, response?: mixed}
     */
    public function sendMekariFollowUpTemplate(
        ?string $phone,
        string $customerName,
        User $csUser,
        string $topic,
        ?Conversation $conversation = null,
        ?CrmLead $lead = null
    ): array {
        $cfg = $this->getConfig();
        $cleanPhone = $this->normalizePhone($phone);
        $existingRoomId = $conversation?->qontak_room_id ?? null;

        if (!$cleanPhone) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Nomor WhatsApp pelanggan tidak valid atau belum tersedia.',
                'room_id' => $existingRoomId,
                'open_url' => $this->buildMekariInboxUrl($existingRoomId, $cfg),
            ];
        }

        if (!$cfg['can_send_api']) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Konfigurasi API Mekari Qontak belum lengkap (pastikan QONTAK_CLIENT_ID, QONTAK_CLIENT_SECRET, Channel Integration ID, dan Template ID Follow-Up sudah diisi di Pengaturan CRM).',
                'room_id' => $existingRoomId,
                'open_url' => $this->buildMekariInboxUrl($existingRoomId, $cfg),
            ];
        }

        $apiUrl = trim((string) config('services.qontak.api_url', 'https://api.mekari.com/qontak/chat/v1/broadcasts/whatsapp/direct'));
        if (!preg_match('~^(?:f|ht)tps?://~i', $apiUrl)) {
            $apiUrl = 'https://' . $apiUrl;
        }

        $safeCustomer = trim($customerName) !== '' ? trim($customerName) : 'Pelanggan';
        $safeCs = trim((string) ($csUser->name ?: 'Admin CS'));
        $safeTopic = trim($topic) !== '' ? trim($topic) : 'Konsultasi produk Syihab Store';

        $payload = [
            'to_name' => $safeCustomer,
            'to_number' => $cleanPhone,
            'channel_integration_id' => $cfg['effective_channel_id'],
            'message_template_id' => $cfg['followup_template_id'],
            'language' => ['code' => 'id'],
            'parameters' => [
                'body' => [
                    ['key' => '1', 'value' => 'nama_customer', 'value_text' => $safeCustomer],
                    ['key' => '2', 'value' => 'nama_cs', 'value_text' => $safeCs],
                    ['key' => '3', 'value' => 'topik', 'value_text' => $safeTopic],
                ],
            ],
        ];

        $roomId = $existingRoomId;
        $isSent = false;
        $responseJson = null;
        $errorMessage = null;

        try {
            $response = Http::withHeaders($this->buildHmacHeaders('POST', $apiUrl))
                ->timeout(20)
                ->post($apiUrl, $payload);

            $responseJson = $response->json() ?? ['status' => $response->status(), 'raw' => $response->body()];
            $isSent = $response->successful();

            if ($isSent) {
                $extractedRoomId = $this->extractRoomId(is_array($responseJson) ? $responseJson : null);
                if ($extractedRoomId) {
                    $roomId = $extractedRoomId;
                    if ($conversation && Schema::hasColumn('conversations', 'qontak_room_id')) {
                        $conversation->update(['qontak_room_id' => $roomId]);
                    }
                }
            } else {
                $errorMessage = 'HTTP ' . $response->status() . ': ' . $response->body();
                Log::error('Mekari Follow-Up API Error: ' . $errorMessage);
            }
        } catch (\Throwable $e) {
            $errorMessage = $e->getMessage();
            Log::error('Mekari Follow-Up API Exception: ' . $errorMessage);
        }

        if (Schema::hasTable('message_logs')) {
            try {
                MessageLog::create([
                    'channel' => 'whatsapp',
                    'recipient' => $cleanPhone,
                    'recipient_name' => $safeCustomer,
                    'subject' => 'Follow-Up CRM via Mekari Qontak',
                    'message_type' => 'crm_followup_wa',
                    'content' => "Follow-Up oleh {$safeCs} terkait: {$safeTopic}",
                    'payload' => $payload,
                    'response_payload' => $responseJson,
                    'is_sent' => $isSent,
                    'status' => $isSent ? 'sent' : 'failed',
                    'error_message' => $errorMessage,
                    'source_type' => $conversation ? Conversation::class : ($lead ? CrmLead::class : null),
                    'source_id' => $conversation?->id ?? $lead?->id,
                    'reference_number' => $lead ? "LEAD-{$lead->id}" : ($conversation ? "CONV-{$conversation->id}" : null),
                    'sent_by' => $csUser->id,
                    'business_unit_id' => $conversation?->business_unit_id ?? $lead?->business_unit_id ?? $csUser->getActiveBusinessUnitId(),
                    'sent_at' => $isSent ? now() : null,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Gagal menyimpan MessageLog follow-up Mekari: ' . $e->getMessage());
            }
        }

        if ($isSent && $lead) {
            $this->logFollowUpActivity($lead, $csUser, $cleanPhone, $safeTopic, 'api', $roomId);
        }

        $openUrl = $this->buildMekariInboxUrl($roomId, $cfg);

        if (!$isSent) {
            return [
                'success' => false,
                'status' => 502,
                'message' => 'Gagal mengirim template via API Mekari Qontak: ' . ($errorMessage ?: 'Unknown error'),
                'room_id' => $roomId,
                'open_url' => $openUrl,
                'response' => $responseJson,
            ];
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => $roomId
                ? 'Template follow-up terkirim via Mekari Qontak! Membuka room chat...'
                : 'Template follow-up terkirim via Mekari Qontak! Membuka Inbox Mekari...',
            'room_id' => $roomId,
            'open_url' => $openUrl,
            'response' => $responseJson,
        ];
    }

    /**
     * Catat aktivitas follow-up WhatsApp pada histori Lead CRM.
     */
    public function logFollowUpActivity(
        ?CrmLead $lead,
        User $csUser,
        ?string $phone,
        string $topic,
        string $via = 'web',
        ?string $roomId = null
    ): void {
        if (!$lead || !Schema::hasTable('crm_lead_activities')) {
            return;
        }

        try {
            $label = $via === 'api' ? 'Mekari API (Template)' : 'Mekari Web Inbox';
            $desc = "Follow-Up WA ke {$phone} via {$label}" . ($topic !== '' ? " — Topik: {$topic}" : '');
            if ($roomId) {
                $desc .= " (Room: {$roomId})";
            }

            CrmLeadActivity::create([
                'lead_id' => $lead->id,
                'actor_user_id' => $csUser->id,
                'activity_type' => 'whatsapp_followup',
                'description' => $desc,
                'meta' => [
                    'via' => $via,
                    'phone' => $phone,
                    'room_id' => $roomId,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat aktivitas follow-up WA: ' . $e->getMessage());
        }
    }
}
