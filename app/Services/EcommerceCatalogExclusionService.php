<?php

namespace App\Services;

use App\Models\EcommerceProductExclusion;
use App\Models\ProductAccurate;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class EcommerceCatalogExclusionService
{
    public const CACHE_KEY = 'ecommerce_catalog_exclusions:active_v1';

    public const CACHE_TTL_SECONDS = 600;

    /**
     * @var array<string, mixed>|null
     */
    private static ?array $memoizedRules = null;

    /**
     * Bersihkan cache rule pengecualian (memoization per-request + Cache store).
     */
    public static function clearCache(): void
    {
        self::$memoizedRules = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Ambil seluruh aturan pengecualian aktif dalam struktur siap pakai untuk SQL & PHP.
     *
     * @return array{
     *     global_product_ids: array<int, int>,
     *     bu_product_ids: array<int, array<int, int>>,
     *     keyword_rules: array<int, array{id:int, business_unit_id:?int, match_field:string, keyword:string, keyword_lower:string, reason:?string}>,
     *     direct_rule_map: array<int, array<int, array{id:int, business_unit_id:?int, reason:?string}>>
     * }
     */
    public function getActiveRules(): array
    {
        if (self::$memoizedRules !== null) {
            return self::$memoizedRules;
        }

        $empty = [
            'global_product_ids' => [],
            'bu_product_ids' => [],
            'keyword_rules' => [],
            'direct_rule_map' => [],
        ];

        if (!Schema::hasTable('ecommerce_product_exclusions')) {
            return $empty;
        }

        $rules = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () use ($empty) {
            $rows = EcommerceProductExclusion::active()
                ->orderBy('id')
                ->get([
                    'id',
                    'business_unit_id',
                    'rule_type',
                    'product_accurate_id',
                    'match_field',
                    'keyword',
                    'reason',
                ]);

            $out = $empty;

            foreach ($rows as $row) {
                $buId = $row->business_unit_id ? (int) $row->business_unit_id : null;

                if ($row->rule_type === EcommerceProductExclusion::TYPE_PRODUCT) {
                    $productId = (int) ($row->product_accurate_id ?? 0);
                    if ($productId <= 0) {
                        continue;
                    }

                    if ($buId === null) {
                        $out['global_product_ids'][] = $productId;
                    } else {
                        $out['bu_product_ids'][$buId][] = $productId;
                    }

                    $out['direct_rule_map'][$productId][] = [
                        'id' => (int) $row->id,
                        'business_unit_id' => $buId,
                        'reason' => $row->reason,
                    ];
                } elseif ($row->rule_type === EcommerceProductExclusion::TYPE_KEYWORD) {
                    $keyword = trim((string) ($row->keyword ?? ''));
                    if ($keyword === '') {
                        continue;
                    }

                    $matchField = in_array($row->match_field, EcommerceProductExclusion::MATCH_FIELDS, true)
                        ? $row->match_field
                        : 'name';

                    $out['keyword_rules'][] = [
                        'id' => (int) $row->id,
                        'business_unit_id' => $buId,
                        'match_field' => $matchField,
                        'keyword' => $keyword,
                        'keyword_lower' => mb_strtolower($keyword),
                        'reason' => $row->reason,
                    ];
                }
            }

            $out['global_product_ids'] = array_values(array_unique($out['global_product_ids']));
            foreach ($out['bu_product_ids'] as $buKey => $ids) {
                $out['bu_product_ids'][$buKey] = array_values(array_unique($ids));
            }

            return $out;
        });

        self::$memoizedRules = is_array($rules) ? $rules : $empty;

        return self::$memoizedRules;
    }

    /**
     * Terapkan pengecualian SKU & keyword ke query produk (kompatibel MySQL & SQLite).
     */
    public function applyToProductQuery(EloquentBuilder|QueryBuilder $query, string $tableAlias = 'product_accurates'): void
    {
        $rules = $this->getActiveRules();

        if (
            empty($rules['global_product_ids'])
            && empty($rules['bu_product_ids'])
            && empty($rules['keyword_rules'])
        ) {
            return;
        }

        $idCol = $tableAlias !== '' ? "{$tableAlias}.id" : 'id';
        $buCol = $tableAlias !== '' ? "{$tableAlias}.business_unit_id" : 'business_unit_id';

        if (!empty($rules['global_product_ids'])) {
            $query->whereNotIn($idCol, $rules['global_product_ids']);
        }

        foreach ($rules['bu_product_ids'] as $buId => $productIds) {
            if (empty($productIds)) {
                continue;
            }
            $buIdInt = (int) $buId;
            $query->where(function ($sub) use ($buCol, $idCol, $buIdInt, $productIds) {
                $sub->whereNull($buCol)
                    ->orWhere($buCol, '!=', $buIdInt)
                    ->orWhereNotIn($idCol, $productIds);
            });
        }

        foreach ($rules['keyword_rules'] as $rule) {
            $col = $this->resolveMatchColumn($rule['match_field'], $tableAlias);
            $pattern = $this->escapeLikePattern($rule['keyword_lower']);

            if ($rule['business_unit_id'] === null) {
                $query->whereRaw("LOWER(COALESCE({$col}, '')) NOT LIKE ? ESCAPE '!'", [$pattern]);
            } else {
                $buIdInt = (int) $rule['business_unit_id'];
                $query->where(function ($sub) use ($buCol, $col, $buIdInt, $pattern) {
                    $sub->whereNull($buCol)
                        ->orWhere($buCol, '!=', $buIdInt)
                        ->orWhereRaw("LOWER(COALESCE({$col}, '')) NOT LIKE ? ESCAPE '!'", [$pattern]);
                });
            }
        }
    }

    /**
     * Filter balik untuk halaman CRM: hanya tampilkan produk yang sedang terkena aturan pengecualian aktif.
     */
    public function applyOnlyExcludedFilter(EloquentBuilder|QueryBuilder $query, string $tableAlias = 'product_accurates'): void
    {
        $rules = $this->getActiveRules();

        if (
            empty($rules['global_product_ids'])
            && empty($rules['bu_product_ids'])
            && empty($rules['keyword_rules'])
        ) {
            $query->whereRaw('1 = 0');

            return;
        }

        $idCol = $tableAlias !== '' ? "{$tableAlias}.id" : 'id';
        $buCol = $tableAlias !== '' ? "{$tableAlias}.business_unit_id" : 'business_unit_id';

        $query->where(function ($orQ) use ($rules, $tableAlias, $idCol, $buCol) {
            if (!empty($rules['global_product_ids'])) {
                $orQ->orWhereIn($idCol, $rules['global_product_ids']);
            }

            foreach ($rules['bu_product_ids'] as $buId => $productIds) {
                if (empty($productIds)) {
                    continue;
                }
                $buIdInt = (int) $buId;
                $orQ->orWhere(function ($sub) use ($buCol, $idCol, $buIdInt, $productIds) {
                    $sub->where($buCol, $buIdInt)
                        ->whereIn($idCol, $productIds);
                });
            }

            foreach ($rules['keyword_rules'] as $rule) {
                $col = $this->resolveMatchColumn($rule['match_field'], $tableAlias);
                $pattern = $this->escapeLikePattern($rule['keyword_lower']);

                if ($rule['business_unit_id'] === null) {
                    $orQ->orWhereRaw("LOWER(COALESCE({$col}, '')) LIKE ? ESCAPE '!'", [$pattern]);
                } else {
                    $buIdInt = (int) $rule['business_unit_id'];
                    $orQ->orWhere(function ($sub) use ($buCol, $col, $buIdInt, $pattern) {
                        $sub->where($buCol, $buIdInt)
                            ->whereRaw("LOWER(COALESCE({$col}, '')) LIKE ? ESCAPE '!'", [$pattern]);
                    });
                }
            }
        });
    }

    public function isProductExcluded(ProductAccurate $product): bool
    {
        return $this->getExclusionMatchInfo($product)['is_excluded'];
    }

    /**
     * Evaluasi apakah 1 model ProductAccurate terkena pengecualian langsung (SKU) maupun keyword.
     *
     * @return array{
     *     is_excluded: bool,
     *     direct_exclusion_id: ?int,
     *     matched_keywords: array<int, string>,
     *     reasons: array<int, string>
     * }
     */
    public function getExclusionMatchInfo(ProductAccurate $product): array
    {
        $rules = $this->getActiveRules();
        $productId = (int) $product->id;
        $productBuId = $product->business_unit_id ? (int) $product->business_unit_id : null;

        $directExclusionId = null;
        $matchedKeywords = [];
        $reasons = [];

        if (!empty($rules['direct_rule_map'][$productId])) {
            foreach ($rules['direct_rule_map'][$productId] as $directRule) {
                $ruleBuId = $directRule['business_unit_id'];
                if ($ruleBuId === null || ($productBuId !== null && $ruleBuId === $productBuId)) {
                    $directExclusionId = (int) $directRule['id'];
                    if (!empty($directRule['reason'])) {
                        $reasons[] = (string) $directRule['reason'];
                    }
                    break;
                }
            }
        }

        foreach ($rules['keyword_rules'] as $rule) {
            $ruleBuId = $rule['business_unit_id'];
            if ($ruleBuId !== null && ($productBuId === null || $ruleBuId !== $productBuId)) {
                continue;
            }

            $fieldVal = match ($rule['match_field']) {
                'item_no' => (string) ($product->item_no ?? ''),
                'category' => (string) ($product->categoryName ?? ''),
                default => (string) ($product->name ?? ''),
            };

            if ($fieldVal !== '' && str_contains(mb_strtolower($fieldVal), $rule['keyword_lower'])) {
                $matchedKeywords[] = $rule['keyword'];
                $reasons[] = !empty($rule['reason'])
                    ? (string) $rule['reason']
                    : "Cocok keyword '{$rule['keyword']}'";
            }
        }

        $matchedKeywords = array_values(array_unique($matchedKeywords));
        $reasons = array_values(array_unique($reasons));

        return [
            'is_excluded' => $directExclusionId !== null || !empty($matchedKeywords),
            'direct_exclusion_id' => $directExclusionId,
            'matched_keywords' => $matchedKeywords,
            'reasons' => $reasons,
        ];
    }

    /**
     * Hitung jumlah & sampel produk yang terkena aturan keyword (untuk live preview di modal CRM).
     *
     * @return array{total_matched: int, samples: array<int, array<string, mixed>>}
     */
    public function previewKeywordMatches(
        string $keyword,
        string $matchField = 'name',
        ?int $businessUnitId = null,
        int $limit = 8
    ): array {
        $clean = trim($keyword);
        if ($clean === '' || !Schema::hasTable('product_accurates')) {
            return ['total_matched' => 0, 'samples' => []];
        }

        $safeField = in_array($matchField, EcommerceProductExclusion::MATCH_FIELDS, true)
            ? $matchField
            : 'name';
        $col = $this->resolveMatchColumn($safeField, 'product_accurates');
        $pattern = $this->escapeLikePattern(mb_strtolower($clean));

        $query = ProductAccurate::query()
            ->with('businessUnit:id,name')
            ->whereRaw("LOWER(COALESCE({$col}, '')) LIKE ? ESCAPE '!'", [$pattern]);

        if ($businessUnitId !== null && $businessUnitId > 0) {
            $query->where('product_accurates.business_unit_id', $businessUnitId);
        }

        $total = (clone $query)->count();
        $samples = $query->orderBy('name')
            ->limit(max(1, min(20, $limit)))
            ->get(['id', 'item_no', 'name', 'categoryName', 'brandName', 'business_unit_id', 'base_price'])
            ->map(fn (ProductAccurate $p) => [
                'id' => $p->id,
                'item_no' => $p->item_no,
                'name' => $p->name,
                'category' => $p->categoryName,
                'brand' => $p->brandName,
                'business_unit_name' => $p->businessUnit?->name,
                'base_price' => (float) $p->base_price,
            ])
            ->values()
            ->all();

        return [
            'total_matched' => $total,
            'samples' => $samples,
        ];
    }

    public function countMatchesForKeywordRule(
        string $keyword,
        string $matchField = 'name',
        ?int $businessUnitId = null
    ): int {
        $clean = trim($keyword);
        if ($clean === '' || !Schema::hasTable('product_accurates')) {
            return 0;
        }

        $safeField = in_array($matchField, EcommerceProductExclusion::MATCH_FIELDS, true)
            ? $matchField
            : 'name';
        $col = $this->resolveMatchColumn($safeField, 'product_accurates');
        $pattern = $this->escapeLikePattern(mb_strtolower($clean));

        return ProductAccurate::query()
            ->whereRaw("LOWER(COALESCE({$col}, '')) LIKE ? ESCAPE '!'", [$pattern])
            ->when($businessUnitId !== null && $businessUnitId > 0, fn ($q) => $q->where('product_accurates.business_unit_id', $businessUnitId))
            ->count();
    }

    private function resolveMatchColumn(string $matchField, string $tableAlias): string
    {
        $col = match ($matchField) {
            'item_no' => 'item_no',
            'category' => 'categoryName',
            default => 'name',
        };

        return $tableAlias !== '' ? "{$tableAlias}.{$col}" : $col;
    }

    private function escapeLikePattern(string $lower): string
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $lower);

        return '%' . $escaped . '%';
    }
}
