<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Services\ChatProductService;
use App\Services\CsChatWhatsAppHandoffService;
use App\Support\InputSanitizer;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    protected ChatProductService $chatProductService;

    public function __construct(ChatProductService $chatProductService)
    {
        $this->chatProductService = $chatProductService;
    }

    /**
     * Resolves authenticated user reliably for mobile API (Sanctum Bearer token) and web session.
     */
    protected function resolveUser(Request $request)
    {
        return $request->user('sanctum') ?? auth('sanctum')->user() ?? $request->user();
    }

    /**
     * Auto-deteksi Unit Usaha (BU) secara cerdas hanya jika ada konteks produk/unit yang ditag.
     * Chat umum tanpa konteks produk dibiarkan NULL ('Umum') agar tidak salah kamar.
     */
    protected function resolveBusinessUnitIdFromProduct(?int $productAccurateId, ?ProductSerialNumber $unit = null): ?int
    {
        $product = $productAccurateId ? ProductAccurate::with('businessUnit')->find($productAccurateId) : null;
        return $this->chatProductService->resolveBusinessUnitId($product, $unit);
    }

    /**
     * Helper untuk memformat objek produk/unit untuk mobile app & web customer (IMEI selalu disensor).
     */
    protected function formatProduct(
        ?ProductAccurate $product,
        ?ProductSerialNumber $unit = null,
        ?array $metadata = null,
        ?array $precomputed = null
    ): ?array {
        return $this->chatProductService->formatProductPayload($product, $unit, $metadata, 'customer', $precomputed);
    }

    /**
     * Cek apakah kolom guest_device_id sudah tersedia pada tabel conversations.
     */
    protected function hasGuestDeviceIdColumn(): bool
    {
        return Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'guest_device_id');
    }

    /**
     * Ekstrak & validasi identitas browser persisten (guest_device_id) untuk deduplikasi sesi guest.
     */
    protected function extractGuestDeviceId(Request $request): ?string
    {
        $raw = trim((string) (
            $request->input('guest_device_id')
            ?: $request->input('device_id')
            ?: $request->input('client_id')
            ?: $request->header('X-Guest-Device-Id')
            ?: ''
        ));

        if ($raw === '' || strlen($raw) < 24 || strlen($raw) > 120) {
            return null;
        }

        return preg_match('/^[A-Za-z0-9._:-]{24,120}$/', $raw) === 1 ? $raw : null;
    }

    /**
     * Kunci fingerprint sementara (IP + User-Agent) hanya untuk reuse sesi kosong tanpa kebocoran data.
     */
    protected function buildEmptySessionFingerprintKey(Request $request): ?string
    {
        $ip = trim((string) $request->ip());
        $ua = mb_substr(trim((string) $request->userAgent()), 0, 255);

        if ($ip === '' && $ua === '') {
            return null;
        }

        return 'chat:guest_empty_fp:' . hash('sha256', $ip . '|' . $ua);
    }

    /**
     * Cari sesi guest kosong yang aman untuk di-reuse (zero-leak: belum ada pesan tamu, balasan CS manusia, atau nomor HP).
     */
    protected function findReusableEmptyGuestConversation(string $fpKey): ?Conversation
    {
        $convId = Cache::get($fpKey);
        if (!$convId) {
            return null;
        }

        $conv = Conversation::find((int) $convId);
        if (
            !$conv
            || $conv->user_id !== null
            || $conv->status !== 'open'
            || !empty($conv->guest_phone)
        ) {
            Cache::forget($fpKey);

            return null;
        }

        $hasUserMessages = $conv->messages()
            ->whereIn('sender_type', ['guest', 'customer'])
            ->exists();

        $hasHumanCsMessages = $conv->messages()
            ->where('sender_type', 'cs')
            ->whereNotNull('user_id')
            ->exists();

        if ($hasUserMessages || $hasHumanCsMessages) {
            Cache::forget($fpKey);

            return null;
        }

        return $conv;
    }

    /**
     * Jalankan inisialisasi percakapan di dalam atomic cache lock untuk mencegah race-condition double-create.
     */
    protected function runWithInitLock(string $lockKey, callable $callback)
    {
        try {
            return Cache::lock($lockKey, 10)->block(5, $callback);
        } catch (\Throwable $e) {
            return $callback();
        }
    }

    /**
     * Memulai atau memuat sesi percakapan (Mendukung Customer Login & Guest Chat).
     */
    public function initConversation(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        $rawGuestToken = trim((string) ($request->input('guest_token') ?: $request->header('X-Guest-Token') ?: ''));
        // Tolak guest_token lemah/pendek buatan klien (harus >= 24 karakter agar tidak mudah ditebak)
        $guestToken = strlen($rawGuestToken) >= 24 ? $rawGuestToken : null;
        $guestDeviceId = $this->extractGuestDeviceId($request);
        $forceNew = $request->boolean('force_new', false);
        $hasGuestDeviceCol = $this->hasGuestDeviceIdColumn();
        $fpKey = $this->buildEmptySessionFingerprintKey($request);

        $rawGuestName = $request->input('guest_name');
        if (InputSanitizer::containsHtmlOrScript($rawGuestName)) {
            return response()->json([
                'success' => false,
                'message' => 'Nama tamu tidak boleh mengandung tag HTML atau karakter berbahaya.',
            ], 422);
        }
        $guestName = $rawGuestName !== null ? (InputSanitizer::cleanPlainText((string) $rawGuestName, 100) ?: null) : null;
        $guestPhone = $request->filled('guest_phone')
            ? preg_replace('/[^0-9+]/', '', (string) $request->input('guest_phone'))
            : null;
        $pushToken = $request->input('push_token');
        $selection = $this->chatProductService->resolveSelectionFromInput(
            $request->only(['unit_id', 'product_serial_number_id', 'unit_code', 'imei', 'serial_number', 'product_accurate_id', 'product_id', 'message'])
        );
        $productAccurateId = $selection['product_accurate_id'];
        $productSerialNumberId = $selection['unit_id'];
        $hasConvSnCol = $this->chatProductService->hasConversationSerialColumn();
        $businessUnitId = $request->input('business_unit_id')
            ?: $this->chatProductService->resolveBusinessUnitId($selection['product'], $selection['unit']);

        // Tangkap metadata atribusi UTM / Jangkauan iklan (First-Touch, nullable)
        $cleanAttr = static function ($val, int $maxLen, bool $lower = false): ?string {
            if ($val === null) return null;
            $s = trim((string) $val);
            if ($s === '') return null;
            $s = mb_substr($s, 0, $maxLen);
            return $lower ? mb_strtolower($s) : $s;
        };
        $allowedDevices = ['mobile_web', 'desktop_web', 'android_app', 'ios_app'];
        $rawDevice = $cleanAttr($request->input('device_type'), 20, true);
        $deviceType = in_array($rawDevice, $allowedDevices, true) ? $rawDevice : null;
        $attributionData = array_filter([
            'utm_source' => $cleanAttr($request->input('utm_source'), 80, true),
            'utm_medium' => $cleanAttr($request->input('utm_medium'), 80, true),
            'utm_campaign' => $cleanAttr($request->input('utm_campaign'), 120),
            'utm_content' => $cleanAttr($request->input('utm_content'), 120),
            'referrer_url' => $cleanAttr($request->input('referrer_url'), 500),
            'landing_page' => $cleanAttr($request->input('landing_page'), 500),
            'device_type' => $deviceType,
        ], fn ($v) => $v !== null);

        $conversation = null;
        $isReused = false;

        // 1. Skenario Customer Login
        if ($user) {
            if (!empty($pushToken) && $user->push_token !== $pushToken) {
                $user->update(['push_token' => $pushToken]);
            }

            [$conversation, $isReused] = $this->runWithInitLock(
                'chat:init:user:' . $user->id,
                function () use (
                    $user,
                    $guestToken,
                    $guestDeviceId,
                    $hasGuestDeviceCol,
                    $businessUnitId,
                    $productAccurateId,
                    $productSerialNumberId,
                    $hasConvSnCol,
                    $pushToken,
                    $attributionData,
                    $fpKey
                ) {
                    $conv = null;
                    $reused = false;

                    // Jika user sebelumnya memiliki sesi guest yang masih open, otomatis klaim percakapan tersebut
                    if ($guestToken) {
                        $guestConversation = Conversation::where('guest_token', $guestToken)
                            ->whereNull('user_id')
                            ->where('status', 'open')
                            ->latest('id')
                            ->first();

                        if ($guestConversation) {
                            $claimData = ['user_id' => $user->id];
                            if ($hasGuestDeviceCol && $guestDeviceId && $guestConversation->guest_device_id !== $guestDeviceId) {
                                $claimData['guest_device_id'] = $guestDeviceId;
                            }
                            $guestConversation->update($claimData);
                            $conv = $guestConversation;
                            $reused = true;
                        }
                    }

                    // Fallback klaim sesi guest open menggunakan guest_device_id persisten browser
                    if (!$conv && $guestDeviceId && $hasGuestDeviceCol) {
                        $guestConversation = Conversation::where('guest_device_id', $guestDeviceId)
                            ->whereNull('user_id')
                            ->where('status', 'open')
                            ->latest('id')
                            ->first();

                        if ($guestConversation) {
                            $guestConversation->update(['user_id' => $user->id]);
                            $conv = $guestConversation;
                            $reused = true;
                        }
                    }

                    if ($reused && $fpKey && (int) Cache::get($fpKey) === (int) $conv?->id) {
                        Cache::forget($fpKey);
                    }

                    if (!$conv) {
                        $conv = Conversation::where('user_id', $user->id)
                            ->where('status', 'open')
                            ->latest('id')
                            ->first();
                        $reused = $conv !== null;
                    }

                    if (!$conv) {
                        $conv = Conversation::create(array_merge([
                            'user_id' => $user->id,
                            'guest_token' => $guestToken,
                            ...($hasGuestDeviceCol && $guestDeviceId ? ['guest_device_id' => $guestDeviceId] : []),
                            'business_unit_id' => $businessUnitId,
                            'product_accurate_id' => $productAccurateId,
                            ...($hasConvSnCol ? ['product_serial_number_id' => $productSerialNumberId] : []),
                            'push_token' => $pushToken,
                            'status' => 'open',
                        ], $attributionData));
                        $this->sendAutoGreeting($conv);
                    } else {
                        $updateData = [];
                        // Update konteks produk/unit jika ada pertanyaan tentang produk atau IMEI baru
                        if ($productAccurateId && $conv->product_accurate_id != $productAccurateId) {
                            $updateData['product_accurate_id'] = $productAccurateId;
                            if ($hasConvSnCol && $productSerialNumberId === null) {
                                $updateData['product_serial_number_id'] = null;
                            }
                        }
                        if ($hasConvSnCol && $productSerialNumberId && $conv->product_serial_number_id != $productSerialNumberId) {
                            $updateData['product_serial_number_id'] = $productSerialNumberId;
                        }
                        if ($businessUnitId && $conv->business_unit_id != $businessUnitId) {
                            $updateData['business_unit_id'] = $businessUnitId;
                        }
                        if (!empty($pushToken) && $conv->push_token !== $pushToken) {
                            $updateData['push_token'] = $pushToken;
                        }
                        if ($hasGuestDeviceCol && $guestDeviceId && $conv->guest_device_id !== $guestDeviceId) {
                            $updateData['guest_device_id'] = $guestDeviceId;
                        }
                        foreach ($attributionData as $k => $v) {
                            if (empty($conv->{$k})) {
                                $updateData[$k] = $v;
                            }
                        }
                        if (!empty($updateData)) {
                            $conv->update($updateData);
                        }
                    }

                    return [$conv, $reused];
                }
            );
        }
        // 2. Skenario Guest Chat (Tanpa Login)
        else {
            $lockSeed = $guestToken
                ? 'gt:' . hash('sha256', $guestToken)
                : ($guestDeviceId
                    ? 'dev:' . hash('sha256', $guestDeviceId)
                    : (!empty($pushToken)
                        ? 'push:' . hash('sha256', (string) $pushToken)
                        : ($fpKey ? 'fp:' . hash('sha256', $fpKey) : 'anon')));

            [$conversation, $isReused] = $this->runWithInitLock(
                'chat:init:' . $lockSeed,
                function () use (
                    $guestToken,
                    $guestDeviceId,
                    $hasGuestDeviceCol,
                    $forceNew,
                    $guestName,
                    $guestPhone,
                    $pushToken,
                    $businessUnitId,
                    $productAccurateId,
                    $productSerialNumberId,
                    $hasConvSnCol,
                    $attributionData,
                    $fpKey
                ) {
                    $conv = null;

                    // Priority 1: guest_token resmi server (HANYA sesi guest yang belum diklaim user login)
                    if ($guestToken) {
                        $conv = Conversation::where('guest_token', $guestToken)
                            ->whereNull('user_id')
                            ->latest('id')
                            ->first();

                        if ($conv && $conv->status === 'closed' && $forceNew) {
                            $conv = null;
                        }
                    }

                    // Priority 2: Identitas browser persisten (guest_device_id) untuk sesi guest yang masih open
                    if (!$conv && !$forceNew && $guestDeviceId && $hasGuestDeviceCol) {
                        $conv = Conversation::where('guest_device_id', $guestDeviceId)
                            ->whereNull('user_id')
                            ->where('status', 'open')
                            ->latest('id')
                            ->first();
                    }

                    // Priority 3: Fallback perangkat Mobile Expo (push_token) dalam 24 jam terakhir
                    if (!$conv && !$forceNew && !empty($pushToken)) {
                        $conv = Conversation::where('push_token', $pushToken)
                            ->whereNull('user_id')
                            ->where('status', 'open')
                            ->where('created_at', '>=', now()->subDay())
                            ->latest('id')
                            ->first();
                    }

                    // Priority 4: Reuse sesi kosong (zero-leak: tanpa pesan tamu/CS manusia/no HP) saat FE belum kirim token
                    if (!$conv && !$forceNew && !$guestToken && !$guestDeviceId && empty($pushToken) && $fpKey) {
                        $conv = $this->findReusableEmptyGuestConversation($fpKey);
                    }

                    if (!$conv) {
                        // Selalu generate token kriptografis acak di server (jangan pernah terima token buatan klien yang belum terdaftar)
                        $serverGuestToken = 'guest_' . bin2hex(random_bytes(24));
                        $resolvedDeviceId = $guestDeviceId ?: ('dev_' . bin2hex(random_bytes(24)));

                        $conv = Conversation::create(array_merge([
                            'guest_token' => $serverGuestToken,
                            ...($hasGuestDeviceCol ? ['guest_device_id' => $resolvedDeviceId] : []),
                            'guest_name' => $guestName ?: 'Tamu Mobile',
                            'guest_phone' => $guestPhone,
                            'push_token' => $pushToken,
                            'business_unit_id' => $businessUnitId,
                            'product_accurate_id' => $productAccurateId,
                            ...($hasConvSnCol ? ['product_serial_number_id' => $productSerialNumberId] : []),
                            'status' => 'open',
                        ], $attributionData));
                        $this->sendAutoGreeting($conv);

                        if ($fpKey && empty($guestPhone)) {
                            Cache::put($fpKey, $conv->id, now()->addMinutes(30));
                        }

                        return [$conv, false];
                    }

                    $updateData = [];
                    if ($conv->status === 'closed') {
                        $updateData['status'] = 'open';
                    }
                    if ($guestName && $conv->guest_name !== $guestName) {
                        $updateData['guest_name'] = $guestName;
                    }
                    if ($guestPhone && $conv->guest_phone !== $guestPhone) {
                        $updateData['guest_phone'] = $guestPhone;
                    }
                    if (!empty($pushToken) && $conv->push_token !== $pushToken) {
                        $updateData['push_token'] = $pushToken;
                    }
                    if ($hasGuestDeviceCol && $guestDeviceId && $conv->guest_device_id !== $guestDeviceId) {
                        $updateData['guest_device_id'] = $guestDeviceId;
                    }
                    if ($productAccurateId) {
                        $updateData['product_accurate_id'] = $productAccurateId;
                        if ($hasConvSnCol) {
                            $updateData['product_serial_number_id'] = $productSerialNumberId;
                        }
                    } elseif ($hasConvSnCol && $productSerialNumberId) {
                        $updateData['product_serial_number_id'] = $productSerialNumberId;
                    }
                    if ($businessUnitId && $conv->business_unit_id != $businessUnitId) {
                        $updateData['business_unit_id'] = $businessUnitId;
                    }
                    foreach ($attributionData as $k => $v) {
                        if (empty($conv->{$k})) {
                            $updateData[$k] = $v;
                        }
                    }
                    if (!empty($updateData)) {
                        $conv->update($updateData);
                    }

                    if ($fpKey && !empty($conv->guest_phone) && (int) Cache::get($fpKey) === (int) $conv->id) {
                        Cache::forget($fpKey);
                    }

                    return [$conv, true];
                }
            );
        }

        // Auto-Create / sinkronkan kartu CRM Lead (tahap New Lead) secara otomatis
        try {
            $rawSource = trim((string) $request->input('source', ''));
            $allowedSources = ['mobile_chat', 'web_syihab', 'web_gsk', 'trade_in', 'whatsapp', 'walk_in', 'manual'];
            $leadSource = in_array($rawSource, $allowedSources, true) ? $rawSource : null;
            app(\App\Services\CrmPipelineService::class)->syncLeadFromConversation($conversation, null, false, false, $leadSource);
        } catch (\Throwable $e) {
            // Jangan gagalkan init chat jika tabel pipeline belum dimigrasi
        }

        // Informasi konteks produk/unit jika ada
        $productInfo = null;
        if ($selection['matched']) {
            $productInfo = $this->formatProduct($selection['product'], $selection['unit']);
        } elseif ($conversation->product_accurate_id || ($hasConvSnCol && $conversation->product_serial_number_id)) {
            $convProduct = $conversation->product_accurate_id
                ? ProductAccurate::with(ChatProductService::productEagerRelations())->find($conversation->product_accurate_id)
                : null;
            $convUnit = ($hasConvSnCol && $conversation->product_serial_number_id)
                ? ProductSerialNumber::with(ChatProductService::unitEagerRelations())->find($conversation->product_serial_number_id)
                : null;
            $productInfo = $this->formatProduct($convProduct, $convUnit);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sesi chat berhasil diinisialisasi.',
            'data' => [
                'conversation_id' => $conversation->id,
                'guest_token' => $conversation->guest_token,
                'guest_device_id' => $hasGuestDeviceCol ? $conversation->guest_device_id : null,
                'guest_name' => $conversation->guest_name,
                'guest_phone' => $conversation->guest_phone,
                'status' => $conversation->status,
                'is_reused' => (bool) $isReused,
                'product_context' => $productInfo,
                'product' => $productInfo,
                'whatsapp_handoff_enabled' => true,
            ]
        ]);
    }

    /**
     * Mengambil riwayat pesan dalam percakapan.
     */
    public function getMessages(Request $request, int $conversationId): JsonResponse
    {
        $conversation = Conversation::with(['productAccurate'])->find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        // Validasi kepemilikan percakapan
        $this->authorizeConversationAccess($request, $conversation);

        $perPage = min((int) ($request->query('per_page', 30)), 100);

        $withRelations = [
            'media',
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
            'productAccurate.warehouseStocks',
        ];
        $hasMsgSnCol = $this->chatProductService->hasMessageSerialColumn();
        if ($hasMsgSnCol) {
            $withRelations[] = 'productSerialNumber.warehouse';
            $withRelations[] = 'productSerialNumber.businessUnit';
        }

        $messages = Message::where('conversation_id', $conversationId)
            ->with($withRelations)
            ->latest()
            ->paginate($perPage);

        $msgProducts = $messages->getCollection()->pluck('productAccurate')->filter();
        $msgUnits = $hasMsgSnCol
            ? $messages->getCollection()->pluck('productSerialNumber')->filter()
            : collect();
        $precomputed = $this->chatProductService->buildPrecomputedContext($msgProducts, $msgUnits);

        $data = $messages->getCollection()->map(function ($msg) use ($hasMsgSnCol, $precomputed) {
            $attachmentUrls = [];
            foreach ($msg->getValidAttachments() as $media) {
                $mime = (string) ($media->mime_type ?? '');
                $attachmentUrls[] = [
                    'id' => $media->id,
                    'file_name' => $media->file_name,
                    'url' => $media->getFullUrl(),
                    'mime_type' => $mime,
                    'size' => $media->size,
                    'is_image' => str_starts_with($mime, 'image/'),
                    'is_video' => str_starts_with($mime, 'video/'),
                ];
            }

            $msgUnit = $hasMsgSnCol ? $msg->productSerialNumber : null;
            $productData = $this->formatProduct($msg->productAccurate, $msgUnit, $msg->metadata ?? null, $precomputed);
            $attachmentUrl = !empty($attachmentUrls) ? $attachmentUrls[0]['url'] : null;

            return [
                'id' => $msg->id,
                'sender_type' => $msg->sender_type,
                'is_me' => in_array($msg->sender_type, ['customer', 'guest']),
                'message' => $msg->message,
                'product' => $productData,
                'product_reference' => $productData,
                'product_id' => $msg->product_accurate_id,
                'product_accurate_id' => $msg->product_accurate_id,
                'unit_id' => $productData['unit_id'] ?? ($hasMsgSnCol ? $msg->product_serial_number_id : null),
                'attachment_url' => $attachmentUrl,
                'attachments' => $attachmentUrls,
                'metadata' => $this->chatProductService->sanitizeMetadataForAudience($msg->metadata ?? null, 'customer'),
                'read_at' => $msg->read_at?->toIso8601String(),
                'is_read' => !is_null($msg->read_at),
                'created_at' => $msg->created_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'total' => $messages->total(),
                'media_config' => app(\App\Services\ChatMediaConfigService::class)->getConfig(),
            ]
        ]);
    }

    /**
     * Mengirim pesan baru ke percakapan (mendukung teks, tag produk Shopee-style, dan lampiran gambar).
     */
    public function sendMessage(Request $request, int $conversationId): JsonResponse
    {
        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        $this->authorizeConversationAccess($request, $conversation);

        $mediaConfigService = app(\App\Services\ChatMediaConfigService::class);
        $request->validate(
            array_merge([
                'message' => 'nullable|string|max:2000',
                'product_accurate_id' => 'nullable|integer',
                'product_id' => 'nullable|integer',
                'unit_id' => 'nullable|integer',
                'product_serial_number_id' => 'nullable|integer',
                'unit_code' => 'nullable|string|max:50',
                'imei' => 'nullable|string|max:64',
                'serial_number' => 'nullable|string|max:64',
            ], $mediaConfigService->buildAttachmentValidationRules($request, 'attachment')),
            $mediaConfigService->buildAttachmentValidationMessages('attachment')
        );

        $selection = $this->chatProductService->resolveSelectionFromInput(
            $request->only(['unit_id', 'product_serial_number_id', 'unit_code', 'imei', 'serial_number', 'product_accurate_id', 'product_id', 'message'])
        );
        $productAccurateId = $selection['product_accurate_id'];
        $productSerialNumberId = $selection['unit_id'];

        $rawMessage = $request->input('message');
        $cleanMessage = InputSanitizer::cleanMessage($rawMessage, 2000);

        if ($cleanMessage === '' && !$request->hasFile('attachment') && !$selection['matched']) {
            return response()->json([
                'success' => false,
                'message' => $selection['requested']
                    ? 'Produk atau unit yang dipilih tidak ditemukan.'
                    : 'Pesan teks, tag produk/unit, atau lampiran wajib disertakan.',
            ], 422);
        }

        $user = $this->resolveUser($request);
        $senderType = 'guest';

        if ($user) {
            // Cek jika user pengirim adalah CS / Admin
            if ($user->hasRole(['admin', 'superadmin', 'cs', 'manager', 'kasir_sju'])) {
                $senderType = 'cs';
            } else {
                $senderType = 'customer';
            }
        }

        $hasMsgSnCol = $this->chatProductService->hasMessageSerialColumn();
        $hasConvSnCol = $this->chatProductService->hasConversationSerialColumn();
        $hasMetaCol = Schema::hasColumn('messages', 'metadata');

        $messageMetadata = null;
        if ($hasMetaCol && $selection['matched']) {
            $messageMetadata = $this->chatProductService->buildMessageProductMetadata(
                $selection['product'],
                $selection['unit']
            );
        }

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'user_id' => $user?->id,
            'sender_type' => $senderType,
            'product_accurate_id' => $productAccurateId,
            ...($hasMsgSnCol ? ['product_serial_number_id' => $productSerialNumberId] : []),
            ...($messageMetadata !== null ? ['metadata' => $messageMetadata] : []),
            'message' => $cleanMessage,
        ]);

        // Sinkronkan konteks produk, unit IMEI, dan Unit Usaha pada percakapan setiap ada pesan bertag produk/unit
        $resolvedMsgBuId = $request->input('business_unit_id')
            ?: $this->chatProductService->resolveBusinessUnitId($selection['product'], $selection['unit']);
        $convUpdates = [];
        if ($resolvedMsgBuId && $conversation->business_unit_id != $resolvedMsgBuId) {
            $convUpdates['business_unit_id'] = $resolvedMsgBuId;
        }
        if ($productAccurateId && $conversation->product_accurate_id != $productAccurateId) {
            $convUpdates['product_accurate_id'] = $productAccurateId;
            if ($hasConvSnCol && $productSerialNumberId === null) {
                $convUpdates['product_serial_number_id'] = null;
            }
        }
        if ($hasConvSnCol && $productSerialNumberId && $conversation->product_serial_number_id != $productSerialNumberId) {
            $convUpdates['product_serial_number_id'] = $productSerialNumberId;
        }
        if (!empty($convUpdates)) {
            $conversation->update($convUpdates);
            try {
                app(\App\Services\CrmPipelineService::class)->syncLeadFromConversation($conversation);
            } catch (\Throwable $e) {
                // Ignore sync failure
            }
        }

        // Simpan lampiran file terlebih dahulu agar deteksi attachment AI akurat
        if ($request->hasFile('attachment')) {
            $mediaConfigService->syncSpatieMaxFileSize();
            $message->addMedia($request->file('attachment'))->toMediaCollection('attachments');
            $message->refresh();
        }

        // Auto-Spawn Peluang Baru (Multi-Closing) jika customer/guest chat lagi melewati Smart Cooldown dinamis
        if (in_array($senderType, ['customer', 'guest'], true)) {
            if ($senderType === 'guest' && ($fpKey = $this->buildEmptySessionFingerprintKey($request))) {
                Cache::forget($fpKey);
            }

            try {
                app(\App\Services\CrmPipelineService::class)->handleCustomerMessageForRepeatLead($conversation);
            } catch (\Throwable $e) {
                // Jangan ganggu pengiriman pesan chat
            }

            // AI CS Assistant (Option C Hybrid - After Response): jalankan di proses PHP-FPM mobile-api setelah response terkirim (tanpa masuk tabel jobs database bersama)
            $dispatchedAi = false;
            try {
                $aiService = app(\App\Services\CsChatAiService::class);
                $eligibility = $aiService->shouldAutoReply($conversation, $message);
                if (!empty($eligibility['allowed'])) {
                    $debounce = max(0, (int) ($aiService->getConfig()['debounce_seconds'] ?? 3));
                    \App\Jobs\GenerateCsChatAiReplyJob::dispatchAfterResponse(
                        (int) $conversation->id,
                        (int) $message->id,
                        $debounce
                    );
                    $dispatchedAi = true;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal menjadwalkan AI CS auto-reply: ' . $e->getMessage());
            }

            if (!$dispatchedAi) {
                // Away Auto-Reply otomatis jika pelanggan chat di luar jam operasional CS (anti-spam: maks 1x per 3 jam)
                $this->maybeSendAwayAutoReply($conversation);
            }
        }

        // Kumpulkan URL lampiran
        $attachmentUrls = [];
        foreach ($message->getValidAttachments() as $media) {
            $mime = (string) ($media->mime_type ?? '');
            $attachmentUrls[] = [
                'id' => $media->id,
                'file_name' => $media->file_name,
                'url' => $media->getFullUrl(),
                'mime_type' => $mime,
                'size' => (int) ($media->size ?? 0),
                'is_image' => str_starts_with($mime, 'image/'),
                'is_video' => str_starts_with($mime, 'video/'),
            ];
        }

        $productData = null;
        if ($selection['matched'] || $message->product_accurate_id || ($hasMsgSnCol && $message->product_serial_number_id)) {
            $productData = $this->formatProduct(
                $selection['product'],
                $selection['unit'],
                $message->metadata ?? null
            );
        }

        // Jika pengirim adalah CS/Admin, kirimkan push notification ke HP pelanggan
        if ($senderType === 'cs') {
            $conversation->loadMissing('user');
            $recipientPushToken = $conversation->user?->push_token ?: $conversation->push_token;

            if (!empty($recipientPushToken)) {
                try {
                    \App\Jobs\SendExpoPushNotificationJob::dispatch(
                        $recipientPushToken,
                        $user?->name ?: 'Admin CS Syihab Store',
                        $message->message ?: 'Mengirim lampiran...',
                        [
                            'url' => '/(tabs)/chat',
                            'conversation_id' => (string) $conversation->id,
                        ],
                        'chat-messages'
                    )->afterResponse();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error("Gagal dispatch push notification dari ChatController: " . $e->getMessage());
                }
            }
        }

        // Broadcast event realtime untuk CRM CS dashboard / websocket listener (IMEI tetap disensor pada payload WS)
        $sanitizedMetadata = $this->chatProductService->sanitizeMetadataForAudience($message->metadata ?? null, 'customer');
        try {
            $senderDisplayName = $user?->name ?: ($conversation->guest_name ?: 'Tamu');
            $broadcastProduct = $productData;

            $broadcastAttachments = array_map(function ($att) {
                $mime = (string) ($att['mime_type'] ?? '');
                return [
                    'id' => $att['id'] ?? null,
                    'url' => $att['url'] ?? '',
                    'fileName' => $att['file_name'] ?? 'Lampiran',
                    'file_name' => $att['file_name'] ?? 'Lampiran',
                    'mime_type' => $mime,
                    'size' => (int) ($att['size'] ?? 0),
                    'isImage' => str_starts_with($mime, 'image/'),
                    'isVideo' => str_starts_with($mime, 'video/'),
                    'is_video' => str_starts_with($mime, 'video/'),
                ];
            }, $attachmentUrls);

            broadcast(new \App\Events\MessageSent(
                user: $senderDisplayName,
                message: $message->message ?: ($broadcastProduct ? 'Menanyakan produk' : 'Mengirim lampiran...'),
                time: now()->format('H:i'),
                userId: $user?->id ?: 0,
                conversationId: $conversation->id,
                senderType: $senderType,
                id: (int) $message->id,
                product: $broadcastProduct,
                attachments: $broadcastAttachments,
                metadata: $sanitizedMetadata
            ))->toOthers();
        } catch (\Throwable $e) {
            // broadcast fallback silently
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesan berhasil dikirim.',
            'data' => [
                'id' => $message->id,
                'conversation_id' => $message->conversation_id,
                'sender_type' => $message->sender_type,
                'is_me' => in_array($message->sender_type, ['customer', 'guest']),
                'message' => $message->message,
                'product' => $productData,
                'product_reference' => $productData,
                'product_id' => $message->product_accurate_id,
                'product_accurate_id' => $message->product_accurate_id,
                'unit_id' => $productData['unit_id'] ?? ($hasMsgSnCol ? $message->product_serial_number_id : null),
                'attachment_url' => !empty($attachmentUrls) ? $attachmentUrls[0]['url'] : null,
                'attachments' => $attachmentUrls,
                'metadata' => $sanitizedMetadata,
                'created_at' => $message->created_at?->toIso8601String(),
            ]
        ], 201);
    }

    /**
     * Menandai pesan yang diterima sebagai sudah dibaca.
     */
    public function markAsRead(Request $request, int $conversationId): JsonResponse
    {
        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json(['success' => false, 'message' => 'Percakapan tidak ditemukan.'], 404);
        }

        $this->authorizeConversationAccess($request, $conversation);

        $user = $this->resolveUser($request);
        $targetSenderTypes = $user ? ['cs', 'system'] : ['cs', 'system'];

        $updatedCount = Message::where('conversation_id', $conversationId)
            ->whereNull('read_at')
            ->whereIn('sender_type', $targetSenderTypes)
            ->update(['read_at' => now()]);

        if ($updatedCount > 0) {
            try {
                $readerType = ($user && $user->hasRole(['admin', 'superadmin', 'cs', 'manager', 'kasir_sju'])) ? 'cs' : 'customer';
                broadcast(new \App\Events\MessageRead($conversationId, $readerType))->toOthers();
            } catch (\Throwable $e) {
                // fallback silently
            }
        }

        return response()->json([
            'success' => true,
            'message' => "{$updatedCount} pesan telah ditandai dibaca.",
        ]);
    }

    /**
     * Memverifikasi hak akses pengguna / guest ke sesi percakapan.
     */
    protected function authorizeConversationAccess(Request $request, Conversation $conversation): void
    {
        $user = $this->resolveUser($request);

        if ($user) {
            if ((int) $user->id === (int) $conversation->user_id) {
                return;
            }
            if ($user->hasRole(['admin', 'superadmin', 'cs', 'manager', 'kasir_sju'])) {
                return;
            }
        }

        $guestToken = trim((string) ($request->header('X-Guest-Token') ?: $request->input('guest_token') ?: ''));
        // Guest token HANYA berlaku jika percakapan belum dimiliki user login (user_id === null) & panjang >= 24
        if (
            $conversation->user_id === null
            && strlen($guestToken) >= 24
            && $conversation->guest_token
            && hash_equals((string) $conversation->guest_token, $guestToken)
        ) {
            // Jika user login membuka sesi guest miliknya yang belum ber-user_id, klaim percakapan ini
            if ($user) {
                $conversation->update(['user_id' => $user->id]);
            }
            return;
        }

        abort(403, 'Akses ke percakapan ini ditolak.');
    }

    /**
     * Perbarui kontak WhatsApp / nama tamu di tengah percakapan (In-Chat WA Opt-In).
     */
    public function updateContact(Request $request, int $conversationId): JsonResponse
    {
        $conversation = Conversation::find($conversationId);
        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        $this->authorizeConversationAccess($request, $conversation);

        $request->validate([
            'guest_phone' => 'required|string|min:8|max:25',
            'guest_name' => 'nullable|string|max:100',
        ]);

        $cleanPhone = preg_replace('/[^0-9+]/', '', (string) $request->input('guest_phone'));
        if (strlen($cleanPhone) < 8) {
            return response()->json([
                'success' => false,
                'message' => 'Format nomor WhatsApp tidak valid.',
            ], 422);
        }

        $updates = ['guest_phone' => $cleanPhone];
        if ($request->filled('guest_name')) {
            $cleanName = InputSanitizer::cleanPlainText((string) $request->input('guest_name'), 100);
            if ($cleanName !== '') {
                $updates['guest_name'] = $cleanName;
            }
        }

        $conversation->update($updates);

        if ($fpKey = $this->buildEmptySessionFingerprintKey($request)) {
            Cache::forget($fpKey);
        }

        try {
            app(\App\Services\CrmPipelineService::class)->syncLeadFromConversation($conversation);
        } catch (\Throwable $e) {
            // Ignore pipeline sync failure
        }

        return response()->json([
            'success' => true,
            'message' => 'Nomor WhatsApp berhasil disimpan.',
            'data' => [
                'conversation_id' => $conversation->id,
                'guest_phone' => $conversation->guest_phone,
                'guest_name' => $conversation->guest_name,
            ],
        ]);
    }

    /**
     * Pratinjau link WhatsApp & ringkasan chat terakhir (read-only, tanpa menambah pesan di ruang chat).
     */
    public function previewWhatsappHandoff(
        Request $request,
        int $conversationId,
        CsChatWhatsAppHandoffService $handoffService
    ): JsonResponse {
        $conversation = Conversation::find($conversationId);
        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        $this->authorizeConversationAccess($request, $conversation);

        $validated = $request->validate([
            'warehouse_id' => 'nullable|integer',
            'branch' => 'nullable|string|max:100',
        ]);

        $payload = $handoffService->buildHandoffPayload($conversation, [
            'warehouse_id' => $validated['warehouse_id'] ?? null,
            'branch' => $validated['branch'] ?? null,
            'source' => 'customer',
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                ...$payload,
                'available_branches' => $handoffService->getAvailableBranchContacts($conversation),
            ],
        ]);
    }

    /**
     * Buat tautan click-to-chat WhatsApp berisi ringkasan chat terakhir & catat jejak di CRM.
     */
    public function createWhatsappHandoff(
        Request $request,
        int $conversationId,
        CsChatWhatsAppHandoffService $handoffService
    ): JsonResponse {
        $conversation = Conversation::find($conversationId);
        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Percakapan tidak ditemukan.',
            ], 404);
        }

        $this->authorizeConversationAccess($request, $conversation);

        $validated = $request->validate([
            'warehouse_id' => 'nullable|integer',
            'branch' => 'nullable|string|max:100',
            'product_name' => 'nullable|string|max:200',
            'notes' => 'nullable|string|max:300',
            'record_message' => 'nullable|boolean',
        ]);

        $payload = $handoffService->buildHandoffPayload($conversation, [
            'warehouse_id' => $validated['warehouse_id'] ?? null,
            'branch' => $validated['branch'] ?? null,
            'product_name' => $validated['product_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'source' => 'customer',
        ]);

        $recordedMessage = null;
        if ($request->boolean('record_message', true)) {
            $recordedMessage = $handoffService->recordCustomerOrAiHandoff($conversation, $payload, 'customer');
        }

        return response()->json([
            'success' => true,
            'message' => 'Ringkasan chat siap dilanjutkan ke WhatsApp.',
            'data' => [
                ...$payload,
                'recorded_message_id' => $recordedMessage?->id,
            ],
        ]);
    }

    /**
     * Endpoint Publik: Status Online/Offline CS sesuai Jam Operasional di Pengaturan CRM.
     */
    public function publicStatus(): JsonResponse
    {
        $status = \App\Services\CrmAnalyticsService::getOperationalHoursStatus();

        return response()->json([
            'success' => true,
            'data' => [
                'enabled' => $status['enabled'],
                'is_online' => $status['is_online'],
                'open_time' => $status['open_time'],
                'close_time' => $status['close_time'],
                'timezone_label' => $status['timezone_label'],
                'hours_label' => $status['hours_label'],
                'status_text' => $status['status_text'],
            ],
        ]);
    }

    /**
     * Kirim pesan sambutan otomatis (Auto-Greeting Bot) untuk sesi obrolan baru.
     * Jika di luar jam operasional dan away auto-reply aktif, gunakan pesan luar jam kerja agar tidak kontradiktif.
     */
    protected function sendAutoGreeting(Conversation $conversation): void
    {
        try {
            if ($conversation->messages()->count() === 0) {
                $op = \App\Services\CrmAnalyticsService::getOperationalHoursStatus();
                if ($op['enabled'] && !$op['is_online'] && $op['away_autoreply_enabled']) {
                    Message::create([
                        'conversation_id' => $conversation->id,
                        'user_id' => null,
                        'sender_type' => 'cs',
                        'message' => $op['away_autoreply_message'],
                    ]);
                    return;
                }

                $settingService = app(\App\Services\SettingService::class);
                $isEnabled = filter_var($settingService->get('ecommerce_chat_autogreeting_enabled', true), FILTER_VALIDATE_BOOLEAN);

                if ($isEnabled) {
                    $defaultGreeting = "Halo! Selamat datang di Syihab Store 👋\nTim Customer Service kami telah menerima sesi obrolan Anda dan siap membantu. Silakan sampaikan pertanyaan Anda ya kak! (Jam operasional toko: {$op['hours_label']})";
                    $greetingText = (string) $settingService->get('ecommerce_chat_autogreeting_message', $defaultGreeting);
                    $greetingText = (string) preg_replace('/\bTokopon(?:\s+(?:Gadget|Store))?\b/iu', 'Syihab Store', $greetingText);
                    $greetingText = (string) preg_replace('/\bSyihab\s*(?:&|\/|dan)\s*GSK(?:\s+(?:Store|Second))?\b/iu', 'Syihab Store', $greetingText);
                    $greetingText = str_replace('Selamat Syihab Store', 'Selamat datang di Syihab Store', $greetingText);

                    Message::create([
                        'conversation_id' => $conversation->id,
                        'user_id' => null,
                        'sender_type' => 'cs',
                        'message' => $greetingText,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Gagal mengirim auto-greeting chat: " . $e->getMessage());
        }
    }

    /**
     * Kirim Away Auto-Reply jika pelanggan mengirim pesan di luar jam operasional CS.
     * Anti-spam: hanya mengirim jika belum ada pesan bot (sender_type=cs, user_id=null) dalam 3 jam terakhir.
     */
    protected function maybeSendAwayAutoReply(Conversation $conversation): void
    {
        try {
            $op = \App\Services\CrmAnalyticsService::getOperationalHoursStatus();
            if (!$op['enabled'] || $op['is_online'] || !$op['away_autoreply_enabled']) {
                return;
            }

            $recentBotMsg = Message::where('conversation_id', $conversation->id)
                ->where('sender_type', 'cs')
                ->whereNull('user_id')
                ->where('created_at', '>=', now()->subHours(3))
                ->exists();

            if ($recentBotMsg) {
                return;
            }

            $awayMsg = Message::create([
                'conversation_id' => $conversation->id,
                'user_id' => null,
                'sender_type' => 'cs',
                'message' => $op['away_autoreply_message'],
            ]);

            try {
                broadcast(new \App\Events\MessageSent(
                    user: 'Auto-Reply CS',
                    message: $awayMsg->message,
                    time: now()->format('H:i'),
                    userId: 0,
                    conversationId: $conversation->id,
                    senderType: 'cs',
                    id: (int) $awayMsg->id
                ))->toOthers();
            } catch (\Throwable $e) {
                // broadcast optional
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Gagal mengirim away auto-reply: " . $e->getMessage());
        }
    }

    /**
     * Autentikasi channel broadcasting Pusher / Reverb untuk Mobile Client (Sanctum & Guest).
     */
    public function broadcastAuth(Request $request)
    {
        $request->validate([
            'channel_name' => 'required|string',
            'socket_id' => 'required|string',
        ]);

        $channelName = (string) $request->input('channel_name');
        $socketId = (string) $request->input('socket_id');

        if (str_starts_with($channelName, 'private-conversation.')) {
            $conversationId = (int) str_replace('private-conversation.', '', $channelName);
            $conversation = Conversation::find($conversationId);

            if (!$conversation) {
                return response()->json(['message' => 'Percakapan tidak ditemukan.'], 404);
            }

            $user = $this->resolveUser($request);
            $isAuthorized = false;

            if ($user) {
                if ((int) $user->id === (int) $conversation->user_id
                    || $user->hasRole(['admin', 'superadmin', 'cs', 'manager', 'kasir_sju'])
                    || $user->can('access-cs-chat')) {
                    $isAuthorized = true;
                }
            }

            // Fallback: Cek jika guest_token cocok (HANYA jika percakapan belum dimiliki user login)
            if (!$isAuthorized && $conversation->user_id === null) {
                $guestToken = trim((string) ($request->header('X-Guest-Token') ?: $request->input('guest_token') ?: ''));
                if (strlen($guestToken) >= 24 && $conversation->guest_token && hash_equals((string) $conversation->guest_token, $guestToken)) {
                    $isAuthorized = true;
                    // Auto-claim jika user sudah login
                    if ($user) {
                        $conversation->update(['user_id' => $user->id]);
                    }
                }
            }

            if (!$isAuthorized) {
                return response()->json(['message' => 'Akses ke channel percakapan ditolak.'], 403);
            }

            try {
                $pusher = \Illuminate\Support\Facades\Broadcast::driver()->getPusher();
                $authResponse = $pusher->authorizeChannel($channelName, $socketId);

                return response($authResponse, 200, ['Content-Type' => 'application/json']);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Broadcasting auth error: " . $e->getMessage());
                return response()->json(['message' => 'Gagal membuat tanda tangan autentikasi channel.'], 500);
            }
        }

        return response()->json(['message' => 'Channel tidak didukung.'], 403);
    }
}
