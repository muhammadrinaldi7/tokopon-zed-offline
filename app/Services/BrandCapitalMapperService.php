<?php

namespace App\Services;

use App\Models\BrandCapitalAccurateItem;
use App\Models\BrandCapitalGroup;
use Illuminate\Support\Collection;

class BrandCapitalMapperService
{
    /**
     * Load active brand capital groups for a Business Unit and Proyek, ordered by sort_order.
     */
    public function loadGroups(int $businessUnitId, string $proyek = 'SJU'): Collection
    {
        return BrandCapitalGroup::where('business_unit_id', $businessUnitId)
            ->whereRaw('UPPER(proyek) = ?', [strtoupper(trim($proyek))])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Load all active brand capital groups for a Business Unit, keyed by uppercase proyek.
     *
     * @return array<string, Collection>
     */
    public function loadGroupsByProyek(int $businessUnitId): array
    {
        return BrandCapitalGroup::where('business_unit_id', $businessUnitId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($g) => strtoupper(trim((string) $g->proyek)))
            ->all();
    }

    /**
     * Resolve a product's BrandCapitalGroup and whether it belongs to LDU.
     *
     * @return array{group_id: ?int, group_name: ?string, is_ldu: bool}
     */
    public function resolve(?string $brandName, ?string $categoryName, ?string $productName, Collection $groups): array
    {
        $brand = strtoupper(trim((string) $brandName));
        $category = strtoupper(trim((string) $categoryName));
        $name = strtoupper(trim((string) $productName));

        $isLdu = ($brand === 'LDU')
            || in_array($category, ['LIVE DEMO', 'DEMO'], true)
            || str_starts_with($name, 'LDU ')
            || str_starts_with($name, 'LDU-');

        if ($isLdu) {
            $lduMatch = $this->matchByKeywords($name, $groups, true);
            if ($lduMatch['group_id'] !== null) {
                return $lduMatch;
            }

            $catchAll = $groups->first(fn ($g) => !empty($g->rules['match_all']));
            if ($catchAll) {
                return [
                    'group_id' => $catchAll->id,
                    'group_name' => $catchAll->name,
                    'is_ldu' => true,
                ];
            }

            return $lduMatch;
        }

        // Pass 1: Category-driven groups (e.g. LAPTOP excluding APPLE)
        foreach ($groups as $group) {
            $rules = $group->rules ?? [];
            $categories = array_map(fn ($v) => strtoupper(trim((string) $v)), $rules['categories'] ?? []);
            if (empty($categories)) {
                continue;
            }

            $excludedBrands = array_map(fn ($v) => strtoupper(trim((string) $v)), $rules['excluded_brands'] ?? []);
            if (in_array($category, $categories, true) && !in_array($brand, $excludedBrands, true)) {
                return [
                    'group_id' => $group->id,
                    'group_name' => $group->name,
                    'is_ldu' => false,
                ];
            }
        }

        // Pass 2: Brand-driven groups (respecting excluded_categories e.g. LAPTOP)
        foreach ($groups as $group) {
            $rules = $group->rules ?? [];
            $brands = array_map(fn ($v) => strtoupper(trim((string) $v)), $rules['brands'] ?? []);
            if (empty($brands)) {
                continue;
            }

            $excludedCategories = array_map(fn ($v) => strtoupper(trim((string) $v)), $rules['excluded_categories'] ?? []);
            if (in_array($brand, $brands, true) && !in_array($category, $excludedCategories, true)) {
                return [
                    'group_id' => $group->id,
                    'group_name' => $group->name,
                    'is_ldu' => false,
                ];
            }
        }

        // Pass 3: Fallback by product name keywords if brandName is missing (e.g. brand-new Accurate items)
        if ($brand === '' && $name !== '') {
            if (str_contains($name, 'LAPTOP') && !str_contains($name, 'APPLE') && !str_contains($name, 'MACBOOK')) {
                $laptopGroup = $groups->first(fn ($g) => in_array('LAPTOP', array_map('strtoupper', $g->rules['categories'] ?? []), true));
                if ($laptopGroup) {
                    return [
                        'group_id' => $laptopGroup->id,
                        'group_name' => $laptopGroup->name,
                        'is_ldu' => false,
                    ];
                }
            }

            $kwMatch = $this->matchByKeywords($name, $groups, false);
            if ($kwMatch['group_id'] !== null) {
                return $kwMatch;
            }
        }

        // Pass 4: Catch-all group (e.g. single combined SAB group)
        $catchAll = $groups->first(fn ($g) => !empty($g->rules['match_all']));
        if ($catchAll) {
            return [
                'group_id' => $catchAll->id,
                'group_name' => $catchAll->name,
                'is_ldu' => false,
            ];
        }

        return [
            'group_id' => null,
            'group_name' => null,
            'is_ldu' => false,
        ];
    }

    /**
     * Match product name against group keywords in 3 priority tiers using whole-token matching:
     * Tier 1: Specific category-prefixed keywords (e.g. "LAPTOP - LENOVO")
     * Tier 2: Primary brand names (brands + core brand words like IPHONE/IPAD/MACBOOK/AIRPODS/GALAXY)
     * Tier 3: Remaining model/series keywords (e.g. SPARK, HOT 70, SMART BAND, RENO)
     *
     * @return array{group_id: ?int, group_name: ?string, is_ldu: bool}
     */
    protected function matchByKeywords(string $upperName, Collection $groups, bool $isLdu): array
    {
        $coreBrandAliases = ['IPHONE', 'IPAD', 'MACBOOK', 'AIRPODS', 'GALAXY'];

        $tier1 = [];
        $tier2 = [];
        $tier3 = [];

        foreach ($groups as $group) {
            $brands = array_map(fn ($v) => strtoupper(trim((string) $v)), $group->rules['brands'] ?? []);
            $lduKeywords = array_map(fn ($v) => strtoupper(trim((string) $v)), $group->rules['ldu_keywords'] ?? []);

            foreach (array_unique(array_merge($brands, $lduKeywords)) as $kw) {
                if ($kw === '') {
                    continue;
                }

                $entry = [
                    'keyword' => $kw,
                    'length' => mb_strlen($kw),
                    'group' => $group,
                ];

                if (str_contains($kw, '-')) {
                    $tier1[] = $entry;
                } elseif (in_array($kw, $brands, true) || in_array($kw, $coreBrandAliases, true)) {
                    $tier2[] = $entry;
                } else {
                    $tier3[] = $entry;
                }
            }
        }

        foreach ([$tier1, $tier2, $tier3] as $tier) {
            usort($tier, fn ($a, $b) => $b['length'] <=> $a['length']);
            foreach ($tier as $entry) {
                if ($this->containsWholeKeyword($upperName, $entry['keyword'])) {
                    return [
                        'group_id' => $entry['group']->id,
                        'group_name' => $entry['group']->name,
                        'is_ldu' => $isLdu,
                    ];
                }
            }
        }

        return [
            'group_id' => null,
            'group_name' => null,
            'is_ldu' => $isLdu,
        ];
    }

    protected function containsWholeKeyword(string $haystack, string $keyword): bool
    {
        return preg_match('/(?<![A-Z0-9])' . preg_quote($keyword, '/') . '(?![A-Z0-9])/u', $haystack) === 1;
    }

    /**
     * Re-apply mapping rules onto existing Accurate snapshot items in local DB
     * without hitting Accurate API again.
     */
    public function remapExistingAccurateItems(int $businessUnitId, ?string $proyek = null): int
    {
        $proyekUpper = $proyek !== null ? strtoupper(trim($proyek)) : null;
        $groupsByProyek = $proyekUpper !== null
            ? [$proyekUpper => $this->loadGroups($businessUnitId, $proyekUpper)]
            : $this->loadGroupsByProyek($businessUnitId);

        $updated = 0;

        BrandCapitalAccurateItem::with('productAccurate')
            ->where('business_unit_id', $businessUnitId)
            ->when($proyekUpper !== null, fn ($q) => $q->whereRaw('UPPER(proyek) = ?', [$proyekUpper]))
            ->chunkById(500, function ($items) use ($groupsByProyek, &$updated) {
                foreach ($items as $item) {
                    $itemProyek = strtoupper(trim((string) ($item->proyek ?? '')));
                    $groups = $groupsByProyek[$itemProyek] ?? collect();
                    if ($groups->isEmpty()) {
                        continue;
                    }

                    $pa = $item->productAccurate;
                    $resolved = $this->resolve(
                        $pa?->brandName,
                        $pa?->categoryName,
                        $pa?->name ?? $item->item_name,
                        $groups
                    );

                    if ($item->brand_group_id !== $resolved['group_id'] || (bool) $item->is_ldu !== $resolved['is_ldu']) {
                        $item->update([
                            'brand_group_id' => $resolved['group_id'],
                            'is_ldu' => $resolved['is_ldu'],
                        ]);
                        $updated++;
                    }
                }
            });

        return $updated;
    }
}
