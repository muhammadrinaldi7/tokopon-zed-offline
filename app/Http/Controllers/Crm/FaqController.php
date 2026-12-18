<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\EcommerceFaq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FaqController extends Controller
{
    /**
     * Halaman Manajemen FAQ Dinamis Web & Mobile App (Inertia React).
     */
    public function index(): Response
    {
        $hasTable = Schema::hasTable('ecommerce_faqs');
        $categoryLabels = EcommerceFaq::categoryLabels();

        $faqs = $hasTable
            ? EcommerceFaq::with('businessUnit:id,name,code')
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->get()
                ->map(function (EcommerceFaq $faq) use ($categoryLabels) {
                    $cat = $faq->category ?: EcommerceFaq::CATEGORY_UMUM;

                    return [
                        'id' => $faq->id,
                        'business_unit_id' => $faq->business_unit_id,
                        'business_unit_name' => $faq->businessUnit?->name ?? 'Semua Store',
                        'category' => $cat,
                        'category_label' => $categoryLabels[$cat] ?? 'Informasi Umum',
                        'question' => $faq->question,
                        'answer' => $faq->answer,
                        'sort_order' => (int) $faq->sort_order,
                        'is_featured' => (bool) $faq->is_featured,
                        'is_active' => (bool) $faq->is_active,
                        'updated_at' => $faq->updated_at?->format('d M Y'),
                    ];
                })
                ->values()
            : collect();

        $stats = [
            'total_faqs' => $faqs->count(),
            'active_faqs' => $faqs->where('is_active', true)->count(),
            'featured_faqs' => $faqs->where('is_featured', true)->count(),
            'categories_used' => $faqs->pluck('category')->unique()->count(),
        ];

        $categoryOptions = array_map(function ($cat) use ($faqs) {
            return [
                'key' => $cat['key'],
                'label' => $cat['label'],
                'description' => $cat['description'],
                'faqs_count' => $faqs->where('category', $cat['key'])->count(),
            ];
        }, EcommerceFaq::categoryCatalog());

        return Inertia::render('Faqs/Index', [
            'faqs' => $faqs,
            'stats' => $stats,
            'categoryOptions' => $categoryOptions,
            'defaultSeedCount' => count(EcommerceFaq::defaultSeedRows()),
        ]);
    }

    /**
     * Tambah item FAQ baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_unit_id' => 'nullable|exists:business_units,id',
            'category' => ['required', 'string', Rule::in(EcommerceFaq::allowedCategoryKeys())],
            'question' => 'required|string|max:500',
            'answer' => 'required|string|max:4000',
            'sort_order' => 'nullable|integer|min:0',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $nextSort = $validated['sort_order'] ?? (((int) EcommerceFaq::max('sort_order')) + 1);

        EcommerceFaq::create([
            'business_unit_id' => ($validated['business_unit_id'] ?? null) ?: null,
            'category' => $validated['category'],
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'sort_order' => $nextSort,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->back()->with('success', 'FAQ baru berhasil ditambahkan.');
    }

    /**
     * Perbarui item FAQ yang sudah ada.
     */
    public function update(Request $request, EcommerceFaq $faq): RedirectResponse
    {
        $validated = $request->validate([
            'business_unit_id' => 'nullable|exists:business_units,id',
            'category' => ['required', 'string', Rule::in(EcommerceFaq::allowedCategoryKeys())],
            'question' => 'required|string|max:500',
            'answer' => 'required|string|max:4000',
            'sort_order' => 'nullable|integer|min:0',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $faq->update([
            'business_unit_id' => ($validated['business_unit_id'] ?? null) ?: null,
            'category' => $validated['category'],
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'sort_order' => $validated['sort_order'] ?? $faq->sort_order,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->back()->with('success', 'Item FAQ berhasil diperbarui.');
    }

    /**
     * Toggle status aktif/nonaktif FAQ.
     */
    public function toggleActive(EcommerceFaq $faq): JsonResponse
    {
        $faq->update(['is_active' => !$faq->is_active]);

        return response()->json([
            'success' => true,
            'is_active' => (bool) $faq->is_active,
            'message' => $faq->is_active ? 'FAQ diaktifkan.' : 'FAQ disembunyikan.',
        ]);
    }

    /**
     * Toggle status unggulan (featured) FAQ.
     */
    public function toggleFeatured(EcommerceFaq $faq): JsonResponse
    {
        $faq->update(['is_featured' => !$faq->is_featured]);

        return response()->json([
            'success' => true,
            'is_featured' => (bool) $faq->is_featured,
            'message' => $faq->is_featured
                ? 'FAQ ditandai sebagai pertanyaan unggulan.'
                : 'FAQ dilepas dari daftar unggulan.',
        ]);
    }

    /**
     * Simpan ulang urutan tampilan FAQ.
     */
    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'orders' => 'required|array|min:1',
            'orders.*.id' => 'required|integer|exists:ecommerce_faqs,id',
            'orders.*.sort_order' => 'required|integer|min:0',
        ]);

        foreach ($validated['orders'] as $item) {
            EcommerceFaq::where('id', $item['id'])->update(['sort_order' => $item['sort_order']]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Isi 23 template FAQ awal bawaan Syihab Store tanpa menduplikasi data yang sudah ada.
     */
    public function seedDefaults(): RedirectResponse
    {
        $inserted = EcommerceFaq::seedDefaultsIfMissing();

        if ($inserted === 0) {
            return redirect()->back()->with('success', 'Seluruh 23 FAQ template bawaan sudah tersedia.');
        }

        return redirect()->back()->with('success', "{$inserted} FAQ template bawaan berhasil ditambahkan.");
    }

    /**
     * Hapus item FAQ.
     */
    public function destroy(EcommerceFaq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->back()->with('success', 'Item FAQ berhasil dihapus.');
    }
}
