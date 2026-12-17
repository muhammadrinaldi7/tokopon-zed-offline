<?php

namespace App\Models;

use App\Services\SettingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class EcommerceBanner extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const SETTING_KEY_PLACEMENTS = 'ecommerce_banner_placements';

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

    public const RESERVED_PLACEMENT_KEYS = [
        'any',
        'all_items',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Daftar lokasi penempatan bawaan sistem yang dilindungi agar tidak terhapus.
     *
     * @return array<string, array{key:string, label:string, size_hint:string, is_system:bool}>
     */
    public static function defaultPlacements(): array
    {
        return [
            self::PLACEMENT_HOME => [
                'key' => self::PLACEMENT_HOME,
                'label' => 'Hero Halaman Utama (Beranda & Mobile App)',
                'size_hint' => '1600 x 543 px (Landscape ~3:1)',
                'is_system' => true,
            ],
            self::PLACEMENT_TRADE_IN => [
                'key' => self::PLACEMENT_TRADE_IN,
                'label' => 'Hero Halaman Tukar Tambah (/tukartambah)',
                'size_hint' => '1600 x 543 px (Landscape ~3:1)',
                'is_system' => true,
            ],
            self::PLACEMENT_CATALOG => [
                'key' => self::PLACEMENT_CATALOG,
                'label' => 'Banner Halaman Katalog (/katalog)',
                'size_hint' => '1600 x 543 px (Landscape ~3:1)',
                'is_system' => true,
            ],
            self::PLACEMENT_CREDIT_SIM => [
                'key' => self::PLACEMENT_CREDIT_SIM,
                'label' => 'Banner Simulasi Kredit (/simulasi-kredit)',
                'size_hint' => '1600 x 543 px (Landscape ~3:1)',
                'is_system' => true,
            ],
            self::PLACEMENT_ALL => [
                'key' => self::PLACEMENT_ALL,
                'label' => 'Semua Halaman (Utama & Tukar Tambah)',
                'size_hint' => '1600 x 543 px (Tampil lintas section)',
                'is_system' => true,
            ],
        ];
    }

    /**
     * Katalog lengkap lokasi penempatan (gabungan bawaan sistem + section dinamis dari pengaturan).
     *
     * @return array<int, array{key:string, label:string, size_hint:?string, is_system:bool}>
     */
    public static function placementCatalog(): array
    {
        $catalog = self::defaultPlacements();

        $saved = [];
        try {
            if (Schema::hasTable('settings')) {
                $raw = app(SettingService::class)->get(self::SETTING_KEY_PLACEMENTS, []);
                if (is_array($raw)) {
                    $saved = $raw;
                }
            }
        } catch (\Throwable $e) {
            $saved = [];
        }

        foreach ($saved as $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = self::normalizePlacementKey((string) ($item['key'] ?? ''));
            $label = trim((string) ($item['label'] ?? ''));
            if ($key === '' || $label === '') {
                continue;
            }
            $sizeHint = trim((string) ($item['size_hint'] ?? ''));
            $isSystem = isset($catalog[$key]);

            $catalog[$key] = [
                'key' => $key,
                'label' => $label,
                'size_hint' => $sizeHint !== '' ? $sizeHint : ($catalog[$key]['size_hint'] ?? null),
                'is_system' => $isSystem,
            ];
        }

        return array_values($catalog);
    }

    /**
     * Normalisasi kode section placement menjadi slug huruf kecil + underscore (maks. 40 karakter).
     */
    public static function normalizePlacementKey(string $rawKey): string
    {
        $slug = strtolower(trim($rawKey));
        $slug = preg_replace('/[\s\-]+/', '_', $slug) ?? $slug;
        $slug = preg_replace('/[^a-z0-9_]/', '', $slug) ?? '';
        $slug = preg_replace('/_+/', '_', $slug) ?? $slug;
        $slug = trim($slug, '_');

        return substr($slug, 0, 40);
    }

    /**
     * Peta [key => label] seluruh lokasi penempatan aktif (bawaan + custom).
     */
    public static function placementLabels(): array
    {
        $labels = [];
        foreach (self::placementCatalog() as $item) {
            $labels[$item['key']] = $item['label'];
        }
        return $labels;
    }

    /**
     * Daftar seluruh key placement yang valid untuk aturan validasi Laravel.
     *
     * @return array<int, string>
     */
    public static function allowedPlacementKeys(): array
    {
        return array_keys(self::placementLabels());
    }

    /**
     * Format dropdown & manajemen section untuk halaman CRM / Inertia React.
     *
     * @param array<string, int> $countsByPlacement
     */
    public static function placementOptionsForSelect(array $countsByPlacement = []): array
    {
        return array_map(function (array $item) use ($countsByPlacement) {
            $key = $item['key'];
            return [
                'value' => $key,
                'label' => $item['label'],
                'size_hint' => $item['size_hint'],
                'is_system' => $item['is_system'],
                'banners_count' => (int) ($countsByPlacement[$key] ?? 0),
            ];
        }, self::placementCatalog());
    }

    /**
     * Tambahkan lokasi penempatan / section baru ke daftar dinamis.
     */
    public static function createCustomPlacement(string $rawKey, string $label, ?string $sizeHint = null): array
    {
        $key = self::normalizePlacementKey($rawKey);
        $cleanLabel = trim($label);

        if ($key === '' || strlen($key) < 2) {
            throw new \InvalidArgumentException('Kode section minimal 2 karakter huruf/angka/underscore.');
        }
        if (in_array($key, self::RESERVED_PLACEMENT_KEYS, true)) {
            throw new \InvalidArgumentException("Kode '{$key}' merupakan kata kunci sistem yang tidak boleh digunakan.");
        }
        if ($cleanLabel === '') {
            throw new \InvalidArgumentException('Nama lokasi penempatan wajib diisi.');
        }

        $catalog = self::placementCatalog();
        foreach ($catalog as $existing) {
            if ($existing['key'] === $key) {
                throw new \InvalidArgumentException("Kode lokasi '{$key}' sudah terdaftar.");
            }
        }

        $newItem = [
            'key' => $key,
            'label' => $cleanLabel,
            'size_hint' => ($cleanHint = trim((string) $sizeHint)) !== '' ? $cleanHint : null,
            'is_system' => false,
        ];

        $catalog[] = $newItem;
        self::persistPlacementCatalog($catalog);

        return $newItem;
    }

    /**
     * Perbarui label atau catatan ukuran lokasi penempatan (baik custom maupun bawaan sistem).
     */
    public static function updatePlacementMeta(string $key, string $label, ?string $sizeHint = null): array
    {
        $normalizedKey = self::normalizePlacementKey($key);
        $cleanLabel = trim($label);

        if ($cleanLabel === '') {
            throw new \InvalidArgumentException('Nama lokasi penempatan wajib diisi.');
        }

        $catalog = self::placementCatalog();
        $updatedItem = null;

        foreach ($catalog as $idx => $item) {
            if ($item['key'] === $normalizedKey) {
                $catalog[$idx]['label'] = $cleanLabel;
                $catalog[$idx]['size_hint'] = ($cleanHint = trim((string) $sizeHint)) !== '' ? $cleanHint : null;
                $updatedItem = $catalog[$idx];
                break;
            }
        }

        if ($updatedItem === null) {
            throw new \InvalidArgumentException("Lokasi '{$normalizedKey}' tidak ditemukan.");
        }

        self::persistPlacementCatalog($catalog);

        return $updatedItem;
    }

    /**
     * Hapus lokasi custom (ditolak bila lokasi bawaan sistem atau masih dipakai oleh banner aktif/tersimpan).
     */
    public static function deleteCustomPlacement(string $key): void
    {
        $normalizedKey = self::normalizePlacementKey($key);
        $defaults = self::defaultPlacements();

        if (isset($defaults[$normalizedKey])) {
            throw new \InvalidArgumentException('Lokasi bawaan sistem tidak dapat dihapus.');
        }

        $usedCount = self::where('placement', $normalizedKey)->count();
        if ($usedCount > 0) {
            throw new \InvalidArgumentException("Lokasi '{$normalizedKey}' masih dipakai oleh {$usedCount} banner. Pindahkan atau hapus banner tersebut terlebih dahulu.");
        }

        $catalog = self::placementCatalog();
        $filtered = array_values(array_filter($catalog, fn(array $item) => $item['key'] !== $normalizedKey));

        if (count($filtered) === count($catalog)) {
            throw new \InvalidArgumentException("Lokasi '{$normalizedKey}' tidak ditemukan.");
        }

        self::persistPlacementCatalog($filtered);
    }

    /**
     * Simpan hanya perbedaan override sistem & custom section ke tabel settings.
     */
    protected static function persistPlacementCatalog(array $catalog): void
    {
        $defaults = self::defaultPlacements();
        $toPersist = [];

        foreach ($catalog as $item) {
            $key = $item['key'];
            $isDefault = isset($defaults[$key]);
            if ($isDefault) {
                $def = $defaults[$key];
                $sameLabel = $item['label'] === $def['label'];
                $sameHint = ($item['size_hint'] ?? null) === ($def['size_hint'] ?? null);
                if ($sameLabel && $sameHint) {
                    continue;
                }
            }
            $toPersist[] = [
                'key' => $key,
                'label' => $item['label'],
                'size_hint' => $item['size_hint'] ?? null,
            ];
        }

        app(SettingService::class)->set(self::SETTING_KEY_PLACEMENTS, $toPersist, 'json');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }
}
