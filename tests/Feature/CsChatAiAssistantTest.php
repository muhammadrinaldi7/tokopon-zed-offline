<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Jobs\GenerateCsChatAiReplyJob;
use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\EcommerceProductExclusion;
use App\Models\Message;
use App\Models\ProductAccurate;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\CsChatAiService;
use App\Services\CsChatAiToolRegistry;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CsChatAiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private BusinessUnit $syihabBu;

    private Warehouse $whBjm;

    private Warehouse $whBjb;

    private ProductAccurate $normalProduct;

    private User $csUser;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();
        EcommerceCatalogExclusionService::clearCache();
        Event::fake([MessageSent::class]);

        config()->set('services.ninerouter.api_key', 'test-ninerouter-key-123');
        config()->set('services.ninerouter.base_url', 'https://api.9router.test/v1');
        config()->set('services.ninerouter.model', 'openai/gpt-4o-mini');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $csRole = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $csRole->syncPermissions([$accessCsChat]);

        $this->csUser = User::create([
            'name' => 'Rina CS',
            'email' => 'rina.ai@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        $this->csUser->assignRole($csRole);

        $this->syihabBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'BARU',
            ]
        );

        $this->whBjm = Warehouse::create([
            'warehouse_id' => 9201,
            'name' => 'Syihab Banjarmasin',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 1,
        ]);

        $this->whBjb = Warehouse::create([
            'warehouse_id' => 9202,
            'name' => 'Syihab Banjarbaru',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarbaru',
            'fulfillment_priority' => 2,
        ]);

        $this->normalProduct = ProductAccurate::create([
            'accurate_id' => 'ACC-AI-01',
            'database_source' => 'syihab',
            'item_no' => 'IPH15-128-BLK',
            'name' => 'IPHONE 15 128GB BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12500000,
            'stock' => 25,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $this->whBjm->id,
            'variant_id' => $this->normalProduct->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 17,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjb->id,
            'variant_id' => $this->normalProduct->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 8,
        ]);

        $this->conversation = Conversation::create([
            'guest_token' => 'guest_' . str_repeat('b', 48),
            'guest_name' => 'Budi Tamu',
            'status' => 'open',
        ]);
    }

    public function test_catalog_tool_hides_stock_quantity_returns_branches_and_respects_exclusions(): void
    {
        $bundling = ProductAccurate::create([
            'accurate_id' => 'ACC-AI-02',
            'database_source' => 'syihab',
            'item_no' => 'IPH15-128-BLK-BDL',
            'name' => 'IPHONE 15 128GB BLACK BUNDLING',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12900000,
            'stock' => 5,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjm->id,
            'variant_id' => $bundling->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 5,
        ]);

        EcommerceProductExclusion::create([
            'rule_type' => EcommerceProductExclusion::TYPE_KEYWORD,
            'match_field' => 'name',
            'keyword' => 'BUNDLING',
            'is_active' => true,
        ]);
        EcommerceCatalogExclusionService::clearCache();

        $didEscalate = false;
        $json = app(CsChatAiToolRegistry::class)->executeTool(
            'search_catalog_products',
            ['query' => 'iphone 15'],
            $this->conversation,
            true,
            $didEscalate
        );

        $decoded = json_decode($json, true);

        $this->assertFalse($didEscalate);
        $this->assertSame(1, $decoded['found']);
        $this->assertSame('Tersedia (Ready)', $decoded['products'][0]['availability']);
        $this->assertContains('Syihab Banjarmasin', $decoded['products'][0]['available_branches']);
        $this->assertContains('Syihab Banjarbaru', $decoded['products'][0]['available_branches']);
        $this->assertArrayNotHasKey('available_count', $decoded['products'][0]);
        $this->assertArrayNotHasKey('branch_details', $decoded['products'][0]);
        $this->assertStringNotContainsString('17', $json);
        $this->assertStringNotContainsString('BUNDLING', $json);
    }

    public function test_unassigned_auto_dispatches_job_executes_tool_calling_and_pauses_when_cs_claims(): void
    {
        Queue::fake();

        $settings = app(SettingService::class);
        $settings->set('cs_ai_enabled', true, 'boolean');
        $settings->set('cs_ai_mode', 'unassigned_auto', 'string');
        $settings->set('cs_ai_hide_stock_quantity', true, 'boolean');
        $settings->set('cs_ai_debounce_seconds', 0, 'integer');

        $sendResp = $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->postJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/messages", [
                'message' => 'Kak, iPhone 15 128 ready di cabang mana?',
            ])
            ->assertStatus(201);

        $triggerMsgId = (int) $sendResp->json('data.id');
        Queue::assertPushed(GenerateCsChatAiReplyJob::class, function ($job) use ($triggerMsgId) {
            return $job->conversationId === $this->conversation->id
                && $job->triggerMessageId === $triggerMsgId
                && $job->debounceSeconds === 0;
        });

        Http::fake([
            'https://api.9router.test/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => '',
                                'tool_calls' => [
                                    [
                                        'id' => 'call_prod_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'search_catalog_products',
                                            'arguments' => json_encode(['query' => 'iphone 15 128']),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Halo kak! iPhone 15 128GB Black tersedia di cabang Syihab Banjarmasin dan Syihab Banjarbaru seharga Rp 12.500.000.',
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $aiMsg = app(CsChatAiService::class)->sendAutoReplyForConversation($this->conversation->id, $triggerMsgId);

        $this->assertNotNull($aiMsg);
        $this->assertSame('cs', $aiMsg->sender_type);
        $this->assertNull($aiMsg->user_id);
        $this->assertTrue((bool) data_get($aiMsg->metadata, 'is_ai'));
        $this->assertSame(1, $this->conversation->fresh()->ai_reply_count);

        // CS manusia klaim chat -> AI otomatis dijeda
        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.claim', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('aiPaused', true)
            ->assertJsonPath('aiPausedReason', 'cs_claimed');

        $this->assertTrue($this->conversation->fresh()->ai_paused);
        $this->assertSame(0, $this->conversation->fresh()->ai_reply_count);

        // Pesan baru dari customer setelah CS handle tidak boleh memicu job AI lagi
        Queue::fake();
        $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->postJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/messages", [
                'message' => 'Oke kak, terima kasih infonya.',
            ])
            ->assertStatus(201);

        Queue::assertNotPushed(GenerateCsChatAiReplyJob::class);
    }

    public function test_escalation_tool_pauses_ai_on_conversation(): void
    {
        $settings = app(SettingService::class);
        $settings->set('cs_ai_enabled', true, 'boolean');
        $settings->set('cs_ai_mode', 'unassigned_auto', 'string');

        $customerMsg = Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'Saya mau komplain garansi, tolong sambungkan ke admin manusia.',
        ]);

        Http::fake([
            'https://api.9router.test/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => '',
                                'tool_calls' => [
                                    [
                                        'id' => 'call_esc_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'escalate_to_human_cs',
                                            'arguments' => json_encode(['reason' => 'Komplain garansi spesifik']),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Baik kak, pesan kakak sudah saya teruskan ke tim CS manusia agar segera dibantu ya.',
                            ],
                        ],
                    ],
                ], 200),
        ]);

        app(CsChatAiService::class)->sendAutoReplyForConversation($this->conversation->id, $customerMsg->id);

        $fresh = $this->conversation->fresh();
        $this->assertTrue($fresh->ai_paused);
        $this->assertSame('ai_escalated', $fresh->ai_paused_reason);
    }

    public function test_copilot_draft_toggle_ai_and_settings_endpoint(): void
    {
        $this->actingAs($this->csUser)
            ->post(route('crm.settings.ai-cs'), [
                'enabled' => true,
                'mode' => 'copilot_only',
                'model' => 'openai/gpt-4o-mini',
                'hide_stock_quantity' => true,
                'max_consecutive_replies' => 5,
                'debounce_seconds' => 2,
                'bot_name' => 'AI Syihab Helper',
                'custom_instructions' => 'Panggil pelanggan dengan kak.',
            ])
            ->assertRedirect();

        $cfg = app(CsChatAiService::class)->getConfig();
        $this->assertTrue($cfg['enabled']);
        $this->assertSame('copilot_only', $cfg['mode']);
        $this->assertTrue($cfg['hide_stock_quantity']);
        $this->assertSame('AI Syihab Helper', $cfg['bot_name']);

        Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'Halo kak',
        ]);
        $initialCount = Message::where('conversation_id', $this->conversation->id)->count();

        Http::fake([
            'https://api.9router.test/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Halo kak! Ada produk yang sedang dicari hari ini?',
                        ],
                    ],
                ],
            ], 200),
        ]);

        // Copilot draft tidak boleh menyimpan pesan ke tabel messages
        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.ai-draft', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('draft', 'Halo kak! Ada produk yang sedang dicari hari ini?');

        $this->assertSame($initialCount, Message::where('conversation_id', $this->conversation->id)->count());

        // Toggle pause & resume per room
        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.toggle-ai', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('aiPaused', true);

        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.toggle-ai', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('aiPaused', false);
    }

    public function test_unassigned_auto_executes_after_response_without_writing_to_database_jobs_table(): void
    {
        config(['queue.default' => 'database']);

        $settings = app(SettingService::class);
        $settings->set('cs_ai_enabled', true, 'boolean');
        $settings->set('cs_ai_mode', 'unassigned_auto', 'string');
        $settings->set('cs_ai_debounce_seconds', 3, 'integer');

        Http::fake([
            'https://api.9router.test/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Halo kak! Toko kami buka setiap hari pukul 09.00 - 22.00 WITA.',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->postJson(
            "/api/v1/mobile/chat/conversations/{$this->conversation->id}/messages",
            ['message' => 'Halo kak, toko buka jam berapa?'],
            ['X-Guest-Token' => $this->conversation->guest_token]
        )->assertStatus(201);

        if (Schema::hasTable('jobs')) {
            $this->assertSame(0, DB::table('jobs')->count());
        }

        $aiReply = Message::where('conversation_id', $this->conversation->id)
            ->where('sender_type', 'cs')
            ->latest('id')
            ->first();

        $this->assertNotNull($aiReply);
        $this->assertTrue((bool) data_get($aiReply->metadata, 'is_ai'));
        $this->assertSame('Halo kak! Toko kami buka setiap hari pukul 09.00 - 22.00 WITA.', $aiReply->message);
    }
}
