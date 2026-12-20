<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\ConversationAssignmentLog;
use App\Models\CrmLeadActivity;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CsChatAssignmentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $csAb;

    private User $csAc;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Event::fake([MessageSent::class]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $csRole = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $csRole->syncPermissions([$accessCsChat]);

        $this->csAb = User::create([
            'name' => 'CS AB',
            'email' => 'cs.ab@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        $this->csAb->assignRole($csRole);

        $this->csAc = User::create([
            'name' => 'CS AC',
            'email' => 'cs.ac@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        $this->csAc->assignRole($csRole);

        $this->conversation = Conversation::create([
            'guest_token' => 'guest_' . str_repeat('a', 48),
            'guest_name' => 'Customer A',
            'status' => 'open',
        ]);

        Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'Halo kak, mau tanya unit iPhone 15.',
        ]);
    }

    public function test_shift_lifecycle_claim_release_claim_takeover_records_logs_and_inertia_history(): void
    {
        // 1. CS AB mengambil handle
        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.claim', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('assignedToId', $this->csAb->id)
            ->assertJsonCount(1, 'assignmentHistory');

        // Klaim ulang oleh CS AB tidak boleh membuat log duplikat
        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.claim', $this->conversation->id))
            ->assertOk()
            ->assertJsonCount(1, 'assignmentHistory');

        // 2. CS AB melepas handle saat habis shift
        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.release', $this->conversation->id))
            ->assertOk()
            ->assertJsonCount(2, 'assignmentHistory');

        // 3. CS AC mengambil handle
        $this->actingAs($this->csAc)
            ->postJson(route('crm.chat.claim', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('assignedToId', $this->csAc->id)
            ->assertJsonCount(3, 'assignmentHistory');

        // 4. CS AB mengambil alih dari CS AC
        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.claim', $this->conversation->id))
            ->assertOk()
            ->assertJsonPath('assignedToId', $this->csAb->id)
            ->assertJsonCount(4, 'assignmentHistory');

        $actions = ConversationAssignmentLog::where('conversation_id', $this->conversation->id)
            ->orderBy('id')
            ->pluck('action')
            ->all();

        $this->assertSame(['claimed', 'released', 'claimed', 'taken_over'], $actions);

        $this->assertGreaterThan(
            0,
            CrmLeadActivity::where('activity_type', 'assigned')->count()
        );

        // Pastikan halaman Inertia /crm/chat mengirimkan riwayat handle & daftar CS
        $this->actingAs($this->csAc)
            ->get("/crm/chat?active={$this->conversation->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('CsChat/Index')
                ->has('activeConversation.assignmentHistory', 4)
                ->has('csAgents', 2)
                ->where('activeConversation.assignmentHistory.3.action', 'taken_over')
                ->where('activeConversation.assignmentHistory.3.fromUserName', 'CS AC')
                ->where('activeConversation.assignmentHistory.3.toUserName', 'CS AB')
            );
    }

    public function test_transfer_handover_records_note_rejects_same_assignee_and_does_not_leak_to_customer_api(): void
    {
        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.claim', $this->conversation->id))
            ->assertOk();

        // Transfer ke CS yang sama wajib ditolak 422
        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.transfer', $this->conversation->id), [
                'to_user_id' => $this->csAb->id,
                'note' => 'Tes diri sendiri',
            ])
            ->assertStatus(422);

        $secretNote = 'Ganti shift — tinggal tunggu bukti transfer customer';

        $this->actingAs($this->csAb)
            ->postJson(route('crm.chat.transfer', $this->conversation->id), [
                'to_user_id' => $this->csAc->id,
                'note' => $secretNote,
            ])
            ->assertOk()
            ->assertJsonPath('assignedToId', $this->csAc->id)
            ->assertJsonPath('assignedToName', 'CS AC')
            ->assertJsonPath('isAssignedToMe', false)
            ->assertJsonPath('assignmentLog.action', 'transferred')
            ->assertJsonPath('assignmentLog.note', $secretNote);

        $this->assertDatabaseHas('conversation_assignment_logs', [
            'conversation_id' => $this->conversation->id,
            'action' => 'transferred',
            'from_user_id' => $this->csAb->id,
            'to_user_id' => $this->csAc->id,
            'actor_user_id' => $this->csAb->id,
            'note' => $secretNote,
        ]);

        // Pastikan catatan handover & log internal CS TIDAK bocor ke API pelanggan
        $customerResp = $this->withHeaders(['X-Guest-Token' => $this->conversation->guest_token])
            ->getJson("/api/v1/mobile/chat/conversations/{$this->conversation->id}/messages")
            ->assertOk();

        $rawBody = $customerResp->getContent();
        $this->assertStringNotContainsString($secretNote, $rawBody);
        $this->assertStringNotContainsString('assignmentHistory', $rawBody);
        $this->assertStringNotContainsString('transferred', $rawBody);
    }
}
