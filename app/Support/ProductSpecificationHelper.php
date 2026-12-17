<?php

namespace App\Support;

use App\Models\ProductAccurate;
use Illuminate\Support\Facades\DB;

/**
 * Shared helper untuk pengelolaan spesifikasi teknis produk, preset kategori,
 * pencarian SKU sumber/varian target, dan penyalinan massal ke SKU varian sejenis.
 */
class ProductSpecificationHelper
{
    public const PRESETS = [
        'smartphone' => [
            'Layar',
            'Chipset / Prosesor',
            'RAM & Memori',
            'Kamera Belakang',
            'Kamera Depan',
            'Baterai & Pengisian',
            'Jaringan & SIM',
            'Sistem Operasi',
            'Fitur Unggulan',
        ],
        'smartwatch' => [
            'Ukuran & Layar',
            'Material Bodi',
            'Sensor Kesehatan',
            'Ketahanan Air',
            'Daya Tahan Baterai',
            'Konektivitas',
            'Kompatibilitas',
        ],
        'tablet' => [
            'Layar',
            'Chipset / Prosesor',
            'RAM & Memori',
            'Kamera',
            'Audio / Speaker',
            'Baterai & Pengisian',
            'Dukungan Aksesoris',
        ],
        'aksesoris' => [
            'Tipe Produk',
            'Material',
            'Kompatibilitas',
            'Konektivitas / Port',
            'Fitur Utama',
            'Isi Dalam Box',
        ],
    ];

