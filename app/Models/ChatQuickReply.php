<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ChatQuickReply extends Model
{
    public const PERMISSION_MANAGE = 'manage-chat-quick-replies';

    public const DEFAULT_CATEGORIES = [
        'Umum',
        'Produk & Stok',
        'Pembayaran',
        'Garansi',
        'Pengiriman',
        'Promo',
    ];

    public const DEFAULT_TEMPLATES = [
        [
            'title' => 'Sapaan Pembuka',
            'shortcut' => 'sapa',
            'category' => 'Umum',
            'message' => 'Halo Kak {nama}! Ada yang bisa {cs} bantu seputar produk atau promo {toko} hari ini?',
            'sort_order' => 1,
        ],
        [
            'title' => 'Stok Ready',
            'shortcut' => 'stok',
            'category' => 'Produk & Stok',
            'message' => 'Unit yang Kak {nama} tanyakan saat ini ready siap kirim ya kak. Mau kami bantu proses pemesanannya?',
            'sort_order' => 2,
        ],
        [
            'title' => 'Info Pembayaran',
            'shortcut' => 'rek',
            'category' => 'Pembayaran',
            'message' => 'Untuk pembayaran resmi {toko}, silakan transfer ke rekening resmi toko kami. Mohon kirimkan bukti transfer setelah pembayaran ya kak.',
            'sort_order' => 3,
        ],
        [
            'title' => 'Garansi Unit',
            'shortcut' => 'garansi',
            'category' => 'Garansi',
            'message' => 'Semua unit gadget bergaransi resmi/toko, garansi ganti unit 7 hari jika ada kendala fungsional & garansi sinyal/IMEI seumur hidup.',
            'sort_order' => 4,
        ],
        [
            'title' => 'Info Pengiriman',
            'shortcut' => 'kirim',
            'category' => 'Pengiriman',
            'message' => 'Kami melayani pengiriman Instant (Gosend/Grab) untuk area lokal toko kami, serta JNE/J&T berasuransi untuk kiriman luar kota.',
            'sort_order' => 5,
        ],
        [
            'title' => 'Jam Buka Store',
            'shortcut' => 'jam',
            'category' => 'Umum',
            'message' => 'Store {toko} buka setiap hari pukul 09.00 - 21.00 WITA. Silakan berkunjung langsung ke store kami ya kak.',
            'sort_order' => 6,
        ],
    ];

    protected $fillable = [
        'title',
        'shortcut',
        'category',
        'message',
        'business_unit_id',
        'sort_order',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Pastikan template bawaan tersedia jika tabel masih kosong (idempotent).
     */
    public static function ensureDefaultsExist(): void
    {
        if (!Schema::hasTable('chat_quick_replies')) {
            return;
        }

        if (static::count() > 0) {
            return;
        }

        foreach (self::DEFAULT_TEMPLATES as $tpl) {
            static::create(array_merge($tpl, [
                'business_unit_id' => null,
                'is_active' => true,
            ]));
        }
    }

    /**
     * Daftarkan permission pengelolaan template balas cepat (khusus Admin / Supervisor).
     */
    public static function ensurePermissionExist(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $perm = Permission::firstOrCreate([
            'name' => self::PERMISSION_MANAGE,
            'guard_name' => 'web',
        ]);

        if ($perm->wasRecentlyCreated) {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $managerRoles = Role::whereIn('name', ['superadmin', 'admin', 'supervisor', 'manager'])
                ->where('guard_name', 'web')
                ->get();

            foreach ($managerRoles as $role) {
                $role->givePermissionTo($perm);
            }
        }
    }

    /**
     * Cek apakah user berwenang menambah/edit/hapus template balas cepat.
     */
    public static function userCanManage(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasRole('superadmin') || $user->can(self::PERMISSION_MANAGE);
    }

    /**
     * Format data untuk Inertia / JSON frontend.
     */
    public function toFrontendArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'label' => $this->title,
            'shortcut' => $this->shortcut,
            'category' => $this->category ?: 'Umum',
            'message' => $this->message,
            'text' => $this->message,
            'businessUnitId' => $this->business_unit_id,
            'businessUnitName' => $this->businessUnit?->name,
            'sortOrder' => (int) $this->sort_order,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
