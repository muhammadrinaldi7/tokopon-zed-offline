<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LiveChatVideoUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        config()->set('media-library.disk_name', 'public');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        foreach (['access-cs-chat', 'manage-crm-settings'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
        $adminRole->givePermissionTo(['access-cs-chat', 'manage-crm-settings']);

        $this->admin = User::factory()->create(['name' => 'CS Admin']);
        $this->admin->assignRole($adminRole);

        $this->conversation = Conversation::create([
            'guest_token' => 'tok-video-test-1234567890abcdef',
            'guest_name' => 'Budi',
            'guest_phone' => '081234567890',
            'status' => 'open',
        ]);
    }

    public function test_saving_chat_media_settings_exposes_config_in_crm_chat(): void
    {
        $this->actingAs($this->admin)
            ->post(route('crm.settings.global'), [
                'cs_phone' => '081298765432',
                'crm_chat_video_enabled' => true,
                'crm_chat_video_max_mb' => 25,
                'crm_chat_image_max_mb' => 8,
            ])
            ->assertRedirect();

        $settings = app(SettingService::class);
        $this->assertTrue((bool) $settings->get('crm_chat_video_enabled'));
        $this->assertSame(25, (int) $settings->get('crm_chat_video_max_mb'));
        $this->assertSame(8, (int) $settings->get('crm_chat_image_max_mb'));

        $resp = $this->actingAs($this->admin)
            ->get(route('crm.chat', ['active' => $this->conversation->id]))
            ->assertOk();

        $props = $resp->original->getData()['page']['props'];
        $this->assertTrue($props['chatMediaConfig']['video_enabled']);
        $this->assertSame(25, $props['chatMediaConfig']['video_max_mb']);
        $this->assertSame(8, $props['chatMediaConfig']['image_max_mb']);
    }

    public function test_cs_can_upload_mp4_within_configured_limit_and_rejected_above_limit(): void
    {
        app(SettingService::class)->set('crm_chat_video_enabled', '1', 'boolean', 'crm');
        app(SettingService::class)->set('crm_chat_video_max_mb', 1, 'integer', 'crm');

        $validVideo = UploadedFile::fake()->create('cek-fisik.mp4', 500, 'video/mp4');
        $this->actingAs($this->admin)
            ->post(route('crm.chat.send', $this->conversation->id), [
                'message' => 'Ini video cek fisiknya ya kak',
                'attachment' => $validVideo,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.attachments.0.isVideo', true)
            ->assertJsonPath('message.attachments.0.is_video', true);

        $tooBigVideo = UploadedFile::fake()->create('besar.mp4', 1500, 'video/mp4');
        $this->actingAs($this->admin)
            ->postJson(route('crm.chat.send', $this->conversation->id), [
                'attachment' => $tooBigVideo,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachment']);
    }

    public function test_disabling_video_upload_blocks_mp4_but_allows_image(): void
    {
        app(SettingService::class)->set('crm_chat_video_enabled', '0', 'boolean', 'crm');

        $video = UploadedFile::fake()->create('blok.mp4', 200, 'video/mp4');
        $this->actingAs($this->admin)
            ->postJson(route('crm.chat.send', $this->conversation->id), [
                'attachment' => $video,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachment']);

        $image = UploadedFile::fake()->image('foto.jpg', 100, 100);
        $this->actingAs($this->admin)
            ->post(route('crm.chat.send', $this->conversation->id), [
                'attachment' => $image,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.attachments.0.isImage', true);
    }

    public function test_mobile_api_accepts_video_and_returns_media_config_meta(): void
    {
        app(SettingService::class)->set('crm_chat_video_enabled', '1', 'boolean', 'crm');
        app(SettingService::class)->set('crm_chat_video_max_mb', 15, 'integer', 'crm');

        $video = UploadedFile::fake()->create('keluhan.mp4', 300, 'video/mp4');
        $this->withHeader('X-Guest-Token', 'tok-video-test-1234567890abcdef')
            ->post(route('api.mobile.chat.send', $this->conversation->id), [
                'message' => 'Cek layar berkedip',
                'attachment' => $video,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.attachments.0.is_video', true);

        $this->withHeader('X-Guest-Token', 'tok-video-test-1234567890abcdef')
            ->getJson(route('api.mobile.chat.messages', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('meta.media_config.video_enabled', true)
            ->assertJsonPath('meta.media_config.video_max_mb', 15)
            ->assertJsonPath('data.0.attachments.0.is_video', true);
    }
}
