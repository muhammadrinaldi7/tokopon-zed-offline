<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\EcommerceFaq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class FaqController extends Controller
{
    /**
     * Mengambil daftar FAQ aktif untuk web Syihab Store, GSK Store, maupun Mobile App.
     */
    public function index(Request $request): JsonResponse
    {
        if (!Schema::hasTable('ecommerce_faqs')) {
            return response()->json([
                'success' => true,
                'data' => [],
                'categories' => [],
            ]);
        }

        $businessUnitId = $request->query('business_unit_id');
        $category = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('search', ''));
        $featuredOnly = $request->boolean('featured', false);

        $baseQuery = EcommerceFaq::query()
            ->where('is_active', true);

        if ($businessUnitId !== null && $businessUnitId !== '') {
            $buId = (int) $businessUnitId;
            $baseQuery->where(function ($q) use ($buId) {
                $q->whereNull('business_unit_id')
                    ->orWhere('business_unit_id', $buId);
            });
        }

        // Hitung jumlah FAQ aktif per kategori sebelum filter kategori/search agar tab kategori selalu lengkap
        $categoryCounts = (clone $baseQuery)
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->all();

        $query = (clone $baseQuery)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc');

        if ($category !== '' && strtolower($category) !== 'semua' && strtolower($category) !== 'all') {
            $query->where('category', $category);
        }

        if ($featuredOnly) {
            $query->where('is_featured', true);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('question', 'like', "%{$search}%")
                    ->orWhere('answer', 'like', "%{$search}%");
            });
        }

        $items = $query->get()->map(function (EcommerceFaq $faq) {
            return [
                'id' => $faq->id,
                'category' => $faq->category ?: EcommerceFaq::CATEGORY_UMUM,
                'category_label' => EcommerceFaq::categoryLabelFor($faq->category),
                'question' => $faq->question,
                'answer' => $faq->answer,
                'sort_order' => (int) $faq->sort_order,
                'is_featured' => (bool) $faq->is_featured,
                'business_unit_id' => $faq->business_unit_id,
            ];
        })->values();

        $categories = [];
        foreach (EcommerceFaq::categoryCatalog() as $cat) {
            $count = (int) ($categoryCounts[$cat['key']] ?? 0);
            if ($count > 0) {
                $categories[] = [
                    'key' => $cat['key'],
                    'label' => $cat['label'],
                    'description' => $cat['description'],
                    'count' => $count,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => $items,
            'categories' => $categories,
        ]);
    }
}
