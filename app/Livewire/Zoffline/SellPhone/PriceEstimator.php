<?php

namespace App\Livewire\Zoffline\SellPhone;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Models\BuybackDevice;
use App\Models\ProductAccurate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

class PriceEstimator extends Component
{
    use ResolvesWorkspaceLayout;

    // Filter berjenjang (SellPhone style)
    #[Url]
    public ?string $selected_brand_id = null;

    #[Url]
    public ?string $selected_categoryName = null;

    #[Url]
    public ?string $selected_proyek = null;

    #[Url]
    public ?string $selected_model_name = null;

    // Filter tambahan & Quick Search
    public string $quick_search = '';
    public string $model_search = '';

    // Cache list opsi filter
    public array $brands = [];
    public array $available_categories = [];
    public array $available_proyek = [];
    public array $available_models = [];

    // Data Produk & Aturan Buyback
    public ?array $selected_product = null;
    public float $base_price = 0;
    public ?string $selected_tier_name = null;
    public array $device_rules = []; // Flat array
    public array $grouped_rules = []; // Category => rules

    // Status kelayakan harga & skema
    public bool $has_official_price = false;
    public bool $is_default_rules = false;

    // Pilihan kondisi yang dicentang oleh user
    public array $selected_rules = [];

    // Hasil Perhitungan Real-Time
    public float $calculated_price = 0;
    public float $total_deduction = 0;

    // Pola brand aksesoris / non-HP yang dikecualikan
    protected array $excludedBrandPatterns = [
        'JETE',
        'KIIP',
        'OLIKE',
        'OTHERS ACC',
        'ROBOT',
        'ROKER',
        'VIVAN',
        'UGREEN',
        'ANKER',
        'BASEUS',
        'BMW',
        'COSTUM',
        'HIKARU',
        'M2K',
        'OASE',
        'SULADA',
        'TITON',
        'X GUARD',
        'MAGIC GLASS',
        'NILLKIN',
        'OEM',
        'ICOLOR',
        'OTHERS',
        'INDOSCREEN',
        'HARDWEAR',
    ];

    public function mount()
    {
        $this->loadBrands();

        // Jika URL membawa parameter awal
        if ($this->selected_brand_id) {
            $this->loadCategories();
            $this->loadProyeks();
            $this->loadModels();

            if ($this->selected_model_name) {
                $this->loadSelectedProduct();
            }
        }
    }

    /**
     * Muat daftar Brand HP & Gadget dari ProductAccurate (Business Unit Second).
     */
    public function loadBrands(): void
    {
        // Daftar brand jarang berubah; cache agar halaman pertama terasa instan.
        $this->brands = Cache::remember('zoffline:estimator:brands:bu2', now()->addMinutes(10), function () {
            $brandsRaw = ProductAccurate::query()
                ->where('business_unit_id', 2)
                ->where(function ($query) {
                    $query->whereNull('proyek')
                        ->orWhereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'");
                })
                ->where(function ($catQuery) {
                    $catQuery->whereNull('categoryName')
                        ->orWhere(function ($c) {
                            $c->where('categoryName', 'not like', '%ANTI GORES%')
                                ->where('categoryName', 'not like', '%AKSESORIS%')
                                ->where('categoryName', 'not like', '%ACCESSORIES%')
                                ->where('categoryName', 'not like', '%SPAREPART%')
                                ->where('categoryName', 'not like', '%TEMPERED%')
                                ->where('categoryName', 'not like', '%CASE%');
                        });
                })
                ->whereNotNull('brandName')
                ->where('brandName', '!=', '')
                ->selectRaw('UPPER(TRIM(brandName)) as brand_upper, MIN(brandName) as brand_display, count(*) as count')
                ->groupBy('brand_upper')
                ->orderBy('brand_upper')
                ->get();

            return $brandsRaw
                ->filter(fn ($b) => ! in_array($b->brand_upper, $this->excludedBrandPatterns, true))
                ->map(function ($b) {
                    return [
                        'id' => $b->brand_upper,
                        'name' => $b->brand_display ?: $b->brand_upper,
                        'item_count' => (int) $b->count,
                    ];
                })
                ->values()
                ->toArray();
        });
    }

