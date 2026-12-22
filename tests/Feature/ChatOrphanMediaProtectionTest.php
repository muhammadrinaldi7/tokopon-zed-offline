<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProductAccurate;
use App\Services\CsChatAiService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatOrphanMediaProtectionTest extends TestCase
{
    use RefreshDatabase;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $bu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'BARU',
            ]
        );

        $this->conversation = Conversation::create([
            'business_unit_id' => $bu->id,
            'guest_token' => 'guest_token_orphan_media_test_123456',
            'guest_name' => 'Mario Test',
            'status' => 'open',
        ]);
    }

    private function insertMediaRow(string $modelType, int $modelId, string $fileName, $createdAt, string $collection = 'attachments'): int
    {
        return (int) DB::table('media')->insertGetId([
            'model_type' => $modelType,
            'model_id' => $modelId,
            'uuid' => (string) Str::uuid(),
            'collection_name' => $collection,
            'name' => pathinfo($fileName, PATHINFO_FILENAME),
            'file_name' => $fileName,
            'mime_type' => 'image/jpeg',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => 1234,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'order_column' => 1,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    public function test_new_message_purges_stale_orphan_media_on_reused_id_and_does_not_pause_ai(): void
    {
        $nextId = ((int) DB::table('messages')->max('id')) + 1;
        $staleMediaId = $this->insertMediaRow(
            Message::class,
            $nextId,
            'attachment_1792061113181.jpeg',
            now()->subMonths(2)
        );

        $settings = app(SettingService::class);
        $settings->set('cs_ai_enabled', true, 'boolean');
        $settings->set('cs_ai_mode', 'unassigned_auto', 'string');
        config(['services.ninerouter.api_key' => 'test-key']);

        $msg = Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'HI MAU BELI',
        ]);

        $this->assertSame($nextId, (int) $msg->id);
        $this->assertDatabaseMissing('media', ['id' => $staleMediaId]);
        $this->assertCount(0, $msg->fresh()->getValidAttachments());

        // Pastikan AI tidak salah mengira pelanggan mengirim gambar
        $eligibility = app(CsChatAiService::class)->shouldAutoReply($this->conversation->fresh(), $msg->fresh());
        $this->assertTrue($eligibility['allowed']);
        $this->assertSame('ok', $eligibility['reason']);

        // Pastikan endpoint API mengembalikan attachments kosong
        $resp = $this->getJson(
            "/api/v1/mobile/chat/conversations/{$this->conversation->id}/messages",
            ['X-Guest-Token' => $this->conversation->guest_token]
        );
        $resp->assertOk()
            ->assertJsonPath('data.0.id', $msg->id)
            ->assertJsonPath('data.0.attachments', []);
    }

    public function test_cleanup_migration_removes_dangling_and_collided_message_media_only(): void
    {
        $validMsg = Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'guest',
            'message' => 'Pesan dengan lampiran asli',
        ]);
        $validMediaId = $this->insertMediaRow(
            Message::class,
            $validMsg->id,
            'valid_upload.jpg',
            $validMsg->created_at
        );

        $collidedMsg = Message::create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => 'cs',
            'message' => 'Balasan AI',
        ]);
        $collidedMediaId = $this->insertMediaRow(
            Message::class,
            $collidedMsg->id,
            'attachment_1792061113181.jpeg',
            now()->subMonths(2)
        );

        $danglingMediaId = $this->insertMediaRow(
            Message::class,
            999999,
            'dangling_old.jpeg',
            now()->subMonths(3)
        );

        $product = ProductAccurate::create([
            'accurate_id' => 'ACC-MEDIA-SAFE',
            'database_source' => 'syihab',
            'item_no' => 'SKU-MEDIA-SAFE',
            'name' => 'HP APPLE IPHONE 16',
            'base_price' => 15000000,
            'stock' => 1,
        ]);
        $productMediaId = $this->insertMediaRow(
            ProductAccurate::class,
            $product->id,
            'product_cover.jpg',
            now()->subYear(),
            'cover'
        );

        $migration = require database_path('migrations/2026_12_22_150500_cleanup_orphaned_chat_message_media.php');
        $migration->up();

        $this->assertDatabaseMissing('media', ['id' => $collidedMediaId]);
        $this->assertDatabaseMissing('media', ['id' => $danglingMediaId]);
        $this->assertDatabaseHas('media', ['id' => $validMediaId]);
        $this->assertDatabaseHas('media', ['id' => $productMediaId]);
    }
}