    /**
     * Ekstrak kata kunci dasar model HP/produk dari nama SKU (menghapus kapasitas memori, warna umum, tag second/garansi)
     * agar otomatis menemukan seluruh varian warna & memori produk yang sama.
     */
    public static function extractBaseModelSearch(string $rawName): string
    {
        $upper = strtoupper(trim($rawName));
        if ($upper === '') {
            return '';
        }

        $cleaned = preg_replace('/\b(HP\s*2ND|SECOND|2ND|RESMI|INTER|IBOX|TAM|GARANSI|NEW|BARU)\b/i', ' ', $upper) ?? $upper;
        $cleaned = preg_replace('/\b\d+\s*\/\s*\d+\s*(GB|TB)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d+\s*(GB|TB|MB)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(BLACK|WHITE|SILVER|GOLD|BLUE|RED|GREEN|PINK|PURPLE|YELLOW|ORANGE|GRAY|GREY|MIDNIGHT|STARLIGHT|SAGE|GRAPHITE|TITANIUM|NATURAL|DESERT|ULTRAMARINE|TEAL|CORAL|LAVENDER|CREAM|MINT|HITAM|PUTIH|BIRU|MERAH|HIJAU|UNGU)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/[-_|\/]+/', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        $words = array_values(array_filter(explode(' ', $cleaned)));
        return implode(' ', array_slice($words, 0, 4));
    }

    /**
     * Cari daftar SKU sumber yang sudah memiliki spesifikasi untuk disalin ke produk lain.
     */
    public static function searchCopySources(
        ?int $excludeProductId,
        string $search = '',
        ?string $preferredBrand = null,
        int $limit = 12
    ): array {
        $query = ProductAccurate::with(['businessUnit:id,name,code', 'product'])
            ->whereNotNull('specifications');

        if ($excludeProductId) {
            $query->where('id', '!=', $excludeProductId);
        }

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $trimmed) ?: [])), 0, 5);
            foreach ($tokens as $tok) {
                $like = '%' . mb_strtolower($tok) . '%';
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
                });
            }
        } elseif ($preferredBrand !== null && trim($preferredBrand) !== '') {
            $query->orderByRaw('CASE WHEN brandName = ? THEN 0 ELSE 1 END ASC', [trim($preferredBrand)]);
        }

        return $query->orderByDesc('updated_at')
            ->take($limit)
            ->get()
            ->filter(fn(ProductAccurate $p) => !empty($p->getEffectiveSpecifications()))
            ->map(function (ProductAccurate $p) {
                $specs = $p->getEffectiveSpecifications();
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'item_no' => $p->item_no,
                    'bu_code' => $p->businessUnit?->code,
                    'spec_count' => count($specs),
                    'specifications' => $specs,
                    'description' => $p->getEffectiveDescription(),
                ];
            })
            ->values()
            ->all();
    }

    public const MODEL_TIER_TOKENS = [
        'PRO',
        'MAX',
        'ULTRA',
        'PLUS',
        'MINI',
        'AIR',
        'FE',
        'SE',
        'LITE',
        'FOLD',
        'FLIP',
    ];

    /**
     * Filter query pencarian SKU target secara ketat pada nama produk (bukan substring kode item_no),
     * memvalidasi batas kata/angka utuh, serta mencegah varian tingkat berbeda (misal PRO vs PRO MAX) ikut terpilih.
     *
     * @return \Illuminate\Support\Collection<int, ProductAccurate>
     */
    public static function filterTargetProducts($query, string $search, int $limit = 40)
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            return collect();
        }

        $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $trimmed) ?: [])), 0, 6);
        $isSkuCodeQuery = count($tokens) === 1
            && preg_match('/^[a-z0-9\-_]{5,}$/i', $trimmed) === 1
            && preg_match('/\d/', $trimmed) === 1;

        foreach ($tokens as $tok) {
            $like = '%' . mb_strtolower($tok) . '%';
            if ($isSkuCodeQuery) {
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
                });
            } else {
                $query->whereRaw('LOWER(name) LIKE ?', [$like]);
            }
        }

        $upperTokens = array_map(fn(string $t) => strtoupper($t), $tokens);
        $forbiddenTiers = array_values(array_diff(self::MODEL_TIER_TOKENS, $upperTokens));

        return $query->orderBy('name')
            ->take(max($limit * 3, 120))
            ->get()
            ->filter(function (ProductAccurate $p) use ($isSkuCodeQuery, $tokens, $forbiddenTiers) {
                if ($isSkuCodeQuery) {
                    return true;
                }

                $name = (string) $p->name;
                foreach ($tokens as $tok) {
                    if (!preg_match('/(?<![a-z0-9])' . preg_quote($tok, '/') . '(?![a-z0-9])/i', $name)) {
                        return false;
                    }
                }

                foreach ($forbiddenTiers as $tier) {
                    if (preg_match('/(?<![a-z0-9])' . preg_quote($tier, '/') . '(?![a-z0-9])/i', $name)) {
                        return false;
                    }
                }

                return true;
            })
            ->take($limit)
            ->values();
    }

    /**
     * Cari daftar SKU varian sejenis sebagai target penyalinan spesifikasi massal.
     */
    public static function searchVariantTargets(
        int $excludeProductId,
        string $search,
        ?int $preferredBuId = null,
        int $limit = 40
    ): array {
        $trimmed = trim($search);
        if ($trimmed === '' || $excludeProductId <= 0) {
            return [];
        }

        $query = ProductAccurate::with('businessUnit:id,name,code')
            ->where('id', '!=', $excludeProductId);

        if ($preferredBuId) {
            $query->orderByRaw('CASE WHEN business_unit_id = ? THEN 0 ELSE 1 END ASC', [$preferredBuId]);
        }

        return self::filterTargetProducts($query, $trimmed, $limit)
            ->map(function (ProductAccurate $p) {
                $specCount = count($p->getEffectiveSpecifications());
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'item_no' => $p->item_no,
                    'bu_code' => $p->businessUnit?->code,
                    'bu_name' => $p->businessUnit?->name,
                    'has_specs' => $specCount > 0,
                    'spec_count' => $specCount,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Simpan deskripsi dan spesifikasi ke SKU utama sekaligus salin ke target SKU varian terpilih.
     *
     * @return int Jumlah target SKU varian lain yang ikut diperbarui.
     */
    public static function saveForProductAndTargets(
        int $productId,
        ?string $description,
        ?array $specifications,
        array $targetIds = [],
        bool $alsoCopyDescription = true
    ): int {
        $cleanDesc = trim((string) $description);
        $descToSave = $cleanDesc !== '' ? $cleanDesc : null;
        $specsToSave = !empty($specifications) ? $specifications : null;

        $normalizedTargetIds = array_values(array_unique(array_filter(
            array_map('intval', $targetIds),
            fn($id) => $id > 0 && $id !== $productId
        )));

        DB::transaction(function () use ($productId, $descToSave, $specsToSave, $normalizedTargetIds, $alsoCopyDescription) {
            ProductAccurate::where('id', $productId)->update([
                'description' => $descToSave,
                'specifications' => $specsToSave !== null ? json_encode($specsToSave, JSON_UNESCAPED_UNICODE) : null,
                'updated_at' => now(),
            ]);

            if (!empty($normalizedTargetIds)) {
                $targetUpdate = [
                    'specifications' => $specsToSave !== null ? json_encode($specsToSave, JSON_UNESCAPED_UNICODE) : null,
                    'updated_at' => now(),
                ];
                if ($alsoCopyDescription && $descToSave !== null) {
                    $targetUpdate['description'] = $descToSave;
                }
                ProductAccurate::whereIn('id', $normalizedTargetIds)->update($targetUpdate);
            }
        });

        return count($normalizedTargetIds);
    }
}
