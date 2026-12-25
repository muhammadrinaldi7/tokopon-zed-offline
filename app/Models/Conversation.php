<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class Conversation extends Model
{
    public const PERMISSION_CLEAR_CHAT = 'clear-cs-chat';

    protected $fillable = [
        'user_id',
        'status',
        'business_unit_id',
        'guest_token',
        'guest_device_id',
        'guest_name',
        'guest_phone',
        'push_token',
        'qontak_room_id',
        'product_accurate_id',
        'product_serial_number_id',
        'closing_status',
        'closing_amount',
        'closing_notes',
        'closed_by_user_id',
        'closed_at',
        'assigned_to_user_id',
        'assigned_at',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'referrer_url',
        'landing_page',
        'device_type',
        'ai_paused',
        'ai_paused_reason',
        'ai_reply_count',
        'last_ai_reply_at',
    ];

    protected $casts = [
        'closing_amount' => 'decimal:2',
        'closed_at' => 'datetime',
        'assigned_at' => 'datetime',
        'ai_paused' => 'boolean',
        'ai_reply_count' => 'integer',
        'last_ai_reply_at' => 'datetime',
    ];

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function productAccurate()
    {
        return $this->belongsTo(ProductAccurate::class);
    }

    public function productSerialNumber()
    {
        return $this->belongsTo(ProductSerialNumber::class, 'product_serial_number_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage()
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function lead()
    {
        return $this->hasOne(CrmLead::class, 'conversation_id')->latestOfMany();
    }

    public function leads()
    {
        return $this->hasMany(CrmLead::class, 'conversation_id')->latest('id');
    }

    public function assignmentLogs()
    {
        return $this->hasMany(ConversationAssignmentLog::class, 'conversation_id')->orderBy('id');
    }

    public function unreadCountForCs()
    {
        return $this->messages()
            ->whereNull('read_at')
            ->whereIn('sender_type', ['customer', 'guest'])
            ->count();
    }

    /**
     * Daftarkan permission pembersihan / penghapusan chat CS (khusus Superadmin & Admin secara default).
     */
    public static function ensureClearPermissionExist(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate([
            'name' => self::PERMISSION_CLEAR_CHAT,
            'guard_name' => 'web',
        ]);

        if ($perm->wasRecentlyCreated) {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $defaultRoles = Role::whereIn('name', ['superadmin', 'admin'])
                ->where('guard_name', 'web')
                ->get();

            foreach ($defaultRoles as $role) {
                $role->givePermissionTo($perm);
            }
        }
    }

    public static function userCanClear(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasRole('superadmin') || $user->can(self::PERMISSION_CLEAR_CHAT);
    }
}
