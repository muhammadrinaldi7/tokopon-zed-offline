<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GoogleReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicGoogleReviewController extends Controller
{
    /**
     * Endpoint publik ter-cache untuk rating & ulasan Google multi-cabang.
     *
     * Query params opsional:
     *   - business_unit / business_unit_id: ID (1,2) atau kode (syihab, second, gsk)
     *   - city: filter kota cabang (single / CSV)
     *   - place_id: filter Google Place ID spesifik (single / CSV)
     *   - min_rating: rating minimum (1..5)
     *   - with_text_only: boolean (hanya ulasan yang memiliki teks komentar)
     *   - source: all | google | manual | whatsapp | instagram | tiktok | tokopedia | shopee | store_visit
     *   - has_photo: boolean (hanya ulasan yang memiliki foto testimoni)
     *   - limit: jumlah ulasan maksimal (1..50, default 15)
     */
    public function index(Request $request, GoogleReviewService $googleReviewService): JsonResponse
    {
        $payload = $googleReviewService->getPublicPayload([
            'business_unit' => $request->query('business_unit') ?? $request->query('business_unit_id'),
            'city' => $request->query('city'),
            'place_id' => $request->query('place_id'),
            'min_rating' => $request->query('min_rating'),
            'with_text_only' => $request->query('with_text_only'),
            'source' => $request->query('source'),
            'has_photo' => $request->query('has_photo'),
            'limit' => $request->query('limit'),
        ]);

        return response()
            ->json($payload)
            ->header('Cache-Control', 'public, max-age=300');
    }
}
