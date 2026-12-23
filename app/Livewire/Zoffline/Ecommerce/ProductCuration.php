<?php

namespace App\Livewire\Zoffline\Ecommerce;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\Warehouse;
use App\Services\BannerImageService;
use App\Support\ProductSpecificationHelper;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.z')]
class ProductCuration extends Component
{
    use WithPagination, WithFileUploads;

    public const SPEC_PRESETS = ProductSpecificationHelper::PRESETS;

    public string $search = '';
    public ?int $selectedBusinessUnitId = null;
    public string $selectedCategory = '';
    public string $selectedBrand = '';
    public bool $onlyInStock = true; // Sesuai permintaan: jika stok 0 jangan muncul (default true)
    public string $mediaFilter = 'all'; // all, has_media, no_media
    public string $specFilter = 'all'; // all, has_specs, no_specs
    public $businessUnits = [];
    public $categories = [];
    public $brands = [];

    // Modal Upload Foto Produk
    public bool $showUploadModal = false;
    public ?int $selectedProductId = null;
    public ?ProductAccurate $selectedProduct = null;
    public $coverPhoto;
    public $galleryPhotos = [];

    // Modal Kelola Spesifikasi & Salin ke SKU Sejenis
    public bool $showSpecModal = false;
    public ?int $specProductId = null;
    public ?ProductAccurate $specProduct = null;
    public string $editDescription = '';
    public array $specRows = [];
    public string $copySourceSearch = '';
    public array $copySourceOptions = [];
    public string $variantTargetSearch = '';
    public array $variantTargetOptions = [];
    public array $selectedTargetIds = [];
    public bool $alsoCopyDescription = true;

