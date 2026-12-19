<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CsChatClearPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu;
    protected User $csStaff;
    protected User $authorizedUser;

    protected function setUp(): void
    {
        parent::setUp();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permAccess = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $permClear = Permission::firstOrCreate(['name' => Conversation::PERMISSION_CLEAR_CHAT, 'guard_name' => 'web']);

        $staffRole = Role::firstOrCreate(['name' => 'cs_staff_test', 'guard_name' => 'web']);
        $staffRole->givePermissionTo($permAccess);

        $managerRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $managerRole->givePermissionTo([$permAccess, $permClear]);

        $this->bu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->csStaff = User::create([
            'name' => 'CS Biasa',
            'email' => 'cs.biasa@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->bu->id,
        ]);
        $this->csStaff->assignRole($staffRole);

        $this->authorizedUser = User::create([
            'name' => 'Admin CS',
            'email' => 'admin.cs@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->bu->id,
        ]);
        $this->authorizedUser->assignRole($managerRole);
    }

    protected function createConversationWithMessages(array $attrs = [], int $messageCount = 2): Conversation
    {
        $conv = Conversation::create(array_merge([
            'business_unit_id' => $this->bu->id,
            'status' => 'open',
            'guest_name' => 'Tamu Test',
            'guest_token' => 'tok-' . uniqid(),
        ], $attrs));

        for ($i = 1; $i <= $messageCount; $i++) {
            Message::create([
                'conversation_id' => $conv->id,
                'sender_type' => 'guest',
                'message' => "Pesan test #{$i}",
            ]);
        }

        return $conv;
    }

    public function test_user_without_clear_permission_cannot_clear_or_delete_chats(): void
    {
        $conv = $this->createConversationWithMessages();

        $pageResp = $this->actingAs($this->csStaff)->get('/crm/chat');
        $pageResp->assertStatus(200);
        $this->assertFalse($pageResp->original->getData()['page']['props']['canClearChat']);

        $this->actingAs($this->csStaff)
            ->postJson("/crm/chat/{$conv->id}/clear-messages")
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->actingAs($this->csStaff)
            ->deleteJson("/crm/chat/{$conv->id}")
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->actingAs($this->csStaff)
            ->postJson('/crm/chat/bulk-clear', ['scope' => 'closed_only'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->assertDatabaseHas('conversations', ['id' => $conv->id]);
        $this->assertSame(2, Message::where('conversation_id', $conv->id)->count());
    }

    public function test_authorized_user_can_clear_messages_delete_conversation_and_bulk_clear(): void
    {
        $pageResp = $this->actingAs($this->authorizedUser)->get('/crm/chat');
        $pageResp->assertStatus(200);
        $this->assertTrue($pageResp->original->getData()['page']['props']['canClearChat']);

        // 1. Bersihkan isi pesan saja (room tetap ada)
        $convClear = $this->createConversationWithMessages(['status' => 'open'], 3);
        $this->actingAs($this->authorizedUser)
            ->postJson("/crm/chat/{$convClear->id}/clear-messages")
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'deleted_messages' => 3,
            ]);
        $this->assertDatabaseHas('conversations', ['id' => $convClear->id]);
        $this->assertSame(0, Message::where('conversation_id', $convClear->id)->count());

        // 2. Hapus 1 percakapan beserta pesannya
        $convDelete = $this->createConversationWithMessages(['status' => 'open'], 2);
        $this->actingAs($this->authorizedUser)
            ->deleteJson("/crm/chat/{$convDelete->id}")
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'deleted_messages' => 2,
            ]);
        $this->assertDatabaseMissing('conversations', ['id' => $convDelete->id]);
        $this->assertSame(0, Message::where('conversation_id', $convDelete->id)->count());

        // 3. Bulk clear: closed_only
        $closedConv = $this->createConversationWithMessages(['status' => 'closed', 'user_id' => $this->csStaff->id], 2);
        $openGuestConv = $this->createConversationWithMessages(['status' => 'open', 'user_id' => null], 1);
        $openMemberConv = $this->createConversationWithMessages(['status' => 'open', 'user_id' => $this->csStaff->id], 1);

        $this->actingAs($this->authorizedUser)
            ->postJson('/crm/chat/bulk-clear', ['scope' => 'closed_only'])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'deleted_conversations' => 1,
                'deleted_messages' => 2,
            ]);
        $this->assertDatabaseMissing('conversations', ['id' => $closedConv->id]);
        $this->assertDatabaseHas('conversations', ['id' => $openGuestConv->id]);
        $this->assertDatabaseHas('conversations', ['id' => $openMemberConv->id]);

        // 4. Bulk clear: guest_only
        $this->actingAs($this->authorizedUser)
            ->postJson('/crm/chat/bulk-clear', ['scope' => 'guest_only'])
            ->assertStatus(200);
        $this->assertDatabaseMissing('conversations', ['id' => $openGuestConv->id]);
        $this->assertDatabaseHas('conversations', ['id' => $openMemberConv->id]);

        // 5. Bulk clear: all tanpa HAPUS -> 422
        $this->actingAs($this->authorizedUser)
            ->postJson('/crm/chat/bulk-clear', ['scope' => 'all', 'confirm_text' => 'YA'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertDatabaseHas('conversations', ['id' => $openMemberConv->id]);

        // 6. Bulk clear: all dengan HAPUS -> 200
        $this->actingAs($this->authorizedUser)
            ->postJson('/crm/chat/bulk-clear', ['scope' => 'all', 'confirm_text' => 'HAPUS'])
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertSame(0, Conversation::count());
        $this->assertSame(0, Message::count());
    }
}
