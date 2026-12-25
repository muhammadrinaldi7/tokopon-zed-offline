<?php

namespace App\Http\Controllers\Crm;

use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Jobs\SendExpoPushNotificationJob;
use App\Models\BusinessUnit;
use App\Models\ChatQuickReply;
use App\Models\Conversation;
use App\Models\ConversationAssignmentLog;
use App\Models\CrmLead;
use App\Models\CrmLeadActivity;
use App\Models\CrmPipelineStage;
use App\Models\EcommerceCoupon;
use App\Models\Message;
use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\ChatProductService;
use App\Services\CrmPipelineService;
use App\Services\CsChatAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CsChatController extends Controller
{
    protected ChatProductService $chatProductService;

    public function __construct(ChatProductService $chatProductService)
    {
        $this->chatProductService = $chatProductService;
    }

    /**
     * Tampilan utama Live Chat CS & CRM (Inertia React)
     */
    public function index(Request $request): Response
    {
        $filterTab = (string) ($request->input('tab') ?: 'all');
        $filterBu = $request->input('bu', null);
        $filterStage = $request->input('stage', null);
        $search = (string) ($request->input('search') ?? '');
        $activeId = $request->input('active', null);

        $conversations = $this->queryConversations($filterTab, $filterBu, $search, $filterStage);

        // Ringkasan hitungan antrean cepat untuk segmented tabs sidebar
        $queueCounts = [
            'all' => Conversation::count(),
            'my_chats' => Conversation::where('assigned_to_user_id', Auth::id())->count(),
            'unassigned' => Conversation::whereNull('assigned_to_user_id')->where('status', 'open')->count(),
        ];

        // Jika tidak ada chat aktif yang dipilih, pilih chat teratas
        if (!$activeId && !empty($conversations)) {
            $activeId = $conversations[0]['id'];
        }

        $activeConv = null;
        $activeMessages = [];
        $customerCrm = null;

        if ($activeId) {
            $convRelations = [
                'user.profile',
                'user.loyaltyAccount',
                'user.addresses',
                'productAccurate.businessUnit',
                'productAccurate.media',
                'productAccurate.product.media',
                'productAccurate.productVariants.media',
                'productAccurate.secondProductVariants.media',
                'productAccurate.warehouseStocks',
                'closedBy',
                'assignedTo',
                'businessUnit',
                'lead.stage',
                'leads.stage',
                'leads.wonBy:id,name',
                'leads.assignedTo:id,name',
                'leads.order:id,order_number,accurate_invoice_no',
                'leads.productAccurate:id,name',
            ];
            if ($this->chatProductService->hasConversationSerialColumn()) {
                $convRelations[] = 'productSerialNumber.warehouse';
                $convRelations[] = 'productSerialNumber.businessUnit';
            }
            $activeConvModel = Conversation::with($convRelations)->find($activeId);

            if ($activeConvModel) {
                // Tandai pesan belum terbaca sebagai dibaca
                $updated = Message::where('conversation_id', $activeId)
                    ->whereNull('read_at')
                    ->whereIn('sender_type', ['customer', 'guest'])
                    ->update(['read_at' => now()]);

                if ($updated > 0) {
                    try {
                        broadcast(new MessageRead($activeId, 'cs'))->toOthers();
                    } catch (\Throwable $e) {}
                }

                $activeConv = $this->formatConversationDetail($activeConvModel);
                $activeMessages = $this->loadConversationMessages($activeId, $activeConvModel->guest_name ?: 'Tamu');
                $customerCrm = $this->loadCustomerCrmData($activeConvModel);
            }
        }

        // Ambil kupon voucher aktif publik untuk quick voucher drawer (jangan tampilkan CSDEAL privat agen lain)
        $activeCouponsQuery = EcommerceCoupon::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', now());
            });
        if (Schema::hasColumn('ecommerce_coupons', 'is_public')) {
            $activeCouponsQuery->where('is_public', true);
        }
        $activeCoupons = $activeCouponsQuery
            ->latest()
            ->take(8)
            ->get(['id', 'code', 'title', 'type', 'discount_value', 'min_purchase_amount'])
            ->map(function ($c) {
                $isPercent = str_contains($c->type ?? '', 'PERCENT');
                return [
                    'id' => $c->id,
                    'code' => $c->code,
                    'title' => $c->title,
                    'type' => $c->type,
                    'discount_type' => $isPercent ? 'PERCENTAGE' : 'FIXED',
                    'discount_amount' => (float) $c->discount_value,
                    'min_order_amount' => (float) $c->min_purchase_amount,
                ];
            });

        $pipelineStages = [];
        if (Schema::hasTable('crm_pipeline_stages')) {
            app(CrmPipelineService::class)->ensureDefaultStagesExist();
            $pipelineStages = CrmPipelineStage::where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'slug' => $s->slug,
                    'color' => $s->color,
                    'stageType' => $s->stage_type,
                ])
                ->values()
                ->all();
        }

        $quickReplies = [];
        $canManageQuickReplies = false;
        if (Schema::hasTable('chat_quick_replies')) {
            ChatQuickReply::ensurePermissionExist();
            ChatQuickReply::ensureDefaultsExist();
            $canManageQuickReplies = ChatQuickReply::userCanManage(Auth::user());
            $quickReplies = ChatQuickReply::with('businessUnit:id,name')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (ChatQuickReply $qr) => $qr->toFrontendArray())
                ->values()
                ->all();
        }

        \App\Support\CrmPermissionRegistrar::ensureSynced();

        Conversation::ensureClearPermissionExist();
        $canClearChat = Conversation::userCanClear(Auth::user());
        $canCreateQuickVoucher = Auth::user() && (Auth::user()->hasAnyRole(['superadmin', 'admin']) || Auth::user()->can('create-cs-quick-voucher'));
        $canUseAi = (bool) (Auth::user()?->can('use-cs-chat-ai'));
        $aiFullCfg = app(CsChatAiService::class)->getConfig();
        $waFollowUpConfig = app(\App\Services\CrmWaFollowUpService::class)->getConfig();
        $chatMediaConfig = app(\App\Services\ChatMediaConfigService::class)->getConfig();

        return Inertia::render('CsChat/Index', [
            'conversations' => $conversations,
            'activeConversation' => $activeConv,
            'messages' => $activeMessages,
            'customerCrm' => $customerCrm,
            'activeCoupons' => $activeCoupons,
            'pipelineStages' => $pipelineStages,
            'lostReasons' => CrmLead::LOST_REASONS,
            'queueCounts' => $queueCounts,
            'canManageQuickReplies' => $canManageQuickReplies,
            'canClearChat' => $canClearChat,
            'canCreateQuickVoucher' => $canCreateQuickVoucher,
            'canUseAi' => $canUseAi,
            'waFollowUpConfig' => $waFollowUpConfig,
            'chatMediaConfig' => $chatMediaConfig,
            'quickReplyCategories' => ChatQuickReply::DEFAULT_CATEGORIES,
            'csAgents' => $this->loadCsAgents(),
            'aiCsConfig' => [
                'enabled' => (bool) $aiFullCfg['enabled'],
                'mode' => $aiFullCfg['mode'],
                'bot_name' => $aiFullCfg['bot_name'],
                'has_api_key' => (bool) $aiFullCfg['has_api_key'],
                'hide_stock_quantity' => (bool) $aiFullCfg['hide_stock_quantity'],
            ],
            'filters' => [
                'tab' => $filterTab,
                'bu' => $filterBu,
                'stage' => $filterStage,
                'search' => $search,
                'active' => $activeId,
            ],
            'quickReplies' => $quickReplies,
        ]);
    }

    /**
     * Query percakapan dengan optimasi performa dan multi-varian nomor HP
     */
    protected function queryConversations(?string $filterTab = 'all', ?string $filterBu = null, ?string $search = '', $filterStage = null): array
    {
        $filterTab = $filterTab ?: 'all';
        $search = (string) ($search ?? '');

        $hasConvSnCol = $this->chatProductService->hasConversationSerialColumn();
        $convRelations = [
            'user.profile',
            'user.loyaltyAccount',
            'latestMessage.user',
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
            'productAccurate.warehouseStocks',
            'closedBy',
            'businessUnit',
            'assignedTo',
            'lead.stage',
        ];
        if ($hasConvSnCol) {
            $convRelations[] = 'productSerialNumber.warehouse';
            $convRelations[] = 'productSerialNumber.businessUnit';
        }

        $query = Conversation::with($convRelations)
        ->withCount([
            'messages as unread_count' => function ($q) {
                $q->whereNull('read_at')->whereIn('sender_type', ['customer', 'guest']);
            }
        ])
        ->orderByDesc('updated_at');

        // Filter tab
        if ($filterTab === 'my_chats') {
            $query->where('assigned_to_user_id', Auth::id());
        } elseif ($filterTab === 'unassigned') {
            $query->whereNull('assigned_to_user_id')->where('status', 'open');
        } elseif ($filterTab === 'open') {
            $query->where('status', 'open')->where('closing_status', 'none');
        } elseif ($filterTab === 'deal') {
            $query->where('closing_status', 'deal');
        } elseif ($filterTab === 'follow_up') {
            $query->where('closing_status', 'follow_up');
        } elseif ($filterTab === 'lost') {
            $query->where('closing_status', 'lost');
        }

        // Filter Business Unit (mendukung 'unassigned' untuk chat Umum yang belum punya label BU)
        if ($filterBu === 'unassigned') {
            $query->whereNull('business_unit_id');
        } elseif (!empty($filterBu)) {
            $query->where('business_unit_id', $filterBu);
        }

        // Filter Tahap Pipeline (stage_id)
        if (!empty($filterStage)) {
            $query->whereHas('lead', function ($lq) use ($filterStage) {
                $lq->where('stage_id', (int) $filterStage);
            });
        }

        // Pencarian multi-varian nomor HP & Nama
        if (!empty(trim($search))) {
            $s = trim($search);
            $digits = preg_replace('/[^0-9]/', '', $s);

            $phonePatterns = [];
            if (!empty($digits) && strlen($digits) >= 3) {
                $phonePatterns[] = $digits;
                if (str_starts_with($digits, '628')) {
                    $phonePatterns[] = '08' . substr($digits, 3);
                    $phonePatterns[] = substr($digits, 2);
                } elseif (str_starts_with($digits, '08')) {
                    $phonePatterns[] = '628' . substr($digits, 2);
                    $phonePatterns[] = substr($digits, 1);
                } elseif (str_starts_with($digits, '8')) {
                    $phonePatterns[] = '0' . $digits;
                    $phonePatterns[] = '62' . $digits;
                }
                $phonePatterns = array_values(array_unique($phonePatterns));
            }

            $query->where(function ($q) use ($s, $phonePatterns) {
                $q->where('conversations.guest_name', 'like', "%{$s}%");
                foreach ($phonePatterns as $pat) {
                    $q->orWhere('conversations.guest_phone', 'like', "%{$pat}%");
                }

                $q->orWhereHas('user', function ($uq) use ($s, $phonePatterns) {
                    $uq->where('name', 'like', "%{$s}%")
                       ->orWhere('email', 'like', "%{$s}%");

                    $uq->orWhereHas('profile', function ($pq) use ($s, $phonePatterns) {
                        $pq->where('full_name', 'like', "%{$s}%");
                        foreach ($phonePatterns as $pat) {
                            $pq->orWhere('phone_number', 'like', "%{$pat}%");
                        }
                    });

                    $uq->orWhereHas('loyaltyAccount', function ($lq) use ($s, $phonePatterns) {
                        $lq->where('customer_name', 'like', "%{$s}%");
                        foreach ($phonePatterns as $pat) {
                            $lq->orWhere('phone_number', 'like', "%{$pat}%");
                        }
                    });
                });

                $q->orWhereHas('productAccurate', function ($prq) use ($s) {
                    $prq->where('name', 'like', "%{$s}%")
                        ->orWhere('item_no', 'like', "%{$s}%");
                });
            });
        }

        $convModels = $query->take(60)->get();
        $convIds = $convModels->pluck('id')->all();
        $convPrecomputed = $this->chatProductService->buildPrecomputedContext(
            $convModels->pluck('productAccurate')->filter(),
            $hasConvSnCol ? $convModels->pluck('productSerialNumber')->filter() : collect()
        );

        // Hitung status menunggu balasan CS manusia secara batch (1 query, tanpa N+1 & abaikan bot auto-greeting/away)
        $waitingMap = [];
        if (!empty($convIds)) {
            $nonBotMsgs = Message::whereIn('conversation_id', $convIds)
                ->where(function ($q) {
                    $q->whereIn('sender_type', ['customer', 'guest'])
                      ->orWhere(function ($csQ) {
                          $csQ->where('sender_type', 'cs')->whereNotNull('user_id');
                      });
                })
                ->orderBy('conversation_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['conversation_id', 'sender_type', 'created_at']);

            // Ambil pesan non-bot terbaru & awal rangkaian pesan customer yang belum dibalas
            $grouped = $nonBotMsgs->groupBy('conversation_id');
            $nowTs = now();
            foreach ($grouped as $cid => $msgs) {
                $latest = $msgs->first();
                if ($latest && in_array($latest->sender_type, ['customer', 'guest'], true)) {
                    // Cari pesan customer pertama sejak balasan CS manusia terakhir (awal tunggu sesungguhnya)
                    $waitStart = $latest->created_at;
                    foreach ($msgs as $m) {
                        if (in_array($m->sender_type, ['customer', 'guest'], true)) {
                            $waitStart = $m->created_at;
                        } else {
                            break;
                        }
                    }
                    $waitingMap[(int) $cid] = [
                        'awaitingReply' => true,
                        'waitingSinceIso' => $waitStart?->toIso8601String(),
                        'waitingMinutes' => $waitStart ? (int) max(0, $waitStart->diffInMinutes($nowTs)) : 0,
                    ];
                }
            }
        }

        return $convModels->map(function ($conv) use ($waitingMap, $hasConvSnCol, $convPrecomputed) {
            $userName = $conv->user?->name ?? ($conv->guest_name ?: 'Tamu (Guest)');
            $phone = $conv->guest_phone ?: ($conv->user?->customer_phone ?? null);

            $lastSender = '';
            if ($conv->latestMessage) {
                if ($conv->latestMessage->user) {
                    $lastSender = $conv->latestMessage->user->name;
                } elseif ($conv->latestMessage->sender_type === 'guest') {
                    $lastSender = $conv->guest_name ?: 'Tamu';
                }
            }

            $loyalty = $conv->user?->loyaltyAccount;
            $waitInfo = $waitingMap[(int) $conv->id] ?? [
                'awaitingReply' => false,
                'waitingSinceIso' => null,
                'waitingMinutes' => 0,
            ];

            $convUnit = $hasConvSnCol ? $conv->productSerialNumber : null;
            $convProductSummary = $this->chatProductService->formatConversationProductSummary(
                $conv->productAccurate,
                $convUnit,
                $convPrecomputed
            );

            return [
                'id' => $conv->id,
                'userName' => $userName,
                'userInitial' => strtoupper(substr($userName, 0, 1)),
                'status' => $conv->status,
                'closingStatus' => $conv->closing_status ?: 'none',
                'closingAmount' => (float) ($conv->closing_amount ?? 0),
                'closedByName' => $conv->closedBy?->name,
                'businessUnitId' => $conv->business_unit_id,
                'businessUnitName' => $conv->businessUnit?->name,
                'isGuest' => is_null($conv->user_id),
                'guestPhone' => $phone,
                'loyaltyTier' => $loyalty?->tier ?? null,
                'loyaltyPoints' => (int) ($loyalty?->points_balance ?? 0),
                'assignedToName' => $conv->assignedTo?->name,
                'assignedToId' => $conv->assigned_to_user_id,
                'isAssignedToMe' => $conv->assigned_to_user_id === Auth::id(),
                'productName' => $convProductSummary['name'] ?? null,
                'productPrice' => $convProductSummary['price'] ?? null,
                'productImei' => $convProductSummary['imei'] ?? null,
                'lastMessage' => $conv->latestMessage?->message ?? 'Belum ada pesan',
                'lastTime' => $conv->latestMessage?->created_at?->format('H:i') ?? '',
                'lastSender' => $lastSender,
                'updatedAt' => $conv->updated_at?->diffForHumans() ?? '',
                'unreadCount' => (int) ($conv->unread_count ?? 0),
                'awaitingReply' => (bool) $waitInfo['awaitingReply'],
                'waitingSinceIso' => $waitInfo['waitingSinceIso'],
                'waitingMinutes' => (int) $waitInfo['waitingMinutes'],
                'leadId' => $conv->lead?->id,
                'stageId' => $conv->lead?->stage_id,
                'stageName' => $conv->lead?->stage?->name,
                'stageColor' => $conv->lead?->stage?->color,
                'stageType' => $conv->lead?->stage?->stage_type,
            ];
        })->toArray();
    }

    /**
     * Format detail chat yang sedang aktif
     */
    protected function formatConversationDetail(Conversation $conv): array
    {
        $userName = $conv->user?->name ?? ($conv->guest_name ?: 'Tamu (Guest)');
        $phone = $conv->guest_phone ?: ($conv->user?->customer_phone ?? null);

        // WhatsApp follow-up payload (Hybrid Mekari Qontak / WA Web)
        $waFollowUp = app(\App\Services\CrmWaFollowUpService::class)->buildFollowUpPayload(
            $phone,
            $userName,
            Auth::user()?->name,
            $conv->productAccurate?->name,
            $conv->qontak_room_id ?? null
        );
        $waUrl = $waFollowUp['waWebUrl'] ?? null;

        // Riwayat seluruh transaksi / kartu peluang pada percakapan ini (Multi-Closing)
        $allConvLeads = $conv->relationLoaded('leads')
            ? $conv->leads
            : (Schema::hasTable('crm_leads')
                ? $conv->leads()->with(['stage', 'wonBy:id,name', 'assignedTo:id,name', 'order:id,order_number,accurate_invoice_no', 'productAccurate:id,name'])->get()
                : collect());

        $wonLeads = $allConvLeads->filter(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_WON);
        $totalWonAmount = (float) $wonLeads->sum(fn ($l) => (float) ($l->won_amount ?? $l->estimated_value ?? 0));
        $dealHistory = $allConvLeads->map(fn ($l) => [
            'id' => $l->id,
            'stageName' => $l->stage?->name ?? 'New Lead',
            'stageColor' => $l->stage?->color ?? 'slate',
            'stageType' => $l->stage?->stage_type ?? 'open',
            'amount' => (float) ($l->stage?->stage_type === 'won' ? ($l->won_amount ?? $l->estimated_value ?? 0) : ($l->estimated_value ?? 0)),
            'formattedAmount' => 'Rp ' . number_format((float) ($l->stage?->stage_type === 'won' ? ($l->won_amount ?? $l->estimated_value ?? 0) : ($l->estimated_value ?? 0)), 0, ',', '.'),
            'wonByName' => $l->wonBy?->name ?? $l->assignedTo?->name ?? '-',
            'closedAt' => ($l->won_at ?? $l->lost_at ?? $l->created_at)?->format('d M Y, H:i'),
            'notes' => $l->notes,
            'lostReason' => $l->lost_reason,
            'interestType' => $l->interest_type,
            'orderId' => $l->order_id,
            'orderNumber' => $l->order?->order_number,
            'accurateInvoiceNo' => $l->order?->accurate_invoice_no,
            'productName' => $l->productAccurate?->name,
        ])->values()->all();

        $activeLead = $allConvLeads->first(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_OPEN)
            ?: $conv->lead;

        return [
            'id' => $conv->id,
            'userId' => $conv->user_id,
            'userName' => $userName,
            'userEmail' => $conv->user?->email,
            'userPhone' => $phone,
            'waUrl' => $waUrl,
            'waFollowUp' => $waFollowUp,
            'isGuest' => is_null($conv->user_id),
            'status' => $conv->status,
            'closingStatus' => $conv->closing_status ?: 'none',
            'closingAmount' => (float) ($conv->closing_amount ?? 0),
            'closingNotes' => $conv->closing_notes,
            'closedByName' => $conv->closedBy?->name,
            'closedAt' => $conv->closed_at?->format('d M Y, H:i'),
            'assignedToId' => $conv->assigned_to_user_id,
            'assignedToName' => $conv->assignedTo?->name,
            'assignedAt' => $conv->assigned_at?->format('d M Y, H:i'),
            'isAssignedToMe' => $conv->assigned_to_user_id === Auth::id(),
            'aiPaused' => (bool) ($conv->ai_paused ?? false),
            'aiPausedReason' => $conv->ai_paused_reason ?? null,
            'aiReplyCount' => (int) ($conv->ai_reply_count ?? 0),
            'assignmentHistory' => $this->loadAssignmentLogs($conv),
            'businessUnitId' => $conv->business_unit_id,
            'businessUnitName' => $conv->businessUnit?->name ?? 'Toko Retail',
            'leadId' => $activeLead?->id,
            'stageId' => $activeLead?->stage_id,
            'stageName' => $activeLead?->stage?->name,
            'stageColor' => $activeLead?->stage?->color,
            'stageType' => $activeLead?->stage?->stage_type,
            'leadTemperature' => $activeLead?->temperature,
            'leadInterestType' => $activeLead?->interest_type,
            'nextFollowUpAt' => $activeLead?->next_follow_up_at?->format('Y-m-d\TH:i'),
            'nextFollowUpLabel' => $activeLead?->next_follow_up_at?->format('d M Y, H:i'),
            'wonCount' => $wonLeads->count(),
            'totalWonAmount' => $totalWonAmount,
            'formattedTotalWonAmount' => 'Rp ' . number_format($totalWonAmount, 0, ',', '.'),
            'dealHistory' => $dealHistory,
            'attribution' => [
                'source' => $activeLead?->source ?: null,
                'utmSource' => $conv->utm_source ?: $activeLead?->utm_source,
                'utmMedium' => $conv->utm_medium ?: $activeLead?->utm_medium,
                'utmCampaign' => $conv->utm_campaign ?: $activeLead?->utm_campaign,
                'utmContent' => $conv->utm_content ?: $activeLead?->utm_content,
                'referrerUrl' => $conv->referrer_url ?: $activeLead?->referrer_url,
                'landingPage' => $conv->landing_page ?: $activeLead?->landing_page,
                'deviceType' => $conv->device_type ?: $activeLead?->device_type,
            ],
            'product' => (function () use ($conv) {
                $hasConvSn = $this->chatProductService->hasConversationSerialColumn();
                $convUnit = $hasConvSn ? $conv->productSerialNumber : null;
                $convMeta = null;

                if (!$convUnit) {
                    $latestTagged = Message::where('conversation_id', $conv->id)
                        ->where(function ($q) {
                            $q->whereNotNull('product_accurate_id');
                            if ($this->chatProductService->hasMessageSerialColumn()) {
                                $q->orWhereNotNull('product_serial_number_id');
                            }
                        })
                        ->latest('id')
                        ->first();
                    if ($latestTagged) {
                        $convMeta = $latestTagged->metadata ?? null;
                        if ($this->chatProductService->hasMessageSerialColumn() && $latestTagged->product_serial_number_id) {
                            $convUnit = ProductSerialNumber::with(ChatProductService::unitEagerRelations())
                                ->find($latestTagged->product_serial_number_id);
                        }
                    }
                }

                return $this->chatProductService->formatConversationProductSummary(
                    $conv->productAccurate,
                    $convUnit,
                    null,
                    $convMeta
                );
            })(),
        ];
    }

    /**
     * Format kartu produk secara konsisten untuk CRM CS (harga efektif web + IMEI penuh).
     */
    protected function formatMessageProduct(
        ?ProductAccurate $prod,
        ?ProductSerialNumber $unit = null,
        ?array $metadata = null,
        ?array $precomputed = null,
        string $audience = 'cs'
    ): ?array {
        return $this->chatProductService->formatProductPayload($prod, $unit, $metadata, $audience, $precomputed);
    }

    /**
     * Format lampiran pesan secara konsisten untuk frontend CRM ChatStream.
     */
    protected function formatMessageAttachments(Message $msg): array
    {
        $attachmentUrls = [];
        foreach ($msg->getValidAttachments() as $media) {
            $mime = (string) ($media->mime_type ?? '');
            $attachmentUrls[] = [
                'id' => $media->id,
                'name' => $media->file_name,
                'fileName' => $media->file_name,
                'file_name' => $media->file_name,
                'url' => $media->getFullUrl(),
                'mime' => $mime,
                'mimeType' => $mime,
                'mime_type' => $mime,
                'size' => (int) ($media->size ?? 0),
                'isImage' => str_starts_with($mime, 'image/'),
                'isVideo' => str_starts_with($mime, 'video/'),
                'is_video' => str_starts_with($mime, 'video/'),
            ];
        }

        return $attachmentUrls;
    }

    /**
     * Memuat riwayat pesan percakapan
     */
    protected function loadConversationMessages(int $conversationId, string $guestName): array
    {
        $hasMsgSnCol = $this->chatProductService->hasMessageSerialColumn();
        $relations = [
            'user',
            'media',
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
            'productAccurate.warehouseStocks',
        ];
        if ($hasMsgSnCol) {
            $relations[] = 'productSerialNumber.warehouse';
            $relations[] = 'productSerialNumber.businessUnit';
        }

        $dbMessages = Message::with($relations)
            ->where('conversation_id', $conversationId)
            ->latest('id')
            ->take(80)
            ->get()
            ->reverse()
            ->values();

        $msgProducts = $dbMessages->pluck('productAccurate')->filter();
        $msgUnits = $hasMsgSnCol ? $dbMessages->pluck('productSerialNumber')->filter() : collect();
        $precomputed = $this->chatProductService->buildPrecomputedContext($msgProducts, $msgUnits);

        return $dbMessages->map(function ($msg) use ($guestName, $hasMsgSnCol, $precomputed) {
            $isCs = $msg->sender_type === 'cs' || ($msg->user && $msg->user->hasRole('cs'));
            $isAi = (bool) data_get($msg->metadata, 'is_ai', false);
            $senderName = $isAi
                ? (string) data_get($msg->metadata, 'sender_label', 'Asisten AI')
                : ($msg->user?->name ?? ($isCs ? 'CS Support' : $guestName));
            $msgUnit = $hasMsgSnCol ? $msg->productSerialNumber : null;

            return [
                'id' => $msg->id,
                'user' => $senderName,
                'text' => $msg->message,
                'time' => $msg->created_at?->format('H:i') ?? '',
                'createdAtIso' => $msg->created_at?->toIso8601String(),
                'timestampMs' => $msg->created_at ? ($msg->created_at->getTimestamp() * 1000) : 0,
                'userId' => $msg->user_id,
                'isCs' => $isCs,
                'isAi' => $isAi,
                'product' => $this->formatMessageProduct($msg->productAccurate, $msgUnit, $msg->metadata ?? null, $precomputed, 'cs'),
                'attachments' => $this->formatMessageAttachments($msg),
                'metadata' => $msg->metadata ?? null,
            ];
        })->toArray();
    }

    /**
     * Memuat wawasan lengkap Customer 360 CRM
     */
    protected function loadCustomerCrmData(Conversation $conv): array
    {
        $user = $conv->user;
        $profile = $user?->profile;
        $loyalty = $user?->loyaltyAccount;

        // Domisili atau alamat primer
        $address = $profile?->domisili;
        if (empty($address) && $user) {
            $primaryAddr = $user->addresses?->firstWhere('is_primary', true) ?? $user->addresses?->first();
            $address = $primaryAddr?->full_address ?: ($primaryAddr?->city ?? null);
        }

        // 5 Pesanan terakhir customer (untuk tampilan Customer 360 & penghubung nota closing)
        $recentOrders = [];
        if ($user) {
            $recentOrders = Order::where('user_id', $user->id)
                ->with(['items'])
                ->latest()
                ->take(5)
                ->get()
                ->map(function ($order) {
                    $numericTotal = (float) ($order->grand_total ?? $order->total_amount ?? 0);
                    return [
                        'id' => $order->id,
                        'orderNumber' => $order->order_number,
                        'accurateInvoiceNo' => $order->accurate_invoice_no ?? null,
                        'orderChannel' => $order->order_channel ?? null,
                        'date' => $order->created_at?->format('d M Y'),
                        'status' => $order->order_status ?? $order->status,
                        'paymentStatus' => $order->payment_status ?? $order->order_status,
                        'grandTotal' => 'Rp ' . number_format($numericTotal, 0, ',', '.'),
                        'numericGrandTotal' => $numericTotal,
                        'businessUnitId' => $order->business_unit_id ?? null,
                        'itemCount' => $order->items?->count() ?? 1,
                        'firstItemName' => $order->items?->first()?->product_name ?? 'Produk Gadget',
                    ];
                })
                ->toArray();
        }

        // Format birthDate secara aman (karena bisa string, null, atau Carbon)
        $birthDateFormatted = null;
        if (!empty($profile?->birth_date)) {
            try {
                $birthDateFormatted = $profile->birth_date instanceof \DateTimeInterface
                    ? $profile->birth_date->format('d M Y')
                    : \Carbon\Carbon::parse($profile->birth_date)->format('d M Y');
            } catch (\Throwable $e) {
                $birthDateFormatted = (string) $profile->birth_date;
            }
        }

        return [
            'hasAccount' => !is_null($user),
            'fullName' => $profile?->full_name ?: ($user?->name ?: $conv->guest_name),
            'phone' => $profile?->phone_number ?: ($loyalty?->phone_number ?: $conv->guest_phone),
            'email' => $user?->email,
            'address' => $address ?: 'Belum diisi',
            'domisili' => $profile?->domisili,
            'birthDate' => $birthDateFormatted,
            'gender' => $profile?->gender,
            'loyalty' => [
                'tier' => $loyalty?->tier ?? 'BRONZE',
                'pointsBalance' => (int) ($loyalty?->points_balance ?? 0),
                'lifetimePoints' => (int) ($loyalty?->lifetime_points ?? 0),
                'totalSpend' => (float) ($loyalty?->total_spend ?? 0),
                'formattedTotalSpend' => 'Rp ' . number_format($loyalty?->total_spend ?? 0, 0, ',', '.'),
            ],
            'recentOrders' => $recentOrders,
            'totalOrdersCount' => $user ? Order::where('user_id', $user->id)->count() : 0,
        ];
    }

    /**
     * Kirim pesan baru dari CS
     */
    public function sendMessage(Request $request, int $conversationId): JsonResponse
    {
        $mediaConfigService = app(\App\Services\ChatMediaConfigService::class);
        $request->validate(
            array_merge([
                'message' => 'nullable|string',
                'product_accurate_id' => 'nullable|exists:product_accurates,id',
                'unit_id' => 'nullable|exists:product_serial_numbers,id',
                'product_serial_number_id' => 'nullable|exists:product_serial_numbers,id',
            ], $mediaConfigService->buildAttachmentValidationRules($request, 'attachment')),
            $mediaConfigService->buildAttachmentValidationMessages('attachment')
        );

        $selection = $this->chatProductService->resolveSelectionFromInput(
            $request->only(['unit_id', 'product_serial_number_id', 'product_accurate_id'])
        );

        $hasText = !empty(trim((string) $request->input('message', '')));
        $hasProduct = $selection['matched'];
        $hasAttachment = $request->hasFile('attachment');

        if (!$hasText && !$hasProduct && !$hasAttachment) {
            return response()->json(['error' => 'Pesan tidak boleh kosong.'], 422);
        }

        $user = Auth::user();
        $hasMsgSnCol = $this->chatProductService->hasMessageSerialColumn();
        $hasConvSnCol = $this->chatProductService->hasConversationSerialColumn();
        $hasMetaCol = Schema::hasColumn('messages', 'metadata');

        $metadata = ($hasMetaCol && $hasProduct)
            ? $this->chatProductService->buildMessageProductMetadata($selection['product'], $selection['unit'])
            : null;

        $message = Message::create([
            'conversation_id' => $conversationId,
            'user_id' => $user->id,
            'sender_type' => 'cs',
            'product_accurate_id' => $selection['product_accurate_id'],
            ...($hasMsgSnCol ? ['product_serial_number_id' => $selection['unit_id']] : []),
            ...($metadata !== null ? ['metadata' => $metadata] : []),
            'message' => trim((string) $request->input('message', '')),
        ]);

        if ($hasAttachment) {
            $mediaConfigService->syncSpatieMaxFileSize();
            $message->addMediaFromRequest('attachment')
                ->toMediaCollection('attachments');
            $message->refresh();
        }

        // Sinkronkan updated_at dan konteks produk/unit terakhir pada percakapan
        $conv = Conversation::with('user')->find($conversationId);
        if ($conv) {
            $convUpdate = ['updated_at' => now()];
            if ($selection['product_accurate_id']) {
                $convUpdate['product_accurate_id'] = $selection['product_accurate_id'];
                if ($hasConvSnCol) {
                    $convUpdate['product_serial_number_id'] = $selection['unit_id'];
                }
                if (!$conv->business_unit_id) {
                    $resolvedBuId = $this->chatProductService->resolveBusinessUnitId($selection['product'], $selection['unit']);
                    if ($resolvedBuId) {
                        $convUpdate['business_unit_id'] = $resolvedBuId;
                    }
                }
            }
            $conv->update($convUpdate);

            // Auto-pause AI segera setelah CS manusia membalas langsung agar tidak tabrakan
            try {
                app(CsChatAiService::class)->pauseAiForConversation($conv, 'cs_replied', true);
            } catch (\Throwable $e) {}

            $pushToken = $conv->user?->push_token ?: $conv->push_token;
            if (!empty($pushToken)) {
                $pushBody = $message->message ?: ($hasProduct ? 'Rekomendasi produk' : 'Mengirim lampiran...');
                try {
                    SendExpoPushNotificationJob::dispatch(
                        $pushToken,
                        $user->name ?: 'Admin CS Syihab Store',
                        $pushBody,
                        [
                            'url' => '/(tabs)/chat',
                            'conversation_id' => (string) $conversationId,
                        ],
                        'chat-messages'
                    )->afterResponse();
                } catch (\Throwable $e) {
                    Log::error("Gagal dispatch push notification: " . $e->getMessage());
                }
            }
        }

        $msgRelations = [
            'media',
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
            'productAccurate.warehouseStocks',
        ];
        if ($hasMsgSnCol) {
            $msgRelations[] = 'productSerialNumber.warehouse';
            $msgRelations[] = 'productSerialNumber.businessUnit';
        }
        $message->load($msgRelations);
        $msgUnit = $hasMsgSnCol ? $message->productSerialNumber : $selection['unit'];

        $precomputed = $this->chatProductService->buildPrecomputedContext(
            $message->productAccurate ? collect([$message->productAccurate]) : collect(),
            $msgUnit ? collect([$msgUnit]) : collect()
        );

        // Payload untuk CS (dengan IMEI penuh) vs WebSocket customer (IMEI disensor)
        $csProductInfo = $this->formatMessageProduct($message->productAccurate, $msgUnit, $message->metadata ?? null, $precomputed, 'cs');
        $wsProductInfo = $this->formatMessageProduct($message->productAccurate, $msgUnit, $message->metadata ?? null, $precomputed, 'customer');
        $wsMetadata = $this->chatProductService->sanitizeMetadataForAudience($message->metadata ?? null, 'customer');
        $attachmentUrls = $this->formatMessageAttachments($message);

        // Broadcast WebSockets Reverb (IMEI tetap disensor untuk channel customer)
        try {
            broadcast(new MessageSent(
                user: $user->name,
                message: $message->message,
                time: now()->format('H:i'),
                userId: $user->id,
                conversationId: $conversationId,
                senderType: 'cs',
                id: (int) $message->id,
                product: $wsProductInfo,
                attachments: $attachmentUrls,
                metadata: $wsMetadata
            ))->toOthers();
        } catch (\Throwable $e) {}

        return response()->json([
            'success' => true,
            'message' => [
                'id' => (int) $message->id,
                'user' => $user->name,
                'text' => $message->message,
                'message' => $message->message,
                'time' => now()->format('H:i'),
                'created_at' => now()->format('H:i'),
                'createdAtIso' => $message->created_at?->toIso8601String() ?? now()->toIso8601String(),
                'timestampMs' => $message->created_at ? ($message->created_at->getTimestamp() * 1000) : (int) round(microtime(true) * 1000),
                'isCs' => true,
                'product' => $csProductInfo,
                'attachments' => $attachmentUrls,
                'metadata' => $message->metadata ?? null,
            ],
        ]);
    }

    /**
     * Finalisasi efek samping pesan CS terstruktur (update timestamp, push notification, WebSocket broadcast).
     */
    protected function finalizeStructuredCsMessage(Conversation $conv, Message $message, $user, string $pushBody): array
    {
        $conv->update(['updated_at' => now()]);

        $pushToken = $conv->user?->push_token ?: $conv->push_token;
        if (!empty($pushToken)) {
            try {
                SendExpoPushNotificationJob::dispatch(
                    $pushToken,
                    $user->name ?: 'Admin CS Syihab Store',
                    $pushBody,
                    [
                        'url' => '/(tabs)/chat',
                        'conversation_id' => (string) $conv->id,
                    ],
                    'chat-messages'
                )->afterResponse();
            } catch (\Throwable $e) {
                Log::error('Gagal dispatch push notification: ' . $e->getMessage());
            }
        }

        $hasMsgSnCol = $this->chatProductService->hasMessageSerialColumn();
        $relations = [
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
            'productAccurate.warehouseStocks',
        ];
        if ($hasMsgSnCol) {
            $relations[] = 'productSerialNumber.warehouse';
            $relations[] = 'productSerialNumber.businessUnit';
        }
        $message->loadMissing($relations);
        $msgUnit = $hasMsgSnCol ? $message->productSerialNumber : null;
        $csProductInfo = $this->formatMessageProduct($message->productAccurate, $msgUnit, $message->metadata ?? null, null, 'cs');
        $wsProductInfo = $this->formatMessageProduct($message->productAccurate, $msgUnit, $message->metadata ?? null, null, 'customer');
        $metadata = $message->metadata ?? null;
        $wsMetadata = $this->chatProductService->sanitizeMetadataForAudience($metadata, 'customer');

        try {
            broadcast(new MessageSent(
                user: $user->name ?: 'Admin CS',
                message: $message->message,
                time: now()->format('H:i'),
                userId: $user->id,
                conversationId: (int) $conv->id,
                senderType: 'cs',
                id: (int) $message->id,
                product: $wsProductInfo,
                attachments: [],
                metadata: $wsMetadata
            ))->toOthers();
        } catch (\Throwable $e) {}

        return [
            'id' => (int) $message->id,
            'user' => $user->name,
            'text' => $message->message,
            'message' => $message->message,
            'time' => now()->format('H:i'),
            'created_at' => now()->format('H:i'),
            'isCs' => true,
            'product' => $csProductInfo,
            'attachments' => [],
            'metadata' => $metadata,
        ];
    }

    /**
     * Kirim Kartu Closing Handoff ke WhatsApp dari CS agar hanya hot buyer yang masuk WA Mekari / CS Closing.
     */
    public function sendWaHandoff(Request $request, int $conversationId): JsonResponse
    {
        if (!Schema::hasColumn('messages', 'metadata')) {
            return response()->json([
                'message' => 'Kolom metadata pesan belum tersedia. Jalankan php artisan migrate terlebih dahulu.',
            ], 422);
        }

        $validated = $request->validate([
            'product_name' => 'required|string|max:200',
            'product_accurate_id' => 'nullable|exists:product_accurates,id',
            'deal_price' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:80',
            'fulfillment' => 'nullable|string|max:80',
            'voucher_code' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'wa_phone' => 'required|string|min:8|max:25',
            'wa_label' => 'nullable|string|max:80',
        ]);

        $normalizedPhone = preg_replace('/[^0-9]/', '', (string) $validated['wa_phone']);
        if (str_starts_with($normalizedPhone, '0')) {
            $normalizedPhone = '62' . substr($normalizedPhone, 1);
        } elseif (str_starts_with($normalizedPhone, '8')) {
            $normalizedPhone = '62' . $normalizedPhone;
        }
        if (strlen($normalizedPhone) < 9) {
            return response()->json(['message' => 'Nomor WhatsApp tujuan tidak valid.'], 422);
        }

        $conv = Conversation::with('user')->findOrFail($conversationId);
        $user = Auth::user();
        $csName = $user?->name ?: 'CS Syihab Store';
        $customerName = $conv->user?->name ?: ($conv->guest_name ?: 'Pelanggan');

        $productName = trim((string) $validated['product_name']);
        $dealPrice = isset($validated['deal_price']) && $validated['deal_price'] !== ''
            ? (float) $validated['deal_price']
            : null;
        $formattedPrice = ($dealPrice !== null && $dealPrice > 0)
            ? 'Rp ' . number_format($dealPrice, 0, ',', '.')
            : null;
        $paymentMethod = trim((string) ($validated['payment_method'] ?? '')) ?: null;
        $fulfillment = trim((string) ($validated['fulfillment'] ?? '')) ?: null;
        $voucherCode = trim((string) ($validated['voucher_code'] ?? '')) ?: null;
        $notes = trim((string) ($validated['notes'] ?? '')) ?: null;
        $waLabel = trim((string) ($validated['wa_label'] ?? '')) ?: 'CS Closing Syihab Store';

        $refCode = 'SYH-' . $conv->id . '-' . strtoupper(Str::random(3));

        $waLines = [
            'Halo Syihab Store, saya lanjut proses pesanan dari Live Chat Web:',
            "Kode Ref: #{$refCode}",
            "Nama: {$customerName}",
            "Produk: {$productName}",
        ];
        if ($formattedPrice) {
            $waLines[] = "Harga Deal: {$formattedPrice}";
        }
        if ($paymentMethod) {
            $waLines[] = "Pembayaran: {$paymentMethod}";
        }
        if ($fulfillment) {
            $waLines[] = "Pengambilan: {$fulfillment}";
        }
        if ($voucherCode) {
            $waLines[] = "Kode Voucher: {$voucherCode}";
        }
        if ($notes) {
            $waLines[] = "Catatan: {$notes}";
        }
        $waLines[] = "Dilayani CS: {$csName}";
        $waLines[] = '';
        $waLines[] = 'Mohon dibantu proses pesanannya ya kak!';

        $waUrl = 'https://wa.me/' . $normalizedPhone . '?text=' . rawurlencode(implode("\n", $waLines));

        $metadata = [
            'card_type' => 'wa_closing_handoff',
            'ref_code' => $refCode,
            'product_name' => $productName,
            'deal_price' => $dealPrice,
            'formatted_price' => $formattedPrice,
            'payment_method' => $paymentMethod,
            'fulfillment' => $fulfillment,
            'voucher_code' => $voucherCode,
            'notes' => $notes,
            'cs_name' => $csName,
            'wa_phone' => $normalizedPhone,
            'wa_label' => $waLabel,
            'wa_url' => $waUrl,
        ];

        $fallbackText = "Kartu Konfirmasi Closing (#{$refCode}) untuk {$productName}"
            . ($formattedPrice ? " ({$formattedPrice})" : '')
            . '. Silakan klik tombol Lanjut ke WhatsApp untuk menyelesaikan pesanan Anda.';

        $message = Message::create([
            'conversation_id' => $conversationId,
            'user_id' => $user->id,
            'sender_type' => 'cs',
            'product_accurate_id' => $validated['product_accurate_id'] ?? null,
            'message' => $fallbackText,
            'metadata' => $metadata,
        ]);

        $formattedMessage = $this->finalizeStructuredCsMessage($conv, $message, $user, $fallbackText);

        return response()->json([
            'success' => true,
            'message' => $formattedMessage,
        ]);
    }

    /**
     * Kirim Kartu Permintaan Nomor WhatsApp & Data Rencana Pembelian ke dalam chat pelanggan.
     */
    public function sendContactRequest(Request $request, int $conversationId): JsonResponse
    {
        if (!Schema::hasColumn('messages', 'metadata')) {
            return response()->json([
                'message' => 'Kolom metadata pesan belum tersedia. Jalankan php artisan migrate terlebih dahulu.',
            ], 422);
        }

        $validated = $request->validate([
            'prompt' => 'nullable|string|max:300',
            'ask_fulfillment' => 'nullable|boolean',
        ]);

        $conv = Conversation::with('user')->findOrFail($conversationId);
        $user = Auth::user();

        $prompt = trim((string) ($validated['prompt'] ?? ''))
            ?: 'Boleh dibantu isi Nomor WhatsApp aktif & rencana pembeliannya di bawah ya kak, agar pesanan atau info unitnya bisa segera kami proses 😊';

        $metadata = [
            'card_type' => 'contact_request',
            'prompt' => $prompt,
            'ask_fulfillment' => $request->boolean('ask_fulfillment', true),
            'cs_name' => $user?->name ?: 'CS Support',
        ];

        $message = Message::create([
            'conversation_id' => $conversationId,
            'user_id' => $user->id,
            'sender_type' => 'cs',
            'message' => $prompt,
            'metadata' => $metadata,
        ]);

        $formattedMessage = $this->finalizeStructuredCsMessage($conv, $message, $user, $prompt);

        return response()->json([
            'success' => true,
            'message' => $formattedMessage,
        ]);
    }

    /**
     * Ambil daftar agen CS / staf yang berwenang menangani chat untuk fitur Oper Shift (Handover).
     *
     * @return array<int, array{id:int, name:string}>
     */
    protected function loadCsAgents(): array
    {
        try {
            $roleNames = ['cs', 'admin', 'superadmin', 'manager', 'kasir_sju'];

            return User::query()
                ->where(function ($q) use ($roleNames) {
                    $q->whereHas('roles', fn ($rq) => $rq->whereIn('name', $roleNames))
                        ->orWhereHas('permissions', fn ($pq) => $pq->where('name', 'access-cs-chat'))
                        ->orWhereHas('roles.permissions', fn ($rpq) => $rpq->where('name', 'access-cs-chat'));
                })
                ->orderBy('name')
                ->get(['id', 'name'])
                ->unique('id')
                ->map(fn (User $u) => [
                    'id' => (int) $u->id,
                    'name' => $u->name,
                ])
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil riwayat penugasan / oper shift internal CS secara kronologis (maks. 50 entri terakhir).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadAssignmentLogs(Conversation $conv): array
    {
        if (!Schema::hasTable('conversation_assignment_logs')) {
            return [];
        }

        return ConversationAssignmentLog::with([
            'fromUser:id,name',
            'toUser:id,name',
            'actor:id,name',
        ])
            ->where('conversation_id', $conv->id)
            ->latest('id')
            ->take(50)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (ConversationAssignmentLog $log) => $log->toFrontendArray())
            ->all();
    }

    /**
     * Catat riwayat ambil/ambil alih/lepas/oper shift CS sekaligus sinkronkan ke timeline aktivitas CRM Lead.
     *
     * @return array<string, mixed>|null
     */
    protected function recordAssignmentLog(
        Conversation $conv,
        string $action,
        ?int $fromUserId,
        ?int $toUserId,
        int $actorUserId,
        ?string $note = null
    ): ?array {
        if (!Schema::hasTable('conversation_assignment_logs')) {
            return null;
        }

        $cleanNote = $note !== null ? trim(mb_substr($note, 0, 500)) : null;
        if ($cleanNote === '') {
            $cleanNote = null;
        }

        $log = ConversationAssignmentLog::create([
            'conversation_id' => $conv->id,
            'action' => $action,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'actor_user_id' => $actorUserId,
            'note' => $cleanNote,
        ]);

        $log->load(['fromUser:id,name', 'toUser:id,name', 'actor:id,name']);
        $formatted = $log->toFrontendArray();

        try {
            if (Schema::hasTable('crm_leads') && Schema::hasTable('crm_lead_activities')) {
                $openLead = CrmLead::where('conversation_id', $conv->id)
                    ->whereNull('won_at')
                    ->whereNull('lost_at')
                    ->latest('id')
                    ->first();

                if ($openLead) {
                    $desc = $formatted['summary'];
                    if ($cleanNote) {
                        $desc .= " — Catatan: {$cleanNote}";
                    }

                    CrmLeadActivity::create([
                        'lead_id' => $openLead->id,
                        'actor_user_id' => $actorUserId,
                        'activity_type' => 'assigned',
                        'description' => $desc,
                        'meta' => [
                            'action' => $action,
                            'from_user_id' => $fromUserId,
                            'to_user_id' => $toUserId,
                            'note' => $cleanNote,
                            'assignment_log_id' => $log->id,
                        ],
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat aktivitas assign lead CRM: ' . $e->getMessage());
        }

        return $formatted;
    }

    /**
     * Klaim / Ambil alih percakapan oleh CS yang sedang login
     */
    public function claim(Request $request, int $conversationId): JsonResponse
    {
        $conv = Conversation::findOrFail($conversationId);
        $user = Auth::user();
        $previousUserId = $conv->assigned_to_user_id ? (int) $conv->assigned_to_user_id : null;

        if ($previousUserId === (int) $user->id) {
            return response()->json([
                'success' => true,
                'assignedToName' => $user->name,
                'assignedToId' => $user->id,
                'assignedAt' => $conv->assigned_at?->format('d M Y, H:i'),
                'isAssignedToMe' => true,
                'assignmentLog' => null,
                'assignmentHistory' => $this->loadAssignmentLogs($conv),
            ]);
        }

        $action = $previousUserId !== null
            ? ConversationAssignmentLog::ACTION_TAKEN_OVER
            : ConversationAssignmentLog::ACTION_CLAIMED;

        $assignedAt = now();
        $conv->update([
            'assigned_to_user_id' => $user->id,
            'assigned_at' => $assignedAt,
        ]);

        try {
            app(CsChatAiService::class)->pauseAiForConversation($conv, 'cs_claimed', true);
        } catch (\Throwable $e) {}

        try {
            app(CrmPipelineService::class)->syncLeadFromConversation($conv, $user->id);
        } catch (\Throwable $e) {}

        $note = $request->filled('note') ? (string) $request->input('note') : null;
        $assignmentLog = $this->recordAssignmentLog(
            $conv,
            $action,
            $previousUserId,
            (int) $user->id,
            (int) $user->id,
            $note
        );

        return response()->json([
            'success' => true,
            'assignedToName' => $user->name,
            'assignedToId' => $user->id,
            'assignedAt' => $assignedAt->format('d M Y, H:i'),
            'isAssignedToMe' => true,
            'aiPaused' => true,
            'aiPausedReason' => 'cs_claimed',
            'assignmentLog' => $assignmentLog,
            'assignmentHistory' => $this->loadAssignmentLogs($conv),
        ]);
    }

    /**
     * Lepas percakapan kembali ke antrean bebas
     */
    public function release(Request $request, int $conversationId): JsonResponse
    {
        $conv = Conversation::findOrFail($conversationId);
        $previousUserId = $conv->assigned_to_user_id ? (int) $conv->assigned_to_user_id : null;

        $conv->update([
            'assigned_to_user_id' => null,
            'assigned_at' => null,
        ]);

        try {
            app(CrmPipelineService::class)->syncLeadFromConversation($conv, Auth::id());
        } catch (\Throwable $e) {}

        $assignmentLog = null;
        if ($previousUserId !== null) {
            $note = $request->filled('note') ? (string) $request->input('note') : null;
            $assignmentLog = $this->recordAssignmentLog(
                $conv,
                ConversationAssignmentLog::ACTION_RELEASED,
                $previousUserId,
                null,
                (int) Auth::id(),
                $note
            );
        }

        return response()->json([
            'success' => true,
            'assignmentLog' => $assignmentLog,
            'assignmentHistory' => $this->loadAssignmentLogs($conv),
        ]);
    }

    /**
     * Oper handle percakapan langsung ke CS lain (Handover Shift) disertai catatan internal opsional.
     */
    public function transfer(Request $request, int $conversationId): JsonResponse
    {
        $validated = $request->validate([
            'to_user_id' => 'required|integer|exists:users,id',
            'note' => 'nullable|string|max:500',
        ]);

        $conv = Conversation::findOrFail($conversationId);
        $targetUser = User::findOrFail((int) $validated['to_user_id']);
        $previousUserId = $conv->assigned_to_user_id ? (int) $conv->assigned_to_user_id : null;

        if ($previousUserId === (int) $targetUser->id) {
            return response()->json([
                'success' => false,
                'message' => "Percakapan saat ini sudah ditangani oleh {$targetUser->name}.",
            ], 422);
        }

        $assignedAt = now();
        $conv->update([
            'assigned_to_user_id' => $targetUser->id,
            'assigned_at' => $assignedAt,
        ]);

        try {
            app(CsChatAiService::class)->pauseAiForConversation($conv, 'cs_transferred', true);
        } catch (\Throwable $e) {}

        try {
            app(CrmPipelineService::class)->syncLeadFromConversation($conv, (int) Auth::id());
        } catch (\Throwable $e) {}

        $assignmentLog = $this->recordAssignmentLog(
            $conv,
            ConversationAssignmentLog::ACTION_TRANSFERRED,
            $previousUserId,
            (int) $targetUser->id,
            (int) Auth::id(),
            $validated['note'] ?? null
        );

        return response()->json([
            'success' => true,
            'assignedToName' => $targetUser->name,
            'assignedToId' => (int) $targetUser->id,
            'assignedAt' => $assignedAt->format('d M Y, H:i'),
            'isAssignedToMe' => (int) $targetUser->id === (int) Auth::id(),
            'aiPaused' => true,
            'aiPausedReason' => 'cs_transferred',
            'assignmentLog' => $assignmentLog,
            'assignmentHistory' => $this->loadAssignmentLogs($conv),
            'message' => "Handle chat berhasil dioper ke {$targetUser->name}.",
        ]);
    }

    /**
     * Copilot Draft AI: hasilkan saran balasan akurat dari database tanpa mengirim langsung ke pelanggan.
     */
    public function generateAiDraft(Request $request, int $conversationId, CsChatAiService $aiService): JsonResponse
    {
        $aiCfg = $aiService->getConfig();
        if (empty($aiCfg['enabled'])) {
            return response()->json([
                'success' => false,
                'message' => 'Asisten AI sedang dinonaktifkan di Pengaturan CRM.',
            ], 403);
        }
        if (empty($aiCfg['has_api_key'])) {
            return response()->json([
                'success' => false,
                'message' => 'API key Asisten AI belum dikonfigurasi.',
            ], 422);
        }

        $conv = Conversation::with(['businessUnit', 'productAccurate'])->findOrFail($conversationId);

        try {
            $result = $aiService->generateReply($conv, true);
            if (trim($result['reply']) === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'AI tidak menghasilkan teks draf balasan.',
                ], 502);
            }

            return response()->json([
                'success' => true,
                'draft' => $result['reply'],
                'model' => $result['model'],
                'tools_used' => $result['tools_used'],
                'escalated' => $result['escalated'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Gagal membuat draf balasan AI.',
            ], 502);
        }
    }

    /**
     * Jeda atau aktifkan kembali auto-reply AI khusus pada 1 percakapan.
     */
    public function toggleAiPause(Request $request, int $conversationId, CsChatAiService $aiService): JsonResponse
    {
        $aiCfg = $aiService->getConfig();
        if (empty($aiCfg['enabled'])) {
            return response()->json([
                'success' => false,
                'message' => 'Asisten AI sedang dinonaktifkan di Pengaturan CRM.',
            ], 403);
        }

        $conv = Conversation::findOrFail($conversationId);

        if ((bool) ($conv->ai_paused ?? false)) {
            $aiService->resumeAiForConversation($conv);
            return response()->json([
                'success' => true,
                'aiPaused' => false,
                'aiPausedReason' => null,
                'message' => 'Asisten AI diaktifkan kembali untuk percakapan ini.',
            ]);
        }

        $aiService->pauseAiForConversation($conv, 'manual_cs_pause');

        return response()->json([
            'success' => true,
            'aiPaused' => true,
            'aiPausedReason' => 'manual_cs_pause',
            'message' => 'Asisten AI dijeda untuk percakapan ini.',
        ]);
    }

    /**
     * Follow-Up WhatsApp via Mekari Qontak (kirim template via API atau catat pembukaan Inbox Mekari).
     */
    public function sendMekariFollowUp(Request $request, int $conversationId, \App\Services\CrmWaFollowUpService $service): JsonResponse
    {
        $conv = Conversation::with(['user', 'productAccurate', 'lead'])->findOrFail($conversationId);
        $userName = $conv->user?->name ?? ($conv->guest_name ?: 'Pelanggan');
        $phone = $conv->guest_phone ?: ($conv->user?->customer_phone ?? null);
        $topic = trim((string) $request->input('topic', $conv->productAccurate?->name ?: 'Konsultasi produk Syihab Store'));
        $action = (string) $request->input('action', 'send_template');

        /** @var \App\Models\User $csUser */
        $csUser = Auth::user();

        if ($action === 'link_room') {
            $parsedRoomId = $service->parseRoomIdInput((string) $request->input('room_input', ''));
            if (!$parsedRoomId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Masukkan URL Mekari (contoh: https://chat.qontak.com/inbox-v2?room=...) atau Room ID yang valid.',
                ], 422);
            }

            if (Schema::hasColumn('conversations', 'qontak_room_id')) {
                $conv->update(['qontak_room_id' => $parsedRoomId]);
            }
            if ($phone) {
                $service->saveRoomMapping($phone, $parsedRoomId, [
                    'customer_name' => $userName,
                    'last_event' => 'manual_link',
                ]);
            }

            return response()->json([
                'success' => true,
                'room_id' => $parsedRoomId,
                'open_url' => $service->buildMekariInboxUrl($parsedRoomId),
                'message' => 'Room Mekari Qontak berhasil ditautkan!',
            ]);
        }

        if ($action === 'resolve_room') {
            $roomId = $service->lookupMekariRoomIdByPhone($phone, $conv);
            $service->logFollowUpActivity($conv->lead, $csUser, $service->normalizePhone($phone), $topic, 'web', $roomId);

            return response()->json([
                'success' => true,
                'room_id' => $roomId,
                'found_room' => $roomId !== null,
                'open_url' => $service->buildMekariInboxUrl($roomId),
                'message' => $roomId
                    ? 'Room Mekari Qontak ditemukan! Membuka percakapan...'
                    : 'Belum ada room di Mekari Qontak — nomor disalin, buka Inbox.',
            ]);
        }

        if ($action === 'log_open') {
            $service->logFollowUpActivity($conv->lead, $csUser, $service->normalizePhone($phone), $topic, 'web', $conv->qontak_room_id ?? null);
            return response()->json([
                'success' => true,
                'room_id' => $conv->qontak_room_id ?? null,
                'open_url' => $service->buildMekariInboxUrl($conv->qontak_room_id ?? null),
                'message' => 'Membuka Inbox Mekari Qontak.',
            ]);
        }

        $result = $service->sendMekariFollowUpTemplate($phone, $userName, $csUser, $topic, $conv, $conv->lead);

        return response()->json([
            'success' => $result['success'],
            'room_id' => $result['room_id'],
            'open_url' => $result['open_url'],
            'message' => $result['message'],
        ], $result['status']);
    }

    /**
     * Simpan status Closing Deal (dilengkapi proteksi anti-double-closing, deteksi duplikat identik, & penghubung nota)
     */
    public function saveClosing(Request $request, int $conversationId): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:deal,follow_up,lost',
            'amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'business_unit_id' => 'required_if:status,deal|nullable|integer|exists:business_units,id',
            'lost_reason' => 'required_if:status,lost|nullable|string|max:150',
            'next_follow_up_at' => 'nullable|date',
            'temperature' => 'nullable|in:cold,warm,hot',
            'interest_type' => 'nullable|in:new,second,trade_in,other',
            'product_accurate_id' => 'nullable|integer|exists:product_accurates,id',
            'order_id' => 'nullable|integer|exists:orders,id',
            'force_duplicate' => 'nullable|boolean',
        ], [
            'business_unit_id.required_if' => 'Pilih Unit Usaha / Toko terlebih dahulu untuk transaksi Deal.',
            'lost_reason.required_if' => 'Pilih alasan batal (Lost) terlebih dahulu.',
        ]);

        $conv = Conversation::findOrFail($conversationId);
        $status = $request->input('status');
        $amount = (float) ($request->input('amount') ?? 0);
        $notes = trim((string) ($request->input('notes') ?? ''));
        $selectedBuId = $request->filled('business_unit_id')
            ? (int) $request->input('business_unit_id')
            : $conv->business_unit_id;
        $lostReason = $status === 'lost' ? trim((string) ($request->input('lost_reason') ?? '')) : null;
        $nextFollowUpAt = ($status === 'follow_up' && $request->filled('next_follow_up_at'))
            ? \Carbon\Carbon::parse($request->input('next_follow_up_at'))
            : null;
        $temperature = $status === 'follow_up' && $request->filled('temperature')
            ? (string) $request->input('temperature')
            : null;
        $interestType = $request->filled('interest_type')
            ? (string) $request->input('interest_type')
            : null;
        $productAccurateId = $request->filled('product_accurate_id')
            ? (int) $request->input('product_accurate_id')
            : null;
        $orderId = ($status === 'deal' && $request->filled('order_id'))
            ? (int) $request->input('order_id')
            : null;
        $forceDuplicate = $request->boolean('force_duplicate');

        if ($status === 'deal' && $amount <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Nominal omset closing wajib diisi lebih dari Rp 0 untuk status Deal.',
            ], 422);
        }

        if ($status === 'deal' && !$selectedBuId) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih Unit Usaha / Toko terlebih dahulu untuk transaksi Deal.',
            ], 422);
        }

        $pipelineService = app(CrmPipelineService::class);
        $openLead = null;

        if (Schema::hasTable('crm_leads') && Schema::hasTable('crm_pipeline_stages')) {
            $pipelineService->ensureDefaultStagesExist();

            // Lapis 1: Wajib ada peluang aktif (open) jika percakapan sudah pernah memiliki lead
            $openLead = $pipelineService->findActiveOpenLeadForConversation($conv->id);
            if (!$openLead) {
                $latestLead = CrmLead::with('stage')
                    ->where('conversation_id', $conv->id)
                    ->latest('id')
                    ->first();

                if ($latestLead && $latestLead->stage && ($latestLead->stage->isWon() || $latestLead->stage->isLost())) {
                    return response()->json([
                        'success' => false,
                        'code' => 'ALREADY_CLOSED',
                        'message' => "Transaksi terakhir pada percakapan ini sudah berstatus {$latestLead->stage->name}. Klik tombol '+ Transaksi Baru' terlebih dahulu jika pelanggan melakukan pembelian baru.",
                    ], 409);
                }

                // Percakapan lama yg belum punya lead sama sekali -> inisialisasi 1 lead pertama
                $openLead = $pipelineService->syncLeadFromConversation($conv, Auth::id());
            }

            // Lapis 2 & 3: Deteksi duplikat nota atau duplikat identik (nominal + catatan sama persis dalam 10 menit terakhir)
            if ($status === 'deal' && !$forceDuplicate) {
                $wonStageIds = CrmPipelineStage::where('stage_type', CrmPipelineStage::TYPE_WON)->pluck('id');

                if ($orderId) {
                    $existingOrderLead = CrmLead::with(['wonBy:id,name', 'order:id,order_number'])
                        ->where('order_id', $orderId)
                        ->whereIn('stage_id', $wonStageIds)
                        ->when($openLead, fn ($q) => $q->where('id', '!=', $openLead->id))
                        ->first();

                    if ($existingOrderLead) {
                        $closerName = $existingOrderLead->wonBy?->name ?? 'CS';
                        $orderNo = $existingOrderLead->order?->order_number ?? ('#' . $orderId);
                        return response()->json([
                            'success' => false,
                            'code' => 'DUPLICATE_CLOSING',
                            'message' => sprintf(
                                'Nota / Order %s sudah ditautkan ke closing WON lain atas nama %s. Yakin ingin tetap menautkan nota ini?',
                                $orderNo,
                                $closerName
                            ),
                        ], 409);
                    }
                }

                $recentIdentical = CrmLead::with('wonBy:id,name')
                    ->where('conversation_id', $conv->id)
                    ->whereIn('stage_id', $wonStageIds)
                    ->where('won_at', '>=', now()->subMinutes(10))
                    ->get()
                    ->first(function (CrmLead $existing) use ($amount, $notes) {
                        $sameAmount = abs((float) ($existing->won_amount ?? 0) - $amount) < 0.01;
                        $sameNotes = mb_strtolower(trim((string) ($existing->notes ?? ''))) === mb_strtolower($notes);
                        return $sameAmount && $sameNotes;
                    });

                if ($recentIdentical) {
                    $closerName = $recentIdentical->wonBy?->name ?? 'CS';
                    $wonTime = $recentIdentical->won_at?->format('H:i') ?? 'baru saja';
                    return response()->json([
                        'success' => false,
                        'code' => 'DUPLICATE_CLOSING',
                        'message' => sprintf(
                            'Terdeteksi closing dengan nominal (Rp %s) dan catatan yang sama persis sudah dicatat pukul %s oleh %s. Yakin ini transaksi unit berbeda?',
                            number_format($amount, 0, ',', '.'),
                            $wonTime,
                            $closerName
                        ),
                    ], 409);
                }
            }
        }

        $convUpdateData = [
            'closing_status' => $status,
            'closing_amount' => $amount,
            'closing_notes' => $notes !== '' ? $notes : null,
            'business_unit_id' => $selectedBuId,
            'closed_by_user_id' => Auth::id(),
            'closed_at' => now(),
            'status' => $status === 'deal' ? 'closed' : $conv->status,
        ];
        if ($status === 'deal' && $productAccurateId) {
            $convUpdateData['product_accurate_id'] = $productAccurateId;
        }
        $conv->update($convUpdateData);

        // Sinkronkan ke lead aktif (openLead)
        $createdOrUpdatedLead = null;
        try {
            if ($openLead) {
                $targetStage = match ($status) {
                    'deal' => $pipelineService->getWonStage(),
                    'lost' => $pipelineService->getLostStage(),
                    default => $pipelineService->getFollowUpStage(),
                };
                $movePayload = [
                    'won_amount' => $status === 'deal' ? $amount : null,
                    'won_by_user_id' => $status === 'deal' ? Auth::id() : null,
                    'business_unit_id' => $selectedBuId,
                    'lost_reason' => $status === 'lost' ? ($lostReason ?: 'Lainnya') : null,
                    'notes' => $notes !== '' ? $notes : null,
                ];
                if ($interestType) {
                    $movePayload['interest_type'] = $interestType;
                }
                if ($productAccurateId) {
                    $movePayload['product_accurate_id'] = $productAccurateId;
                }
                if ($status === 'deal') {
                    $movePayload['order_id'] = $orderId;
                }
                if ($status === 'follow_up') {
                    if ($request->has('next_follow_up_at')) {
                        $movePayload['next_follow_up_at'] = $nextFollowUpAt;
                    }
                    if ($temperature) {
                        $movePayload['temperature'] = $temperature;
                    }
                }
                $createdOrUpdatedLead = $pipelineService->moveLeadToStage($openLead, $targetStage, Auth::id(), $movePayload);
            }
        } catch (\Throwable $e) {
            Log::warning('Sync closing to CRM Pipeline skipped: ' . $e->getMessage());
        }

        $conv->refresh()->load('businessUnit:id,name');

        // Hitung total multi-closing terbaru untuk dikirim balik ke UI Live Chat
        $allConvLeads = Schema::hasTable('crm_leads')
            ? $conv->leads()->with(['stage', 'wonBy:id,name', 'assignedTo:id,name', 'order:id,order_number,accurate_invoice_no', 'productAccurate:id,name'])->get()
            : collect();
        $wonLeads = $allConvLeads->filter(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_WON);
        $totalWonAmount = (float) $wonLeads->sum(fn ($l) => (float) ($l->won_amount ?? $l->estimated_value ?? 0));

        $successMsg = match ($status) {
            'deal' => 'Closing WON berhasil dicatat (Rp ' . number_format($amount, 0, ',', '.') . ') atas nama ' . (Auth::user()?->name ?? 'Anda') . '!',
            'lost' => 'Status percakapan ditandai Batal (LOST) — ' . ($lostReason ?: 'Lainnya') . '.',
            default => 'Status percakapan diperbarui ke Follow Up' . ($nextFollowUpAt ? ' (jadwal: ' . $nextFollowUpAt->format('d M Y, H:i') . ')' : '') . '.',
        };

        return response()->json([
            'success' => true,
            'message' => $successMsg,
            'leadId' => $createdOrUpdatedLead?->id,
            'leadTemperature' => $createdOrUpdatedLead?->temperature,
            'leadInterestType' => $createdOrUpdatedLead?->interest_type,
            'nextFollowUpAt' => $createdOrUpdatedLead?->next_follow_up_at?->format('Y-m-d\TH:i'),
            'nextFollowUpLabel' => $createdOrUpdatedLead?->next_follow_up_at?->format('d M Y, H:i'),
            'closingNotes' => $conv->closing_notes,
            'businessUnitId' => $conv->business_unit_id,
            'businessUnitName' => $conv->businessUnit?->name ?? 'Umum',
            'wonCount' => $wonLeads->count(),
            'totalWonAmount' => $totalWonAmount,
            'formattedTotalWonAmount' => 'Rp ' . number_format($totalWonAmount, 0, ',', '.'),
            'dealHistory' => $allConvLeads->map(fn ($l) => [
                'id' => $l->id,
                'stageName' => $l->stage?->name ?? 'New Lead',
                'stageColor' => $l->stage?->color ?? 'slate',
                'stageType' => $l->stage?->stage_type ?? 'open',
                'amount' => (float) ($l->stage?->stage_type === 'won' ? ($l->won_amount ?? $l->estimated_value ?? 0) : ($l->estimated_value ?? 0)),
                'formattedAmount' => 'Rp ' . number_format((float) ($l->stage?->stage_type === 'won' ? ($l->won_amount ?? $l->estimated_value ?? 0) : ($l->estimated_value ?? 0)), 0, ',', '.'),
                'wonByName' => $l->wonBy?->name ?? $l->assignedTo?->name ?? '-',
                'closedAt' => ($l->won_at ?? $l->lost_at ?? $l->created_at)?->format('d M Y, H:i'),
                'notes' => $l->notes,
                'lostReason' => $l->lost_reason,
                'interestType' => $l->interest_type,
                'orderId' => $l->order_id,
                'orderNumber' => $l->order?->order_number,
                'accurateInvoiceNo' => $l->order?->accurate_invoice_no,
                'productName' => $l->productAccurate?->name,
            ])->values()->all(),
        ]);
    }

    /**
     * Simpan Catatan CRM Internal & Label Unit Usaha pada percakapan lalu sinkronkan ke CRM Pipeline Lead
     */
    public function saveNotes(Request $request, int $conversationId): JsonResponse
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:2000',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
        ]);

        $notes = trim((string) ($validated['notes'] ?? ''));
        $hasBuKey = $request->has('business_unit_id');
        $buId = $request->filled('business_unit_id') ? (int) $request->input('business_unit_id') : null;

        $conv = Conversation::findOrFail($conversationId);
        $convUpdates = [
            'closing_notes' => $notes !== '' ? $notes : null,
        ];
        if ($hasBuKey) {
            $convUpdates['business_unit_id'] = $buId;
        }
        $conv->update($convUpdates);
        $conv->refresh()->load('businessUnit:id,name');

        // Sinkronkan juga ke kartu CRM Pipeline & catat riwayat aktivitas jika catatan tidak kosong
        try {
            $pipelineService = app(CrmPipelineService::class);
            $lead = $pipelineService->syncLeadFromConversation($conv, Auth::id());
            if ($lead) {
                $leadUpdates = ['notes' => $notes !== '' ? $notes : null];
                if ($hasBuKey) {
                    $leadUpdates['business_unit_id'] = $buId;
                }
                $lead->update($leadUpdates);
                if ($notes !== '') {
                    \App\Models\CrmLeadActivity::create([
                        'lead_id' => $lead->id,
                        'actor_user_id' => Auth::id(),
                        'activity_type' => 'note',
                        'description' => "Catatan CRM Internal: {$notes}",
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Sync notes to CRM Pipeline skipped: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'notes' => $conv->closing_notes ?? '',
            'businessUnitId' => $conv->business_unit_id,
            'businessUnitName' => $conv->businessUnit?->name ?? 'Umum',
            'message' => 'Catatan & label toko CRM berhasil disimpan.',
        ]);
    }

    /**
     * Quick Voucher Generator: Buat kupon khusus closing deal di chat
     */
    public function generateQuickVoucher(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user || (!$user->hasAnyRole(['superadmin', 'admin']) && !$user->can('create-cs-quick-voucher'))) {
            abort(403, 'Anda tidak memiliki izin menerbitkan kupon diskon custom.');
        }

        $isPercent = $request->input('discount_type') === 'PERCENTAGE';

        $request->validate([
            'discount_amount' => $isPercent ? 'required|numeric|min:1|max:100' : 'required|numeric|min:1000',
            'min_order_amount' => 'nullable|numeric|min:0',
            'discount_type' => 'required|in:FIXED,PERCENTAGE',
            'title' => 'nullable|string|max:100',
        ]);

        $code = 'CSDEAL-' . strtoupper(Str::random(6));

        $type = $isPercent
            ? EcommerceCoupon::TYPE_PRODUCT_PERCENT
            : EcommerceCoupon::TYPE_PRODUCT_FIXED;

        $couponData = [
            'code' => $code,
            'title' => $request->input('title') ?: 'Kupon Spesial Closing CS',
            'description' => 'Voucher diskon khusus dari Customer Service Syihab Store',
            'type' => $type,
            'discount_value' => $request->input('discount_amount'),
            'min_purchase_amount' => $request->input('min_order_amount', 0),
            'usage_limit_per_user' => 1,
            'usage_limit_total' => 1,
            'is_active' => true,
            'start_date' => now(),
            'end_date' => now()->addDays(2),
        ];

        if (Schema::hasColumn('ecommerce_coupons', 'is_public')) {
            $couponData['is_public'] = false;
        }
        if (Schema::hasColumn('ecommerce_coupons', 'source')) {
            $couponData['source'] = EcommerceCoupon::SOURCE_CS_QUICK;
        }
        if (Schema::hasColumn('ecommerce_coupons', 'allow_stack_flash_sale')) {
            $couponData['allow_stack_flash_sale'] = false;
        }

        $coupon = EcommerceCoupon::create($couponData);

        return response()->json([
            'success' => true,
            'coupon' => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'title' => $coupon->title,
                'type' => $coupon->type,
                'discount_type' => $request->input('discount_type'),
                'discount_amount' => (float) $coupon->discount_value,
                'min_order_amount' => (float) $coupon->min_purchase_amount,
            ],
            'shareText' => "Kak, ini kupon diskon spesial khusus hari ini dari kami ya! Gunakan kode: *{$coupon->code}* saat checkout.",
        ]);
    }

    /**
     * Pencarian produk katalog & unit Second per-IMEI untuk Product Picker CS Chat.
     * Menyamakan kurasi, gudang online, dan harga efektif dengan Katalog Web/Mobile.
     */
    public function searchProducts(Request $request): JsonResponse
    {
        $s = trim((string) $request->input('q', ''));
        $mode = strtolower(trim((string) $request->input('mode', 'sku')));
        if (!in_array($mode, ['sku', 'unit'], true)) {
            $mode = 'sku';
        }
        $buId = $request->filled('business_unit_id') ? (int) $request->input('business_unit_id') : null;

        $results = $this->chatProductService->searchForCsPicker($s, $mode, $buId);

        return response()->json($results);
    }

    /**
     * Pencarian Nota / Order (POS & Online) untuk ditautkan saat Closing Deal di Live Chat CS.
     */
    public function searchOrders(Request $request): JsonResponse
    {
        $s = trim((string) $request->input('q', ''));
        $buId = $request->filled('business_unit_id') ? (int) $request->input('business_unit_id') : null;
        $customerUserId = $request->filled('user_id') ? (int) $request->input('user_id') : null;

        $hasBuCol = Schema::hasColumn('orders', 'business_unit_id');
        $hasInvCol = Schema::hasColumn('orders', 'accurate_invoice_no');
        $hasRecCol = Schema::hasColumn('orders', 'accurate_receipt_no');
        $hasChannelCol = Schema::hasColumn('orders', 'order_channel');

        $query = Order::with(['user:id,name', 'businessUnit:id,name'])
            ->latest('id');

        if ($buId && $hasBuCol) {
            $query->where('business_unit_id', $buId);
        }

        if ($s !== '') {
            $query->where(function ($q) use ($s, $hasInvCol, $hasRecCol) {
                $q->where('order_number', 'like', "%{$s}%");
                if ($hasInvCol) {
                    $q->orWhere('accurate_invoice_no', 'like', "%{$s}%");
                }
                if ($hasRecCol) {
                    $q->orWhere('accurate_receipt_no', 'like', "%{$s}%");
                }
                $q->orWhereHas('user', function ($uq) use ($s) {
                    $uq->where('name', 'like', "%{$s}%");
                });
            });
        } elseif ($customerUserId) {
            $query->where('user_id', $customerUserId);
        } else {
            // Batasi 14 hari terakhir jika belum mengetik query
            $query->where('created_at', '>=', now()->subDays(14));
        }

        $orders = $query->take(10)->get();

        // Tandai apakah order sudah tertaut ke closing WON lain
        $linkedMap = [];
        if ($orders->isNotEmpty() && Schema::hasTable('crm_leads') && Schema::hasTable('crm_pipeline_stages')) {
            $wonStageIds = CrmPipelineStage::where('stage_type', CrmPipelineStage::TYPE_WON)->pluck('id');
            $linkedLeads = CrmLead::with('wonBy:id,name')
                ->whereIn('order_id', $orders->pluck('id'))
                ->whereIn('stage_id', $wonStageIds)
                ->get();
            foreach ($linkedLeads as $ll) {
                $linkedMap[(int) $ll->order_id] = $ll->wonBy?->name ?? 'CS';
            }
        }

        $items = $orders->map(function (Order $order) use ($hasChannelCol, $hasInvCol, $hasBuCol, $linkedMap) {
            $numericTotal = (float) ($order->grand_total ?? $order->total_amount ?? 0);
            $oid = (int) $order->id;
            return [
                'id' => $oid,
                'orderNumber' => $order->order_number,
                'accurateInvoiceNo' => $hasInvCol ? ($order->accurate_invoice_no ?: null) : null,
                'orderChannel' => $hasChannelCol ? ($order->order_channel ?: 'ONLINE') : 'ONLINE',
                'status' => $order->order_status ?? $order->status ?? '-',
                'grandTotal' => 'Rp ' . number_format($numericTotal, 0, ',', '.'),
                'numericGrandTotal' => $numericTotal,
                'businessUnitId' => $hasBuCol ? ($order->business_unit_id ? (int) $order->business_unit_id : null) : null,
                'businessUnitName' => $order->businessUnit?->name,
                'customerName' => $order->user?->name ?? 'Walk-in / Guest',
                'date' => $order->created_at?->format('d M Y, H:i'),
                'alreadyLinked' => array_key_exists($oid, $linkedMap),
                'linkedCloserName' => $linkedMap[$oid] ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'orders' => $items,
        ]);
    }

    /**
     * Ambil info lengkap unit Second (termasuk IMEI penuh khusus CS) untuk hidrasi real-time WS.
     */
    public function unitInfo(int $unitId): JsonResponse
    {
        $unit = ProductSerialNumber::with(ChatProductService::unitEagerRelations())->find($unitId);
        if (!$unit) {
            return response()->json(['message' => 'Unit tidak ditemukan.'], 404);
        }

        $product = $this->chatProductService->resolveProductForUnit($unit);
        $formatted = $this->chatProductService->formatProductPayload($product, $unit, null, 'cs');

        return response()->json([
            'success' => true,
            'product' => $formatted,
        ]);
    }

    /**
     * Polling pengaman pesan masuk pelanggan (Fallback jika WebSocket terputus / tab background)
     */
    public function pollMessages(Request $request): JsonResponse
    {
        $afterId = (int) $request->input('after_id', 0);
        $activeConvId = (int) $request->input('active_conv_id', 0);

        $maxId = Message::max('id') ?? 0;
        if ($afterId >= $maxId && $afterId > 0) {
            return response()->json([
                'hasNew' => false,
                'maxId' => $maxId,
                'messages' => [],
            ]);
        }

        // Jika afterId = 0 (inisialisasi awal), cukup kembalikan maxId saat ini
        if ($afterId === 0) {
            return response()->json([
                'hasNew' => false,
                'maxId' => $maxId,
                'messages' => [],
            ]);
        }

        $hasMsgSnCol = $this->chatProductService->hasMessageSerialColumn();
        $hasConvSnCol = $this->chatProductService->hasConversationSerialColumn();
        $relations = [
            'user',
            'conversation.productAccurate.businessUnit',
            'conversation.productAccurate.media',
            'conversation.productAccurate.product.media',
            'conversation.productAccurate.productVariants.media',
            'conversation.productAccurate.secondProductVariants.media',
            'conversation.productAccurate.warehouseStocks',
            'media',
            'productAccurate.businessUnit',
            'productAccurate.media',
            'productAccurate.product.media',
            'productAccurate.productVariants.media',
            'productAccurate.secondProductVariants.media',
            'productAccurate.warehouseStocks',
        ];
        if ($hasMsgSnCol) {
            $relations[] = 'productSerialNumber.warehouse';
            $relations[] = 'productSerialNumber.businessUnit';
        }
        if ($hasConvSnCol) {
            $relations[] = 'conversation.productSerialNumber.warehouse';
            $relations[] = 'conversation.productSerialNumber.businessUnit';
        }

        $newMessages = Message::with($relations)
            ->where('id', '>', $afterId)
            ->whereIn('sender_type', ['customer', 'guest'])
            ->orderBy('id', 'asc')
            ->limit(25)
            ->get();

        $msgProducts = $newMessages->pluck('productAccurate')
            ->merge($newMessages->pluck('conversation.productAccurate'))
            ->filter();
        $msgUnits = collect();
        if ($hasMsgSnCol) {
            $msgUnits = $msgUnits->merge($newMessages->pluck('productSerialNumber')->filter());
        }
        if ($hasConvSnCol) {
            $msgUnits = $msgUnits->merge($newMessages->pluck('conversation.productSerialNumber')->filter());
        }
        $precomputed = $this->chatProductService->buildPrecomputedContext($msgProducts, $msgUnits);

        $formatted = $newMessages->map(function ($msg) use ($activeConvId, $hasMsgSnCol, $hasConvSnCol, $precomputed) {
            $senderName = $msg->user?->name
                ?? ($msg->conversation?->guest_name ?: 'Pelanggan');

            $msgUnit = $hasMsgSnCol ? $msg->productSerialNumber : null;
            $productInfo = $this->formatMessageProduct($msg->productAccurate, $msgUnit, $msg->metadata ?? null, $precomputed, 'cs');
            $convUnit = $hasConvSnCol ? $msg->conversation?->productSerialNumber : null;
            $convProduct = $msg->conversation?->productAccurate || $convUnit
                ? $this->chatProductService->formatConversationProductSummary(
                    $msg->conversation?->productAccurate,
                    $convUnit,
                    $precomputed
                )
                : null;
            $attachments = $this->formatMessageAttachments($msg);

            return [
                'id' => $msg->id,
                'conversationId' => (int) $msg->conversation_id,
                'sender' => $senderName,
                'user' => $senderName,
                'message' => $msg->message ?: ($msg->product_accurate_id ? 'Menanyakan rekomendasi produk' : 'Mengirim lampiran...'),
                'text' => $msg->message ?: ($msg->product_accurate_id ? 'Menanyakan rekomendasi produk' : 'Mengirim lampiran...'),
                'time' => $msg->created_at?->format('H:i') ?? '',
                'createdAtIso' => $msg->created_at?->toIso8601String(),
                'timestampMs' => $msg->created_at ? ($msg->created_at->getTimestamp() * 1000) : 0,
                'senderType' => $msg->sender_type,
                'isActiveConv' => (int) $msg->conversation_id === (int) $activeConvId,
                'product' => $productInfo,
                'convProduct' => $convProduct,
                'attachments' => $attachments,
                'metadata' => $msg->metadata ?? null,
            ];
        });

        return response()->json([
            'hasNew' => $newMessages->isNotEmpty(),
            'maxId' => $maxId,
            'messages' => $formatted,
        ]);
    }

    /**
     * Bersihkan seluruh isi pesan pada 1 percakapan (room & lead CRM tetap dipertahankan).
     */
    public function clearMessages(Conversation $conversation): JsonResponse
    {
        if ($denied = $this->ensureCanClearChat()) {
            return $denied;
        }

        $deletedMessages = 0;

        DB::transaction(function () use ($conversation, &$deletedMessages) {
            Message::where('conversation_id', $conversation->id)
                ->orderBy('id')
                ->chunkById(200, function ($messages) use (&$deletedMessages) {
                    foreach ($messages as $msg) {
                        $msg->delete();
                        $deletedMessages++;
                    }
                });
        });

        return response()->json([
            'success' => true,
            'deleted_messages' => $deletedMessages,
            'message' => "Berhasil membersihkan {$deletedMessages} pesan pada percakapan ini.",
        ]);
    }

    /**
     * Hapus 1 percakapan beserta seluruh pesannya (lead CRM tetap aman karena nullOnDelete).
     */
    public function destroyConversation(Conversation $conversation): JsonResponse
    {
        if ($denied = $this->ensureCanClearChat()) {
            return $denied;
        }

        $deletedMessages = 0;

        DB::transaction(function () use ($conversation, &$deletedMessages) {
            Message::where('conversation_id', $conversation->id)
                ->orderBy('id')
                ->chunkById(200, function ($messages) use (&$deletedMessages) {
                    foreach ($messages as $msg) {
                        $msg->delete();
                        $deletedMessages++;
                    }
                });

            $conversation->delete();
        });

        return response()->json([
            'success' => true,
            'deleted_messages' => $deletedMessages,
            'message' => "Percakapan dan {$deletedMessages} pesan berhasil dihapus.",
        ]);
    }

    /**
     * Bersihkan banyak percakapan sekaligus berdasarkan cakupan (closed_only, guest_only, atau all).
     */
    public function bulkClearConversations(Request $request): JsonResponse
    {
        if ($denied = $this->ensureCanClearChat()) {
            return $denied;
        }

        $validated = $request->validate([
            'scope' => 'required|string|in:closed_only,guest_only,all',
            'confirm_text' => 'nullable|string|max:50',
        ]);

        $scope = $validated['scope'];

        if ($scope === 'all' && strtoupper(trim((string) ($validated['confirm_text'] ?? ''))) !== 'HAPUS') {
            return response()->json([
                'success' => false,
                'message' => 'Untuk menghapus seluruh percakapan, ketik HAPUS sebagai konfirmasi.',
            ], 422);
        }

        $deletedConversations = 0;
        $deletedMessages = 0;

        DB::transaction(function () use ($scope, &$deletedConversations, &$deletedMessages) {
            $query = Conversation::query()->orderBy('id');

            if ($scope === 'closed_only') {
                $query->where(function ($q) {
                    $q->where('status', 'closed')
                        ->orWhereIn('closing_status', ['deal', 'won', 'lost']);
                });
            } elseif ($scope === 'guest_only') {
                $query->whereNull('user_id');
            }

            $query->chunkById(100, function ($conversations) use (&$deletedConversations, &$deletedMessages) {
                foreach ($conversations as $conv) {
                    Message::where('conversation_id', $conv->id)
                        ->orderBy('id')
                        ->chunkById(200, function ($messages) use (&$deletedMessages) {
                            foreach ($messages as $msg) {
                                $msg->delete();
                                $deletedMessages++;
                            }
                        });

                    $conv->delete();
                    $deletedConversations++;
                }
            });
        });

        return response()->json([
            'success' => true,
            'deleted_conversations' => $deletedConversations,
            'deleted_messages' => $deletedMessages,
            'message' => "Berhasil menghapus {$deletedConversations} percakapan dan {$deletedMessages} pesan.",
        ]);
    }

    protected function ensureCanClearChat(): ?JsonResponse
    {
        Conversation::ensureClearPermissionExist();

        if (!Conversation::userCanClear(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin (clear-cs-chat) untuk membersihkan chat.',
            ], 403);
        }

        return null;
    }
}
