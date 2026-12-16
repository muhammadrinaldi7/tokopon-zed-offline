<?php

namespace App\Livewire\Zoffline\Ecommerce;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.z')]
class ProductCuration extends Component
{
    use WithPagination, WithFileUploads;

    public const SPEC_PRESETS = [
        'smartphone' => [
            'Layar',
            'Chipset / Prosesor',
            'RAM & Memori',
            'Kamera Belakang',
            'Kamera Depan',
            'Baterai & Pengisian',
            'Jaringan & SIM',
            'Sistem Operasi',
            'Fitur Unggulan',
        ],
        'smartwatch' => [
            'Ukuran & Layar',
            'Material Bodi',
            'Sensor Kesehatan',
            'Ketahanan Air',
            'Daya Tahan Baterai',
            'Konektivitas',
            'Kompatibilitas',
        ],
        'tablet' => [
            'Layar',
            'Chipset / Prosesor',
            'RAM & Memori',
            'Kamera',
            'Audio / Speaker',
            'Baterai & Pengisian',
            'Dukungan Aksesoris',
        ],
        'aksesoris' => [
            'Tipe Produk',
            'Material',
            'Kompatibilitas',
            'Konektivitas / Port',
            'Fitur Utama',
            'Isi Dalam Box',
        ],
    ];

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

        // Upload Cover Baru
        if ($this->coverPhoto) {
            $prod->addMedia($this->coverPhoto->getRealPath())
                ->usingFileName($this->coverPhoto->getClientOriginalName())
                ->toMediaCollection('cover');
        }

        // Upload Galeri Foto Tambahan
        if (!empty($this->galleryPhotos)) {
            foreach ($this->galleryPhotos as $photo) {
                $prod->addMedia($photo->getRealPath())
                    ->usingFileName($photo->getClientOriginalName())
                    ->toMediaCollection('gallery');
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

        $cleanDesc = trim($this->editDescription);
        $descToSave = $cleanDesc !== '' ? $cleanDesc : null;
        $specsToSave = empty($specsDict) ? null : $specsDict;

        $targetIds = array_values(array_unique(array_filter(
            array_map('intval', $this->selectedTargetIds),
            fn($id) => $id > 0 && $id !== $this->specProductId
        )));

        DB::transaction(function () use ($descToSave, $specsToSave, $targetIds) {
            ProductAccurate::where('id', $this->specProductId)->update([
                'description' => $descToSave,
                'specifications' => $specsToSave !== null ? json_encode($specsToSave, JSON_UNESCAPED_UNICODE) : null,
                'updated_at' => now(),
            ]);

            if (!empty($targetIds)) {
                $targetUpdate = [
                    'specifications' => $specsToSave !== null ? json_encode($specsToSave, JSON_UNESCAPED_UNICODE) : null,
                    'updated_at' => now(),
                ];
                if ($this->alsoCopyDescription && $descToSave !== null) {
                    $targetUpdate['description'] = $descToSave;
                }
                ProductAccurate::whereIn('id', $targetIds)->update($targetUpdate);
            }
        });

        $copiedCount = count($targetIds);
        $msg = $copiedCount > 0
            ? "Spesifikasi tersimpan & disalin ke {$copiedCount} SKU varian lain!"
            : 'Spesifikasi produk berhasil disimpan!';

        $this->dispatch('toast', title: 'Tersimpan', message: $msg, type: 'success');
        $this->closeSpecModal();
    }

    protected function loadCopySourceOptions(): void
    {
        $query = ProductAccurate::with('businessUnit:id,name,code')
            ->where('id', '!=', (int) $this->specProductId)
            ->whereNotNull('specifications');

        $s = trim($this->copySourceSearch);
        if ($s !== '') {
            $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $s) ?: [])), 0, 5);
            foreach ($tokens as $tok) {
                $like = '%' . mb_strtolower($tok) . '%';
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
                });
            }
        } elseif ($this->specProduct && trim((string) $this->specProduct->brandName) !== '') {
            $query->orderByRaw('CASE WHEN brandName = ? THEN 0 ELSE 1 END ASC', [$this->specProduct->brandName]);
        }

        $this->copySourceOptions = $query->orderByDesc('updated_at')
            ->take(10)
            ->get()
            ->filter(fn(ProductAccurate $p) => !empty($p->getEffectiveSpecifications()))
            ->map(fn(ProductAccurate $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'item_no' => $p->item_no,
                'bu_code' => $p->businessUnit?->code,
                'spec_count' => count($p->getEffectiveSpecifications()),
            ])
            ->values()
            ->all();
    }

    protected function loadVariantTargetOptions(): void
    {
        $s = trim($this->variantTargetSearch);
        if ($s === '' || !$this->specProductId) {
            $this->variantTargetOptions = [];
            return;
        }

        $query = ProductAccurate::with('businessUnit:id,name,code')
            ->where('id', '!=', (int) $this->specProductId);

        $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $s) ?: [])), 0, 6);
        foreach ($tokens as $tok) {
            $like = '%' . mb_strtolower($tok) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
            });
        }

        $currentBuId = $this->specProduct?->business_unit_id;
        if ($currentBuId) {
            $query->orderByRaw('CASE WHEN business_unit_id = ? THEN 0 ELSE 1 END ASC', [$currentBuId]);
        }

        $this->variantTargetOptions = $query->orderBy('name')
            ->take(40)
            ->get()
            ->map(function (ProductAccurate $p) {
                $specCount = count($p->getEffectiveSpecifications());
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'item_no' => $p->item_no,
                    'bu_code' => $p->businessUnit?->code,
                    'bu_name' => $p->businessUnit?->name,
                    'has_specs' => $specCount > 0,
                    'spec_count' => $specCount,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Ekstrak kata kunci dasar model HP/produk dari nama SKU (menghapus kapasitas memori, warna umum, tag second/garansi)
     * agar otomatis menemukan seluruh varian warna & memori produk yang sama.
     */
    protected function extractBaseModelSearch(string $rawName): string
    {
        $upper = strtoupper(trim($rawName));
        if ($upper === '') {
            return '';
        }

        $cleaned = preg_replace('/\b(HP\s*2ND|SECOND|2ND|RESMI|INTER|IBOX|TAM|GARANSI|NEW|BARU)\b/i', ' ', $upper) ?? $upper;
        $cleaned = preg_replace('/\b\d+\s*\/\s*\d+\s*(GB|TB)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d+\s*(GB|TB|MB)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(BLACK|WHITE|SILVER|GOLD|BLUE|RED|GREEN|PINK|PURPLE|YELLOW|ORANGE|GRAY|GREY|MIDNIGHT|STARLIGHT|SAGE|GRAPHITE|TITANIUM|NATURAL|DESERT|ULTRAMARINE|TEAL|CORAL|LAVENDER|CREAM|MINT|HITAM|PUTIH|BIRU|MERAH|HIJAU|UNGU)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/[-_|\/]+/', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        $words = array_values(array_filter(explode(' ', $cleaned)));
        return implode(' ', array_slice($words, 0, 4));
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