    /**
     * Pilihan brand berubah.
     */
    public function updatedSelectedBrandId(): void
    {
        $this->selected_categoryName = null;
        $this->selected_proyek = null;
        $this->selected_model_name = null;

        $this->available_categories = [];
        $this->available_proyek = [];
        $this->available_models = [];
        $this->model_search = '';

        $this->resetProductData();

        if (! $this->selected_brand_id) {
            return;
        }

        $this->loadCategories();

        // Brand tanpa kategori tetap bisa langsung memilih model.
        if (empty($this->available_categories)) {
            $this->loadModels();

            return;
        }

        // Jika brand hanya punya satu kategori, pilih otomatis agar tidak ada klik tambahan.
        if (count($this->available_categories) === 1) {
            $this->selected_categoryName = $this->available_categories[0];
            $this->loadProyeks();

            if (empty($this->available_proyek)) {
                $this->loadModels();
            } elseif (count($this->available_proyek) === 1) {
                $this->selected_proyek = $this->available_proyek[0];
                $this->loadModels();
            }
        }
    }

    public function loadCategories(): void
    {
        if (! $this->selected_brand_id) {
            $this->available_categories = [];

            return;
        }

        $this->available_categories = ProductAccurate::query()
            ->where('business_unit_id', 2)
            ->whereRaw('UPPER(TRIM(brandName)) = ?', [strtoupper($this->selected_brand_id)])
            ->whereNotNull('categoryName')
            ->where('categoryName', '!=', '')
            ->where(function ($c) {
                $c->where('categoryName', 'not like', '%ANTI GORES%')
                    ->where('categoryName', 'not like', '%AKSESORIS%')
                    ->where('categoryName', 'not like', '%ACCESSORIES%')
                    ->where('categoryName', 'not like', '%SPAREPART%')
                    ->where('categoryName', 'not like', '%TEMPERED%')
                    ->where('categoryName', 'not like', '%CASE%');
            })
            ->select('categoryName')
            ->distinct()
            ->orderBy('categoryName')
            ->pluck('categoryName')
            ->toArray();
    }

    /**
     * Pilihan kategori berubah.
     */
    public function updatedSelectedCategoryName(): void
    {
        $this->selected_proyek = null;
        $this->selected_model_name = null;

        $this->available_proyek = [];
        $this->available_models = [];
        $this->model_search = '';

        $this->resetProductData();

        if ($this->selected_brand_id && $this->selected_categoryName) {
            $this->loadProyeks();
            // Jika kategori ini tidak memiliki pemisahan proyek khusus, langsung muat daftar modelnya
            if (empty($this->available_proyek)) {
                $this->loadModels();
            } elseif (count($this->available_proyek) === 1) {
                // Proyek tunggal: pilih otomatis supaya daftar model langsung tampil.
                $this->selected_proyek = $this->available_proyek[0];
                $this->loadModels();
            }
        }
    }

    public function loadProyeks(): void
    {
        if (! $this->selected_brand_id || ! $this->selected_categoryName) {
            $this->available_proyek = [];

            return;
        }

        $this->available_proyek = ProductAccurate::query()
            ->where('business_unit_id', 2)
            ->whereRaw('UPPER(TRIM(brandName)) = ?', [strtoupper($this->selected_brand_id)])
            ->where('categoryName', $this->selected_categoryName)
            ->whereNotNull('proyek')
            ->where('proyek', '!=', '')
            ->whereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'")
            ->select('proyek')
            ->distinct()
            ->orderBy('proyek')
            ->pluck('proyek')
            ->toArray();
    }

    /**
     * Pilihan proyek berubah.
     */
    public function updatedSelectedProyek(): void
    {
        $this->selected_model_name = null;
        $this->available_models = [];
        $this->model_search = '';

        $this->resetProductData();

        if ($this->selected_brand_id) {
            $this->loadModels();
        }
    }

