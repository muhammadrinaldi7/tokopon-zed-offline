<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\EcommerceBanner;
use App\Services\BannerImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BannerController extends Controller
{
    /**
     * Tampilan utama Manajemen Banner Promo Mobile (Inertia React)
     */
    public function index(Request $request): Response
    {
        $placementLabels = EcommerceBanner::placementLabels();

        $banners = EcommerceBanner::with('businessUnit:id,name,code')
            ->orderBy('sort_order', 'asc')
            ->orderByDesc('id')
            ->get()
            ->map(function ($banner) use ($placementLabels) {
                $placement = $banner->placement ?: EcommerceBanner::PLACEMENT_HOME;
                return [
                    'id' => $banner->id,
                    'title' => $banner->title,
                    'image_url' => $banner->image_url,
                    'placement' => $placement,
                    'placement_label' => $placementLabels[$placement] ?? $placement,
                    'target_type' => $banner->target_type,
                    'target_value' => $banner->target_value,
                    'business_unit_id' => $banner->business_unit_id,
                    'business_unit_name' => $banner->businessUnit?->name ?? 'Semua Store',
                    'sort_order' => (int) $banner->sort_order,
                    'is_active' => (bool) $banner->is_active,
                    'created_at' => $banner->created_at?->format('d M Y'),
                ];
            });

        // Metrik Ringkasan
        $stats = [
            'total_banners' => $banners->count(),
            'active_banners' => $banners->where('is_active', true)->count(),
            'inactive_banners' => $banners->where('is_active', false)->count(),
        ];

        $countsByPlacement = [];
        foreach ($banners as $b) {
            $pKey = $b['placement'] ?: EcommerceBanner::PLACEMENT_HOME;
            $countsByPlacement[$pKey] = ($countsByPlacement[$pKey] ?? 0) + 1;
        }

        return Inertia::render('Banners/Index', [
            'banners' => $banners,
            'stats' => $stats,
            'placementOptions' => EcommerceBanner::placementOptionsForSelect($countsByPlacement),
            'targetTypes' => [
                ['value' => 'none', 'label' => 'Tanpa Aksi (Hanya Visual)'],
                ['value' => 'category', 'label' => 'Buka Kategori Produk'],
                ['value' => 'brand', 'label' => 'Buka Merek Produk'],
                ['value' => 'product', 'label' => 'Buka Detail Produk'],
                ['value' => 'url', 'label' => 'Buka Tautan Luar (URL Web)'],
            ],
        ]);
    }

    /**
     * Simpan banner promo baru
     */
    public function store(Request $request, BannerImageService $bannerImageService): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'imageFile' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:10240', // Max 10MB (dikompres otomatis)
            'placement' => ['nullable', 'string', Rule::in(EcommerceBanner::allowedPlacementKeys())],
            'target_type' => 'required|in:none,category,brand,product,url',
            'target_value' => 'nullable|string|max:500',
            'business_unit_id' => 'nullable|exists:business_units,id',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $imageUrl = $bannerImageService->storeCompressed($request->file('imageFile'), 'public');

        EcommerceBanner::create([
            'title' => $validated['title'],
            'image_url' => $imageUrl,
            'placement' => $validated['placement'] ?? EcommerceBanner::PLACEMENT_HOME,
            'target_type' => $validated['target_type'],
            'target_value' => $validated['target_value'] ?? null,
            'business_unit_id' => $validated['business_unit_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()->back()->with('success', 'Banner promo baru berhasil diunggah & dikompres otomatis.');
    }

    /**
     * Perbarui banner promo yang ada
     */
    public function update(Request $request, EcommerceBanner $banner, BannerImageService $bannerImageService): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'imageFile' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:10240',
            'placement' => ['nullable', 'string', Rule::in(EcommerceBanner::allowedPlacementKeys())],
            'target_type' => 'required|in:none,category,brand,product,url',
            'target_value' => 'nullable|string|max:500',
            'business_unit_id' => 'nullable|exists:business_units,id',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $imageUrl = $banner->image_url;

        if ($request->hasFile('imageFile')) {
            $imageUrl = $bannerImageService->storeCompressed($request->file('imageFile'), 'public');
        }

        $banner->update([
            'title' => $validated['title'],
            'image_url' => $imageUrl,
            'placement' => $validated['placement'] ?? EcommerceBanner::PLACEMENT_HOME,
            'target_type' => $validated['target_type'],
            'target_value' => $validated['target_value'] ?? null,
            'business_unit_id' => $validated['business_unit_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()->back()->with('success', "Banner '{$banner->title}' berhasil diperbarui.");
    }

    /**
     * Toggle status aktif banner
     */
    public function toggleActive(EcommerceBanner $banner): JsonResponse
    {
        $banner->update(['is_active' => !$banner->is_active]);

        $statusStr = $banner->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'success' => true,
            'is_active' => $banner->is_active,
            'message' => "Banner '{$banner->title}' berhasil {$statusStr}.",
        ]);
    }

    /**
     * Hapus banner
     */
    public function destroy(EcommerceBanner $banner): RedirectResponse
    {
        $title = $banner->title;
        $banner->delete();

        return redirect()->back()->with('success', "Banner '{$title}' berhasil dihapus.");
    }

    /**
     * Atur ulang urutan urut (reorder) banner
     */
    public function reorder(Request $request): JsonResponse
    {
        $orders = $request->input('orders', []); // [[id => 1, sort_order => 0], ...]

        foreach ($orders as $item) {
            EcommerceBanner::where('id', $item['id'])->update(['sort_order' => $item['sort_order']]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Tambahkan lokasi penempatan (section) banner baru secara dinamis.
     */
    public function storePlacement(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'key' => 'required|string|max:40',
            'label' => 'required|string|max:120',
            'size_hint' => 'nullable|string|max:120',
        ]);

        try {
            $created = EcommerceBanner::createCustomPlacement(
                $validated['key'],
                $validated['label'],
                $validated['size_hint'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['key' => [$e->getMessage()]]], 422);
            }
            return redirect()->back()->withErrors(['key' => $e->getMessage()])->withInput();
        }

        $msg = "Lokasi penempatan '{$created['label']}' ({$created['key']}) berhasil ditambahkan.";
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json(['success' => true, 'message' => $msg, 'placement' => $created]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Perbarui nama/label atau catatan ukuran dari lokasi penempatan yang ada.
     */
    public function updatePlacement(Request $request, string $key): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'size_hint' => 'nullable|string|max:120',
        ]);

        try {
            $updated = EcommerceBanner::updatePlacementMeta(
                $key,
                $validated['label'],
                $validated['size_hint'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['label' => [$e->getMessage()]]], 422);
            }
            return redirect()->back()->withErrors(['label' => $e->getMessage()]);
        }

        $msg = "Lokasi penempatan '{$updated['label']}' berhasil diperbarui.";
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json(['success' => true, 'message' => $msg, 'placement' => $updated]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Hapus lokasi penempatan custom (bila tidak dipakai banner mana pun).
     */
    public function destroyPlacement(Request $request, string $key): RedirectResponse|JsonResponse
    {
        try {
            EcommerceBanner::deleteCustomPlacement($key);
        } catch (\InvalidArgumentException $e) {
            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['placement' => [$e->getMessage()]]], 422);
            }
            return redirect()->back()->withErrors(['placement' => $e->getMessage()]);
        }

        $msg = "Lokasi penempatan '{$key}' berhasil dihapus.";
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return redirect()->back()->with('success', $msg);
    }
}
