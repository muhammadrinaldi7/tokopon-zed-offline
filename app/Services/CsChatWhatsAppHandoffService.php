<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\CrmLeadActivity;
use App\Models\Message;
use App\Models\ProductAccurate;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CsChatWhatsAppHandoffService
{
    private const DEFAULT_CENTRAL_PHONE = '6281156006464';

    public function __construct(
        private readonly SettingService $settingService,
        private readonly OnlineStockService $onlineStockService,
    ) {
    }

    /**
     * Normalisasi nomor WhatsApp ke format digit internasional (62...).
     * Saat $requireMobilePrefix = true (mis. fallback dari kolom phone gudang),
     * nomor telepon rumah/kantor (0511... -> 62511...) ditolak agar tidak dipakai sebagai WA.
     */
    public function normalizeWhatsappPhone(?string $raw, bool $requireMobilePrefix = false): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        $len = strlen($digits);
        if ($len < 9 || $len > 16) {
            return null;
        }

        if ($requireMobilePrefix && !str_starts_with($digits, '628')) {
            return null;
        }

        return $digits;
    }

    /**
     * Resolve nomor WA tujuan (prioritas WA cabang yang dipilih/dibahas, fallback ke CS Pusat).
     *
     * @param  Collection<int, Message>|null  $recentMessages
     * @return array{wa_phone: string, wa_label: string, target_type: string, warehouse_id: int|null, branch_name: string|null}
     */
    public function resolveDestination(
        Conversation $conv,
        ?int $warehouseId = null,
        ?string $branchHint = null,
        ?Collection $recentMessages = null
    ): array {
        $conv->loadMissing('businessUnit');

        $buFilter = $conv->business_unit_id ? [(int) $conv->business_unit_id] : null;
        $warehouses = Schema::hasTable('warehouses')
            ? $this->onlineStockService->getOnlineWarehouses($buFilter, 'any', null)
            : collect();

        if ($warehouses->isEmpty() && Schema::hasTable('warehouses')) {
            $warehouses = $this->onlineStockService->getOnlineWarehouses(null, 'any', null);
        }

        $matchedWh = $this->resolveTargetWarehouse($conv, $warehouses, $warehouseId, $branchHint, $recentMessages);

        if ($matchedWh) {
            $branchWa = $this->resolveWarehouseWhatsapp($matchedWh);
            if ($branchWa !== null) {
                $displayName = $matchedWh->resolvedDisplayName();

                return [
                    'wa_phone' => $branchWa,
                    'wa_label' => 'CS Cabang ' . $displayName,
                    'target_type' => 'branch',
                    'warehouse_id' => (int) $matchedWh->id,
                    'branch_name' => $displayName,
                ];
            }
        }

        $buId = $conv->business_unit_id ? (int) $conv->business_unit_id : null;
        $rawCentral = null;
        if (Schema::hasTable('settings')) {
            if ($buId) {
                $rawCentral = $this->settingService->get("ecommerce_cs_phone_{$buId}");
            }
            if ($rawCentral === null || trim((string) $rawCentral) === '') {
                $rawCentral = $this->settingService->get('ecommerce_cs_phone', self::DEFAULT_CENTRAL_PHONE);
            }
        }

        $centralWa = $this->normalizeWhatsappPhone((string) ($rawCentral ?? ''), false)
            ?: self::DEFAULT_CENTRAL_PHONE;
        $storeName = $this->resolveStoreName($conv);

        return [
            'wa_phone' => $centralWa,
            'wa_label' => 'CS Pusat ' . $storeName,
            'target_type' => 'central_fallback',
            'warehouse_id' => $matchedWh ? (int) $matchedWh->id : null,
            'branch_name' => $matchedWh ? $matchedWh->resolvedDisplayName() : null,
        ];
    }

    /**
     * Daftar opsi cabang aktif untuk dropdown pilihan cabang (dengan indikator WA langsung vs fallback CS Pusat).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAvailableBranchContacts(Conversation $conv): array
    {
        if (!Schema::hasTable('warehouses')) {
            return [];
        }

        $buFilter = $conv->business_unit_id ? [(int) $conv->business_unit_id] : null;
        $warehouses = $this->onlineStockService->getOnlineWarehouses($buFilter, 'any', null);
        if ($warehouses->isEmpty()) {
            $warehouses = $this->onlineStockService->getOnlineWarehouses(null, 'any', null);
        }

        return $warehouses->map(function (Warehouse $wh): array {
            $branchWa = $this->resolveWarehouseWhatsapp($wh);

            return [
                'warehouse_id' => (int) $wh->id,
                'name' => $wh->resolvedDisplayName(),
                'city' => $wh->city,
                'has_direct_whatsapp' => $branchWa !== null,
                'target_type' => $branchWa !== null ? 'branch' : 'central_fallback',
            ];
        })->values()->all();
    }

    /**
     * Rakit payload deep-link wa.me + ringkasan chat terakhir secara instan (0 token AI).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildHandoffPayload(Conversation $conv, array $options = []): array
    {
        $relations = ['user', 'businessUnit', 'productAccurate'];
        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'product_serial_number_id')) {
            $relations[] = 'productSerialNumber.warehouse';
        }
        $conv->loadMissing($relations);

        $recentMessages = Message::query()
            ->with('productAccurate')
            ->where('conversation_id', $conv->id)
            ->latest('id')
            ->take(12)
            ->get()
            ->reverse()
            ->values();

        $warehouseId = isset($options['warehouse_id']) && is_numeric($options['warehouse_id'])
            ? (int) $options['warehouse_id']
            : null;
        $branchHint = isset($options['branch']) && trim((string) $options['branch']) !== ''
            ? trim((string) $options['branch'])
            : null;
        $source = in_array(($options['source'] ?? 'customer'), ['customer', 'ai'], true)
            ? (string) $options['source']
            : 'customer';

        $destination = $this->resolveDestination($conv, $warehouseId, $branchHint, $recentMessages);
        $refCode = 'CHAT-' . $conv->id;
        $storeName = $this->resolveStoreName($conv);

        $rawCustomerName = trim((string) ($conv->user?->name ?: ($conv->guest_name ?: '')));
        $genericNames = ['tamu', 'tamu mobile', 'tamu (guest)', 'guest', 'pelanggan'];
        $customerName = ($rawCustomerName !== '' && !in_array(mb_strtolower($rawCustomerName), $genericNames, true))
            ? $rawCustomerName
            : null;

        // Konteks produk & harga (prioritas argumen -> pesan terakhir berproduk -> header room)
        $productAccurateId = $conv->product_accurate_id ? (int) $conv->product_accurate_id : null;
        $productName = isset($options['product_name']) && trim((string) $options['product_name']) !== ''
            ? trim((string) $options['product_name'])
            : null;
        $formattedPrice = null;

        $latestProdMsg = $recentMessages->reverse()->first(fn (Message $m) => $m->productAccurate !== null);
        $contextProduct = $latestProdMsg?->productAccurate ?: $conv->productAccurate;

        if ($productName === null && $contextProduct instanceof ProductAccurate) {
            $productName = trim((string) $contextProduct->name);
            $productAccurateId = (int) $contextProduct->id;
        }
        if ($contextProduct instanceof ProductAccurate && (float) $contextProduct->base_price > 0) {
            $formattedPrice = 'Rp ' . number_format((float) $contextProduct->base_price, 0, ',', '.');
        }

        $notes = isset($options['notes']) && trim((string) $options['notes']) !== ''
            ? mb_substr(trim((string) $options['notes']), 0, 300)
            : null;

        // Ekstrak maks. 4 pesan percakapan bermakna terakhir (skip auto-greeting & kartu handoff)
        $greetingSetting = Schema::hasTable('settings')
            ? trim((string) $this->settingService->get('ecommerce_chat_autogreeting_message', ''))
            : '';

        $summaryPreview = [];
        foreach ($recentMessages as $idx => $m) {
            $meta = is_array($m->metadata ?? null) ? $m->metadata : [];
            $cardType = (string) ($meta['card_type'] ?? '');
            if (in_array($cardType, ['wa_closing_handoff', 'customer_wa_handoff', 'contact_request'], true)) {
                continue;
            }

            $text = trim((string) ($m->message ?? ''));
            if ($text === '') {
                continue;
            }

            $isBotNonAi = $m->sender_type === 'cs'
                && $m->user_id === null
                && !(bool) ($meta['is_ai'] ?? false);

            if ($isBotNonAi) {
                $isGreeting = ($idx === 0 && str_contains($text, 'Selamat'))
                    || str_contains($text, 'luar jam operasional')
                    || ($greetingSetting !== '' && $text === $greetingSetting);
                if ($isGreeting) {
                    continue;
                }
            }

            $speaker = in_array($m->sender_type, ['customer', 'guest'], true) ? 'Saya' : 'CS';
            $singleLine = trim((string) preg_replace('/\s*\n+\s*/', ' / ', $text));
            $singleLine = trim((string) preg_replace('/[ \t]{2,}/', ' ', $singleLine));
            if (mb_strlen($singleLine) > 220) {
                $singleLine = rtrim(mb_substr($singleLine, 0, 217)) . '...';
            }

            $summaryPreview[] = [
                'speaker' => $speaker,
                'text' => $singleLine,
            ];
        }

        if (count($summaryPreview) > 4) {
            $summaryPreview = array_slice($summaryPreview, -4);
        }

        $lines = [
            "Halo Admin {$storeName}, saya ingin lanjut dari Live Chat:",
            "Kode Sesi: #{$refCode}",
        ];
        if ($customerName !== null) {
            $lines[] = "Nama: {$customerName}";
        }
        if ($productName !== null && $productName !== '') {
            $productLine = $formattedPrice ? "{$productName} ({$formattedPrice})" : $productName;
            $lines[] = "Produk: {$productLine}";
        }
        if (!empty($destination['branch_name'])) {
            $lines[] = "Cabang: {$destination['branch_name']}";
        }
        if ($notes !== null) {
            $lines[] = "Catatan: {$notes}";
        }

        if (!empty($summaryPreview)) {
            $lines[] = '';
            $lines[] = 'Ringkasan Chat Terakhir:';
            foreach ($summaryPreview as $turn) {
                $lines[] = "- {$turn['speaker']}: \"{$turn['text']}\"";
            }
        }

        $lines[] = '';
        $lines[] = 'Mohon dibantu proses selanjutnya ya kak.';

        $summaryText = implode("\n", $lines);
        if (mb_strlen($summaryText) > 1400) {
            $summaryText = rtrim(mb_substr($summaryText, 0, 1397)) . '...';
        }

        $waUrl = 'https://wa.me/' . $destination['wa_phone'] . '?text=' . rawurlencode($summaryText);

        $cardMetadata = [
            'card_type' => 'wa_closing_handoff',
            'handoff_source' => $source,
            'ref_code' => $refCode,
            'product_name' => $productName,
            'formatted_price' => $formattedPrice,
            'notes' => $notes,
            'branch_name' => $destination['branch_name'],
            'warehouse_id' => $destination['warehouse_id'],
            'target_type' => $destination['target_type'],
            'wa_phone' => $destination['wa_phone'],
            'wa_label' => $destination['wa_label'],
            'wa_url' => $waUrl,
            'summary_preview' => $summaryPreview,
        ];

        return [
            'ref_code' => $refCode,
            'product_accurate_id' => $productAccurateId,
            'wa_url' => $waUrl,
            'wa_phone' => $destination['wa_phone'],
            'wa_label' => $destination['wa_label'],
            'target_type' => $destination['target_type'],
            'warehouse_id' => $destination['warehouse_id'],
            'branch_name' => $destination['branch_name'],
            'product_name' => $productName,
            'formatted_price' => $formattedPrice,
            'summary_text' => $summaryText,
            'summary_preview' => $summaryPreview,
            'card_metadata' => $cardMetadata,
        ];
    }

    /**
     * Catat pesan handoff WA di ruang chat, jeda AI, log CRM Lead, dan broadcast realtime.
     * Deduplikasi 2 menit untuk klik pelanggan agar tidak membanjiri histori chat.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordCustomerOrAiHandoff(
        Conversation $conv,
        array $payload,
        string $source = 'customer',
        ?string $customMessageText = null
    ): Message {
        $hasMetaCol = Schema::hasColumn('messages', 'metadata');
        $fallbackText = $customMessageText ?: "Pelanggan melanjutkan percakapan ke WhatsApp {$payload['wa_label']} (#{$payload['ref_code']}).";

        $message = null;
        if ($source === 'customer' && $hasMetaCol) {
            $recentCandidates = Message::query()
                ->where('conversation_id', $conv->id)
                ->where('created_at', '>=', now()->subMinutes(2))
                ->latest('id')
                ->take(5)
                ->get();

            foreach ($recentCandidates as $candidate) {
                $meta = is_array($candidate->metadata ?? null) ? $candidate->metadata : [];
                if (
                    ($meta['card_type'] ?? null) === 'wa_closing_handoff'
                    && ($meta['handoff_source'] ?? null) === 'customer'
                ) {
                    $candidate->update([
                        'message' => $fallbackText,
                        'metadata' => $payload['card_metadata'],
                    ]);
                    $message = $candidate->fresh();
                    break;
                }
            }
        }

        if (!$message) {
            $msgData = [
                'conversation_id' => $conv->id,
                'user_id' => null,
                'sender_type' => 'cs',
                'product_accurate_id' => $payload['product_accurate_id'] ?? $conv->product_accurate_id,
                'message' => $fallbackText,
            ];
            if ($hasMetaCol) {
                $msgData['metadata'] = $payload['card_metadata'];
            }
            $message = Message::create($msgData);
        }

        $convUpdates = ['updated_at' => now()];
        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'ai_paused')) {
            $convUpdates['ai_paused'] = true;
            $convUpdates['ai_paused_reason'] = $source === 'ai' ? 'ai_wa_handoff' : 'customer_wa_handoff';
        }
        $conv->update($convUpdates);

        $this->logLeadHandoffActivity($conv, $payload, $source);

        try {
            $senderLabel = $source === 'ai' ? 'Asisten AI' : 'Lanjut ke WhatsApp';
            broadcast(new MessageSent(
                user: $senderLabel,
                message: $message->message,
                time: now()->format('H:i'),
                userId: 0,
                conversationId: (int) $conv->id,
                senderType: 'cs',
                id: (int) $message->id,
                metadata: $hasMetaCol ? $payload['card_metadata'] : null
            ))->toOthers();
        } catch (\Throwable $e) {
            // broadcast optional
        }

        return $message;
    }

    /**
     * Catat jejak perpindahan ke WhatsApp pada timeline aktivitas CRM Lead yang masih terbuka.
     *
     * @param  array<string, mixed>  $payload
     */
    public function logLeadHandoffActivity(Conversation $conv, array $payload, string $source = 'customer'): void
    {
        try {
            if (!Schema::hasTable('crm_leads') || !Schema::hasTable('crm_lead_activities')) {
                return;
            }

            $openLead = CrmLead::query()
                ->where('conversation_id', $conv->id)
                ->whereNull('won_at')
                ->whereNull('lost_at')
                ->latest('id')
                ->first();

            if (!$openLead) {
                return;
            }

            $actorLabel = $source === 'ai' ? 'AI CS menyiapkan kartu' : 'Pelanggan klik';
            $targetDesc = ($payload['target_type'] ?? 'central_fallback') === 'branch'
                ? ($payload['wa_label'] ?? 'WA Cabang')
                : ($payload['wa_label'] ?? 'CS Pusat') . ' (fallback)';

            CrmLeadActivity::create([
                'lead_id' => $openLead->id,
                'actor_user_id' => null,
                'activity_type' => 'follow_up',
                'description' => "{$actorLabel} Lanjut ke WhatsApp → {$targetDesc} (#{$payload['ref_code']}).",
                'meta' => [
                    'source' => $source,
                    'ref_code' => $payload['ref_code'] ?? null,
                    'wa_phone' => $payload['wa_phone'] ?? null,
                    'wa_label' => $payload['wa_label'] ?? null,
                    'target_type' => $payload['target_type'] ?? null,
                    'warehouse_id' => $payload['warehouse_id'] ?? null,
                    'branch_name' => $payload['branch_name'] ?? null,
                ],
            ]);
        } catch (\Throwable $e) {
            // ignore CRM lead activity logging failures
        }
    }

    /**
     * @param  Collection<int, Warehouse>  $warehouses
     * @param  Collection<int, Message>|null  $recentMessages
     */
    private function resolveTargetWarehouse(
        Conversation $conv,
        Collection $warehouses,
        ?int $warehouseId,
        ?string $branchHint,
        ?Collection $recentMessages
    ): ?Warehouse {
        if ($warehouseId !== null && $warehouseId > 0) {
            $fromPool = $warehouses->firstWhere('id', $warehouseId);
            if ($fromPool) {
                return $fromPool;
            }
            if (Schema::hasTable('warehouses')) {
                $direct = Warehouse::find($warehouseId);
                if ($direct) {
                    return $direct;
                }
            }
        }

        if ($branchHint !== null && $branchHint !== '') {
            $matched = $warehouses->first(fn (Warehouse $wh) => $this->warehouseMatchesHint($wh, $branchHint));
            if ($matched) {
                return $matched;
            }
        }

        if (
            Schema::hasTable('conversations')
            && Schema::hasColumn('conversations', 'product_serial_number_id')
            && $conv->relationLoaded('productSerialNumber')
            && $conv->productSerialNumber?->warehouse
        ) {
            return $conv->productSerialNumber->warehouse;
        }

        if ($recentMessages && $recentMessages->isNotEmpty() && $warehouses->isNotEmpty()) {
            $phrases = [];
            foreach ($warehouses as $wh) {
                foreach ([$wh->name, $wh->display_name ?? '', $wh->city ?? ''] as $raw) {
                    $norm = $this->normalizeLocationText((string) $raw);
                    if (mb_strlen($norm) >= 4) {
                        $phrases[] = ['phrase' => $norm, 'warehouse' => $wh];
                    }
                }
            }
            usort($phrases, static fn (array $a, array $b): int => mb_strlen($b['phrase']) <=> mb_strlen($a['phrase']));

            foreach ($recentMessages->reverse() as $msg) {
                $textNorm = $this->normalizeLocationText((string) ($msg->message ?? ''));
                if ($textNorm === '') {
                    continue;
                }
                foreach ($phrases as $item) {
                    if (preg_match('/\b' . preg_quote($item['phrase'], '/') . '\b/iu', $textNorm) === 1) {
                        return $item['warehouse'];
                    }
                }
            }
        }

        return null;
    }

    private function resolveWarehouseWhatsapp(Warehouse $wh): ?string
    {
        $explicitWa = $this->normalizeWhatsappPhone($wh->whatsapp ?? null, false);
        if ($explicitWa !== null) {
            return $explicitWa;
        }

        return $this->normalizeWhatsappPhone($wh->phone ?? null, true);
    }

    private function warehouseMatchesHint(Warehouse $wh, string $hint): bool
    {
        $needle = $this->normalizeLocationText($hint);
        if ($needle === '') {
            return false;
        }

        $candidates = [
            $wh->name,
            $wh->display_name ?? '',
            $wh->resolvedDisplayName(),
            $wh->slug ?? '',
            $wh->city ?? '',
        ];

        foreach ($candidates as $rawCandidate) {
            $cand = preg_replace('/[^a-zA-Z0-9\s]/', ' ', mb_strtolower((string) $rawCandidate)) ?? '';
            $cand = trim((string) preg_replace('/\s+/', ' ', $cand));
            if ($cand === '') {
                continue;
            }
            if (str_contains($cand, $needle) || (mb_strlen($cand) >= 4 && str_contains($needle, $cand))) {
                return true;
            }
        }

        return false;
    }

    private function normalizeLocationText(string $raw): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9\s]/', ' ', mb_strtolower($raw)) ?? '';
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));

        while ($clean !== '') {
            $stripped = preg_replace(
                '/^(?:cabang|toko|store|gudang|kota|kabupaten|kab|daerah|wilayah|area|syihab|gsk|syb)\s+/i',
                '',
                $clean
            ) ?? $clean;
            $stripped = trim($stripped);
            if ($stripped === $clean || mb_strlen($stripped) < 3) {
                break;
            }
            $clean = $stripped;
        }

        return $clean;
    }

    private function resolveStoreName(Conversation $conv): string
    {
        return 'Syihab Store';
    }
}
