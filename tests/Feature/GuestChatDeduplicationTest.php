<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GuestChatDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Event::fake([MessageSent::class]);
    }

    public function test_guest_with_same_device_id_reuses_open_conversation_and_updates_name(): void
    {
        $deviceId = 'browser_dev_1234567890abcdef';

        $first = $this->postJson('/api/chat/init', [
            'guest_name' => 'Budi',
            'guest_device_id' => $deviceId,
        ])->assertOk()
            ->assertJsonPath('data.is_reused', false)
            ->assertJsonPath('data.guest_name', 'Budi')
            ->assertJsonPath('data.guest_device_id', $deviceId);

        $convId = $first->json('data.conversation_id');
        $guestToken = $first->json('data.guest_token');

        // Refresh browser & submit nama baru tanpa mengirim guest_token (hanya guest_device_id)
        $second = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->postJson('/api/chat/init', [
                'guest_name' => 'Budi Pratama',
                'guest_device_id' => $deviceId,
            ])->assertOk()
            ->assertJsonPath('data.is_reused', true)
            ->assertJsonPath('data.conversation_id', $convId)
            ->assertJsonPath('data.guest_token', $guestToken)
            ->assertJsonPath('data.guest_name', 'Budi Pratama');

        $this->assertNotNull($second->json('data.guest_token'));
        $this->assertSame(1, Conversation::count());
    }

    public function test_guest_refresh_before_sending_message_reuses_empty_ghost_session(): void
    {
        $server = ['REMOTE_ADDR' => '203.0.113.10'];
        $headers = ['User-Agent' => 'ChromeTest/1.0'];

        $first = $this->withServerVariables($server)
            ->withHeaders($headers)
            ->postJson('/api/chat/init', [
                'guest_name' => 'Siti',
            ])->assertOk()
            ->assertJsonPath('data.is_reused', false);

        $convId = $first->json('data.conversation_id');

        // Refresh sebelum sempat kirim pesan & tanpa kirim token/device_id
        $this->withServerVariables($server)
            ->withHeaders($headers)
            ->postJson('/api/chat/init', [
                'guest_name' => 'Siti Rahma',
            ])->assertOk()
            ->assertJsonPath('data.is_reused', true)
            ->assertJsonPath('data.conversation_id', $convId)
            ->assertJsonPath('data.guest_name', 'Siti Rahma');

        $this->assertSame(1, Conversation::count());
    }

    public function test_anti_hijacking_creates_new_conversation_after_guest_sends_message_or_sets_phone(): void
    {
        $serverA = ['REMOTE_ADDR' => '203.0.113.20'];
        $headersA = ['User-Agent' => 'SafariTest/1.0'];

        $guest1 = $this->withServerVariables($serverA)
            ->withHeaders($headersA)
            ->postJson('/api/chat/init', [
                'guest_name' => 'Rina',
            ])->assertOk();

        $conv1Id = $guest1->json('data.conversation_id');
        $token1 = $guest1->json('data.guest_token');

        // Guest 1 mengirim pesan pribadi
        $this->withServerVariables($serverA)
            ->withHeaders(array_merge($headersA, ['X-Guest-Token' => $token1]))
            ->postJson("/api/v1/mobile/chat/conversations/{$conv1Id}/messages", [
                'message' => 'Halo kak, nomor HP saya 0812xxxx mau tanya stok.',
            ])->assertStatus(201);

        // Klien lain di IP + UA + nama yang sama (tanpa token/device_id) TIDAK boleh masuk ke chat Guest 1
        $guest2 = $this->withServerVariables($serverA)
            ->withHeaders($headersA)
            ->postJson('/api/chat/init', [
                'guest_name' => 'Rina',
            ])->assertOk()
            ->assertJsonPath('data.is_reused', false);

        $conv2Id = $guest2->json('data.conversation_id');
        $token2 = $guest2->json('data.guest_token');

        $this->assertNotSame($conv1Id, $conv2Id);
        $this->assertSame(2, Conversation::count());

        // Coba baca riwayat Guest 1 memakai token Guest 2 -> wajib 403
        $this->withHeaders(['X-Guest-Token' => $token2])
            ->getJson("/api/v1/mobile/chat/conversations/{$conv1Id}/messages")
            ->assertStatus(403);

        // Sesi kosong dengan guest_phone tidak boleh di-reuse tanpa token
        $serverB = ['REMOTE_ADDR' => '203.0.113.21'];
        $headersB = ['User-Agent' => 'EdgeTest/1.0'];

        $guestPhone1 = $this->withServerVariables($serverB)
            ->withHeaders($headersB)
            ->postJson('/api/chat/init', [
                'guest_name' => 'Andi',
                'guest_phone' => '081234567890',
            ])->assertOk();

        $guestPhone2 = $this->withServerVariables($serverB)
            ->withHeaders($headersB)
            ->postJson('/api/chat/init', [
                'guest_name' => 'Andi',
            ])->assertOk()
            ->assertJsonPath('data.is_reused', false);

        $this->assertNotSame($guestPhone1->json('data.conversation_id'), $guestPhone2->json('data.conversation_id'));
    }

    public function test_short_guest_device_id_is_ignored_and_never_matches_another_guest(): void
    {
        $first = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])
            ->withHeaders(['User-Agent' => 'AgentOne/1.0'])
            ->postJson('/api/chat/init', [
                'guest_name' => 'Tamu 1',
                'guest_device_id' => 'short-id-123',
            ])->assertOk();

        $second = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])
            ->withHeaders(['User-Agent' => 'AgentTwo/1.0'])
            ->postJson('/api/chat/init', [
                'guest_name' => 'Tamu 2',
                'guest_device_id' => 'short-id-123',
            ])->assertOk()
            ->assertJsonPath('data.is_reused', false);

        $this->assertNotSame('short-id-123', $first->json('data.guest_device_id'));
        $this->assertNotSame($first->json('data.conversation_id'), $second->json('data.conversation_id'));
        $this->assertSame(2, Conversation::count());
    }

    public function test_logged_in_user_claims_open_guest_conversation_via_guest_device_id(): void
    {
        $deviceId = 'browser_claim_1234567890abcdef';

        $guest = $this->postJson('/api/chat/init', [
            'guest_name' => 'Dina',
            'guest_device_id' => $deviceId,
        ])->assertOk();

        $convId = $guest->json('data.conversation_id');
        $guestToken = $guest->json('data.guest_token');

        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson("/api/v1/mobile/chat/conversations/{$convId}/messages", [
                'message' => 'Tanya cicilan iPhone 15',
            ])->assertStatus(201);

        $user = User::create([
            'name' => 'Dina Customer',
            'email' => 'dina.customer@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/chat/init', [
                'guest_device_id' => $deviceId,
            ])->assertOk()
            ->assertJsonPath('data.is_reused', true)
            ->assertJsonPath('data.conversation_id', $convId);

        $this->assertSame($user->id, Conversation::findOrFail($convId)->user_id);
        $this->assertSame(1, Conversation::count());
    }
}
