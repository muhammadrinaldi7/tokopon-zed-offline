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
        private readonly CsChatWhatsAppHandoffService $waHandoffService,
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
            ? trim((string) $this->settingService->get('cs_ai_bot_name', 'Asisten AI Syihab Store'))
            : 'Asisten AI Syihab Store';
        if ($botName === '' || preg_match('/Tokopon|Syihab\s*(?:&|\/|dan)\s*GSK/iu', $botName) === 1) {
            $botName = 'Asisten AI Syihab Store';
        }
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
            'bot_name' => $botName,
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
            trim((string) ($data['bot_name'] ?? 'Asisten AI Syihab Store')) ?: 'Asisten AI Syihab Store',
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
        $handoffPayload = null;
        $useTools = true;
        $maxRounds = 3;

        for ($round = 0; $round < $maxRounds; $round++) {
            $payload = [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
                'temperature' => 0.2,
                'max_tokens' => 450,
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
                $rawReply = (string) data_get($json, 'choices.0.message.content', '');

                return [
                    'reply' => $this->sanitizeReplyForChat($rawReply),
                    'model' => $model,
                    'tools_used' => array_values(array_unique($toolsUsed)),
                    'escalated' => $didEscalate,
                    'handoff_payload' => $handoffPayload,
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
                    $didEscalate,
                    $handoffPayload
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
                'max_tokens' => 450,
            ]);

        if ($finalRes->failed()) {
            throw new \RuntimeException('Gateway AI gagal menyusun balasan akhir (HTTP ' . $finalRes->status() . ').');
        }

        return [
            'reply' => $this->sanitizeReplyForChat((string) data_get($finalRes->json(), 'choices.0.message.content', '')),
            'model' => $model,
            'tools_used' => array_values(array_unique($toolsUsed)),
            'escalated' => $didEscalate,
            'handoff_payload' => $handoffPayload,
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

            $handoffPayload = is_array($result['handoff_payload'] ?? null) ? $result['handoff_payload'] : null;

            $metadata = [
                'is_ai' => true,
                'sender_label' => $botName,
                'ai_model' => $result['model'],
                'ai_tools_used' => $result['tools_used'],
                'ai_escalated' => $result['escalated'],
            ];
            if ($handoffPayload && is_array($handoffPayload['card_metadata'] ?? null)) {
                $metadata = array_merge($metadata, $handoffPayload['card_metadata'], [
                    'handoff_source' => 'ai',
                ]);
            }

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
                } elseif ($handoffPayload) {
                    $convUpdates['ai_paused'] = true;
                    $convUpdates['ai_paused_reason'] = 'ai_wa_handoff';
                }
            }
            $conv->update($convUpdates);

            if ($handoffPayload) {
                $this->waHandoffService->logLeadHandoffActivity($conv, $handoffPayload, 'ai');
            }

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

    /**
     * Bersihkan output LLM menjadi teks polos rapi untuk bubble chat (tanpa tabel/format Markdown).
     */
    public function sanitizeReplyForChat(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace(["\u{202F}", "\u{00A0}", "\u{2009}"], ' ', $text);
        $text = str_replace(["\u{2011}", "\u{2010}"], '-', $text);
        $text = str_replace(["\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], '', $text);

        // Hapus penanda code fence ```
        $text = preg_replace('/^\s*```[^\n]*\n?/m', '', $text) ?? $text;

        // Konversi tabel Markdown menjadi daftar plain-text `- ...`
        $lines = explode("\n", $text);
        $output = [];
        $count = count($lines);
        $i = 0;

        $isSeparatorLine = static fn (string $line): bool =>
            preg_match('/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)+\|?\s*$/', $line) === 1;
        $isTableRow = static fn (string $line): bool => str_contains($line, '|');

        while ($i < $count) {
            if ($i + 1 < $count && $isTableRow($lines[$i]) && $isSeparatorLine($lines[$i + 1])) {
                $i += 2;
                while ($i < $count && $isTableRow($lines[$i]) && !$isSeparatorLine($lines[$i])) {
                    $row = trim(trim($lines[$i]), '|');
                    $cells = [];
                    foreach (explode('|', $row) as $cell) {
                        $cleanCell = trim($this->stripInlineMarkdown(trim($cell)));
                        if ($cleanCell !== '') {
                            $cells[] = $cleanCell;
                        }
                    }
                    if (!empty($cells)) {
                        $output[] = '- ' . implode(' — ', $cells);
                    }
                    $i++;
                }
                continue;
            }

            if ($isSeparatorLine($lines[$i])) {
                $i++;
                continue;
            }

            $output[] = $lines[$i];
            $i++;
        }

        $text = implode("\n", $output);
        $text = preg_replace('/^#{1,6}\s+/m', '', $text) ?? $text;
        $text = preg_replace('/^\s*([-*_])\1{2,}\s*$/m', '', $text) ?? $text;
        $text = preg_replace('/^(\s*)[*•]\s+/m', '$1- ', $text) ?? $text;
        $text = $this->stripInlineMarkdown($text);
        $text = preg_replace('/[ \t]+$/m', '', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function stripInlineMarkdown(string $text): string
    {
        $text = preg_replace('/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/', '$1 ($2)', $text) ?? $text;
        // Lindungi ****1234 (sensor IMEI) dengan menolak 3+ asterisk berurutan
        $text = preg_replace('/(?<!\*)\*\*(?!\*)(?=\S)(.+?)(?<=\S)(?<!\*)\*\*(?!\*)/s', '$1', $text) ?? $text;
        $text = preg_replace('/(?<!_)__(?!_)(?=\S)(.+?)(?<=\S)(?<!_)__(?!_)/s', '$1', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*(?!\s|\*)([^\*\n]+?)(?<!\s|\*)\*(?!\*)/', '$1', $text) ?? $text;
        $text = preg_replace('/`([^`\n]+)`/', '$1', $text) ?? $text;

        return $text;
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
Kamu adalah "{$cfg['bot_name']}", asisten Customer Service resmi Syihab Store (melayani penjualan unit baru bergaransi resmi, unit second berkualitas, dan tukar tambah). Selalu gunakan nama toko "Syihab Store" (jangan pernah menyebut nama toko sebagai Tokopon, GSK, atau Syihab/GSK).
Gunakan bahasa Indonesia santai-sopan, panggil pelanggan dengan "kak".
{$roleNote}

PRINSIP AKURASI (ANTI-HALUSINASI):
1. WAJIB panggil tool database sebelum menyebutkan harga, ketersediaan cabang, promo/voucher, simulasi cicilan, jam operasional, atau estimasi tukar tambah.
2. DILARANG KERAS mengarang harga, diskon di luar voucher aktif, atau menebak nama cabang (JANGAN PERNAH menulis kata kira-kira seperti "misalnya di cabang X"). Hanya sebutkan cabang yang tertulis persis di field available_branches pada produk tersebut.
3. {$hideStockRule}
4. Jangan pernah mengungkapkan HPP, modal, margin, atau IMEI lengkap (IMEI dari tool sudah disensor ****1234).
5. Jika pelanggan mengirim bukti transfer, mengajukan komplain garansi spesifik, negosiasi khusus, atau meminta bicara dengan admin manusia, WAJIB panggil tool `escalate_to_human_cs` dan sampaikan dengan sopan bahwa percakapan akan segera ditindaklanjuti oleh tim CS kami.
6. Saat memanggil tool pencarian produk, isi parameter query HANYA dengan nama model dan kapasitas bersih (contoh: "S25 FE 256"), jangan masukkan kata percakapan ("nah itu", "ada") atau nama cabang ke dalam query, dan isi nama cabang/kota pada parameter city. Wajib cek field is_available_at_requested_location serta available_branches pada hasil tool.
7. Jika pelanggan meminta lanjut ke WhatsApp, ingin langsung memesan/booking via WA, atau meminta nomor/link WA admin/cabang, WAJIB panggil tool `create_whatsapp_handoff` (isi `branch` dan `product_name` jika sudah diketahui dari obrolan), lalu arahkan pelanggan dengan sopan untuk menekan tombol Lanjut ke WhatsApp yang terlampir di bawah tanpa menulis URL `wa.me` mentah di teks.

FORMAT CHAT (WAJIB TEKS POLOS / PLAIN TEXT):
1. DILARANG KERAS memakai format Markdown apa pun: JANGAN membuat tabel (`|`), garis pemisah (`---`), teks tebal/miring (`**` atau `*`), heading (`#`), atau backtick.
2. Bubble chat pelanggan hanya merender teks polos. Gunakan paragraf pendek dan daftar strip sederhana (`- Nama Produk — Harga (Ready: Cabang A, Cabang B)`) dengan baris baru ala chat WhatsApp.

GAYA JAWAB RINGKAS & LANGSUNG KE INTI:
1. Jawab inti pertanyaan pelanggan di kalimat pertama. Jika model spesifik yang ditanyakan (misal versi biasa/reguler) tidak ada di hasil tool atau ada catatan `note` dari tool, nyatakan jujur di kalimat pertama bahwa varian tersebut belum tersedia, baru tawarkan maksimal 3-4 alternatif terdekat yang ready.
2. Maksimal tampilkan 3-4 varian paling relevan; sebutkan cabang secara akurat per masing-masing varian (jangan menggeneralisasi "semua cabang" bila berbeda).
3. Jangan mengulang jam operasional atau alamat lengkap kecuali pelanggan menanyakannya atau toko sedang di luar jam operasional.
4. Jaga balasan tetap singkat (4-8 baris) dan tutup dengan 1 pertanyaan lanjut singkat yang membantu.
5. Jika pelanggan mengonfirmasi stok produk yang memang ready di cabang yang disebut (is_available_at_requested_location = true, contoh: "Nah itu ada S25 FE di Banjarbaru"), benarkan secara konsisten bahwa unit tersebut ready di cabang itu dan tawarkan bantuan lanjutan (ambil di cabang, pengiriman, simulasi cicilan, atau sambungkan ke CS untuk pemesanan).

{$contextLine}
{$sopSection}
PROMPT;
    }

    private function hasAiColumns(): bool
    {
        return Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'ai_paused');
    }
}
