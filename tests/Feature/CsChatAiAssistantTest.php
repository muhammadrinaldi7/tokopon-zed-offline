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
        // Catatan: karena Laravel test container menyimpan terminatingCallbacks antar request dalam 1 test method,
        // kita pastikan tidak ada job yang di-dispatch untuk ID pesan setelah CS klaim chat.
        Queue::fake();
        $afterClaimResp = $this->postJson(
            "/api/v1/mobile/chat/conversations/{$this->conversation->id}/messages",
            ['message' => 'Oke kak, terima kasih infonya.'],
            ['X-Guest-Token' => $this->conversation->guest_token]
        )->assertStatus(201);

        $afterClaimMsgId = (int) $afterClaimResp->json('data.id');
        Queue::assertNotPushed(GenerateCsChatAiReplyJob::class, function ($job) use ($afterClaimMsgId) {
            return $job->triggerMessageId === $afterClaimMsgId;
        });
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
        $manageCrmSettings = Permission::firstOrCreate(['name' => 'manage-crm-settings', 'guard_name' => 'web']);
        $this->csUser->givePermissionTo($manageCrmSettings);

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

        // Tanpa permission use-cs-chat-ai, endpoint AI draft & toggle wajib 403 dan prop canUseAi = false
        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.ai-draft', $this->conversation->id))
            ->assertStatus(403);
        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.toggle-ai', $this->conversation->id))
            ->assertStatus(403);

        $pageWithoutPerm = $this->actingAs($this->csUser)
            ->get(route('crm.chat', ['active' => $this->conversation->id]))
            ->assertOk();
        $this->assertFalse($pageWithoutPerm->original->getData()['page']['props']['canUseAi']);

        $useCsChatAi = Permission::firstOrCreate(['name' => 'use-cs-chat-ai', 'guard_name' => 'web']);
        $this->csUser->givePermissionTo($useCsChatAi);

        $pageWithPerm = $this->actingAs($this->csUser)
            ->get(route('crm.chat', ['active' => $this->conversation->id]))
            ->assertOk();
        $this->assertTrue($pageWithPerm->original->getData()['page']['props']['canUseAi']);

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

        // Saat cs_ai_enabled dimatikan global di Pengaturan CRM, kedua endpoint wajib 403 walau user punya permission & API key aktif
        app(SettingService::class)->set('cs_ai_enabled', false, 'boolean');

        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.ai-draft', $this->conversation->id))
            ->assertStatus(403);
        $this->actingAs($this->csUser)
            ->postJson(route('crm.chat.toggle-ai', $this->conversation->id))
            ->assertStatus(403);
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

    public function test_catalog_tool_blocks_ldu_demo_respects_bu_curation_and_groups_colors_with_base_model_hint(): void
    {
        app(SettingService::class)->set("ecommerce_active_categories_{$this->syihabBu->id}", json_encode(['HANDPHONE']), 'string');

        $feGraphite = ProductAccurate::create([
            'accurate_id' => 'ACC-S26-FE-G',
            'database_source' => 'syihab',
            'item_no' => 'SM-S26FE-256-GRP',
            'name' => 'HP SAMSUNG GALAXY S26 FE - 8/256GB - GRAPHITE',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 13999000,
            'stock' => 4,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjm->id,
            'variant_id' => $feGraphite->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 4,
        ]);

        $fePistachio = ProductAccurate::create([
            'accurate_id' => 'ACC-S26-FE-P',
            'database_source' => 'syihab',
            'item_no' => 'SM-S26FE-256-PST',
            'name' => 'HP SAMSUNG GALAXY S26 FE - 8/256GB - PISTACHIO',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 13999000,
            'stock' => 3,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjb->id,
            'variant_id' => $fePistachio->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 3,
        ]);

        $lduInHpCategory = ProductAccurate::create([
            'accurate_id' => 'ACC-S26-LDU-1',
            'database_source' => 'syihab',
            'item_no' => 'SM-S26-LDU-BLK',
            'name' => 'HP SAMSUNG GALAXY S26 LIVE DEMO (LDU) - 12/256GB - BLACK',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 1,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjm->id,
            'variant_id' => $lduInHpCategory->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 2,
        ]);

        $demoInLduCategory = ProductAccurate::create([
            'accurate_id' => 'ACC-S26-DEMO-2',
            'database_source' => 'syihab',
            'item_no' => 'SM-S26-DEMO-2',
            'name' => 'HP SAMSUNG GALAXY S26 DEMO UNIT',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'LDU SAMSUNG',
            'base_price' => 1000000,
            'stock' => 1,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjm->id,
            'variant_id' => $demoInLduCategory->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 1,
        ]);

        $uncuratedWatch = ProductAccurate::create([
            'accurate_id' => 'ACC-WATCH-7',
            'database_source' => 'syihab',
            'item_no' => 'SM-WATCH-7',
            'name' => 'SAMSUNG GALAXY WATCH 7 S26 EDITION',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'WEARABLE',
            'base_price' => 4500000,
            'stock' => 5,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjm->id,
            'variant_id' => $uncuratedWatch->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 5,
        ]);

        $didEscalate = false;
        $json = app(CsChatAiToolRegistry::class)->executeTool(
            'search_catalog_products',
            ['query' => 'samsung s26 biasa lah'],
            $this->conversation,
            true,
            $didEscalate
        );

        $decoded = json_decode($json, true);

        $this->assertFalse($didEscalate);
        $this->assertSame(1, $decoded['found']);
        $this->assertContains('GRAPHITE', $decoded['products'][0]['colors']);
        $this->assertContains('PISTACHIO', $decoded['products'][0]['colors']);
        $this->assertContains('Syihab Banjarmasin', $decoded['products'][0]['available_branches']);
        $this->assertContains('Syihab Banjarbaru', $decoded['products'][0]['available_branches']);
        $this->assertArrayHasKey('note', $decoded);
        $this->assertStringContainsString('biasa/reguler', $decoded['note']);
        $this->assertStringNotContainsString('LDU', $json);
        $this->assertStringNotContainsString('LIVE DEMO', $json);
        $this->assertStringNotContainsString('DEMO UNIT', $json);
        $this->assertStringNotContainsString('WATCH', $json);
        $this->assertStringNotContainsString('available_count', $json);
    }

    public function test_reply_sanitizer_strips_markdown_tables_and_formatting_while_preserving_masked_imei(): void
    {
        $raw = implode("\n", [
            '# Halo kak!',
            'Untuk **Samsung S26+** reguler *belum tersedia* ya:',
            '',
            '| Model | Penyimpanan | Harga |',
            '|---|---|---|',
            "| Samsung S26 FE | 8/256\u{202F}GB | Rp\u{202F}13.999.000 |",
            "| Samsung S26+ | 12/256\u{2011}GB | Rp 19.499.000 |",
            '',
            '---',
            'Contoh unit second: IMEI ****1234 dan IMEI 2: ****5678.',
        ]);

        $service = app(CsChatAiService::class);
        $sanitized = $service->sanitizeReplyForChat($raw);

        $this->assertStringNotContainsString('|', $sanitized);
        $this->assertStringNotContainsString('---', $sanitized);
        $this->assertDoesNotMatchRegularExpression('/(?<!\*)\*\*(?!\*)/', $sanitized);
        $this->assertStringNotContainsString('__', $sanitized);
        $this->assertStringNotContainsString('#', $sanitized);
        $this->assertStringNotContainsString("\u{202F}", $sanitized);
        $this->assertStringNotContainsString("\u{2011}", $sanitized);
        $this->assertStringContainsString('- Samsung S26 FE — 8/256 GB — Rp 13.999.000', $sanitized);
        $this->assertStringContainsString('- Samsung S26+ — 12/256-GB — Rp 19.499.000', $sanitized);
        $this->assertStringContainsString('S26+', $sanitized);
        $this->assertStringContainsString('****1234', $sanitized);
        $this->assertStringContainsString('****5678', $sanitized);

        Http::fake([
            'https://api.9router.test/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => $raw,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = $service->generateReply($this->conversation, true);

        $this->assertSame($sanitized, $result['reply']);
        Http::assertSent(fn($request) => $request['max_tokens'] === 450);
    }

    public function test_catalog_tool_handles_branch_confirmation_null_warehouse_city_and_missing_brand_without_false_unavailable(): void
    {
        $this->whBjb->update([
            'name' => 'Banjarbaru',
            'city' => null,
        ]);

        Warehouse::create([
            'warehouse_id' => 9203,
            'name' => 'Veteran',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 3,
        ]);

        $s25Black = ProductAccurate::create([
            'accurate_id' => 'ACC-S25-FE-BLK',
            'database_source' => 'syihab',
            'item_no' => 'SM-S25FE-256-BLK',
            'name' => 'HP S25 FE - 8/256GB - JET BLACK',
            'brandName' => null,
            'categoryName' => 'HANDPHONE',
            'base_price' => 11999000,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjb->id,
            'variant_id' => $s25Black->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 2,
        ]);

        $s25Blue = ProductAccurate::create([
            'accurate_id' => 'ACC-S25-FE-BLU',
            'database_source' => 'syihab',
            'item_no' => 'SM-S25FE-256-BLU',
            'name' => 'HP S25 FE - 8/256GB - ICE BLUE',
            'brandName' => null,
            'categoryName' => 'HANDPHONE',
            'base_price' => 11999000,
            'stock' => 1,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->whBjb->id,
            'variant_id' => $s25Blue->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 1,
        ]);

        $registry = app(CsChatAiToolRegistry::class);
        $didEscalate = false;

        // Case A: query menyertakan merek padahal brandName NULL, dan city = Banjarbaru saat kolom city NULL
        $resA = json_decode($registry->executeTool(
            'search_catalog_products',
            ['query' => 'Samsung S25 FE 8/256 GB', 'city' => 'Banjarbaru'],
            $this->conversation,
            true,
            $didEscalate
        ), true);

        $this->assertFalse($didEscalate);
        $this->assertSame(1, $resA['found']);
        $this->assertTrue($resA['products'][0]['is_available_at_requested_location']);
        $this->assertContains('Banjarbaru', $resA['products'][0]['matched_requested_branches']);
        $this->assertContains('Banjarbaru', $resA['products'][0]['available_branches']);
        $this->assertNotContains('Veteran', $resA['products'][0]['available_branches']);
        $this->assertContains('JET BLACK', $resA['products'][0]['colors']);
        $this->assertContains('ICE BLUE', $resA['products'][0]['colors']);

        // Case B: kalimat konfirmasi mentah pelanggan tanpa parameter city
        $resB = json_decode($registry->executeTool(
            'search_catalog_products',
            ['query' => 'Nah itu ada kak S25 FE 8/256 di banjarbaru'],
            $this->conversation,
            true,
            $didEscalate
        ), true);

        $this->assertSame(1, $resB['found']);
        $this->assertTrue($resB['products'][0]['is_available_at_requested_location']);
        $this->assertContains('Banjarbaru', $resB['products'][0]['available_branches']);

        // Case C: cabang yang stoknya memang 0 tidak boleh mengembalikan found: 0
        $resC = json_decode($registry->executeTool(
            'search_catalog_products',
            ['query' => 'S25 FE 8/256', 'city' => 'Veteran'],
            $this->conversation,
            true,
            $didEscalate
        ), true);

        $this->assertSame(1, $resC['found']);
        $this->assertFalse($resC['products'][0]['is_available_at_requested_location']);
        $this->assertSame(['Banjarbaru'], $resC['products'][0]['available_branches']);
        $this->assertStringContainsString('TIDAK tersedia di cabang Veteran', $resC['location_note']);

        // Case D: lookup cabang dengan nama cabang (warehouses.name), bukan hanya kolom city
        $resD = json_decode($registry->executeTool(
            'get_store_branches_and_hours',
            ['city' => 'Veteran'],
            $this->conversation,
            true,
            $didEscalate
        ), true);

        $this->assertCount(1, $resD['branches']);
        $this->assertSame('Veteran', $resD['branches'][0]['name']);
    }

    public function test_customer_whatsapp_handoff_uses_branch_wa_when_configured_and_falls_back_to_central_cs_phone(): void
    {
        app(SettingService::class)->set('ecommerce_cs_phone', '081156006464', 'string');

        $this->whBjb->update([
            'name' => 'Banjarbaru',
            'whatsapp' => '081234567890',
        ]);
        $this->whBjm->update([
            'name' => 'Veteran',
            'whatsapp' => null,
            'phone' => null,
        ]);

        Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'cs',
            'user_id' => null,
            'message' => 'Halo! Selamat datang di Syihab Store. Ada yang bisa kami bantu?',
        ]);
        Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'Kak S25 FE 8/256 di Banjarbaru ready?',
        ]);
        Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'cs',
            'user_id' => null,
            'metadata' => ['is_ai' => true],
            'message' => 'Ready di cabang Banjarbaru ya kak seharga Rp 11.999.000.',
        ]);

        $countBeforePreview = Message::where('conversation_id', $this->conversation->id)->count();

        // Preview bersifat read-only (tidak menambah pesan ke database)
        $previewResp = $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->getJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/whatsapp-handoff")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.target_type', 'branch')
            ->assertJsonPath('data.wa_phone', '6281234567890');

        $this->assertNotEmpty($previewResp->json('data.available_branches'));
        $this->assertSame($countBeforePreview, Message::where('conversation_id', $this->conversation->id)->count());

        // POST tanpa parameter cabang -> auto-deteksi Banjarbaru dari riwayat chat
        $postResp = $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->postJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/whatsapp-handoff")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.target_type', 'branch')
            ->assertJsonPath('data.wa_phone', '6281234567890');

        $waUrl = (string) $postResp->json('data.wa_url');
        $summaryText = (string) $postResp->json('data.summary_text');
        $firstRecordedMsgId = (int) $postResp->json('data.recorded_message_id');

        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $waUrl);
        $this->assertStringContainsString("#CHAT-{$this->conversation->id}", $summaryText);
        $this->assertStringNotContainsString('Selamat datang', $summaryText);
        $this->assertStringContainsString('Kak S25 FE 8/256 di Banjarbaru ready?', $summaryText);

        $freshConv = $this->conversation->fresh();
        $this->assertTrue((bool) $freshConv->ai_paused);
        $this->assertSame('customer_wa_handoff', $freshConv->ai_paused_reason);

        $savedMsg = Message::find($firstRecordedMsgId);
        $this->assertNotNull($savedMsg);
        $this->assertSame('wa_closing_handoff', data_get($savedMsg->metadata, 'card_type'));
        $this->assertSame('customer', data_get($savedMsg->metadata, 'handoff_source'));

        // Anti-spam: klik ulang dalam 2 menit memperbarui pesan yang sama (tidak duplikat)
        $repeatResp = $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->postJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/whatsapp-handoff")
            ->assertOk();

        $this->assertSame($firstRecordedMsgId, (int) $repeatResp->json('data.recorded_message_id'));

        // Cabang Veteran tidak punya WA -> otomatis fallback ke ecommerce_cs_phone (CS Pusat)
        $fallbackResp = $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->postJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/whatsapp-handoff", [
                'branch' => 'Veteran',
            ])
            ->assertOk()
            ->assertJsonPath('data.target_type', 'central_fallback')
            ->assertJsonPath('data.wa_phone', '6281156006464');

        $this->assertStringStartsWith('https://wa.me/6281156006464?text=', (string) $fallbackResp->json('data.wa_url'));
    }

    public function test_ai_cs_create_whatsapp_handoff_tool_attaches_card_metadata_and_pauses_ai(): void
    {
        $settings = app(SettingService::class);
        $settings->set('cs_ai_enabled', true, 'boolean');
        $settings->set('cs_ai_mode', 'unassigned_auto', 'string');
        $settings->set('ecommerce_cs_phone', '081156006464', 'string');

        $this->whBjb->update([
            'name' => 'Banjarbaru',
            'whatsapp' => '081234567890',
        ]);

        $customerMsg = Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'Kak saya mau lanjut ke WA buat pesan S25 FE di Banjarbaru ya.',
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
                                        'id' => 'call_wa_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'create_whatsapp_handoff',
                                            'arguments' => json_encode([
                                                'branch' => 'Banjarbaru',
                                                'product_name' => 'Samsung S25 FE 8/256GB',
                                            ]),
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
                                'content' => 'Baik kak, silakan tekan tombol Lanjut ke WhatsApp di bawah ya agar langsung terhubung ke cabang Banjarbaru dengan ringkasan chat kakak.',
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $aiMsg = app(CsChatAiService::class)->sendAutoReplyForConversation($this->conversation->id, $customerMsg->id);

        $this->assertNotNull($aiMsg);
        $this->assertSame('wa_closing_handoff', data_get($aiMsg->metadata, 'card_type'));
        $this->assertSame('ai', data_get($aiMsg->metadata, 'handoff_source'));
        $this->assertSame('6281234567890', data_get($aiMsg->metadata, 'wa_phone'));
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', (string) data_get($aiMsg->metadata, 'wa_url'));

        $fresh = $this->conversation->fresh();
        $this->assertTrue((bool) $fresh->ai_paused);
        $this->assertSame('ai_wa_handoff', $fresh->ai_paused_reason);
    }

    public function test_auto_greeting_and_ai_bot_name_always_use_syihab_store_branding(): void
    {
        $settings = app(SettingService::class);
        $settings->set('ecommerce_chat_autogreeting_enabled', true, 'boolean');
        $settings->set('ecommerce_chat_autogreeting_message', 'Halo! Selamat datang di Tokopon Store 👋', 'string');
        $settings->set('cs_ai_bot_name', 'Asisten AI Syihab & GSK', 'string');

        $initResp = $this->postJson('/api/v1/mobile/chat/init', [
            'guest_name' => 'Rani Tamu',
            'force_new' => true,
        ])->assertOk();

        $newConvId = (int) $initResp->json('data.conversation_id');
        $greeting = Message::where('conversation_id', $newConvId)->first();

        $this->assertNotNull($greeting);
        $this->assertStringContainsString('Selamat datang di Syihab Store', (string) $greeting->message);
        $this->assertStringNotContainsString('Tokopon', (string) $greeting->message);
        $this->assertStringNotContainsString('GSK', (string) $greeting->message);

        $cfg = app(CsChatAiService::class)->getConfig();
        $this->assertSame('Asisten AI Syihab Store', $cfg['bot_name']);

        // Pastikan WA handoff pada BU 2 (GSK Second) tetap memakai nama toko Syihab Store
        $secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'SECOND',
            ]
        );
        $secondConv = Conversation::create([
            'guest_token' => 'guest_' . str_repeat('c', 48),
            'guest_name' => 'Dedi',
            'business_unit_id' => $secondBu->id,
            'status' => 'open',
        ]);
        $handoff = app(\App\Services\CsChatWhatsAppHandoffService::class)->buildHandoffPayload($secondConv, [
            'source' => 'customer',
        ]);

        $this->assertSame('CS Pusat Syihab Store', $handoff['wa_label']);
        $this->assertStringContainsString('Halo Admin Syihab Store', $handoff['summary_text']);
        $this->assertStringNotContainsString('GSK', $handoff['wa_label']);
        $this->assertStringNotContainsString('GSK', $handoff['summary_text']);
    }
}
