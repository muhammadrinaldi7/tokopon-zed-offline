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
            ->where('proyek', $proyek)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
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
            return $this->matchByKeywords($name, $groups, true);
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

            return $this->matchByKeywords($name, $groups, false);
        }

        return [
            'group_id' => null,
            'group_name' => null,
            'is_ldu' => false,
        ];
    }

    /**
     * Match product name against group ldu_keywords / brands (longest keyword first).
     *
     * @return array{group_id: ?int, group_name: ?string, is_ldu: bool}
     */
    protected function matchByKeywords(string $upperName, Collection $groups, bool $isLdu): array
    {
        $keywordEntries = [];
        foreach ($groups as $group) {
            $keywords = array_merge(
                $group->rules['ldu_keywords'] ?? [],
                $isLdu ? [] : ($group->rules['brands'] ?? [])
            );
            foreach ($keywords as $kw) {
                $cleanKw = strtoupper(trim((string) $kw));
                if ($cleanKw !== '') {
                    $keywordEntries[] = [
                        'keyword' => $cleanKw,
                        'length' => mb_strlen($cleanKw),
                        'group' => $group,
                    ];
                }
            }
        }

        usort($keywordEntries, fn ($a, $b) => $b['length'] <=> $a['length']);

        foreach ($keywordEntries as $entry) {
            if (str_contains($upperName, $entry['keyword'])) {
                return [
                    'group_id' => $entry['group']->id,
                    'group_name' => $entry['group']->name,
                    'is_ldu' => $isLdu,
                ];
            }
        }

        return [
            'group_id' => null,
            'group_name' => null,
            'is_ldu' => $isLdu,
        ];
    }

    /**
     * Re-apply mapping rules onto existing Accurate snapshot items in local DB
     * without hitting Accurate API again.
     */
    public function remapExistingAccurateItems(int $businessUnitId, string $proyek = 'SJU'): int
    {
        $groups = $this->loadGroups($businessUnitId, $proyek);
        $updated = 0;

        BrandCapitalAccurateItem::with('productAccurate')
            ->where('business_unit_id', $businessUnitId)
            ->where('proyek', $proyek)
            ->chunkById(500, function ($items) use ($groups, &$updated) {
                foreach ($items as $item) {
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