    public function loadModels(): void
    {
        if (! $this->selected_brand_id) {
            $this->available_models = [];

            return;
        }

        $query = ProductAccurate::query()
            ->where('business_unit_id', 2)
            ->whereRaw('UPPER(TRIM(brandName)) = ?', [strtoupper($this->selected_brand_id)]);

        if ($this->selected_categoryName) {
            $query->where('categoryName', $this->selected_categoryName);
        }

        if ($this->selected_proyek) {
            $query->where('proyek', $this->selected_proyek);
        }

        $query->whereNotNull('name')
            ->where('name', '!=', '')
            ->where(function ($cat) {
                $cat->where('categoryName', 'not like', '%ANTI GORES%')
                    ->where('categoryName', 'not like', '%AKSESORIS%')
                    ->where('categoryName', 'not like', '%ACCESSORIES%');
            })
            ->where('name', 'not like', '%ANTI GORES%')
            ->where('name', 'not like', '%CASE %')
            ->where('name', 'not like', '%TEMPERED%');

        $this->available_models = $query
            ->orderByRaw('CASE WHEN buy_price > 0 THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->get(['id', 'name', 'item_no', 'buy_price'])
            ->map(function ($device) {
                $buyPrice = (float) ($device->buy_price ?? 0);

                return [
                    'id' => $device->id,
                    'name' => $device->name,
                    'item_no' => $device->item_no,
                    'buy_price' => $buyPrice,
                    'formatted_price' => $buyPrice > 0
                        ? 'Rp ' . number_format($buyPrice, 0, ',', '.')
                        : 'Harga belum tersedia',
                    'is_official_buy_price' => $buyPrice > 0,
                ];
            })
            ->toArray();
    }

    /**
     * Pilihan model berubah.
     */
    public function updatedSelectedModelName(): void
    {
        $this->resetProductData();

        if ($this->selected_model_name) {
            $this->loadSelectedProduct();
        }
    }

    /**
     * Pilih produk langsung via ID (misal dari quick search atau daftar kartu).
     */
    public function selectProduct(int $productId): void
    {
        $product = ProductAccurate::where('business_unit_id', 2)->find($productId);

        if (! $product) {
            $this->dispatch('toast', title: 'Perangkat Tidak Ditemukan', message: 'Perangkat hanya bisa dipilih dari Business Unit Second.', type: 'error');

            return;
        }

        if ($this->isAccessoryProduct($product)) {
            $this->dispatch('toast', title: 'Perangkat Tidak Didukung', message: 'Aksesoris / sparepart tidak termasuk simulasi harga beli HP.', type: 'error');

            return;
        }

        if (trim((string) $product->brandName) === '') {
            $this->dispatch('toast', title: 'Perangkat Tidak Didukung', message: 'Perangkat ini tidak memiliki merek HP yang valid untuk disimulasikan.', type: 'error');

            return;
        }

        $this->selected_brand_id = strtoupper(trim((string) $product->brandName));
        $this->selected_categoryName = $product->categoryName;
        $this->selected_proyek = $product->proyek;
        $this->selected_model_name = $product->name;
        $this->quick_search = '';
        $this->model_search = '';

        // Tidak perlu memuat ulang daftar filter: setelah produk dipilih,
        // daftar model bisa berisi ratusan item dan membuat payload berat.
        $this->available_categories = [];
        $this->available_proyek = [];
        $this->available_models = [];

        $this->loadSelectedProduct();

        // Jika produk gagal dimuat, kembalikan daftar filter agar UI tidak kosong.
        if (! $this->selected_product) {
            $this->loadCategories();
            $this->loadProyeks();
            $this->loadModels();
        }
    }

    /**
     * Muat detail produk, harga acuan, serta tier buyback rules.
     */
    public function loadSelectedProduct(): void
    {
        $query = ProductAccurate::query()
            ->where('business_unit_id', 2)
            ->where('name', $this->selected_model_name);

        if ($this->selected_brand_id) {
            $query->whereRaw('UPPER(TRIM(brandName)) = ?', [strtoupper($this->selected_brand_id)]);
        }

        if ($this->selected_categoryName) {
            $query->where('categoryName', $this->selected_categoryName);
        }

        if ($this->selected_proyek) {
            $query->where('proyek', $this->selected_proyek);
        }

        $product = $query->first();

        if (! $product || $this->isAccessoryProduct($product) || trim((string) $product->brandName) === '') {
            return;
        }

        // Sumber harga mengikuti modul Transaksi Pembelian: hanya buy_price.
        $buyPrice = (float) ($product->buy_price ?? 0);
        $this->base_price = $buyPrice;
        $this->has_official_price = $buyPrice > 0;

        $this->selected_product = [
            'id' => $product->id,
            'name' => $product->name,
            'item_no' => $product->item_no,
            'brand' => $product->brandName ?: '-',
            'category' => $product->categoryName ?: '-',
            'proyek' => $product->proyek ?: '-',
            'buy_price' => $buyPrice,
            'is_official' => $this->has_official_price,
        ];

        // Cari tier rules berdasarkan hierarki BuybackDevice.
        $buybackDevice = BuybackDevice::findByProductAccurate($product);
        $tier = $buybackDevice?->tier;

        $rawRules = $tier ? $tier->getRulesByCategory() : [];
        $this->is_default_rules = empty($rawRules);
        $this->selected_tier_name = $tier?->name ?? 'Skema Standar';

        // Aturan standar jika belum terkonfigurasi di database.
        if ($this->is_default_rules) {
            $rawRules = $this->defaultRules();
        }

        $flat = [];
        $grouped = [];

        foreach ($rawRules as $catName => $data) {
            $isMultiple = (bool) ($data['is_multiple'] ?? false);
            $items = [];

            foreach ($data['items'] ?? [] as $idx => $item) {
                $ruleObj = [
                    'key' => Str::slug($catName) . '_' . $idx,
                    'category' => $catName,
                    'is_multiple' => $isMultiple,
                    'name' => $item['name'] ?? '',
                    'type' => $item['type'] ?? 'fixed',
                    'value' => (float) ($item['value'] ?? 0),
                    'description' => $item['description'] ?? '',
                ];

                $flat[] = $ruleObj;
                $items[] = $ruleObj;
            }

            $grouped[$catName] = [
                'is_multiple' => $isMultiple,
                'items' => $items,
            ];
        }

        $this->device_rules = $flat;
        $this->grouped_rules = $grouped;
        $this->selected_rules = $this->buildDefaultRuleSelection($grouped);

        // Bebaskan payload: daftar filter tidak diperlukan lagi setelah produk terpilih.
        $this->available_categories = [];
        $this->available_proyek = [];
        $this->available_models = [];

        // Hitung estimasi awal.
        $this->calculatePrice();
    }

    /**
     * Pilih otomatis opsi tanpa potongan pada tiap kategori single-select
     * agar estimasi tidak mengasumsikan "mulus" secara implisit.
     */
    private function buildDefaultRuleSelection(array $grouped): array
    {
        $selection = [];

        foreach ($grouped as $catName => $data) {
            if (! empty($data['is_multiple'])) {
                continue;
            }

            $zeroRule = collect($data['items'] ?? [])
                ->first(fn ($rule) => (float) ($rule['value'] ?? 0) === 0.0);

            if ($zeroRule) {
                $selection[$catName] = $zeroRule['key'];
            }
        }

        return $selection;
    }

    /**
     * Toggle checklist kondisi unit.
     */
    public function toggleRule(string $ruleKey, string $category, bool $isMultiple): void
    {
        if ($isMultiple) {
            if (! empty($this->selected_rules[$ruleKey])) {
                unset($this->selected_rules[$ruleKey]);
            } else {
                $this->selected_rules[$ruleKey] = true;
            }
        } else {
            if (($this->selected_rules[$category] ?? null) === $ruleKey) {
                unset($this->selected_rules[$category]);
            } else {
                $this->selected_rules[$category] = $ruleKey;
            }
        }

        $this->calculatePrice();
    }

    /**
     * Hitung harga taksiran riil.
     */
    public function calculatePrice(): void
    {
        $price = $this->base_price;
        $totalDeduction = 0;
        $rulesByKey = collect($this->device_rules)->keyBy('key');

        foreach ($this->selected_rules as $key => $value) {
            $ruleId = null;
            if (is_bool($value) && $value) {
                $ruleId = $key;
            } elseif (is_string($value) && $value !== '') {
                $ruleId = $value;
            }

            if ($ruleId && ($rule = $rulesByKey->get($ruleId))) {
                $type = $rule['type'];
                $val = (float) $rule['value'];

                if ($val <= 0) {
                    continue;
                }

                $deduction = ($type === 'fixed')
                    ? $val
                    : ($this->base_price * ($val / 100));

                $totalDeduction += $deduction;
                $price -= $deduction;
            }
        }

        if ($price < 0) {
            $price = 0;
        }

        $this->total_deduction = $totalDeduction;
        $this->calculated_price = $price;
    }

    /**
     * Reset checklist kondisi ke opsi normal (tanpa minus).
     */
    public function resetConditionRules(): void
    {
        $this->selected_rules = $this->buildDefaultRuleSelection($this->grouped_rules);
        $this->calculatePrice();

        $this->dispatch(
            'toast',
            title: 'Kondisi Direset',
            message: 'Checklist dikembalikan ke kondisi normal (tanpa potongan).',
            type: 'info'
        );
    }

    /**
     * Reset seluruh formulir pemilihan perangkat.
     */
    public function resetAll(): void
    {
        $this->selected_brand_id = null;
        $this->selected_categoryName = null;
        $this->selected_proyek = null;
        $this->selected_model_name = null;
        $this->quick_search = '';
        $this->model_search = '';

        $this->available_categories = [];
        $this->available_proyek = [];
        $this->available_models = [];

        $this->resetProductData();
    }

    private function resetProductData(): void
    {
        $this->selected_product = null;
        $this->base_price = 0;
        $this->selected_tier_name = null;
        $this->device_rules = [];
        $this->grouped_rules = [];
        $this->selected_rules = [];
        $this->calculated_price = 0;
        $this->total_deduction = 0;
        $this->has_official_price = false;
        $this->is_default_rules = false;
    }

    /**
     * Label kondisi yang benar-benar mengurangi harga (tanpa nominal).
     */
    public function getSelectedConditionLabels(): array
    {
        $labels = [];
        $rulesByKey = collect($this->device_rules)->keyBy('key');

        foreach ($this->selected_rules as $key => $value) {
            $ruleId = null;
            if (is_bool($value) && $value) {
                $ruleId = $key;
            } elseif (is_string($value) && $value !== '') {
                $ruleId = $value;
            }

            if ($ruleId && ($rule = $rulesByKey->get($ruleId))) {
                if ((float) $rule['value'] > 0) {
                    $labels[] = $rule['name'];
                }
            }
        }

        return array_values(array_unique($labels));
    }

    /**
     * Rincian potongan untuk panel staff.
     */
    public function getDeductionBreakdownProperty(): array
    {
        $breakdown = [];
        $rulesByKey = collect($this->device_rules)->keyBy('key');

        foreach ($this->selected_rules as $key => $value) {
            $ruleId = null;
            if (is_bool($value) && $value) {
                $ruleId = $key;
            } elseif (is_string($value) && $value !== '') {
                $ruleId = $value;
            }

            if (! $ruleId || ! ($rule = $rulesByKey->get($ruleId))) {
                continue;
            }

            $val = (float) $rule['value'];
            if ($val <= 0) {
                continue;
            }

            $breakdown[] = [
                'name' => $rule['name'],
                'category' => $rule['category'],
                'type' => $rule['type'],
                'value' => $val,
                'amount' => $rule['type'] === 'fixed'
                    ? $val
                    : ($this->base_price * ($val / 100)),
            ];
        }

        return $breakdown;
    }

    /**
     * Generate teks format WhatsApp / Customer Note.
     */
    public function getEstimateTextProperty(): string
    {
        if (! $this->selected_product) {
            return '';
        }

        $conditions = $this->getSelectedConditionLabels();
        $conditionText = count($conditions) > 0
            ? implode("\n- ", $conditions)
            : 'Mulus Prima 99% (Tanpa Minus)';

        $modelName = $this->selected_product['name'] ?? '-';
        $brandName = $this->selected_product['brand'] ?? '-';
        $categoryName = $this->selected_product['category'] ?? '';
        $proyek = $this->selected_product['proyek'] ?? '';

        $brandInfo = $brandName;
        if (! empty($proyek) && $proyek !== '-') {
            $brandInfo .= " ({$proyek})";
        } elseif (! empty($categoryName) && $categoryName !== '-') {
            $brandInfo .= " ({$categoryName})";
        }

        $formattedPrice = 'Rp ' . number_format($this->calculated_price, 0, ',', '.');

        return "*ESTIMASI HARGA BELI HP*\n" .
            " *Model:* {$modelName}\n" .
            " *Merek:* {$brandInfo}\n\n" .
            " *Kondisi Unit:*\n- {$conditionText}\n\n" .
            " *Estimasi Harga Beli:* {$formattedPrice}\n\n" .
            '_Catatan: Harga di atas adalah taksiran estimasi awal. Harga final ditentukan setelah pengecekan fisik langsung di toko TokoPon._';
    }

    /**
     * Dapatkan hasil pencarian cepat (Quick Search).
     */
    public function getQuickSearchResultsProperty(): array
    {
        $q = trim($this->quick_search);
        if (strlen($q) < 2) {
            return [];
        }

        $query = ProductAccurate::query()
            ->where('business_unit_id', 2)
            ->whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->where(function ($query) {
                $query->whereNull('proyek')
                    ->orWhereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'");
            })
            ->where(function ($catQuery) {
                $catQuery->whereNull('categoryName')
                    ->orWhere(function ($c) {
                        $c->where('categoryName', 'not like', '%ANTI GORES%')
                            ->where('categoryName', 'not like', '%AKSESORIS%')
                            ->where('categoryName', 'not like', '%ACCESSORIES%')
                            ->where('categoryName', 'not like', '%SPAREPART%')
                            ->where('categoryName', 'not like', '%TEMPERED%')
                            ->where('categoryName', 'not like', '%CASE%');
                    });
            })
            ->where('name', 'not like', '%ANTI GORES%')
            ->where('name', 'not like', '%CASE %')
            ->where('name', 'not like', '%TEMPERED%');

        $words = explode(' ', $q);
        $query->where(function ($sub) use ($words) {
            foreach ($words as $w) {
                if (trim($w) !== '') {
                    $sub->where('name', 'like', '%' . trim($w) . '%');
                }
            }
        });

        return $query
            ->orderByRaw('CASE WHEN buy_price > 0 THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'brandName', 'categoryName', 'proyek', 'buy_price'])
            ->map(function ($device) {
                $buyPrice = (float) ($device->buy_price ?? 0);

                return [
                    'id' => $device->id,
                    'name' => $device->name,
                    'brand' => $device->brandName ?: '-',
                    'category' => $device->categoryName ?: '-',
                    'proyek' => $device->proyek ?: '-',
                    'buy_price' => $buyPrice,
                    'formatted_price' => $buyPrice > 0
                        ? 'Rp ' . number_format($buyPrice, 0, ',', '.')
                        : 'Harga belum tersedia',
                    'is_official' => $buyPrice > 0,
                ];
            })
            ->toArray();
    }

    /**
     * Lanjut ke modul Transaksi Pembelian dengan membawa model & kondisi terpilih.
     */
    public function handoffToSellPhone()
    {
        if (! $this->selected_product) {
            $this->dispatch('toast', title: 'Pilih Perangkat', message: 'Pilih model HP terlebih dahulu sebelum melanjutkan.', type: 'warning');

            return;
        }

        if (! $this->has_official_price || $this->base_price <= 0) {
            $this->dispatch(
                'toast',
                title: 'Harga Belum Tersedia',
                message: 'Harga beli model ini belum diset di Accurate. Hubungi Admin/Purchasing terlebih dahulu.',
                type: 'error'
            );

            return;
        }

        if ($this->is_default_rules || empty($this->device_rules)) {
            $this->dispatch(
                'toast',
                title: 'Skema Belum Dikonfigurasi',
                message: 'Model ini belum memiliki skema kualifikasi resmi. Simulasi hanya bisa dilihat, belum bisa dilanjutkan ke transaksi.',
                type: 'error'
            );

            return;
        }

        $ruleKeys = [];
        foreach ($this->selected_rules as $key => $value) {
            if (is_bool($value) && $value) {
                $ruleKeys[] = $key;
            } elseif (is_string($value) && $value !== '') {
                $ruleKeys[] = $value;
            }
        }

        session()->put('estimator_prefill', [
            'product_id' => $this->selected_product['id'],
            'brand' => $this->selected_product['brand'],
            'category' => ($this->selected_product['category'] ?? '-') !== '-' ? $this->selected_product['category'] : null,
            'proyek' => ($this->selected_product['proyek'] ?? '-') !== '-' ? $this->selected_product['proyek'] : null,
            'model' => $this->selected_product['name'],
            'rules' => array_values(array_unique($ruleKeys)),
        ]);

        return $this->redirectRoute($this->inAdminWorkspace ? 'admin.finance.sell-phone' : 'zoffline.sell-phone', navigate: true);
    }

    /**
     * Aturan standar jika tier belum dikonfigurasi di database.
     */
    private function defaultRules(): array
    {
        return [
            'Kondisi Fisik / Body' => [
                'is_multiple' => false,
                'items' => [
                    ['name' => 'Mulus 98-99% (Grade A)', 'type' => 'fixed', 'value' => 0, 'description' => 'Mulus prima tanpa cacat / lecet'],
                    ['name' => 'Lecet Pemakaian Halus (Grade B)', 'type' => 'fixed', 'value' => 150000, 'description' => 'Baret halus pemakaian wajar'],
                    ['name' => 'Dent / Penyok / Cat Mengelupas (Grade C)', 'type' => 'percentage', 'value' => 10, 'description' => 'Ada bekas jatuh atau dent di sudut'],
                ],
            ],
            'Layar / LCD' => [
                'is_multiple' => false,
                'items' => [
                    ['name' => 'Layar Normal & Bersih', 'type' => 'fixed', 'value' => 0, 'description' => 'Layar responsif, no shadow/garis'],
                    ['name' => 'Shadow / Burn-in Ringan', 'type' => 'percentage', 'value' => 15, 'description' => 'Ada bayangan tipis di layar'],
                    ['name' => 'Kaca Retak (Touch Normal)', 'type' => 'percentage', 'value' => 25, 'description' => 'Kaca retak tapi layar sentuh masih responsif'],
                    ['name' => 'Layar Bergaris / Mati Sebagian', 'type' => 'percentage', 'value' => 45, 'description' => 'Perlu penggantian LCD total'],
                ],
            ],
            'Fungsi & Baterai' => [
                'is_multiple' => true,
                'items' => [
                    ['name' => 'Battery Health < 80% (Perlu Service)', 'type' => 'fixed', 'value' => 200000, 'description' => 'Kapasitas baterai menurun drastis'],
                    ['name' => 'Face ID / Fingerprint Rusak', 'type' => 'percentage', 'value' => 20, 'description' => 'Fitur biometrik tidak dapat membaca'],
                    ['name' => 'Kamera Bintik / Getar', 'type' => 'fixed', 'value' => 300000, 'description' => 'Kamera tidak fokus atau terdapat bercak'],
                ],
            ],
            'Kelengkapan Unit' => [
                'is_multiple' => true,
                'items' => [
                    ['name' => 'Batangan (Tanpa Box Original)', 'type' => 'fixed', 'value' => 150000, 'description' => 'Tidak menyertakan dusbook asli'],
                    ['name' => 'Tanpa Kabel & Kepala Charger', 'type' => 'fixed', 'value' => 100000, 'description' => 'Hanya membawa unit HP saja'],
                ],
            ],
        ];
    }

    /**
     * Cek apakah produk termasuk aksesoris / sparepart.
     */
    private function isAccessoryProduct(ProductAccurate $product): bool
    {
        $brand = strtoupper(trim((string) $product->brandName));
        if (in_array($brand, $this->excludedBrandPatterns, true)) {
            return true;
        }

        $haystack = strtoupper(trim(
            ($product->categoryName ?? '') . ' ' . ($product->proyek ?? '') . ' ' . ($product->name ?? '')
        ));

        foreach (['ANTI GORES', 'AKSESORIS', 'ACCESSORIES', 'SPAREPART', 'TEMPERED', 'CASE '] as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function render()
    {
        return view('livewire.zoffline.sell-phone.price-estimator', [
            'selected_brand_id' => $this->selected_brand_id,
            'selected_categoryName' => $this->selected_categoryName,
            'selected_proyek' => $this->selected_proyek,
            'selected_model_name' => $this->selected_model_name,
            'quick_search' => $this->quick_search,
            'model_search' => $this->model_search,
            'brands' => $this->brands,
            'available_categories' => $this->available_categories,
            'available_proyek' => $this->available_proyek,
            'available_models' => $this->available_models,
            'selected_product' => $this->selected_product,
            'base_price' => $this->base_price,
            'selected_tier_name' => $this->selected_tier_name,
            'grouped_rules' => $this->grouped_rules,
            'selected_rules' => $this->selected_rules,
            'calculated_price' => $this->calculated_price,
            'total_deduction' => $this->total_deduction,
            'quickSearchResults' => $this->quickSearchResults,
            'estimateText' => $this->estimateText,
            'selectedConditionLabels' => $this->getSelectedConditionLabels(),
            'deductionBreakdown' => $this->deductionBreakdown,
            'hasOfficialPrice' => $this->has_official_price,
            'isDefaultRules' => $this->is_default_rules,
            'outletName' => auth()->user()?->businessUnit?->name ?? 'TokoPon',
        ])->layout($this->workspaceLayout(), ['title' => 'Estimasi Harga Beli']);
    }
}
