<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\EcommerceFlashSale;
use App\Models\ProductAccurate;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\FlashSalePricingService;
use App\Services\SecondUnitShowcaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FlashSaleController extends Controller
{
    /**
     * Helper untuk memformat gambar produk
     */
    protected function getProductThumbnail(?ProductAccurate $product): string
    {
        if (!$product) {
            return 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80';
        }

        return $product->getEffectiveCoverUrl('https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80')
            ?? 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80';
    }

    /**
     * Mengambil sesi flash sale aktif saat ini beserta daftar produknya (SKU & unit Second per-IMEI).
     */
    public function index(
        Request $request,
        EcommerceCatalogExclusionService $catalogExclusionService,
        ?FlashSalePricingService $pricingService = null,
        ?SecondUnitShowcaseService $secondUnitService = null
    ): JsonResponse {
        $pricingService ??= app(FlashSalePricingService::class);
        $secondUnitService ??= app(SecondUnitShowcaseService::class);
        $hasEnhanced = $pricingService->hasEnhancedColumns();

        $businessUnitId = $request->query('business_unit_id');
        $now = now();

        $relations = [
            'items.productAccurate.media',
            'items.productAccurate.mediaSource.media',
            'items.productAccurate.product.media',
            'items.productAccurate.productVariants.media',
        ];
        if ($hasEnhanced) {
            $relations[] = 'items.productSerialNumber.warehouse';
        }

        $query = EcommerceFlashSale::query()
            ->where('is_active', true)
            ->where('start_time', '<=', $now)
            ->where('end_time', '>=', $now)
            ->with($relations);

        if ($businessUnitId) {
            $query->where(function ($q) use ($businessUnitId) {
                $q->whereNull('business_unit_id')
                  ->orWhere('business_unit_id', $businessUnitId);
            });
        }

        $candidates = $query
            ->orderBy('end_time', 'asc')
            ->orderByDesc('id')
            ->get();

        if ($candidates->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => null,
                'message' => 'Tidak ada event flash sale yang sedang berlangsung.',
            ]);
        }

        // Prioritaskan sesi dengan sisa waktu efektif paling singkat (end_time / rolling window),
        // lalu end_time asli paling cepat, lalu sesi spesifik BU.
        $sortedCandidates = $candidates->sort(function (EcommerceFlashSale $a, EcommerceFlashSale $b) use ($now, $businessUnitId) {
            $remCmp = $a->resolveSecondsRemaining($now) <=> $b->resolveSecondsRemaining($now);
            if ($remCmp !== 0) {
                return $remCmp;
            }

            $endCmp = ($a->end_time?->getTimestamp() ?? 0) <=> ($b->end_time?->getTimestamp() ?? 0);
            if ($endCmp !== 0) {
                return $endCmp;
            }

            if ($businessUnitId) {
                $aBu = (int) $a->business_unit_id === (int) $businessUnitId ? 0 : 1;
                $bBu = (int) $b->business_unit_id === (int) $businessUnitId ? 0 : 1;
                if ($aBu !== $bBu) {
                    return $aBu <=> $bBu;
                }
            }

            return $b->id <=> $a->id;
        })->values();

        // Pre-fetch ketersediaan SN untuk semua kandidat sekaligus (0 N+1)
        $allActiveItems = $sortedCandidates->flatMap(function (EcommerceFlashSale $fs) {
            return $fs->items
                ->where('is_active', true)
                ->filter(fn($item) => (int) $item->quota_stock > (int) $item->sold_stock);
        });

        $perUnitSnIds = $hasEnhanced
            ? $allActiveItems->pluck('product_serial_number_id')->filter()->map(fn($id) => (int) $id)->unique()->values()->all()
            : [];
        $unavailableSnMap = !empty($perUnitSnIds)
            ? $pricingService->getUnavailableSerialNumberMap($perUnitSnIds)
            : [];

        $buildEligibleItems = function (EcommerceFlashSale $fs) use ($catalogExclusionService, $hasEnhanced, $unavailableSnMap, $secondUnitService) {
            return $fs->items
                ->where('is_active', true)
                ->filter(fn($item) => (int) $item->quota_stock > (int) $item->sold_stock)
                ->filter(function ($item) use ($catalogExclusionService, $hasEnhanced, $unavailableSnMap) {
                    $product = $item->productAccurate;
                    if (!$product || $catalogExclusionService->isProductExcluded($product)) {
                        return false;
                    }

                    if ($hasEnhanced && !empty($item->product_serial_number_id)) {
                        $snId = (int) $item->product_serial_number_id;
                        if (isset($unavailableSnMap[$snId])) {
                            return false;
                        }
                        $sn = $item->productSerialNumber;
                        if (!$sn || (float) $sn->sell_price <= 0) {
                            return false;
                        }
                    }

                    return true;
                })
                ->map(function ($item) use ($hasEnhanced, $secondUnitService) {
                    $product = $item->productAccurate;
                    $isUnitSpecific = $hasEnhanced && !empty($item->product_serial_number_id);
                    $sn = $isUnitSpecific ? $item->productSerialNumber : null;

                    $normalPrice = $isUnitSpecific && $sn
                        ? (float) $sn->sell_price
                        : (float) ($item->original_price ?: ($product ? $product->base_price : $item->flash_sale_price));

                    $resolved = $item->resolveEffectivePrice($normalPrice);
                    $salePrice = (float) $resolved['flash_sale_price'];
                    $originalPrice = (float) $resolved['original_price'];
                    $discountPct = (int) $resolved['discount_percent'];

                    $quota = (int) $item->quota_stock;
                    $sold = (int) $item->sold_stock;
                    $availableStock = max(0, $quota - $sold);
                    $stockPct = $quota > 0 ? (int) round(($sold / $quota) * 100) : 0;
                    $isSecondProduct = $product ? $secondUnitService->isSecondProduct($product) : false;

                    return [
                        'id' => $item->id,
                        'product_id' => $product?->id,
                        'is_second_unit' => $isUnitSpecific || $isSecondProduct,
                        'is_unit_specific' => $isUnitSpecific,
                        'unit_id' => $isUnitSpecific ? (int) $item->product_serial_number_id : null,
                        'unit_code' => $isUnitSpecific ? 'UNIT-' . (int) $item->product_serial_number_id : null,
                        'masked_imei' => $sn ? $secondUnitService->maskImei((string) $sn->serial_number) : null,
                        'warehouse_name' => $sn?->warehouse?->name,
                        'pricing_type' => $resolved['pricing_type'],
                        'discount_value' => $resolved['discount_value'],
                        'name' => $product?->name ?? 'Produk Flash Sale',
                        'brand' => $product?->brandName ?? '',
                        'category' => $product?->categoryName ?? '',
                        'thumbnail' => $this->getProductThumbnail($product),
                        'flash_sale_price' => $salePrice,
                        'formatted_flash_sale_price' => 'Rp ' . number_format($salePrice, 0, ',', '.'),
                        'original_price' => $originalPrice,
                        'formatted_original_price' => 'Rp ' . number_format($originalPrice, 0, ',', '.'),
                        'discount_percent' => $discountPct,
                        'quota_stock' => $quota,
                        'sold_stock' => $sold,
                        'available_stock' => $availableStock,
                        'stock_percentage' => $stockPct,
                        'is_almost_sold_out' => $availableStock <= 3 || $stockPct >= 75,
                    ];
                })
                ->values();
        };

        // Pilih sesi terurut pertama yang masih punya item tersedia; fallback ke kandidat pertama jika semua habis
        $flashSale = $sortedCandidates->first();
        $items = collect();

        foreach ($sortedCandidates as $candidate) {
            $candidateItems = $buildEligibleItems($candidate);
            if ($candidateItems->isNotEmpty()) {
                $flashSale = $candidate;
                $items = $candidateItems;
                break;
            }
        }

        $urgency = $flashSale->resolveUrgencyMeta($now);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $flashSale->id,
                'title' => $flashSale->title,
                'business_unit_id' => $flashSale->business_unit_id,
                'start_time' => $flashSale->start_time->toIso8601String(),
                'end_time' => $urgency['end_time'],
                'real_end_time' => $urgency['real_end_time'],
                'seconds_remaining' => $urgency['seconds_remaining'],
                'real_seconds_remaining' => $urgency['real_seconds_remaining'],
                'countdown_cycle_hours' => $urgency['countdown_cycle_hours'],
                'is_rolling_countdown' => $urgency['is_rolling_countdown'],
                'is_ending_soon' => $urgency['is_ending_soon'],
                'urgency_level' => $urgency['urgency_level'],
                'items' => $items,
            ],
        ]);
    }
}
