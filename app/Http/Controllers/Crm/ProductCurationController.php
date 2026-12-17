<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\Warehouse;
use App\Support\ProductMediaHelper;
use App\Support\ProductSpecificationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductCurationController extends Controller
{
    /**
     * Tampilan utama Katalog Produk Mobile & Upload Foto (Inertia React)
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search', '');
        $selectedBu = $request->input('bu', null);
        $selectedCategory = $request->input('category', '');
        $selectedBrand = $request->input('brand', '');
        $onlyInStock = $request->boolean('in_stock', true);
        $mediaFilter = $request->input('media', 'all'); // all, has_media, no_media
        $specFilter = $request->input('spec', 'all'); // all, has_specs, no_specs

        $onlineWarehouseIds = Warehouse::where('is_online_store', true)->pluck('id')->toArray();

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
                }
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

        // Filter stok ready di gudang online (Stok > 0 atau SN Second Available bertarif)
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
                                'ProductAccurate'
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

        if (!empty($selectedCategory)) {
            $query->where('categoryName', $selectedCategory);
        }

        if (!empty($selectedBrand)) {
            $query->where('brandName', $selectedBrand);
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

        $products = $query->paginate(24)->withQueryString()->through(function ($prod) {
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
            ];
        });

        // Dropdown filter options
        $categories = ProductAccurate::whereNotNull('categoryName')
            ->where('categoryName', '!=', '')
            ->distinct()
            ->orderBy('categoryName')
            ->pluck('categoryName')
            ->values();

        $brands = ProductAccurate::whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName')
            ->values();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'filters' => [
                'search' => $search,
                'bu' => $selectedBu,
                'category' => $selectedCategory,
                'brand' => $selectedBrand,
                'in_stock' => $onlyInStock,
                'media' => $mediaFilter,
                'spec' => $specFilter,
            ],
            'onlineWarehouseCount' => count($onlineWarehouseIds),
            'specPresets' => ProductSpecificationHelper::PRESETS,
        ]);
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

        if ($request->hasFile('coverPhoto')) {
            $product->addMedia($request->file('coverPhoto')->getRealPath())
                ->usingFileName($request->file('coverPhoto')->getClientOriginalName())
                ->toMediaCollection('cover');
        }

        if ($request->hasFile('galleryPhotos')) {
            foreach ($request->file('galleryPhotos') as $photo) {
                $product->addMedia($photo->getRealPath())
                    ->usingFileName($photo->getClientOriginalName())
                    ->toMediaCollection('gallery');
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
}