    public function mount()
    {
        $this->businessUnits = BusinessUnit::where('is_active', true)->where('is_visible_mobile', true)->get();

        $this->categories = ProductAccurate::whereNotNull('categoryName')
            ->where('categoryName', '!=', '')
            ->distinct()
            ->orderBy('categoryName')
            ->pluck('categoryName')
            ->values();

        $this->brands = ProductAccurate::whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName')
            ->values();
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingSelectedBusinessUnitId()
    {
        $this->resetPage();
    }

    public function updatingSelectedCategory()
    {
        $this->resetPage();
    }

    public function updatingSelectedBrand()
    {
        $this->resetPage();
    }

    public function updatingOnlyInStock()
    {
        $this->resetPage();
    }

    public function updatingMediaFilter()
    {
        $this->resetPage();
    }

    public function updatingSpecFilter()
    {
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->search = '';
        $this->selectedBusinessUnitId = null;
        $this->selectedCategory = '';
        $this->selectedBrand = '';
        $this->onlyInStock = true;
        $this->mediaFilter = 'all';
        $this->specFilter = 'all';
        $this->resetPage();
    }

    public function openUploadModal(int $productId)
    {
        $this->selectedProductId = $productId;
        // Hanya muat relasi yang esensial agar modal terbuka instan tanpa delay
        $this->selectedProduct = ProductAccurate::with([
            'businessUnit',
            'media',
        ])->find($productId);

        $this->coverPhoto = null;
        $this->galleryPhotos = [];
        $this->showUploadModal = true;
    }

    public function closeUploadModal()
    {
        $this->showUploadModal = false;
        $this->selectedProductId = null;
        $this->selectedProduct = null;
        $this->coverPhoto = null;
        $this->galleryPhotos = [];
        $this->resetErrorBag();
    }

    public function saveProductPhotos()
    {
        if (!$this->coverPhoto && empty($this->galleryPhotos)) {
            $this->addError('coverPhoto', 'Foto belum dipilih atau proses unggah belum selesai. Harap pilih foto dan tunggu hingga 100%.');
            return;
        }

        $this->validate([
            'coverPhoto' => 'nullable|image|max:10240',
            'galleryPhotos.*' => 'nullable|image|max:10240',
        ]);

        if (!$this->selectedProductId) {
            return;
        }

        $prod = ProductAccurate::findOrFail($this->selectedProductId);

        $imageService = app(BannerImageService::class);

        // Upload Cover Baru (otomatis kompres WebP)
        if ($this->coverPhoto) {
            $prepared = $imageService->compressUploadedFileToTemp($this->coverPhoto, 1400, 1400, 82);
            try {
                $prod->addMedia($prepared['path'])
                    ->usingFileName($prepared['file_name'])
                    ->toMediaCollection('cover');
            } finally {
                if (!empty($prepared['is_temp']) && is_file($prepared['path'])) {
                    @unlink($prepared['path']);
                }
            }
        }

        // Upload Galeri Foto Tambahan (otomatis kompres WebP)
        if (!empty($this->galleryPhotos)) {
            foreach ($this->galleryPhotos as $photo) {
                $prepared = $imageService->compressUploadedFileToTemp($photo, 1400, 1400, 82);
                try {
                    $prod->addMedia($prepared['path'])
                        ->usingFileName($prepared['file_name'])
                        ->toMediaCollection('gallery');
                } finally {
                    if (!empty($prepared['is_temp']) && is_file($prepared['path'])) {
                        @unlink($prepared['path']);
                    }
                }
            }
        }

        $this->dispatch('toast', title: 'Tersimpan', message: 'Foto produk berhasil diunggah ke Cloudflare R2!', type: 'success');
        $this->closeUploadModal();
    }

    public function removeCoverPhoto(int $productId)
    {
        $prod = ProductAccurate::findOrFail($productId);
        $prod->clearMediaCollection('cover');
        $this->dispatch('toast', title: 'Terhapus', message: 'Foto sampul berhasil dihapus.', type: 'info');
        if ($this->showUploadModal && $this->selectedProductId === $productId) {
            $this->selectedProduct = $prod->fresh(['media']);
        }
    }

    // ─── Kelola Spesifikasi Produk & Copy ke SKU Sejenis ──────────────────────────

    public function openSpecModal(int $productId): void
    {
        $prod = ProductAccurate::with(['businessUnit', 'product'])->findOrFail($productId);

        $this->specProductId = $prod->id;
        $this->specProduct = $prod;
        $this->editDescription = (string) ($prod->getEffectiveDescription() ?? '');

        $effectiveSpecs = $prod->getEffectiveSpecifications();
        $this->specRows = [];
        foreach ($effectiveSpecs as $k => $v) {
            $this->specRows[] = ['key' => $k, 'value' => $v];
        }
        if (empty($this->specRows)) {
            $this->specRows[] = ['key' => '', 'value' => ''];
        }

        $this->copySourceSearch = '';
        $this->selectedTargetIds = [];
        $this->alsoCopyDescription = true;
        $this->variantTargetSearch = $this->extractBaseModelSearch((string) $prod->name);

        $this->loadCopySourceOptions();
        $this->loadVariantTargetOptions();
        $this->resetErrorBag();
        $this->showSpecModal = true;
    }

    public function closeSpecModal(): void
    {
        $this->showSpecModal = false;
        $this->specProductId = null;
        $this->specProduct = null;
        $this->editDescription = '';
        $this->specRows = [];
        $this->copySourceSearch = '';
        $this->copySourceOptions = [];
        $this->variantTargetSearch = '';
        $this->variantTargetOptions = [];
        $this->selectedTargetIds = [];
        $this->resetErrorBag();
    }

    public function addSpecRow(): void
    {
        $this->specRows[] = ['key' => '', 'value' => ''];
    }

    public function removeSpecRow(int $index): void
    {
        unset($this->specRows[$index]);
        $this->specRows = array_values($this->specRows);
        if (empty($this->specRows)) {
            $this->specRows[] = ['key' => '', 'value' => ''];
        }
    }

    public function applySpecPreset(string $presetKey): void
    {
        $keys = self::SPEC_PRESETS[$presetKey] ?? [];
        if (empty($keys)) {
            return;
        }

        $cleanedRows = array_values(array_filter(
            $this->specRows,
            fn($r) => trim((string) ($r['key'] ?? '')) !== '' || trim((string) ($r['value'] ?? '')) !== ''
        ));

        $existingLower = array_map(
            fn($r) => mb_strtolower(trim((string) ($r['key'] ?? ''))),
            $cleanedRows
        );

        foreach ($keys as $presetLabel) {
            if (!in_array(mb_strtolower($presetLabel), $existingLower, true)) {
                $cleanedRows[] = ['key' => $presetLabel, 'value' => ''];
                $existingLower[] = mb_strtolower($presetLabel);
            }
        }

        $this->specRows = $cleanedRows;
    }

    public function updatedCopySourceSearch(): void
    {
        $this->loadCopySourceOptions();
    }

    public function copySpecsFromSource(int $sourceProductId): void
    {
        $source = ProductAccurate::with('product')->find($sourceProductId);
        if (!$source) {
            return;
        }

        $specs = $source->getEffectiveSpecifications();
        if (empty($specs)) {
            $this->dispatch('toast', title: 'Kosong', message: 'SKU sumber belum memiliki spesifikasi.', type: 'warning');
            return;
        }

        $this->specRows = [];
        foreach ($specs as $k => $v) {
            $this->specRows[] = ['key' => $k, 'value' => $v];
        }

        if (trim($this->editDescription) === '' && ($sourceDesc = $source->getEffectiveDescription())) {
            $this->editDescription = $sourceDesc;
        }

        $this->dispatch('toast', title: 'Disalin ke Form', message: "Spesifikasi dari {$source->name} dimuat. Klik Simpan untuk menerapkan.", type: 'info');
    }

    public function updatedVariantTargetSearch(): void
    {
        $this->loadVariantTargetOptions();
    }

    public function selectAllVariantTargets(bool $onlyWithoutSpecs = false): void
    {
        $ids = [];
        foreach ($this->variantTargetOptions as $opt) {
            if ($onlyWithoutSpecs && !empty($opt['has_specs'])) {
                continue;
            }
            $ids[] = (int) $opt['id'];
        }
        $this->selectedTargetIds = array_values(array_unique($ids));
    }

    public function clearVariantTargets(): void
    {
        $this->selectedTargetIds = [];
    }

    public function saveSpecifications(): void
    {
        if (!$this->specProductId) {
            return;
        }

        $this->validate([
            'editDescription' => 'nullable|string|max:5000',
            'specRows.*.key' => 'nullable|string|max:120',
            'specRows.*.value' => 'nullable|string|max:500',
        ]);

        $specsDict = [];
        foreach ($this->specRows as $idx => $row) {
            $k = trim((string) ($row['key'] ?? ''));
            $v = trim((string) ($row['value'] ?? ''));
            if ($k === '' && $v === '') {
                continue;
            }
            if ($k === '' || $v === '') {
                $this->addError("specRows.{$idx}.key", 'Nama spesifikasi dan nilainya sama-sama harus diisi.');
                return;
            }
            $specsDict[$k] = $v;
        }

        $copiedCount = ProductSpecificationHelper::saveForProductAndTargets(
            (int) $this->specProductId,
            $this->editDescription,
            $specsDict,
            $this->selectedTargetIds,
            $this->alsoCopyDescription
        );

        $msg = $copiedCount > 0
            ? "Spesifikasi tersimpan & disalin ke {$copiedCount} SKU varian lain!"
            : 'Spesifikasi produk berhasil disimpan!';

        $this->dispatch('toast', title: 'Tersimpan', message: $msg, type: 'success');
        $this->closeSpecModal();
    }

    protected function loadCopySourceOptions(): void
    {
        $this->copySourceOptions = ProductSpecificationHelper::searchCopySources(
            $this->specProductId ? (int) $this->specProductId : null,
            $this->copySourceSearch,
            $this->specProduct?->brandName,
            10
        );
    }

    protected function loadVariantTargetOptions(): void
    {
        if (!$this->specProductId) {
            $this->variantTargetOptions = [];
            return;
        }

        $this->variantTargetOptions = ProductSpecificationHelper::searchVariantTargets(
            (int) $this->specProductId,
            $this->variantTargetSearch,
            $this->specProduct?->business_unit_id,
            40
        );
    }

    protected function extractBaseModelSearch(string $rawName): string
    {
        return ProductSpecificationHelper::extractBaseModelSearch($rawName);
    }

    public function render()
    {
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
                'businessUnit',
                'media',
                'product.media',
                'productVariants.media',
                'secondProductVariants.media',
                'warehouseStocks' => function ($q) use ($onlineWarehouseIds) {
                    $q->whereIn('warehouse_id', $onlineWarehouseIds);
                }
            ]);

