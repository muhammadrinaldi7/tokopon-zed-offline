<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\CrmPipelineStage;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CrmMekariFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Conversation $conversation;

    private CrmLead $lead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        foreach (['access-cs-chat', 'view-crm-pipeline', 'view-all-crm-leads', 'manage-crm-settings'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
        $adminRole->givePermissionTo(['access-cs-chat', 'view-crm-pipeline', 'view-all-crm-leads', 'manage-crm-settings']);

        $this->admin = User::factory()->create(['name' => 'CS Admin']);
        $this->admin->assignRole($adminRole);

        $this->conversation = Conversation::create([
            'guest_token' => 'tok-mekari-1',
            'guest_name' => 'Rinaldi',
            'guest_phone' => '089523196044',
            'status' => 'open',
        ]);

        $stage = CrmPipelineStage::create([
            'name' => 'New Lead',
            'slug' => 'new-lead',
            'color' => 'slate',
            'stage_type' => CrmPipelineStage::TYPE_OPEN,
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->lead = CrmLead::create([
            'stage_id' => $stage->id,
            'conversation_id' => $this->conversation->id,
            'assigned_to_user_id' => $this->admin->id,
            'customer_name' => 'Rinaldi',
            'customer_phone' => '089523196044',
            'temperature' => 'hot',
            'interest_type' => 'new',
            'source' => 'mobile_chat',
        ]);

        config()->set('services.qontak.api_url', 'https://api.mekari.test/qontak/chat/v1/broadcasts/whatsapp/direct');
        config()->set('services.qontak.client_id', 'test-client-id');
        config()->set('services.qontak.client_secret', 'test-client-secret');
        config()->set('services.qontak.integration_id', 'chan-default-uuid');
    }

    public function test_default_mode_is_mekari_web_and_returns_payload_in_chat_and_pipeline(): void
    {
        $chatResp = $this->actingAs($this->admin)
            ->get(route('crm.chat', ['active' => $this->conversation->id]))
            ->assertOk();

        $chatProps = $chatResp->original->getData()['page']['props'];
        $this->assertSame('mekari_web', $chatProps['waFollowUpConfig']['mode']);
        $this->assertSame('https://chat.qontak.com/inbox', $chatProps['activeConversation']['waFollowUp']['mekariInboxUrl']);
        $this->assertSame('6289523196044', $chatProps['activeConversation']['waFollowUp']['phone']);

        $pipelineResp = $this->actingAs($this->admin)
            ->get(route('crm.pipeline'))
            ->assertOk();

        $pipelineProps = $pipelineResp->original->getData()['page']['props'];
        $this->assertSame('mekari_web', $pipelineProps['waFollowUpConfig']['mode']);
        $this->assertSame('https://chat.qontak.com/inbox', $pipelineProps['leads'][0]['waFollowUp']['mekariInboxUrl']);
    }

    public function test_saving_hybrid_settings_and_sending_mekari_template_saves_room_id(): void
    {
        $this->actingAs($this->admin)
            ->post(route('crm.settings.global'), [
                'cs_phone' => '081298765432',
                'crm_wa_followup_mode' => 'mekari_api',
                'crm_mekari_inbox_url' => 'https://chat.qontak.com/inbox',
                'crm_mekari_followup_template_id' => 'tpl-followup-uuid',
                'crm_mekari_channel_integration_id' => '',
            ])
            ->assertRedirect();

        Http::fake([
            'https://api.mekari.test/qontak/chat/v1/broadcasts/whatsapp/direct' => Http::response([
                'status' => 'success',
                'data' => [
                    'id' => 'bc-1',
                    'room_id' => 'room-uuid-999',
                ],
            ], 200),
        ]);

        $resp = $this->actingAs($this->admin)
            ->postJson(route('crm.chat.mekari-followup', $this->conversation->id), [
                'action' => 'send_template',
                'topic' => 'iPhone 15 128GB',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('room_id', 'room-uuid-999')
            ->assertJsonPath('open_url', 'https://chat.qontak.com/inbox/room-uuid-999');

        $this->assertSame('room-uuid-999', $this->conversation->fresh()->qontak_room_id);

        Http::assertSent(function ($request) {
            return str_starts_with($request->header('Authorization')[0] ?? '', 'hmac username="test-client-id"')
                && $request['to_number'] === '6289523196044'
                && $request['message_template_id'] === 'tpl-followup-uuid'
                && $request['channel_integration_id'] === 'chan-default-uuid';
        });

        // Follow-up berikutnya dari Pipeline otomatis membuka room_id tersimpan
        $this->actingAs($this->admin)
            ->postJson(route('crm.pipeline.leads.mekari-followup', $this->lead->id), [
                'action' => 'log_open',
                'topic' => 'Cek kabar DP',
            ])
            ->assertOk()
            ->assertJsonPath('open_url', 'https://chat.qontak.com/inbox/room-uuid-999');

        $this->assertSame(2, $this->lead->activities()->where('activity_type', 'whatsapp_followup')->count());
        $this->assertSame('mekari_api', app(SettingService::class)->get('crm_wa_followup_mode'));
    }
}
