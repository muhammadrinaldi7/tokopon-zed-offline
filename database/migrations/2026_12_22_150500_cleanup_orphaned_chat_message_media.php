<?php

use App\Models\Message;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('media') || !Schema::hasTable('messages')) {
            return;
        }

        $types = Message::MEDIA_MODEL_TYPES;

        // 1. Hapus baris media milik Message yang sudah tidak punya pasangan di tabel messages (yatim)
        DB::table('media')
            ->whereIn('model_type', $types)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('messages')
                    ->whereColumn('messages.id', 'media.model_id');
            })
            ->delete();

        // 2. Hapus baris media lama yang bertabrakan ID setelah tabel messages pernah di-truncate
        //    (media.created_at lebih tua > 5 menit dari messages.created_at)
        $rows = DB::table('media')
            ->join('messages', 'messages.id', '=', 'media.model_id')
            ->whereIn('media.model_type', $types)
            ->select([
                'media.id as media_id',
                'media.created_at as media_created_at',
                'messages.created_at as message_created_at',
            ])
            ->get();

        $collidedIds = [];
        foreach ($rows as $row) {
            if (!$row->media_created_at || !$row->message_created_at) {
                continue;
            }
            if (Carbon::parse($row->media_created_at)->lt(Carbon::parse($row->message_created_at)->subMinutes(5))) {
                $collidedIds[] = $row->media_id;
            }
        }

        foreach (array_chunk($collidedIds, 200) as $chunk) {
            DB::table('media')->whereIn('id', $chunk)->delete();
        }
    }

    public function down(): void
    {
        // Tidak ada rollback untuk pembersihan orphan media
    }
};