        // Filter stok ready di gudang online (Stok > 0 atau unit Second ber-sell_price Available)
        if ($this->onlyInStock) {
            if (!empty($onlineWarehouseIds)) {
                $query->where(function ($stkQ) use ($onlineWarehouseIds) {
                    $stkQ->whereExists(function ($sub) use ($onlineWarehouseIds) {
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
                            ->where('product_serial_numbers.status', 'Available')
                            ->whereNotNull('product_serial_numbers.sell_price')
                            ->where('product_serial_numbers.sell_price', '>', 0)
                            ->whereIn('product_serial_numbers.warehouse_id', $onlineWarehouseIds);
                    });
                });
            } else {
                $query->where('stock', '>', 0);
            }
        }

        if ($this->selectedBusinessUnitId) {
            $query->where('business_unit_id', $this->selectedBusinessUnitId);
        } else {
            $query->whereHas('businessUnit', function ($bu) {
                $bu->where('is_active', true)->where('is_visible_mobile', true);
            });
        }

        if (!empty($this->search)) {
            $s = trim($this->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                  ->orWhere('item_no', 'like', "%{$s}%");
            });
        }

        if (!empty($this->selectedCategory)) {
            $query->where('categoryName', $this->selectedCategory);
        }

        if (!empty($this->selectedBrand)) {
            $query->where('brandName', $this->selectedBrand);
        }

        if ($this->mediaFilter === 'has_media') {
            $query->where(function ($q) {
                $q->whereHas('media')
                  ->orWhereHas('product.media')
                  ->orWhereHas('productVariants.media')
                  ->orWhereHas('secondProductVariants.media');
            });
        } elseif ($this->mediaFilter === 'no_media') {
            $query->whereDoesntHave('media')
                  ->whereDoesntHave('product.media')
                  ->whereDoesntHave('productVariants.media')
                  ->whereDoesntHave('secondProductVariants.media');
        }

        if ($this->specFilter === 'has_specs') {
            $query->whereNotNull('specifications');
        } elseif ($this->specFilter === 'no_specs') {
            $query->whereNull('specifications');
        }

        $products = $query->paginate(24);

        return view('livewire.zoffline.ecommerce.product-curation', [
            'products' => $products,
            'onlineWarehouseCount' => count($onlineWarehouseIds),
        ]);
    }
}
