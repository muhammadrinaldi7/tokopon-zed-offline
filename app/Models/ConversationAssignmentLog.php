<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationAssignmentLog extends Model
{
    public const ACTION_CLAIMED = 'claimed';

    public const ACTION_TAKEN_OVER = 'taken_over';

    public const ACTION_RELEASED = 'released';

    public const ACTION_TRANSFERRED = 'transferred';

    protected $fillable = [
        'conversation_id',
        'action',
        'from_user_id',
        'to_user_id',
        'actor_user_id',
        'note',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function buildSummary(): string
    {
        $fromName = $this->fromUser?->name ?: 'CS sebelumnya';
        $toName = $this->toUser?->name ?: 'CS';
        $actorName = $this->actor?->name ?: $toName;

        return match ($this->action) {
            self::ACTION_CLAIMED => "{$toName} mengambil handle chat",
            self::ACTION_TAKEN_OVER => "{$toName} mengambil alih handle dari {$fromName}",
            self::ACTION_RELEASED => $this->actor_user_id && $this->from_user_id && (int) $this->actor_user_id !== (int) $this->from_user_id
                ? "{$actorName} melepas handle {$fromName} ke antrean"
                : "{$fromName} melepas handle ke antrean",
            self::ACTION_TRANSFERRED => $this->from_user_id
                ? ($this->actor_user_id && (int) $this->actor_user_id !== (int) $this->from_user_id
                    ? "{$actorName} mengoper handle dari {$fromName} ke {$toName}"
                    : "{$fromName} mengoper handle ke {$toName}")
                : "{$actorName} menugaskan chat ke {$toName}",
            default => "{$actorName} memperbarui penugasan chat",
        };
    }

    /**
     * Format log penugasan khusus panel & timeline internal CS.
     *
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'fromUserId' => $this->from_user_id ? (int) $this->from_user_id : null,
            'fromUserName' => $this->fromUser?->name,
            'toUserId' => $this->to_user_id ? (int) $this->to_user_id : null,
            'toUserName' => $this->toUser?->name,
            'actorUserId' => $this->actor_user_id ? (int) $this->actor_user_id : null,
            'actorUserName' => $this->actor?->name,
            'note' => $this->note,
            'summary' => $this->buildSummary(),
            'time' => $this->created_at?->format('H:i') ?? '',
            'dateLabel' => $this->created_at?->format('d M Y, H:i') ?? '',
            'createdAtIso' => $this->created_at?->toIso8601String(),
            'timestampMs' => $this->created_at ? ($this->created_at->getTimestamp() * 1000) : 0,
        ];
    }
}
