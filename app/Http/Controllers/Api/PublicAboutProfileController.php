<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreAboutProfileService;
use Illuminate\Http\JsonResponse;

class PublicAboutProfileController extends Controller
{
    public function index(StoreAboutProfileService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Profil toko & tentang kami berhasil dimuat.',
            'data' => $service->getPublicPayload(),
        ]);
    }
}
