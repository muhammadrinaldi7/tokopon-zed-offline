<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProductAccurate;
use App\Support\InputSanitizer;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    /**
     * Resolves authenticated user reliably for mobile API (Sanctum Bearer token) and web session.
     */
    protected function resolveUser(Request $request)
    {
        return $request->user('sanctum') ?? auth('sanctum')->user() ?? $request->user();
    }

    /**
     * Auto-deteksi Unit Usaha (BU) secara cerdas hanya jika ada konteks produk yang ditag.
     * Chat umum tanpa konteks produk dibiarkan NULL ('Umum') agar tidak salah kamar.
     */
    protected function resolveBusinessUnitIdFromProduct(?int $productAccurateId): ?int
    {
        if (!$productAccurateId) {
            return null;
        }

        $product = ProductAccurate::select('id', 'name', 'categoryName', 'is_second')->find($productAccurateId);
        if (!$product) {
            return null;
        }

        $isSecond = (bool) ($product->is_second ?? false)
            || str_contains(strtoupper((string) ($product->categoryName ?? '')), 'SECOND')
            || str_contains(strtoupper((string) ($product->name ?? '')), 'SECOND')
            || str_contains(strtoupper((string) ($product->name ?? '')), '2ND');

        if ($isSecond) {
            return \App\Models\BusinessUnit::where('is_active', true)
                ->where(function ($q) {
                    $q->where('mobile_category', 'SECOND')
                        ->orWhereRaw("LOWER(COALESCE(code, '')) IN ('second', 'gsk')")
                        ->orWhere('name', 'like', '%Second%')
                        ->orWhere('name', 'like', '%GSK%');
                })
                ->value('id');
        }

        return \App\Models\BusinessUnit::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('mobile_category')
                    ->orWhere('mobile_category', '!=', 'SECOND');
            })
            ->orderBy('id')
            ->value('id');
    }

    /**
     * Helper untuk memformat objek produk konsisten untuk mobile app dan kartu chat Shopee-style.
     */
    protected function formatProduct(?ProductAccurate $product): ?array
    {
        if (!$product) {
            return null;
        }

        $imageUrl = null;
        if ($product->product && $product->product->hasMedia('cover')) {
            $imageUrl = $product->product->getFirstMediaUrl('cover');
        } elseif ($product->productVariants && $product->productVariants->isNotEmpty()) {
            $firstVariant = $product->productVariants->first();
            if ($firstVariant && $firstVariant->hasMedia('variant_image')) {
                $imageUrl = $firstVariant->getFirstMediaUrl('variant_image');
            }
        }

        if (!$imageUrl) {
            $imageUrl = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80';
        }

        return [
            'id' => $product->id,
            'accurate_id' => $product->id,
            'item_no' => $product->item_no,
            'name' => $product->name,
            'brand' => $product->brandName ?? 'Gadget',
            'category' => $product->categoryName ?? 'Gadget',
            'price' => (float) $product->base_price,
            'formatted_price' => 'Rp ' . number_format($product->base_price, 0, ',', '.'),
            'thumbnail' => $imageUrl,
            'image_url' => $imageUrl,
            'total_stock' => (int) ($product->warehouseStocks?->sum('stock') ?? 0),
            'is_second' => (bool) ($product->is_second ?? false),
        ];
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
        $productAccurateId = $request->input('product_accurate_id') ?: $request->input('product_id');
        $businessUnitId = $request->input('business_unit_id')
            ?: $this->resolveBusinessUnitIdFromProduct($productAccurateId ? (int) $productAccurateId : null);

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

        // 1. Skenario Customer Login
        if ($user) {
            if (!empty($pushToken) && $user->push_token !== $pushToken) {
                $user->update(['push_token' => $pushToken]);
            }

            // Jika user sebelumnya memiliki sesi guest yang masih open, otomatis klaim percakapan tersebut
            if ($guestToken) {
                $guestConversation = Conversation::where('guest_token', $guestToken)
                    ->whereNull('user_id')
                    ->where('status', 'open')
                    ->latest()
                    ->first();

                if ($guestConversation) {
                    $guestConversation->update(['user_id' => $user->id]);
                    $conversation = $guestConversation;
                }
            }

            if (!$conversation) {
                $conversation = Conversation::where('user_id', $user->id)
                    ->where('status', 'open')
                    ->latest()
                    ->first();
            }

            if (!$conversation) {
                $conversation = Conversation::create(array_merge([
                    'user_id' => $user->id,
                    'guest_token' => $guestToken,
                    'business_unit_id' => $businessUnitId,
                    'product_accurate_id' => $productAccurateId,
                    'push_token' => $pushToken,
                    'status' => 'open',
                ], $attributionData));
                $this->sendAutoGreeting($conversation);
            } else {
                $updateData = [];
                // Update konteks produk jika ada pertanyaan tentang produk baru
                if ($productAccurateId && $conversation->product_accurate_id != $productAccurateId) {
                    $updateData['product_accurate_id'] = $productAccurateId;
                }
                if ($businessUnitId && $conversation->business_unit_id != $businessUnitId) {
                    $updateData['business_unit_id'] = $businessUnitId;
                }
                if (!empty($pushToken) && $conversation->push_token !== $pushToken) {
                    $updateData['push_token'] = $pushToken;
                }
                foreach ($attributionData as $k => $v) {
                    if (empty($conversation->{$k})) {
                        $updateData[$k] = $v;
                    }
                }
                if (!empty($updateData)) {
                    $conversation->update($updateData);
                }
            }
        } 
        // 2. Skenario Guest Chat (Tanpa Login)
        else {
            if ($guestToken) {
                // Guest HANYA boleh mengakses sesi guest yang belum diklaim oleh user login (whereNull user_id)
                $conversation = Conversation::where('guest_token', $guestToken)
                    ->whereNull('user_id')
                    ->first();
            }

            // Pengaman deduplikasi: jika guest_token kosong/baru tetapi perangkat mengirim push_token yang sama
            // dan masih memiliki sesi guest open dalam 24 jam terakhir, reuse percakapan tersebut
            if (!$conversation && !empty($pushToken)) {
                $conversation = Conversation::where('push_token', $pushToken)
                    ->whereNull('user_id')
                    ->where('status', 'open')
                    ->where('created_at', '>=', now()->subDay())
                    ->latest()
                    ->first();
            }

            if (!$conversation) {
                // Selalu generate token kriptografis acak di server (jangan pernah terima token buatan klien yang belum terdaftar)
                $serverGuestToken = 'guest_' . bin2hex(random_bytes(24));
                $conversation = Conversation::create(array_merge([
                    'guest_token' => $serverGuestToken,
                    'guest_name' => $guestName ?: 'Tamu Mobile',
                    'guest_phone' => $guestPhone,
                    'push_token' => $pushToken,
                    'business_unit_id' => $businessUnitId,
                    'product_accurate_id' => $productAccurateId,
                    'status' => 'open',
                ], $attributionData));
                $this->sendAutoGreeting($conversation);
            } else {
                $updateData = [];
                if ($guestName && $conversation->guest_name !== $guestName) $updateData['guest_name'] = $guestName;
                if ($guestPhone && $conversation->guest_phone !== $guestPhone) $updateData['guest_phone'] = $guestPhone;
                if (!empty($pushToken) && $conversation->push_token !== $pushToken) $updateData['push_token'] = $pushToken;
                if ($productAccurateId) $updateData['product_accurate_id'] = $productAccurateId;
                if ($businessUnitId && $conversation->business_unit_id != $businessUnitId) $updateData['business_unit_id'] = $businessUnitId;
                foreach ($attributionData as $k => $v) {
                    if (empty($conversation->{$k})) {
                        $updateData[$k] = $v;
                    }
                }
                if (!empty($updateData)) {
                    $conversation->update($updateData);
                }
            }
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

        // Informasi konteks produk jika ada
        $productInfo = null;
        if ($conversation->product_accurate_id) {
            $product = ProductAccurate::with(['product', 'productVariants'])->find($conversation->product_accurate_id);
            $productInfo = $this->formatProduct($product);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sesi chat berhasil diinisialisasi.',
            'data' => [
                'conversation_id' => $conversation->id,
                'guest_token' => $conversation->guest_token,
                'guest_name' => $conversation->guest_name,
                'status' => $conversation->status,
                'product_context' => $productInfo,
                'product' => $productInfo,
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

        $messages = Message::where('conversation_id', $conversationId)
            ->with(['media', 'productAccurate.product', 'productAccurate.productVariants'])
            ->latest()
            ->paginate($perPage);

        $data = $messages->getCollection()->map(function ($msg) {
            $attachmentUrls = [];
            foreach ($msg->getMedia('attachments') as $media) {
                $attachmentUrls[] = [
                    'id' => $media->id,
                    'file_name' => $media->file_name,
                    'url' => $media->getFullUrl(),
                    'mime_type' => $media->mime_type,
                    'size' => $media->size,
                    'is_image' => str_starts_with($media->mime_type ?? '', 'image/'),
                ];
            }

            $productData = $this->formatProduct($msg->productAccurate);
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
                'attachment_url' => $attachmentUrl,
                'attachments' => $attachmentUrls,
                'metadata' => $msg->metadata ?? null,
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

        $request->validate([
            'message' => 'nullable|string|max:2000',
            'product_accurate_id' => 'nullable',
            'product_id' => 'nullable',
            'attachment' => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|max:5120',
        ]);

        $productAccurateId = $request->input('product_accurate_id') ?: $request->input('product_id');

        $rawMessage = $request->input('message');
        $cleanMessage = InputSanitizer::cleanMessage($rawMessage, 2000);

        if ($cleanMessage === '' && !$request->hasFile('attachment') && !$productAccurateId) {
            return response()->json([
                'success' => false,
                'message' => 'Pesan teks, tag produk, atau lampiran wajib disertakan.',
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

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'user_id' => $user?->id,
            'sender_type' => $senderType,
            'product_accurate_id' => $productAccurateId,
            'message' => $cleanMessage,
        ]);

        // Auto-Label Unit Usaha (BU) dari konteks produk yang ditag pada pesan (tanpa memaksa jika chat umum)
        $resolvedMsgBuId = $request->input('business_unit_id')
            ?: $this->resolveBusinessUnitIdFromProduct($productAccurateId ? (int) $productAccurateId : null);
        if ($resolvedMsgBuId && $conversation->business_unit_id != $resolvedMsgBuId) {
            $conversation->update([
                'business_unit_id' => $resolvedMsgBuId,
                ...($productAccurateId ? ['product_accurate_id' => $productAccurateId] : []),
            ]);
            try {
                app(\App\Services\CrmPipelineService::class)->syncLeadFromConversation($conversation);
            } catch (\Throwable $e) {
                // Ignore sync failure
            }
        }

        // Auto-Spawn Peluang Baru (Multi-Closing) jika customer/guest chat lagi melewati Smart Cooldown dinamis
        if (in_array($senderType, ['customer', 'guest'], true)) {
            try {
                app(\App\Services\CrmPipelineService::class)->handleCustomerMessageForRepeatLead($conversation);
            } catch (\Throwable $e) {
                // Jangan ganggu pengiriman pesan chat
            }

            // Away Auto-Reply otomatis jika pelanggan chat di luar jam operasional CS (anti-spam: maks 1x per 3 jam)
            $this->maybeSendAwayAutoReply($conversation);
        }

        // Simpan lampiran file jika diunggah
        if ($request->hasFile('attachment')) {
            $message->addMedia($request->file('attachment'))->toMediaCollection('attachments');
            $message->refresh();
        }

        // Kumpulkan URL lampiran
        $attachmentUrls = [];
        foreach ($message->getMedia('attachments') as $media) {
            $attachmentUrls[] = [
                'id' => $media->id,
                'file_name' => $media->file_name,
                'url' => $media->getFullUrl(),
                'mime_type' => $media->mime_type,
            ];
        }

        $productData = null;
        if ($message->product_accurate_id) {
            $product = ProductAccurate::with(['product', 'productVariants'])->find($message->product_accurate_id);
            $productData = $this->formatProduct($product);
        }

        // Jika pengirim adalah CS/Admin, kirimkan push notification ke HP pelanggan
        if ($senderType === 'cs') {
            $conversation->loadMissing('user');
            $recipientPushToken = $conversation->user?->push_token ?: $conversation->push_token;

            if (!empty($recipientPushToken)) {
                try {
                    \App\Jobs\SendExpoPushNotificationJob::dispatch(
                        $recipientPushToken,
                        $user?->name ?: 'Admin CS Tokopon',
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

        // Broadcast event realtime untuk CRM CS dashboard / websocket listener (beserta kartu produk & lampiran)
        try {
            $senderDisplayName = $user?->name ?: ($conversation->guest_name ?: 'Tamu');
            $broadcastProduct = $productData ? [
                'id' => $productData['id'] ?? $message->product_accurate_id,
                'name' => $productData['name'] ?? '',
                'brand' => $productData['brand'] ?? '',
                'price' => $productData['formatted_price'] ?? ('Rp ' . number_format((float) ($productData['price'] ?? 0), 0, ',', '.')),
                'formatted_price' => $productData['formatted_price'] ?? ('Rp ' . number_format((float) ($productData['price'] ?? 0), 0, ',', '.')),
                'thumbnail' => $productData['thumbnail'] ?? $productData['image_url'] ?? '',
                'image_url' => $productData['image_url'] ?? $productData['thumbnail'] ?? '',
            ] : null;

            $broadcastAttachments = array_map(function ($att) {
                $mime = (string) ($att['mime_type'] ?? '');
                return [
                    'id' => $att['id'] ?? null,
                    'url' => $att['url'] ?? '',
                    'fileName' => $att['file_name'] ?? 'Lampiran',
                    'file_name' => $att['file_name'] ?? 'Lampiran',
                    'mime_type' => $mime,
                    'isImage' => str_starts_with($mime, 'image/'),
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
                attachments: $broadcastAttachments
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
                'attachment_url' => !empty($attachmentUrls) ? $attachmentUrls[0]['url'] : null,
                'attachments' => $attachmentUrls,
                'metadata' => $message->metadata ?? null,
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
                    $defaultGreeting = "Halo! Selamat datang di Tokopon Gadget 👋\nTim Customer Service kami telah menerima sesi obrolan Anda dan siap membantu. Silakan sampaikan pertanyaan Anda ya kak! (Jam operasional toko: {$op['hours_label']})";
                    $greetingText = (string) $settingService->get('ecommerce_chat_autogreeting_message', $defaultGreeting);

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
