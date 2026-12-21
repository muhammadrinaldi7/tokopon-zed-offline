<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Jobs\SendExpoPushNotificationJob;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CsChatAiService
{
    public const VALID_MODES = ['copilot_only', 'after_hours_only', 'unassigned_auto'];

    public function __construct(
        private readonly SettingService $settingService,
        private readonly CsChatAiToolRegistry $toolRegistry,
    ) {
    }

    /**
     * Ambil seluruh konfigurasi AI CS Assistant dari Settings + config NineRouter.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $apiBase = rtrim((string) config('services.ninerouter.base_url', 'https://api.9router.com/v1'), '/');
        $apiKey = trim((string) config('services.ninerouter.api_key', ''));
        $defaultModel = (string) config('services.ninerouter.model', 'groq/openai/gpt-oss-120b');

        $hasSettingsTable = Schema::hasTable('settings');
        $enabled = $hasSettingsTable
            ? filter_var($this->settingService->get('cs_ai_enabled', false), FILTER_VALIDATE_BOOLEAN)
            : false;

        $mode = $hasSettingsTable ? (string) $this->settingService->get('cs_ai_mode', 'copilot_only') : 'copilot_only';
        if (!in_array($mode, self::VALID_MODES, true)) {
            $mode = 'copilot_only';
        }

        $modelOverride = $hasSettingsTable ? trim((string) $this->settingService->get('cs_ai_model', '')) : '';
        $hideStockQty = $hasSettingsTable
            ? filter_var($this->settingService->get('cs_ai_hide_stock_quantity', true), FILTER_VALIDATE_BOOLEAN)
            : true;
        $maxConsecutive = $hasSettingsTable
            ? (int) $this->settingService->get('cs_ai_max_consecutive_replies', 6)
            : 6;
        $debounceSeconds = $hasSettingsTable
            ? (int) $this->settingService->get('cs_ai_debounce_seconds', 3)
            : 3;
        $botName = $hasSettingsTable
            ? trim((string) $this->settingService->get('cs_ai_bot_name', 'Asisten AI Syihab & GSK'))
            : 'Asisten AI Syihab & GSK';
        $customInstructions = $hasSettingsTable
            ? (string) $this->settingService->get('cs_ai_custom_instructions', '')
            : '';

        return [
            'enabled' => $enabled,
            'mode' => $mode,
            'model' => $modelOverride,
            'effective_model' => $modelOverride !== '' ? $modelOverride : $defaultModel,
            'default_model' => $defaultModel,
            'hide_stock_quantity' => $hideStockQty,
            'max_consecutive_replies' => max(1, min(20, $maxConsecutive)),
            'debounce_seconds' => max(0, min(15, $debounceSeconds)),
            'bot_name' => $botName !== '' ? $botName : 'Asisten AI Syihab & GSK',
            'custom_instructions' => $customInstructions,
            'has_api_key' => $apiKey !== '',
            'gateway_base_url' => $apiBase,
        ];
    }

    /**
     * Simpan pengaturan AI CS Assistant ke tabel settings.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveConfig(array $data): void
    {
        $enabled = filter_var($data['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $mode = (string) ($data['mode'] ?? 'copilot_only');
        if (!in_array($mode, self::VALID_MODES, true)) {
            $mode = 'copilot_only';
        }

        $this->settingService->set('cs_ai_enabled', $enabled, 'boolean');
        $this->settingService->set('cs_ai_mode', $mode, 'string');
        $this->settingService->set('cs_ai_model', trim((string) ($data['model'] ?? '')), 'string');
        $this->settingService->set(
            'cs_ai_hide_stock_quantity',
            filter_var($data['hide_stock_quantity'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'boolean'
        );
        $this->settingService->set(
            'cs_ai_max_consecutive_replies',
            max(1, min(20, (int) ($data['max_consecutive_replies'] ?? 6))),
            'integer'
        );
        $this->settingService->set(
            'cs_ai_debounce_seconds',
            max(0, min(15, (int) ($data['debounce_seconds'] ?? 3))),
            'integer'
        );
        $this->settingService->set(
            'cs_ai_bot_name',
            trim((string) ($data['bot_name'] ?? 'Asisten AI Syihab & GSK')) ?: 'Asisten AI Syihab & GSK',
            'string'
        );
        $this->settingService->set(
            'cs_ai_custom_instructions',
            trim((string) ($data['custom_instructions'] ?? '')),
            'string'
        );
    }

    /**
     * Evaluasi apakah percakapan ini layak dibalas otomatis oleh AI saat ini.
     *
     * @return array{allowed: bool, reason: string}
     */
    public function shouldAutoReply(Conversation $conv, ?Message $triggerMessage = null): array
    {
        $cfg = $this->getConfig();
        if (!$cfg['enabled']) {
            return ['allowed' => false, 'reason' => 'ai_disabled'];
        }
        if (!$cfg['has_api_key']) {
            return ['allowed' => false, 'reason' => 'missing_api_key'];
        }
        if ($cfg['mode'] === 'copilot_only') {
            return ['allowed' => false, 'reason' => 'copilot_only_mode'];
        }
        if ($conv->status !== 'open') {
            return ['allowed' => false, 'reason' => 'conversation_closed'];
        }
        if ($conv->assigned_to_user_id !== null) {
            return ['allowed' => false, 'reason' => 'assigned_to_human_cs'];
        }

        if ($this->hasAiColumns() && (bool) $conv->ai_paused) {
            return ['allowed' => false, 'reason' => 'ai_paused'];
        }

        if ($cfg['mode'] === 'after_hours_only') {
            $op = CrmAnalyticsService::getOperationalHoursStatus();
            if (!$op['enabled'] || $op['is_online']) {
                return ['allowed' => false, 'reason' => 'within_operational_hours'];
            }
        }

        if ($triggerMessage && $triggerMessage->getMedia('attachments')->isNotEmpty()) {
            $this->pauseAiForConversation($conv, 'customer_sent_attachment');
            return ['allowed' => false, 'reason' => 'customer_sent_attachment'];
        }

        if ($this->hasAiColumns() && (int) $conv->ai_reply_count >= (int) $cfg['max_consecutive_replies']) {
            return ['allowed' => false, 'reason' => 'max_replies_reached'];
        }

        return ['allowed' => true, 'reason' => 'ok'];
    }

    /**
     * Bangun draf atau balasan AI berbasis database melalui tool-calling OpenAI-compatible.
     *
     * @return array{reply: string, model: string, tools_used: array<int, string>, escalated: bool}
     */
    public function generateReply(Conversation $conv, bool $isCopilotDraft = false): array
    {
        $cfg = $this->getConfig();
        $apiKey = trim((string) config('services.ninerouter.api_key', ''));
        if ($apiKey === '') {
            throw new \RuntimeException('NINEROUTER_API_KEY belum dikonfigurasi di .env server.');
        }

        $endpoint = rtrim($cfg['gateway_base_url'], '/') . '/chat/completions';
        $model = $cfg['effective_model'];
        $timeout = max(10, (int) config('services.ninerouter.timeout', 90));
        $hideStockQty = (bool) $cfg['hide_stock_quantity'];

        $recentMessages = Message::where('conversation_id', $conv->id)
            ->latest('id')
            ->take(12)
            ->get()
            ->reverse()
            ->values();

        $lastCustomerText = (string) ($recentMessages
            ->filter(fn (Message $m) => in_array($m->sender_type, ['customer', 'guest'], true))
            ->last()?->message ?? '');

        $systemPrompt = $this->buildSystemPrompt($conv, $cfg, $isCopilotDraft);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($recentMessages as $m) {
            $content = trim((string) ($m->message ?? ''));
            if ($content === '') {
                continue;
            }
            $isCustomer = in_array($m->sender_type, ['customer', 'guest'], true);
            $messages[] = [
                'role' => $isCustomer ? 'user' : 'assistant',
                'content' => $content,
            ];
        }

        if ($isCopilotDraft && count($messages) === 1) {
            $messages[] = [
                'role' => 'user',
                'content' => 'Buat sapaan ramah singkat untuk menyapa pelanggan yang baru membuka obrolan.',
            ];
        }

        $tools = $this->toolRegistry->getToolDefinitions();
        $toolsUsed = [];
        $didEscalate = false;
        $useTools = true;
        $maxRounds = 3;

        for ($round = 0; $round < $maxRounds; $round++) {
            $payload = [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
                'temperature' => 0.2,
                'max_tokens' => 800,
            ];

            if ($useTools && !empty($tools)) {
                $payload['tools'] = $tools;
                $payload['tool_choice'] = 'auto';
            }

            $response = Http::timeout($timeout)
                ->withToken($apiKey)
                ->post($endpoint, $payload);

            if ($response->failed()) {
                if ($useTools && in_array($response->status(), [400, 422], true)) {
                    Log::warning('CsChatAiService: upstream rejected tools, switching to server-side fallback context.', [
                        'status' => $response->status(),
                    ]);
                    $useTools = false;
                    $fallbackContext = $this->toolRegistry->buildFallbackContext($lastCustomerText, $conv, $hideStockQty);
                    $messages[0]['content'] = $systemPrompt . "\n\n" . $fallbackContext;
                    continue;
                }

                throw new \RuntimeException('Gateway AI mengembalikan HTTP ' . $response->status());
            }

            $json = $response->json();
            $toolCalls = data_get($json, 'choices.0.message.tool_calls', []);
            if (!is_array($toolCalls) || empty($toolCalls)) {
                $reply = trim((string) data_get($json, 'choices.0.message.content', ''));

                return [
                    'reply' => $reply,
                    'model' => $model,
                    'tools_used' => array_values(array_unique($toolsUsed)),
                    'escalated' => $didEscalate,
                ];
            }

            $assistantContent = (string) (data_get($json, 'choices.0.message.content', '') ?? '');
            $messages[] = [
                'role' => 'assistant',
                'content' => $assistantContent,
                'tool_calls' => array_values($toolCalls),
            ];

            foreach ($toolCalls as $tc) {
                $fnName = (string) data_get($tc, 'function.name', '');
                $rawArgs = (string) data_get($tc, 'function.arguments', '{}');
                $decodedArgs = json_decode($rawArgs, true);
                if (!is_array($decodedArgs)) {
                    $decodedArgs = [];
                }

                $toolsUsed[] = $fnName;
                $resultJson = $this->toolRegistry->executeTool(
                    $fnName,
                    $decodedArgs,
                    $conv,
                    $hideStockQty,
                    $didEscalate
                );

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) data_get($tc, 'id', 'call_' . uniqid()),
                    'name' => $fnName,
                    'content' => $resultJson,
                ];
            }
        }

        // Sintesis akhir setelah batas putaran tool tercapai
        $finalRes = Http::timeout($timeout)
            ->withToken($apiKey)
            ->post($endpoint, [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
                'temperature' => 0.2,
                'max_tokens' => 800,
            ]);

        if ($finalRes->failed()) {
            throw new \RuntimeException('Gateway AI gagal menyusun balasan akhir (HTTP ' . $finalRes->status() . ').');
        }

        return [
            'reply' => trim((string) data_get($finalRes->json(), 'choices.0.message.content', '')),
            'model' => $model,
            'tools_used' => array_values(array_unique($toolsUsed)),
            'escalated' => $didEscalate,
        ];
    }

    /**
     * Kirim balasan otomatis AI untuk percakapan dari Queue Job (dengan lock + debounce).
     */
    public function sendAutoReplyForConversation(int $conversationId, int $triggerMessageId): ?Message
    {
        $lock = Cache::lock("cs_ai_reply:{$conversationId}", 100);
        if (!$lock->get()) {
            return null;
        }

        try {
            $conv = Conversation::with(['businessUnit', 'productAccurate'])->find($conversationId);
            if (!$conv) {
                return null;
            }

            // Debounce: jika ada pesan pelanggan yang lebih baru setelah job ini dijadwalkan, biarkan job terbaru yang menjawab
            $hasNewerCustomerMsg = Message::where('conversation_id', $conversationId)
                ->where('id', '>', $triggerMessageId)
                ->whereIn('sender_type', ['customer', 'guest'])
                ->exists();

            if ($hasNewerCustomerMsg) {
                return null;
            }

            $triggerMessage = Message::with('media')->find($triggerMessageId);
            $eligibility = $this->shouldAutoReply($conv, $triggerMessage);
            if (!$eligibility['allowed']) {
                return null;
            }

            $result = $this->generateReply($conv, false);
            $replyText = trim($result['reply']);
            if ($replyText === '') {
                return null;
            }

            $cfg = $this->getConfig();
            $botName = $cfg['bot_name'];

            $metadata = [
                'is_ai' => true,
                'sender_label' => $botName,
                'ai_model' => $result['model'],
                'ai_tools_used' => $result['tools_used'],
                'ai_escalated' => $result['escalated'],
            ];

            $msgData = [
                'conversation_id' => $conv->id,
                'user_id' => null,
                'sender_type' => 'cs',
                'message' => $replyText,
            ];
            if (Schema::hasColumn('messages', 'metadata')) {
                $msgData['metadata'] = $metadata;
            }

            $aiMessage = Message::create($msgData);

            $convUpdates = ['updated_at' => now()];
            if ($this->hasAiColumns()) {
                $convUpdates['ai_reply_count'] = ((int) $conv->ai_reply_count) + 1;
                $convUpdates['last_ai_reply_at'] = now();
                if ($result['escalated']) {
                    $convUpdates['ai_paused'] = true;
                    $convUpdates['ai_paused_reason'] = 'ai_escalated';
                }
            }
            $conv->update($convUpdates);

            try {
                broadcast(new MessageSent(
                    user: $botName,
                    message: $aiMessage->message,
                    time: now()->format('H:i'),
                    userId: 0,
                    conversationId: $conv->id,
                    senderType: 'cs',
                    id: (int) $aiMessage->id,
                    metadata: $metadata
                ))->toOthers();
            } catch (\Throwable $e) {
                // broadcast optional
            }

            if (!empty($conv->push_token)) {
                try {
                    SendExpoPushNotificationJob::dispatchAfterResponse(
                        $conv->push_token,
                        $botName,
                        mb_substr($replyText, 0, 120),
                        [
                            'url' => '/(tabs)/chat',
                            'conversation_id' => (string) $conv->id,
                        ]
                    );
                } catch (\Throwable $e) {
                    // push notification optional
                }
            }

            return $aiMessage;
        } catch (\Throwable $e) {
            Log::warning('CsChatAiService auto-reply failed', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);

            return null;
        } finally {
            $lock->release();
        }
    }

    public function pauseAiForConversation(Conversation $conv, string $reason, bool $resetCounter = false): void
    {
        if (!$this->hasAiColumns()) {
            return;
        }

        $updates = [
            'ai_paused' => true,
            'ai_paused_reason' => mb_substr($reason, 0, 120),
        ];
        if ($resetCounter) {
            $updates['ai_reply_count'] = 0;
        }

        $conv->update($updates);
    }

    public function resumeAiForConversation(Conversation $conv): void
    {
        if (!$this->hasAiColumns()) {
            return;
        }

        $conv->update([
            'ai_paused' => false,
            'ai_paused_reason' => null,
            'ai_reply_count' => 0,
        ]);
    }

    private function buildSystemPrompt(Conversation $conv, array $cfg, bool $isCopilotDraft): string
    {
        $hideStockRule = $cfg['hide_stock_quantity']
            ? "ATURAN MUTLAK JUMLAH STOK: DILARANG menyebutkan angka jumlah stok/kuota (misal 'sisa 5 unit' atau 'ada 12 pcs'). Cukup sebutkan status 'Tersedia / Ready' dan sebutkan NAMA CABANG tempat produk tersedia."
            : 'Anda boleh menyebutkan ketersediaan cabang dan jumlah unit sesuai data tool server.';

        $contextLine = $conv->productAccurate
            ? "Konteks produk yang sedang dilihat pelanggan: {$conv->productAccurate->name} ({$conv->businessUnit?->name})."
            : 'Tidak ada produk spesifik yang ditautkan pada header room.';

        $customSop = trim((string) ($cfg['custom_instructions'] ?? ''));
        $sopSection = $customSop !== ''
            ? "\nINSTRUKSI / SOP KHUSUS TOKO:\n{$customSop}\n"
            : '';

        $roleNote = $isCopilotDraft
            ? 'Tugas saat ini: buatkan draf balasan siap kirim untuk direview oleh CS manusia (jangan tulis catatan meta untuk CS, tulis langsung kalimat sapaan ke pelanggan).'
            : 'Tugas saat ini: balas langsung pertanyaan pelanggan secara ramah, ringkas, jelas, dan profesional.';

        return <<<PROMPT
Kamu adalah "{$cfg['bot_name']}", asisten Customer Service resmi untuk Syihab Store (unit BARU bergaransi resmi) dan GSK Second (unit SECOND/bekas berkualitas & tukar tambah).
Gunakan bahasa Indonesia santai-sopan, panggil pelanggan dengan "kak".
{$roleNote}

PRINSIP AKURASI (ANTI-HALUSINASI):
1. WAJIB panggil tool database sebelum menyebutkan harga, ketersediaan cabang, promo/voucher, simulasi cicilan, jam operasional, atau estimasi tukar tambah.
2. DILARANG mengarang harga, diskon di luar voucher aktif, atau menjanjikan hal di luar hasil tool.
3. {$hideStockRule}
4. Jangan pernah mengungkapkan HPP, modal, margin, atau IMEI lengkap (IMEI dari tool sudah disensor ****1234).
5. Jika pelanggan mengirim bukti transfer, mengajukan komplain garansi spesifik, negosiasi khusus, atau meminta bicara dengan admin manusia, WAJIB panggil tool `escalate_to_human_cs` dan sampaikan dengan sopan bahwa percakapan akan segera ditindaklanjuti oleh tim CS kami.

{$contextLine}
{$sopSection}
PROMPT;
    }

    private function hasAiColumns(): bool
    {
        return Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'ai_paused');
    }
}
