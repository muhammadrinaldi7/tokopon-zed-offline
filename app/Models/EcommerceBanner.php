<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class EcommerceBanner extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const PLACEMENT_HOME = 'home';
    public const PLACEMENT_TRADE_IN = 'trade_in';
    public const PLACEMENT_CATALOG = 'catalog';
    public const PLACEMENT_CREDIT_SIM = 'credit_sim';
    public const PLACEMENT_ALL = 'all';

    public const ALLOWED_PLACEMENTS = [
        self::PLACEMENT_HOME,
        self::PLACEMENT_TRADE_IN,
        self::PLACEMENT_CATALOG,
        self::PLACEMENT_CREDIT_SIM,
        self::PLACEMENT_ALL,
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Label lokasi penempatan banner untuk panel admin & validasi UI.
     */
    public static function placementLabels(): array
    {
        return [
            self::PLACEMENT_HOME => 'Hero Halaman Utama (Beranda & Mobile App)',
            self::PLACEMENT_TRADE_IN => 'Hero Halaman Tukar Tambah (/tukartambah)',
            self::PLACEMENT_CATALOG => 'Banner Halaman Katalog (/katalog)',
            self::PLACEMENT_CREDIT_SIM => 'Banner Simulasi Kredit (/simulasi-kredit)',
            self::PLACEMENT_ALL => 'Semua Halaman (Utama & Tukar Tambah)',
        ];
    }

    /**
     * Format dropdown [value, label] untuk halaman CRM / Inertia React.
     */
    public static function placementOptionsForSelect(): array
    {
        $options = [];
        foreach (self::placementLabels() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }
        return $options;
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }
}
