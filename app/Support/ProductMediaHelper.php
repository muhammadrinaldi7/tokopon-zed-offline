<?php

namespace App\Support;

use App\Models\ProductAccurate;
use Illuminate\Support\Facades\DB;

/**
 * Shared helper untuk pengelolaan foto bersama antar SKU bermodel & berwarna sama
 * (berbeda kapasitas memori/kondisi) tanpa menduplikasi file fisik di storage.
 */
class ProductMediaHelper
{
    /**
     * Ekstrak kata kunci model + warna produk (menghapus kapasitas memori seperti 256GB/512GB/1TB & tag kondisi)
     * agar otomatis mencocokkan SKU warna sama yang berbeda kapasitas memori.
     */
    public static function extractModelAndColorSearch(string $rawName): string
    {
        $upper = strtoupper(trim($rawName));
        if ($upper === '') {
            return '';
        }

        $cleaned = preg_replace('/\b(HP\s*2ND|SECOND|2ND|RESMI|INTER|IBOX|TAM|GARANSI|NEW|BARU)\b/i', ' ', $upper) ?? $upper;
        $cleaned = preg_replace('/^\s*HP\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d+\s*\/\s*\d+\s*(GB|TB|MB)?\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d+\s*(GB|TB|MB)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/[-_|\/]+/', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        $words = array_values(array_filter(explode(' ', $cleaned)));
        return implode(' ', array_slice($words, 0, 6));
    }

    /**
     * Cari daftar SKU yang memiliki foto HD terunggah sendiri untuk dipinjamkan ke SKU lain.
     */
    public static function searchPhotoSources(
        ?int $excludeProductId,
        string $search = '',
        ?string $preferredBrand = null,
        int $limit = 15
    ): array {
        $query = ProductAccurate::with(['businessUnit:id,name,code', 'media'])
            ->whereHas('media', function ($m) {
                $m->whereIn('collection_name', ['cover', 'gallery']);
            });

        if ($excludeProductId) {
            $query->where('id', '!=', $excludeProductId);
        }

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $trimmed) ?: [])), 0, 6);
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
            ->map(function (ProductAccurate $p) {
                $coverUrl = $p->hasMedia('cover')
                    ? $p->getFirstMediaUrl('cover')
                    : $p->getFirstMediaUrl('gallery');

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'item_no' => $p->item_no,
                    'bu_code' => $p->businessUnit?->code,
                    'thumbnail' => $coverUrl ?: null,
                    'gallery_count' => $p->getMedia('gallery')->count(),
                    'borrowers_count' => $p->mediaBorrowers()->count(),
                ];
            })
            ->filter(fn(array $item) => !empty($item['thumbnail']))
            ->values()
            ->all();
    }

    /**
     * Cari SKU varian sejenis (model & warna sama, kapasitas berbeda) untuk ikut memakai foto SKU ini.
     */
    public static function searchPhotoTargets(
        int $excludeProductId,
        string $search,
        ?int $preferredBuId = null,
        int $limit = 40
    ): array {
        $trimmed = trim($search);
        if ($trimmed === '' || $excludeProductId <= 0) {
            return [];
        }

        $query = ProductAccurate::with([
            'businessUnit:id,name,code',
            'media',
            'mediaSource:id,name,item_no',
            'mediaSource.media',
        ])->where('id', '!=', $excludeProductId);

        $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $trimmed) ?: [])), 0, 6);
        foreach ($tokens as $tok) {
            $like = '%' . mb_strtolower($tok) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
            });
        }

        if ($preferredBuId) {
            $query->orderByRaw('CASE WHEN business_unit_id = ? THEN 0 ELSE 1 END ASC', [$preferredBuId]);
        }

        return $query->orderBy('name')
            ->take($limit)
            ->get()
            ->map(function (ProductAccurate $p) use ($excludeProductId) {
                $hasOwnMedia = $p->hasMedia('cover') || $p->hasMedia('gallery');
                $borrowedFromCurrent = !$hasOwnMedia && (int) $p->media_source_product_id === $excludeProductId;
                $borrowedFromOther = !$hasOwnMedia && $p->media_source_product_id && (int) $p->media_source_product_id !== $excludeProductId;

                $status = 'empty';
                if ($hasOwnMedia) {
                    $status = 'own';
                } elseif ($borrowedFromCurrent) {
                    $status = 'linked_here';
                } elseif ($borrowedFromOther) {
                    $status = 'borrowed';
                }

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'item_no' => $p->item_no,
                    'bu_code' => $p->businessUnit?->code,
                    'has_own_media' => $hasOwnMedia,
                    'has_any_media' => $status !== 'empty',
                    'photo_status' => $status,
                    'borrowed_from_name' => $p->mediaSource?->name,
                    'thumbnail' => $p->getEffectiveCoverUrl(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Terapkan foto dari $sourceProduct ke daftar SKU target terpilih (mengubah kolom media_source_product_id
     * tanpa menduplikasi file gambar fisik di R2/disk).
     *
     * @return int Jumlah SKU target yang berhasil ditautkan.
     */
    public static function applyPhotoSourceToTargets(ProductAccurate $sourceProduct, array $targetIds): int
    {
        $rootSourceId = self::resolveRootSourceId($sourceProduct);
        $normalizedTargetIds = array_values(array_unique(array_filter(
            array_map('intval', $targetIds),
            fn(int $id) => $id > 0 && $id !== $rootSourceId
        )));

        if (empty($normalizedTargetIds)) {
            return 0;
        }

        DB::transaction(function () use ($rootSourceId, $normalizedTargetIds) {
            $targets = ProductAccurate::whereIn('id', $normalizedTargetIds)->get();
            foreach ($targets as $target) {
                if ($target->hasMedia('cover')) {
                    $target->clearMediaCollection('cover');
                }
                if ($target->hasMedia('gallery')) {
                    $target->clearMediaCollection('gallery');
                }
                $target->media_source_product_id = $rootSourceId;
                $target->save();

                // Pastikan peminjam lama yang sempat menunjuk ke $target tetap menunjuk 1 hop ke $rootSourceId
                ProductAccurate::where('media_source_product_id', $target->id)
                    ->where('id', '!=', $rootSourceId)
                    ->update(['media_source_product_id' => $rootSourceId]);
            }
        });

        return count($normalizedTargetIds);
    }

    /**
     * Tautkan satu SKU agar meminjam foto dari SKU sumber lain yang sudah punya foto HD.
     */
    public static function linkProductToSource(ProductAccurate $product, int $sourceProductId): bool
    {
        $source = ProductAccurate::with('media')->find($sourceProductId);
        if (!$source) {
            return false;
        }

        $rootSourceId = self::resolveRootSourceId($source);
        $rootSource = $rootSourceId === $source->id
            ? $source
            : ProductAccurate::with('media')->find($rootSourceId);

        if (!$rootSource || (int) $rootSource->id === (int) $product->id) {
            return false;
        }

        if (!$rootSource->hasMedia('cover') && !$rootSource->hasMedia('gallery')) {
            return false;
        }

        DB::transaction(function () use ($product, $rootSource) {
            if ($product->hasMedia('cover')) {
                $product->clearMediaCollection('cover');
            }
            if ($product->hasMedia('gallery')) {
                $product->clearMediaCollection('gallery');
            }
            $product->media_source_product_id = $rootSource->id;
            $product->save();

            ProductAccurate::where('media_source_product_id', $product->id)
                ->where('id', '!=', $rootSource->id)
                ->update(['media_source_product_id' => $rootSource->id]);
        });

        return true;
    }

    /**
     * Pastikan referensi selalu 1 hop ke SKU pemilik asli file foto.
     */
    protected static function resolveRootSourceId(ProductAccurate $source): int
    {
        if (!$source->hasMedia('cover') && !$source->hasMedia('gallery') && $source->media_source_product_id) {
            $parent = ProductAccurate::with('media')->find($source->media_source_product_id);
            if ($parent && ($parent->hasMedia('cover') || $parent->hasMedia('gallery'))) {
                return (int) $parent->id;
            }
        }

        return (int) $source->id;
    }
}
