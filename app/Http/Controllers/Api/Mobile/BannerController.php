<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\EcommerceBanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class BannerController extends Controller
{
    /**
     * Mengambil daftar banner promo aktif untuk carousel beranda mobile app maupun web.
     */
    public function index(Request $request): JsonResponse
    {
        $businessUnitId = $request->query('business_unit_id');
        $hasPlacementCol = Schema::hasColumn('ecommerce_banners', 'placement');

        $rawPlacement = strtolower(trim((string) $request->query('placement', '')));
        if ($rawPlacement === '') {
            $rawPlacement = $request->routeIs('api.public.trade-in.banners')
                ? EcommerceBanner::PLACEMENT_TRADE_IN
                : EcommerceBanner::PLACEMENT_HOME;
        }

        $query = EcommerceBanner::query()
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'desc');

        if ($businessUnitId) {
            $query->where(function ($q) use ($businessUnitId) {
                $q->whereNull('business_unit_id')
                  ->orWhere('business_unit_id', $businessUnitId);
            });
        }

        if ($hasPlacementCol) {
            $strictPlacement = $request->boolean('strict', false);

            if ($rawPlacement === 'any') {
                // Tidak memfilter placement
            } elseif ($rawPlacement === EcommerceBanner::PLACEMENT_ALL) {
                $query->where('placement', EcommerceBanner::PLACEMENT_ALL);
            } elseif ($strictPlacement) {
                $query->where('placement', $rawPlacement);
            } elseif ($rawPlacement === EcommerceBanner::PLACEMENT_HOME) {
                $query->where(function ($q) {
                    $q->whereNull('placement')
                      ->orWhereIn('placement', [
                          EcommerceBanner::PLACEMENT_HOME,
                          EcommerceBanner::PLACEMENT_ALL,
                      ]);
                });
            } else {
                $query->whereIn('placement', [
                    $rawPlacement,
                    EcommerceBanner::PLACEMENT_ALL,
                ]);
            }
        }

        $banners = $query->get()->map(function ($banner) use ($hasPlacementCol) {
            return [
                'id' => $banner->id,
                'title' => $banner->title,
                'image_url' => $banner->image_url,
                'placement' => $hasPlacementCol
                    ? ($banner->placement ?: EcommerceBanner::PLACEMENT_HOME)
                    : EcommerceBanner::PLACEMENT_HOME,
                'target_type' => $banner->target_type,
                'target_value' => $banner->target_value,
                'business_unit_id' => $banner->business_unit_id,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $banners,
        ]);
    }
}
