<?php

namespace App\Http\Controllers\Crm;

use App\Exports\CatalogMissingPhotoExport;
use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\EcommerceProductExclusion;
use App\Models\ProductAccurate;
use App\Models\Warehouse;
use App\Services\BannerImageService;
use App\Services\EcommerceCatalogCurationService;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\SettingService;
use App\Services\TokoponBridgeWebhookService;
use App\Support\ProductMediaHelper;
use App\Support\ProductSpecificationHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class ProductCurationController extends Controller
{
    /**
     * Tampilan utama Katalog Produk Mobile & Upload Foto (Inertia React)
     */
    public function index(Request $request, EcommerceCatalogExclusionService $exclusionService): Response
    {
        $search = $request->input('search', '');
        $selectedBu = $request->input('bu', null);
        $selectedCategories = $this->parseMultiFilter($request->input('categories', $request->input('category')));
        $selectedBrands = $this->parseMultiFilter($request->input('brands', $request->input('brand')));
        $onlyInStock = $request->boolean('in_stock', true);
        $mediaFilter = $request->input('media', 'all'); // all, has_media, no_media
        $specFilter = $request->input('spec', 'all'); // all, has_specs, no_specs
        $visibilityFilter = (string) $request->input('visibility', 'all'); // all, visible, excluded
        if (!in_array($visibilityFilter, ['all', 'visible', 'excluded'], true)) {
            $visibilityFilter = 'all';
        }
        $featuredFilter = (string) $request->input('featured', 'all');
        if (!in_array($featuredFilter, ['all', 'featured'], true)) {
            $featuredFilter = 'all';
        }

        $onlineWarehouseIds = Warehouse::where('is_online_store', true)->pluck('id')->toArray();

        $query = $this->buildProductCurationQuery($request, $exclusionService, $onlineWarehouseIds);

        $products = $query->paginate(24)->withQueryString()->through(function ($prod) use ($exclusionService) {
            $defaultThumbnail = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80';
            $effectiveCover = $prod->getEffectiveCoverUrl();
            $imageUrl = $effectiveCover ?? $defaultThumbnail;
            $hasCover = $effectiveCover !== null;
            $hasOwnMedia = $prod->hasMedia('cover') || $prod->hasMedia('gallery');
            $isBorrowedMedia = !$hasOwnMedia && $prod->resolveDirectMediaSource() !== null;

            $gallery = $prod->getEffectiveGalleryItems();

            $totalStock = max((int) $prod->warehouseStocks->sum('stock'), (int) ($prod->available_priced_sn_count ?? 0));
            $effectivePrice = (float) $prod->base_price > 0
                ? (float) $prod->base_price
                : (float) ($prod->min_sn_price ?? 0);
            $effectiveSpecs = $prod->getEffectiveSpecifications();
            $exclusionInfo = $exclusionService->getExclusionMatchInfo($prod);

            return [
                'id' => $prod->id,
                'name' => $prod->name,
                'item_no' => $prod->item_no,
                'category' => $prod->categoryName,
                'brand' => $prod->brandName,
                'base_price' => $effectivePrice,
                'formatted_price' => 'Rp ' . number_format($effectivePrice, 0, ',', '.'),
                'stock' => (int) $totalStock,
                'thumbnail' => $imageUrl,
                'has_custom_cover' => $hasCover,
                'has_own_media' => $hasOwnMedia,
                'is_borrowed_media' => $isBorrowedMedia,
                'media_source_product_id' => $prod->media_source_product_id,
                'media_source_name' => $prod->mediaSource?->name,
                'media_borrowers_count' => (int) ($prod->media_borrowers_count ?? 0),
                'gallery' => $gallery,
                'business_unit_name' => $prod->businessUnit?->name,
                'business_unit_id' => $prod->business_unit_id,
                'description' => $prod->getEffectiveDescription() ?? '',
                'specifications' => $effectiveSpecs,
                'spec_count' => count($effectiveSpecs),
                'default_variant_search' => ProductSpecificationHelper::extractBaseModelSearch((string) $prod->name),
                'default_photo_target_search' => ProductMediaHelper::extractModelAndColorSearch((string) $prod->name),
                'is_excluded' => $exclusionInfo['is_excluded'],
                'direct_exclusion_id' => $exclusionInfo['direct_exclusion_id'],
                'matched_keywords' => $exclusionInfo['matched_keywords'],
                'exclusion_reasons' => $exclusionInfo['reasons'],
                'is_featured' => (bool) ($prod->is_featured ?? false),
                'featured_order' => $prod->featured_order !== null ? (int) $prod->featured_order : null,
            ];
        });

        // Dropdown filter options (sesuaikan dengan kurasi tayang saat tab "Tayang" aktif)
        $categoriesQuery = ProductAccurate::whereNotNull('categoryName')
            ->where('categoryName', '!=', '');
        $brandsQuery = ProductAccurate::whereNotNull('brandName')
            ->where('brandName', '!=', '');

        if ($visibilityFilter === 'visible') {
            $this->applyStorefrontCurationRules($categoriesQuery, $selectedBu);
            $this->applyStorefrontCurationRules($brandsQuery, $selectedBu);
        }

        $categories = $categoriesQuery
            ->distinct()
            ->orderBy('categoryName')
            ->pluck('categoryName')
            ->values();

        $brands = $brandsQuery
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName')
            ->values();

        $exclusions = [];
        $exclusionStats = [
            'active_total' => 0,
            'active_keywords' => 0,
            'active_skus' => 0,
        ];

        if (Schema::hasTable('ecommerce_product_exclusions')) {
            $exclusionRows = EcommerceProductExclusion::query()
                ->with([
                    'productAccurate:id,name,item_no,brandName,categoryName',
                    'businessUnit:id,name',
                    'creator:id,name',
                ])
                ->orderByDesc('is_active')
                ->orderByDesc('id')
                ->get();

            $exclusions = $exclusionRows->map(function (EcommerceProductExclusion $row) use ($exclusionService) {
                $isKeyword = $row->rule_type === EcommerceProductExclusion::TYPE_KEYWORD;
                $matchedCount = $isKeyword
                    ? $exclusionService->countMatchesForKeywordRule(
                        (string) $row->keyword,
                        (string) ($row->match_field ?: 'name'),
                        $row->business_unit_id
                    )
                    : 1;

                return [
                    'id' => $row->id,
                    'rule_type' => $row->rule_type,
                    'business_unit_id' => $row->business_unit_id,
                    'business_unit_name' => $row->businessUnit?->name,
                    'product_accurate_id' => $row->product_accurate_id,
                    'product_name' => $row->productAccurate?->name,
                    'product_item_no' => $row->productAccurate?->item_no,
                    'match_field' => $row->match_field ?: 'name',
                    'keyword' => $row->keyword,
                    'reason' => $row->reason,
                    'is_active' => (bool) $row->is_active,
                    'matched_count' => $matchedCount,
                    'creator_name' => $row->creator?->name,
                    'created_at_human' => $row->created_at?->diffForHumans(),
                ];
            })->values()->all();

            $activeRows = $exclusionRows->where('is_active', true);
            $exclusionStats = [
                'active_total' => $activeRows->count(),
                'active_keywords' => $activeRows->where('rule_type', EcommerceProductExclusion::TYPE_KEYWORD)->count(),
                'active_skus' => $activeRows->where('rule_type', EcommerceProductExclusion::TYPE_PRODUCT)->count(),
            ];
        }

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'filters' => [
                'search' => $search,
                'bu' => $selectedBu,
                'categories' => $selectedCategories,
                'brands' => $selectedBrands,
                'category' => implode(',', $selectedCategories),
                'brand' => implode(',', $selectedBrands),
                'in_stock' => $onlyInStock,
                'media' => $mediaFilter,
                'spec' => $specFilter,
                'visibility' => $visibilityFilter,
                'featured' => $featuredFilter,
            ],
            'onlineWarehouseCount' => count($onlineWarehouseIds),
            'specPresets' => ProductSpecificationHelper::PRESETS,
            'exclusions' => $exclusions,
            'exclusionStats' => $exclusionStats,
        ]);
    }

    /**
     * Pin / lepas pin produk unggulan (is_featured) untuk etalase Web & Mobile.
     */
    public function toggleFeatured(Request $request, ProductAccurate $product): RedirectResponse
    {
        if (!Schema::hasColumn('product_accurates', 'is_featured')) {
            return redirect()->back()->with('error', 'Kolom is_featured belum tersedia. Jalankan migrasi terlebih dahulu.');
        }

        $next = !(bool) $product->is_featured;
        $product->is_featured = $next;
        if (!$next) {
            $product->featured_order = null;
        }
        $product->save();

        $msg = $next
            ? "Produk '{$product->name}' berhasil dipin sebagai Unggulan."
            : "Pin Unggulan pada '{$product->name}' berhasil dilepas.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Upload foto cover/galeri produk dan opsional terapkan ke SKU memori lain yang model & warnanya sama.
     */
    public function uploadPhotos(Request $request, ProductAccurate $product): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'coverPhoto' => 'nullable|image|max:10240',
            'galleryPhotos.*' => 'nullable|image|max:10240',
            'target_ids' => 'nullable|array|max:100',
            'target_ids.*' => 'integer|exists:product_accurates,id',
        ]);

        $hasUploadedFiles = $request->hasFile('coverPhoto') || $request->hasFile('galleryPhotos');
        if ($hasUploadedFiles && $product->media_source_product_id) {
            // Lepas pinjaman agar SKU ini resmi memiliki media sendiri
            $product->media_source_product_id = null;
            $product->save();
        }

        $imageService = app(BannerImageService::class);

        if ($request->hasFile('coverPhoto')) {
            $prepared = $imageService->compressUploadedFileToTemp($request->file('coverPhoto'), 1400, 1400, 82);
            try {
                $product->addMedia($prepared['path'])
                    ->usingFileName($prepared['file_name'])
                    ->toMediaCollection('cover');
            } finally {
                if (!empty($prepared['is_temp']) && is_file($prepared['path'])) {
                    @unlink($prepared['path']);
                }
            }
        }

        if ($request->hasFile('galleryPhotos')) {
            foreach ($request->file('galleryPhotos') as $photo) {
                $prepared = $imageService->compressUploadedFileToTemp($photo, 1400, 1400, 82);
                try {
                    $product->addMedia($prepared['path'])
                        ->usingFileName($prepared['file_name'])
                        ->toMediaCollection('gallery');
                } finally {
                    if (!empty($prepared['is_temp']) && is_file($prepared['path'])) {
                        @unlink($prepared['path']);
                    }
                }
            }
        }

        $linkedCount = 0;
        $targetIds = $validated['target_ids'] ?? [];
        if (!empty($targetIds)) {
            $freshProduct = $product->fresh(['media']);
            if ($freshProduct && ($freshProduct->hasMedia('cover') || $freshProduct->hasMedia('gallery') || $freshProduct->media_source_product_id)) {
                $linkedCount = ProductMediaHelper::applyPhotoSourceToTargets($freshProduct, $targetIds);
            }
        }

        $msg = match (true) {
            $hasUploadedFiles && $linkedCount > 0 => "Foto '{$product->name}' diunggah & diterapkan ke {$linkedCount} SKU varian lain (tanpa duplikasi file).",
            $hasUploadedFiles => "Foto produk '{$product->name}' berhasil diunggah.",
            $linkedCount > 0 => "Foto '{$product->name}' berhasil ditautkan ke {$linkedCount} SKU varian lain.",
            default => 'Tidak ada perubahan foto yang dikirim.',
        };

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json(['success' => true, 'message' => $msg, 'linked_count' => $linkedCount]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Hapus foto cover milik SKU ini.
     */
    public function removeCoverPhoto(ProductAccurate $product): RedirectResponse
    {
        $product->clearMediaCollection('cover');
        return redirect()->back()->with('success', "Foto sampul produk '{$product->name}' berhasil dihapus.");
    }

    /**
     * Hapus satu foto galeri milik SKU ini.
     */
    public function removeGalleryPhoto(ProductAccurate $product, int $mediaId): RedirectResponse
    {
        $media = $product->getMedia('gallery')->firstWhere('id', $mediaId);
        if ($media) {
            $media->delete();
        }
        return redirect()->back()->with('success', "Foto galeri produk '{$product->name}' berhasil dihapus.");
    }

    /**
     * Cari SKU sumber yang sudah memiliki foto HD untuk dipinjamkan tanpa duplikasi file.
     */
    public function photoSources(Request $request): JsonResponse
    {
        return response()->json([
            'sources' => ProductMediaHelper::searchPhotoSources(
                $request->integer('exclude_id') ?: null,
                (string) $request->input('search', ''),
                is_string($request->input('brand')) ? $request->input('brand') : null,
                15
            ),
        ]);
    }

    /**
     * Cari SKU varian model & warna sama (beda memori/kondisi) untuk ikut memakai foto SKU ini.
     */
    public function photoTargets(Request $request, ProductAccurate $product): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        if ($search === '' && $request->boolean('auto')) {
            $search = ProductMediaHelper::extractModelAndColorSearch((string) $product->name);
        }

        return response()->json([
            'effective_search' => $search,
            'targets' => ProductMediaHelper::searchPhotoTargets(
                $product->id,
                $search,
                $product->business_unit_id,
                40
            ),
        ]);
    }

    /**
     * Tautkan atau lepaskan pinjaman foto dari SKU sumber lain.
     */
    public function linkPhotoSource(Request $request, ProductAccurate $product): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'source_product_id' => 'nullable|integer|exists:product_accurates,id',
        ]);

        $sourceId = $validated['source_product_id'] ?? null;

        if ($sourceId === null) {
            $product->media_source_product_id = null;
            $product->save();
            $msg = "Tautan pinjaman foto untuk '{$product->name}' berhasil dilepas.";

            return $request->wantsJson() && !$request->header('X-Inertia')
                ? response()->json(['success' => true, 'message' => $msg])
                : redirect()->back()->with('success', $msg);
        }

        if (!ProductMediaHelper::linkProductToSource($product, (int) $sourceId)) {
            $err = 'SKU sumber tidak valid atau belum memiliki foto HD.';
            return $request->wantsJson() && !$request->header('X-Inertia')
                ? response()->json(['message' => $err], 422)
                : redirect()->back()->withErrors(['source_product_id' => $err]);
        }

        $msg = "'{$product->name}' kini menggunakan foto dari SKU induk tanpa duplikasi storage.";
        return $request->wantsJson() && !$request->header('X-Inertia')
            ? response()->json(['success' => true, 'message' => $msg])
            : redirect()->back()->with('success', $msg);
    }

    /**
     * Cari SKU sumber yang sudah memiliki spesifikasi untuk disalin ke produk lain.
     */
    public function specSources(Request $request): JsonResponse
    {
        $excludeId = $request->integer('exclude_id') ?: null;
        $search = (string) $request->input('search', '');
        $brand = $request->input('brand');

        return response()->json([
            'sources' => ProductSpecificationHelper::searchCopySources(
                $excludeId,
                $search,
                is_string($brand) ? $brand : null,
                12
            ),
        ]);
    }

    /**
     * Cari daftar SKU varian sejenis (warna/kapasitas berbeda) sebagai target penyalinan massal.
     */
    public function specTargets(Request $request, ProductAccurate $product): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        if ($search === '' && $request->boolean('auto')) {
            $search = ProductSpecificationHelper::extractBaseModelSearch((string) $product->name);
        }

        return response()->json([
            'effective_search' => $search,
            'targets' => ProductSpecificationHelper::searchVariantTargets(
                $product->id,
                $search,
                $product->business_unit_id,
                40
            ),
        ]);
    }

    /**
     * Simpan deskripsi & spesifikasi teknis produk, serta opsional salin sekaligus ke SKU varian lain.
     */
    public function saveSpecifications(Request $request, ProductAccurate $product): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'description' => 'nullable|string|max:5000',
            'rows' => 'nullable|array|max:50',
            'rows.*.key' => 'nullable|string|max:120',
            'rows.*.value' => 'nullable|string|max:500',
            'target_ids' => 'nullable|array|max:100',
            'target_ids.*' => 'integer|exists:product_accurates,id',
            'also_copy_description' => 'nullable|boolean',
        ]);

        $specsDict = [];
        foreach (($validated['rows'] ?? []) as $idx => $row) {
            $k = trim((string) ($row['key'] ?? ''));
            $v = trim((string) ($row['value'] ?? ''));
            if ($k === '' && $v === '') {
                continue;
            }
            if ($k === '' || $v === '') {
                $message = "Baris spesifikasi #" . ($idx + 1) . ': Nama spesifikasi dan nilainya sama-sama harus diisi.';
                if ($request->wantsJson() && !$request->header('X-Inertia')) {
                    return response()->json(['message' => $message, 'errors' => ["rows.{$idx}.key" => [$message]]], 422);
                }
                return redirect()->back()->withErrors(["rows.{$idx}.key" => $message])->withInput();
            }
            $specsDict[$k] = $v;
        }

        $copiedCount = ProductSpecificationHelper::saveForProductAndTargets(
            $product->id,
            $validated['description'] ?? null,
            $specsDict,
            $validated['target_ids'] ?? [],
            $request->boolean('also_copy_description', true)
        );

        $msg = $copiedCount > 0
            ? "Spesifikasi '{$product->name}' tersimpan & disalin ke {$copiedCount} SKU varian lain."
            : "Spesifikasi '{$product->name}' berhasil disimpan.";

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            $fresh = $product->fresh(['product']);
            return response()->json([
                'success' => true,
                'message' => $msg,
                'copied_count' => $copiedCount,
                'specifications' => $fresh?->getEffectiveSpecifications() ?? [],
                'description' => $fresh?->getEffectiveDescription() ?? '',
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Live preview daftar SKU yang terdampak oleh aturan keyword sebelum disimpan.
     */
    public function previewExclusion(
        Request $request,
        EcommerceCatalogExclusionService $exclusionService
    ): JsonResponse {
        $keyword = trim((string) $request->query('keyword', ''));
        $matchField = (string) $request->query('match_field', 'name');
        $buId = is_numeric($request->query('business_unit_id')) ? (int) $request->query('business_unit_id') : null;

        if ($keyword === '') {
            return response()->json([
                'success' => true,
                'total_matched' => 0,
                'samples' => [],
            ]);
        }

        $preview = $exclusionService->previewKeywordMatches($keyword, $matchField, $buId, 8);

        return response()->json([
            'success' => true,
            'total_matched' => $preview['total_matched'],
            'samples' => $preview['samples'],
        ]);
    }

    /**
     * Tambahkan aturan pengecualian katalog baru (per SKU atau keyword seperti BUNDLING).
     */
    public function storeExclusion(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'rule_type' => 'required|in:product,keyword',
            'product_accurate_id' => 'required_if:rule_type,product|nullable|integer|exists:product_accurates,id',
            'match_field' => 'nullable|in:name,item_no,category',
            'keyword' => 'required_if:rule_type,keyword|nullable|string|max:150',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'reason' => 'nullable|string|max:255',
        ]);

        $buId = !empty($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null;
        $reason = !empty($validated['reason']) ? trim((string) $validated['reason']) : null;

        if ($validated['rule_type'] === EcommerceProductExclusion::TYPE_KEYWORD) {
            $keyword = trim((string) ($validated['keyword'] ?? ''));
            $matchField = $validated['match_field'] ?: 'name';

            if ($keyword === '') {
                throw ValidationException::withMessages(['keyword' => 'Kata kunci pengecualian wajib diisi.']);
            }

            $exists = EcommerceProductExclusion::query()
                ->where('rule_type', EcommerceProductExclusion::TYPE_KEYWORD)
                ->where('match_field', $matchField)
                ->whereRaw('LOWER(keyword) = ?', [mb_strtolower($keyword)])
                ->when($buId === null, fn ($q) => $q->whereNull('business_unit_id'), fn ($q) => $q->where('business_unit_id', $buId))
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['keyword' => "Aturan keyword '{$keyword}' untuk filter tersebut sudah ada."]);
            }

            $exclusion = EcommerceProductExclusion::create([
                'rule_type' => EcommerceProductExclusion::TYPE_KEYWORD,
                'business_unit_id' => $buId,
                'match_field' => $matchField,
                'keyword' => $keyword,
                'reason' => $reason ?: "Kecualikan otomatis keyword '{$keyword}'",
                'is_active' => true,
                'created_by' => Auth::id(),
            ]);

            $msg = "Aturan pengecualian keyword '{$keyword}' berhasil ditambahkan.";
        } else {
            $productId = (int) $validated['product_accurate_id'];
            $existing = EcommerceProductExclusion::query()
                ->where('rule_type', EcommerceProductExclusion::TYPE_PRODUCT)
                ->where('product_accurate_id', $productId)
                ->when($buId === null, fn ($q) => $q->whereNull('business_unit_id'), fn ($q) => $q->where('business_unit_id', $buId))
                ->first();

            if ($existing) {
                $existing->update([
                    'is_active' => true,
                    'reason' => $reason ?: $existing->reason,
                ]);
                $exclusion = $existing;
            } else {
                $exclusion = EcommerceProductExclusion::create([
                    'rule_type' => EcommerceProductExclusion::TYPE_PRODUCT,
                    'business_unit_id' => $buId,
                    'product_accurate_id' => $productId,
                    'match_field' => 'name',
                    'reason' => $reason ?: 'Disembunyikan dari katalog Web/App',
                    'is_active' => true,
                    'created_by' => Auth::id(),
                ]);
            }

            $msg = 'Produk berhasil disembunyikan dari katalog Web/App.';
        }

        EcommerceCatalogExclusionService::clearCache();

        if ($validated['rule_type'] === EcommerceProductExclusion::TYPE_PRODUCT) {
            $this->notifyBridgeProductCuration((int) $validated['product_accurate_id'], true);
        }

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'exclusion' => $exclusion,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Toggle 1-klik sembunyikan / tampilkan kembali 1 SKU produk dari halaman /crm/products.
     */
    public function toggleProductExclusion(Request $request, ProductAccurate $product): RedirectResponse|JsonResponse
    {
        $productBuId = $product->business_unit_id ? (int) $product->business_unit_id : null;

        $activeDirect = EcommerceProductExclusion::query()
            ->where('rule_type', EcommerceProductExclusion::TYPE_PRODUCT)
            ->where('product_accurate_id', $product->id)
            ->where('is_active', true)
            ->where(function ($q) use ($productBuId) {
                $q->whereNull('business_unit_id');
                if ($productBuId !== null) {
                    $q->orWhere('business_unit_id', $productBuId);
                }
            })
            ->get();

        if ($activeDirect->isNotEmpty()) {
            foreach ($activeDirect as $rule) {
                $rule->delete();
            }
            $isExcluded = false;
            $msg = "Produk '{$product->name}' ditampilkan kembali di katalog Web/App.";
        } else {
            $inactiveRule = EcommerceProductExclusion::query()
                ->where('rule_type', EcommerceProductExclusion::TYPE_PRODUCT)
                ->where('product_accurate_id', $product->id)
                ->whereNull('business_unit_id')
                ->first();

            $reason = trim((string) $request->input('reason', ''));
            if ($inactiveRule) {
                $inactiveRule->update([
                    'is_active' => true,
                    'reason' => $reason !== '' ? $reason : ($inactiveRule->reason ?: 'Disembunyikan dari katalog Web/App'),
                ]);
            } else {
                EcommerceProductExclusion::create([
                    'rule_type' => EcommerceProductExclusion::TYPE_PRODUCT,
                    'business_unit_id' => null,
                    'product_accurate_id' => $product->id,
                    'match_field' => 'name',
                    'reason' => $reason !== '' ? $reason : 'Disembunyikan dari katalog Web/App',
                    'is_active' => true,
                    'created_by' => Auth::id(),
                ]);
            }

            $isExcluded = true;
            $msg = "Produk '{$product->name}' disembunyikan dari katalog Web/App.";
        }

        EcommerceCatalogExclusionService::clearCache();
        $this->notifyBridgeProductCuration((int) $product->id, $isExcluded);

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'is_excluded' => $isExcluded,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Aktifkan / nonaktifkan aturan pengecualian tanpa menghapus data.
     */
    public function toggleExclusion(Request $request, EcommerceProductExclusion $exclusion): RedirectResponse|JsonResponse
    {
        $exclusion->update(['is_active' => !$exclusion->is_active]);
        EcommerceCatalogExclusionService::clearCache();

        if ($exclusion->rule_type === EcommerceProductExclusion::TYPE_PRODUCT && $exclusion->product_accurate_id) {
            $this->notifyBridgeProductCuration((int) $exclusion->product_accurate_id, (bool) $exclusion->is_active);
        }

        $msg = $exclusion->is_active
            ? 'Aturan pengecualian diaktifkan.'
            : 'Aturan pengecualian dinonaktifkan sementara.';

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'is_active' => (bool) $exclusion->is_active,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Hapus permanen satu aturan pengecualian.
     */
    public function destroyExclusion(Request $request, EcommerceProductExclusion $exclusion): RedirectResponse|JsonResponse
    {
        $ruleType = $exclusion->rule_type;
        $productAccurateId = $exclusion->product_accurate_id ? (int) $exclusion->product_accurate_id : null;

        $exclusion->delete();
        EcommerceCatalogExclusionService::clearCache();

        if ($ruleType === EcommerceProductExclusion::TYPE_PRODUCT && $productAccurateId !== null) {
            $this->notifyBridgeProductCuration($productAccurateId, false);
        }

        $msg = 'Aturan pengecualian berhasil dihapus.';

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Export Excel daftar produk yang tampil di katalog online (stok ready, tidak dikecualikan, non add-on)
     * namun belum memiliki gambar cover/galeri (termasuk cek media pinjaman & fallback).
     */
    public function exportMissingPhotos(Request $request, EcommerceCatalogExclusionService $exclusionService)
    {
        $onlineWarehouseIds = Warehouse::where('is_online_store', true)->pluck('id')->toArray();

        $query = $this->buildProductCurationQuery(
            $request,
            $exclusionService,
            $onlineWarehouseIds,
            [
                'in_stock' => true,
                'media' => 'no_media',
                'visibility' => 'visible',
            ]
        );

        $query->where(function ($q) {
            $q->whereNull('product_accurates.is_addon')
                ->orWhere('product_accurates.is_addon', false)
                ->orWhere('product_accurates.is_addon', 0);
        });

        $products = $query
            ->orderBy('product_accurates.business_unit_id')
            ->orderBy('product_accurates.brandName')
            ->orderBy('product_accurates.name')
            ->get();

        $rows = [];
        $no = 1;

        foreach ($products as $prod) {
            // Double-check media efektif (cover sendiri, media pinjaman, atau fallback product/variant)
            if ($prod->getEffectiveCoverUrl() !== null) {
                continue;
            }

            $totalStock = max((int) $prod->warehouseStocks->sum('stock'), (int) ($prod->available_priced_sn_count ?? 0));
            $effectivePrice = (float) $prod->base_price > 0
                ? (float) $prod->base_price
                : (float) ($prod->min_sn_price ?? 0);
            $specCount = count($prod->getEffectiveSpecifications());

            $rows[] = [
                $no++,
                (int) $prod->id,
                (string) ($prod->item_no ?? '-'),
                (string) ($prod->businessUnit?->name ?? '-'),
                (string) ($prod->name ?? '-'),
                (string) ($prod->categoryName ?? '-'),
                (string) ($prod->brandName ?? '-'),
                (string) ($prod->proyek ?? '-'),
                (int) round($effectivePrice),
                (int) $totalStock,
                $specCount > 0 ? "Ada ({$specCount})" : 'Belum Ada',
                'Belum Ada Gambar',
            ];
        }

        $filename = 'katalog_produk_tanpa_gambar_' . date('Ymd_His') . '.xlsx';

        return Excel::download(new CatalogMissingPhotoExport($rows), $filename);
    }

    /**
     * Query builder terpusat untuk halaman index kurasi produk dan export produk tanpa gambar.
     *
     * @param array<int, int> $onlineWarehouseIds
     * @param array<string, mixed> $overrides
     */
    protected function buildProductCurationQuery(
        Request $request,
        EcommerceCatalogExclusionService $exclusionService,
        array $onlineWarehouseIds,
        array $overrides = []
    ) {
        $search = (string) ($overrides['search'] ?? $request->input('search', ''));
        $selectedBu = $overrides['bu'] ?? $request->input('bu', null);
        $selectedCategories = $this->parseMultiFilter($overrides['categories'] ?? $request->input('categories', $request->input('category')));
        $selectedBrands = $this->parseMultiFilter($overrides['brands'] ?? $request->input('brands', $request->input('brand')));
        $onlyInStock = array_key_exists('in_stock', $overrides)
            ? (bool) $overrides['in_stock']
            : $request->boolean('in_stock', true);
        $mediaFilter = (string) ($overrides['media'] ?? $request->input('media', 'all'));
        $specFilter = (string) ($overrides['spec'] ?? $request->input('spec', 'all'));
        $visibilityFilter = (string) ($overrides['visibility'] ?? $request->input('visibility', 'all'));
        if (!in_array($visibilityFilter, ['all', 'visible', 'excluded'], true)) {
            $visibilityFilter = 'all';
        }
        $featuredFilter = (string) ($overrides['featured'] ?? $request->input('featured', 'all'));
        if (!in_array($featuredFilter, ['all', 'featured'], true)) {
            $featuredFilter = 'all';
        }

        $query = ProductAccurate::query()
            ->where(function ($pq) {
                $pq->where('base_price', '>', 0)
                    ->orWhereExists(function ($snSub) {
                        $snSub->select(DB::raw(1))
                            ->from('product_serial_numbers')
                            ->whereColumn('product_serial_numbers.product_accurate_id', 'product_accurates.id')
                            ->where('product_serial_numbers.status', 'Available')
                            ->whereNotNull('product_serial_numbers.sell_price')
                            ->where('product_serial_numbers.sell_price', '>', 0);
                    });
            })
            ->with([
                'businessUnit:id,name,code',
                'media',
                'mediaSource:id,name,item_no',
                'mediaSource.media',
                'mediaSource.product.media',
                'mediaSource.productVariants.media',
                'mediaSource.secondProductVariants.media',
                'product.media',
                'productVariants.media',
                'secondProductVariants.media',
                'warehouseStocks' => function ($q) use ($onlineWarehouseIds) {
                    $q->whereIn('warehouse_id', $onlineWarehouseIds);
                },
            ])
            ->withCount([
                'mediaBorrowers as media_borrowers_count',
                'productSerialNumbers as available_priced_sn_count' => function ($snQ) use ($onlineWarehouseIds, $onlyInStock) {
                    $snQ->where('status', 'Available')
                        ->whereNotNull('sell_price')
                        ->where('sell_price', '>', 0);
                    if ($onlyInStock && !empty($onlineWarehouseIds)) {
                        $snQ->whereIn('warehouse_id', $onlineWarehouseIds);
                    }
                },
            ])
            ->withMin([
                'productSerialNumbers as min_sn_price' => function ($snQ) {
                    $snQ->where('status', 'Available')
                        ->whereNotNull('sell_price')
                        ->where('sell_price', '>', 0);
                },
            ], 'sell_price');

        if ($onlyInStock) {
            if (!empty($onlineWarehouseIds)) {
                $query->where(function ($stockQ) use ($onlineWarehouseIds) {
                    $stockQ->whereExists(function ($sub) use ($onlineWarehouseIds) {
                        $sub->select(DB::raw(1))
                            ->from('warehouse_stocks')
                            ->whereColumn('warehouse_stocks.variant_id', 'product_accurates.id')
                            ->whereIn('warehouse_stocks.variant_type', [
                                ProductAccurate::class,
                                'App\\Models\\ProductAccurate',
                                'ProductAccurate',
                            ])
                            ->whereIn('warehouse_stocks.warehouse_id', $onlineWarehouseIds)
                            ->where('warehouse_stocks.stock', '>', 0);
                    })->orWhereExists(function ($snSub) use ($onlineWarehouseIds) {
                        $snSub->select(DB::raw(1))
                            ->from('product_serial_numbers')
                            ->whereColumn('product_serial_numbers.product_accurate_id', 'product_accurates.id')
                            ->whereIn('product_serial_numbers.warehouse_id', $onlineWarehouseIds)
                            ->where('product_serial_numbers.status', 'Available')
                            ->whereNotNull('product_serial_numbers.sell_price')
                            ->where('product_serial_numbers.sell_price', '>', 0);
                    });
                });
            } else {
                $query->where(function ($stockQ) {
                    $stockQ->where('stock', '>', 0)
                        ->orWhereExists(function ($snSub) {
                            $snSub->select(DB::raw(1))
                                ->from('product_serial_numbers')
                                ->whereColumn('product_serial_numbers.product_accurate_id', 'product_accurates.id')
                                ->where('product_serial_numbers.status', 'Available')
                                ->whereNotNull('product_serial_numbers.sell_price')
                                ->where('product_serial_numbers.sell_price', '>', 0);
                        });
                });
            }
        }

        if (!empty($selectedBu)) {
            $query->where('business_unit_id', $selectedBu);
        } else {
            $query->whereHas('businessUnit', function ($bu) {
                $bu->where('is_active', true)->where('is_visible_mobile', true);
            });
        }

        if (!empty($search)) {
            $s = trim($search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('item_no', 'like', "%{$s}%");
            });
        }

        if (!empty($selectedCategories)) {
            $query->whereIn('categoryName', $selectedCategories);
        }

        if (!empty($selectedBrands)) {
            $query->whereIn('brandName', $selectedBrands);
        }

        if ($mediaFilter === 'has_media') {
            $query->where(function ($q) {
                $q->whereHas('media')
                    ->orWhereHas('mediaSource.media')
                    ->orWhereHas('product.media')
                    ->orWhereHas('productVariants.media')
                    ->orWhereHas('secondProductVariants.media');
            });
        } elseif ($mediaFilter === 'no_media') {
            $query->whereDoesntHave('media')
                ->whereDoesntHave('mediaSource.media')
                ->whereDoesntHave('product.media')
                ->whereDoesntHave('productVariants.media')
                ->whereDoesntHave('secondProductVariants.media');
        }

        if ($specFilter === 'has_specs') {
            $query->whereNotNull('specifications')
                ->where('specifications', '!=', '[]')
                ->where('specifications', '!=', '{}');
        } elseif ($specFilter === 'no_specs') {
            $query->where(function ($q) {
                $q->whereNull('specifications')
                    ->orWhere('specifications', '[]')
                    ->orWhere('specifications', '{}');
            });
        }

        if ($visibilityFilter === 'visible') {
            $exclusionService->applyToProductQuery($query, 'product_accurates');
            $this->applyStorefrontCurationRules($query, $selectedBu);
        } elseif ($visibilityFilter === 'excluded') {
            $exclusionService->applyOnlyExcludedFilter($query, 'product_accurates');
        }

        $hasFeaturedCol = Schema::hasTable('product_accurates') && Schema::hasColumn('product_accurates', 'is_featured');
        if ($featuredFilter === 'featured' && $hasFeaturedCol) {
            $query->where('product_accurates.is_featured', true);
        }

        if ($hasFeaturedCol) {
            $query->orderByDesc('product_accurates.is_featured');
            if (Schema::hasColumn('product_accurates', 'featured_order')) {
                $query->orderByRaw('COALESCE(product_accurates.featured_order, 9999) ASC');
            }
            $query->orderByDesc('product_accurates.id');
        }

        return $query;
    }

    /**
     * Normalisasi input filter multi-pilih (array atau string dipisah koma).
     *
     * @return array<int, string>
     */
    protected function parseMultiFilter(mixed $value): array
    {
        if (is_array($value)) {
            $items = $value;
        } elseif (is_string($value) && trim($value) !== '') {
            $items = explode(',', $value);
        } else {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn($item) => trim((string) $item),
            $items
        ), static fn($item) => $item !== '')));
    }

    /**
     * Terapkan aturan kurasi tayang website/mobile (kategori & brand aktif per BU,
     * fallback anti-LDU/DEMO jika kategori belum diset, serta non add-on),
     * selaras dengan ProductController::applyCurationFilters().
     */
    protected function applyStorefrontCurationRules(Builder $query, mixed $selectedBu = null): void
    {
        $curationService = app(EcommerceCatalogCurationService::class);
        $curationService->applyNonAddonFilter($query, 'product_accurates');

        $requestedBuIds = !empty($selectedBu) ? [(int) $selectedBu] : null;
        $targetBuIds = $curationService->getVisibleBusinessUnitIds($requestedBuIds);

        if (empty($targetBuIds)) {
            if (!empty($selectedBu)) {
                $targetBuIds = [(int) $selectedBu];
            } else {
                return;
            }
        }

        $curationService->applyBusinessUnitCurationFilters($query, $targetBuIds, 'product_accurates');
    }

    /**
     * Kirim sinyal perubahan kurasi ke Tokopon Core tanpa memblokir simpanan CRM jika webhook gagal.
     */
    protected function notifyBridgeProductCuration(int $productAccurateId, bool $excluded): void
    {
        try {
            $stock = 0;
            if (!$excluded) {
                $onlineWhIds = Warehouse::where('is_online_store', true)->pluck('id')->all();
                if (!empty($onlineWhIds)) {
                    $stock = (int) DB::table('warehouse_stocks')
                        ->where('variant_id', $productAccurateId)
                        ->whereIn('variant_type', EcommerceCatalogCurationService::VARIANT_TYPES)
                        ->whereIn('warehouse_id', $onlineWhIds)
                        ->where('stock', '>', 0)
                        ->sum('stock');
                }
            }

            app(TokoponBridgeWebhookService::class)->pushProductCurationChange(
                $productAccurateId,
                $excluded,
                max(0, $stock)
            );
        } catch (\Throwable) {
            // Jangan gagalkan perubahan kurasi CRM bila server webhook Tokopon Core sedang tidak terjangkau.
        }
    }

    /**
     * Ambil daftar kurasi kategori/brand aktif per Unit Bisnis dari SettingService.
     */
    protected function getActiveSettingListForBu(int $buId, string $primaryPrefix, string $legacyPrefix): ?array
    {
        $settingService = app(SettingService::class);
        $saved = $settingService->get("{$primaryPrefix}_{$buId}");
        if ($saved === null) {
            $saved = $settingService->get("{$legacyPrefix}_{$buId}");
        }
        if (is_string($saved)) {
            $decoded = json_decode($saved, true);
            return is_array($decoded) ? $decoded : null;
        }
        return is_array($saved) ? $saved : null;
    }

    protected function applyCaseInsensitiveIn(Builder $query, string $column, array $values): void
    {
        $lowerValues = array_values(array_unique(array_filter(array_map(
            static fn($v) => mb_strtolower(trim((string) $v)),
            $values
        ))));
        if (empty($lowerValues)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($lowerValues), '?'));
        $query->whereRaw("LOWER(TRIM(COALESCE({$column}, ''))) IN ({$placeholders})", $lowerValues);
    }
}
