<?php

namespace App\Support;

use App\Models\ProductAccurate;
use App\Services\SettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class CatalogMerchandisingHelper
{
    public const DEFAULT_BRAND_PRIORITY = [
        'APPLE',
        'SAMSUNG',
        'XIAOMI',
        'OPPO',
        'VIVO',
        'REALME',
        'INFINIX',
        'TECNO',
        'HUAWEI',
        'MOTOROLA',
        'ITEL',
        'LENOVO',
    ];

    /**
     * @param  array<int, mixed>  $brands
     * @return array<int, string>
     */
    public static function normalizeBrandList(array $brands): array
    {
        $seen = [];
        $normalized = [];

        foreach ($brands as $raw) {
            $brand = strtoupper(trim((string) $raw));
            if ($brand === '' || isset($seen[$brand])) {
                continue;
            }
            $seen[$brand] = true;
            $normalized[] = $brand;
        }

        return $normalized;
    }

    /**
     * Ambil urutan prioritas brand untuk Unit Bisnis dari tabel settings,
     * lalu lengkapi dengan fallback DEFAULT_BRAND_PRIORITY.
     *
     * @return array<int, string>
     */
    public static function getBrandPriorityForBu(?int $buId, ?SettingService $settingService = null): array
    {
        if (!Schema::hasTable('settings')) {
            return self::DEFAULT_BRAND_PRIORITY;
        }

        $settingService ??= app(SettingService::class);
        $targetBu = $buId && $buId > 0 ? $buId : 1;
        $raw = $settingService->get("ecommerce_brand_priority_{$targetBu}");

        $saved = [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $saved = is_array($decoded) ? $decoded : [];
        } elseif (is_array($raw)) {
            $saved = $raw;
        }

        return self::normalizeBrandList(array_merge($saved, self::DEFAULT_BRAND_PRIORITY));
    }

    /**
     * Simpan urutan prioritas brand untuk Unit Bisnis ke tabel settings.
     *
     * @param  array<int, mixed>  $brands
     * @return array<int, string>
     */
    public static function saveBrandPriorityForBu(int $buId, array $brands, ?SettingService $settingService = null): array
    {
        $settingService ??= app(SettingService::class);
        $normalized = self::normalizeBrandList($brands);
        if (empty($normalized)) {
            $normalized = self::DEFAULT_BRAND_PRIORITY;
        }

        $settingService->set("ecommerce_brand_priority_{$buId}", $normalized, 'json');

        return $normalized;
    }

    /**
     * Urutkan facet brand (array berisi ['name' => ..., 'count' => ...]) sesuai prioritas.
     *
     * @param  array<int, array{name: string, count: int}>  $facets
     * @param  array<int, string>  $priorityOrder
     * @return array<int, array{name: string, count: int}>
     */
    public static function sortBrandFacetsByPriority(array $facets, array $priorityOrder): array
    {
        $rankMap = [];
        foreach (self::normalizeBrandList($priorityOrder) as $idx => $brand) {
            $rankMap[$brand] = $idx;
        }

        usort($facets, static function (array $a, array $b) use ($rankMap): int {
            $nameA = strtoupper(trim((string) ($a['name'] ?? '')));
            $nameB = strtoupper(trim((string) ($b['name'] ?? '')));
            $rankA = $rankMap[$nameA] ?? 999;
            $rankB = $rankMap[$nameB] ?? 999;

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        return array_values($facets);
    }

    /**
     * Terapkan urutan default "Unggulan / Rekomendasi" langsung di SQL (kompatibel MySQL 8 & SQLite):
     *   1. Featured Pin (is_featured = 1, urut featured_order ASC)
     *   2. Urutan prioritas brand per BU
     *   3. Produk yang sudah punya foto asli di atas placeholder
     *   4. Smartphone / Handphone di atas Tablet
     *   5. Flagship / harga tertinggi dulu, lalu ID terbaru
     *
     * @param  array<int, string>  $priorityOrder
     * @param  array<int, mixed>  $priceBindings
     */
    public static function applyRecommendedSqlOrder(
        Builder $query,
        array $priorityOrder,
        string $priceExpr,
        array $priceBindings = [],
        string $table = 'product_accurates'
    ): void {
        if (Schema::hasTable('product_accurates')) {
            if (Schema::hasColumn('product_accurates', 'is_featured')) {
                $query->orderByRaw("CASE WHEN COALESCE({$table}.is_featured, 0) = 1 THEN 0 ELSE 1 END ASC");
            }
            if (Schema::hasColumn('product_accurates', 'featured_order')) {
                $query->orderByRaw("COALESCE({$table}.featured_order, 9999) ASC");
            }
        }

        $normalizedBrands = self::normalizeBrandList($priorityOrder);
        if (!empty($normalizedBrands)) {
            $whenParts = [];
            foreach ($normalizedBrands as $idx => $brand) {
                $whenParts[] = "WHEN ? THEN {$idx}";
            }
            $whenSql = implode(' ', $whenParts);
            $query->orderByRaw(
                "CASE UPPER(TRIM(COALESCE({$table}.brandName, ''))) {$whenSql} ELSE 999 END ASC",
                $normalizedBrands
            );
        }

        if (Schema::hasTable('media')) {
            $hasMediaSourceCol = Schema::hasTable('product_accurates')
                && Schema::hasColumn('product_accurates', 'media_source_product_id');
            $mediaTypes = [ProductAccurate::class, 'ProductAccurate'];
            $photoCond = $hasMediaSourceCol
                ? "({$table}.media_source_product_id IS NOT NULL OR EXISTS (SELECT 1 FROM media m_ord WHERE m_ord.model_id = {$table}.id AND m_ord.model_type IN (?, ?)))"
                : "EXISTS (SELECT 1 FROM media m_ord WHERE m_ord.model_id = {$table}.id AND m_ord.model_type IN (?, ?))";
            $query->orderByRaw("CASE WHEN {$photoCond} THEN 0 ELSE 1 END ASC", $mediaTypes);
        }

        $query->orderByRaw("CASE
            WHEN UPPER(COALESCE({$table}.categoryName, '')) LIKE '%TABLET%'
              OR UPPER(COALESCE({$table}.categoryName, '')) LIKE '%TAB%'
              OR UPPER(COALESCE({$table}.name, '')) LIKE 'TAB%'
              OR UPPER(COALESCE({$table}.name, '')) LIKE 'IPAD%'
            THEN 1 ELSE 0 END ASC");

        $query->orderByRaw("{$priceExpr} DESC", $priceBindings)
            ->orderByDesc("{$table}.id");
    }
}
