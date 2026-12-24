<?php

namespace App\Livewire\Zoffline\Warehouse;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Utils\Format;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

use Livewire\Attributes\Layout;

class CekStock extends Component
{
    use ResolvesWorkspaceLayout;

    public $searchQuery = '';
    public $filterProyek = '';
    public $filterStock = 'in_stock';
    public $listProyek = [];
    public $searchResults = [];
    public $stockData = [];
    public $selectedProduct = '';
    public $selectedProductId = null;
    public $selectedProductType = null;
    public $selectedProductPrice = 0;
    public $selectedProductCost = 0;
    public $selectedProductHasSn = false;
    public $selectedProductSku = '';
    public $selectedProductBu = '';
    public $canCheckAllBu = false;
    public $filterBusinessUnit = '';
    public $businessUnits = [];
    // Tambahkan properti ini di bagian atas class controller
    public $showSnModal = false;
    public $modalWarehouseName = '';
    public $modalSns = [];
    public $modalIsReturn = false;
    public $hasSnMismatch = false;
    public $isSyncingSn = false;

    public function mount()
    {
        $user = Auth::user();
        $this->canCheckAllBu = (bool) ($user && ($user->can('cek-stock-all-bu') || $user->hasRole('superadmin')));

        if ($this->canCheckAllBu) {
            $this->businessUnits = \App\Models\BusinessUnit::where('is_active', true)->get();
            $this->filterBusinessUnit = ''; // Default: Semua BU
        } else {
            $this->filterBusinessUnit = $user ? $user->getActiveBusinessUnitId() : 1;
        }

        $this->loadListProyek();
    }

    public function loadListProyek()
    {
        $query = \App\Models\ProductAccurate::whereNotNull('proyek')
            ->where('proyek', '!=', '');

        if (!$this->canCheckAllBu) {
            $activeBuId = Auth::user() ? Auth::user()->getActiveBusinessUnitId() : 1;
            $query->where('business_unit_id', $activeBuId);
        } elseif (!empty($this->filterBusinessUnit)) {
            $query->where('business_unit_id', $this->filterBusinessUnit);
        }

        $this->listProyek = $query->distinct()
            ->pluck('proyek')
            ->toArray();
    }

    // Tambahkan fungsi ini untuk membuka modal dan mengoper data SN
    public function openSnModal($warehouseName, $sns, $isReturn = false)
    {
        $this->modalWarehouseName = $warehouseName;
        $this->modalSns = $sns;
        $this->modalIsReturn = (bool) $isReturn;
        $this->showSnModal = true;
    }

    // Tambahkan fungsi ini untuk menutup modal
    public function closeSnModal()
    {
        $this->showSnModal = false;
        $this->modalWarehouseName = '';
        $this->modalSns = [];
        $this->modalIsReturn = false;
    }

    public function updatedFilterBusinessUnit()
    {
        $this->filterProyek = '';
        $this->loadListProyek();
        $this->updatedSearchQuery();
    }

    public function updatedFilterProyek()
    {
        $this->updatedSearchQuery();
    }

    public function updatedFilterStock()
    {
        $this->updatedSearchQuery();
    }

    public function updatedSearchQuery()
    {
        if (strlen($this->searchQuery) < 2) {
            $this->searchResults = [];
            return;
        }

        $term = '%' . $this->searchQuery . '%';

        // Tentukan filter BU yang aktif
        $activeBuId = Auth::user() ? Auth::user()->getActiveBusinessUnitId() : 1;
        $filterBu = $this->canCheckAllBu ? $this->filterBusinessUnit : $activeBuId;

        // =========================================================================
        // 1. CARI SKU BERDASARKAN SN DI TABEL LOCAL
        // =========================================================================
        $snQuery = \Illuminate\Support\Facades\DB::table('product_serial_numbers')
            ->where('serial_number', 'like', $term)
            ->whereNotIn('status', ['Unavailable', 'Sold']);

        if (!empty($filterBu)) {
            $snQuery->where('business_unit_id', $filterBu);
        }

        $snSkus = $snQuery->pluck('item_no')
            ->filter()
            ->unique()
            ->toArray();
        // =========================================================================

        // 2. Cari di ProductAccurate sebagai sumber kebenaran tunggal (Single Source of Truth)
        $productsQuery = \App\Models\ProductAccurate::with('businessUnit');

        if (!empty($filterBu)) {
            $productsQuery->where('business_unit_id', $filterBu);
        }

        $products = $productsQuery
            ->when($this->filterProyek, function ($query) {
                $query->where('proyek', $this->filterProyek);
            })
            ->when($this->filterStock === 'in_stock', function ($query) {
                $query->where('stock', '>=', 1);
            })
            ->when($this->filterStock === 'empty', function ($query) {
                $query->where('stock', 0);
            })
            ->when($this->filterStock === 'minus', function ($query) {
                $query->where('stock', '<', 0);
            })
            ->where(function ($query) use ($term, $snSkus) {
                $query->where('item_no', 'like', $term)
                    ->orWhere('name', 'like', $term);

                if (!empty($snSkus)) {
                    $query->orWhereIn('item_no', $snSkus);
                }
            })
            ->orderBy('stock', 'desc')
            ->take(20)
            ->get();

        $results = [];

        foreach ($products as $p) {
            $results[] = [
                'id' => $p->id,
                'type' => 'accurate',
                'name' => $p->name ?? 'Unknown',
                'ram' => '', // ProductAccurate biasanya tidak nyimpan RAM/Storage terpisah
                'storage' => '',
                'color' => '',
                'sku' => $p->item_no,
                'price' => Format::rupiah($p->base_price ?? 0),
                'allStock' => $p->stock ?? 0,
                'business_unit_name' => $p->businessUnit->name ?? 'Unknown BU',
            ];
        }

        $this->searchResults = $results;
    }

    public function selectProduct($id, $type)
    {
        $userWarehouseId = Auth::user() ? Auth::user()->warehouse_id : null;
        $this->selectedProductId = $id;
        $this->selectedProductType = $type;

        $accurate = \App\Models\ProductAccurate::with([
            'productVariants.warehouseStocks.warehouse',
            'secondProductVariants.warehouseStocks.warehouse',
            'warehouseStocks.warehouse',
            'businessUnit'
        ])->find($id);

        if ($accurate) {
            $buName = $accurate->businessUnit->name ?? 'Unknown BU';
            $this->selectedProductBu = $buName;
            $this->selectedProduct = ($accurate->name ?? 'Unknown') . " [" . $buName . "]";
            $this->selectedProductPrice = $accurate->base_price ?? 0;
            $this->selectedProductCost = $accurate->base_cost ?? 0;
            $this->selectedProductHasSn = (bool)($accurate->has_sn ?? false);
            $this->selectedProductSku = $accurate->item_no ?? '';

            // =========================================================================
            // AMBIL DAN KELOMPOKKAN SN BERDASARKAN WAREHOUSE_ID
            // =========================================================================
            $groupedSns = \App\Models\ProductSerialNumber::with('vendor')
                ->where('item_no', $accurate->item_no)
                ->where('business_unit_id', $accurate->business_unit_id)
                ->whereNotIn('status', ['Unavailable', 'Sold'])
                ->get()
                ->groupBy('warehouse_id'); // Menghasilkan array dengan key berupa warehouse_id

            // =========================================================================
            // AMBIL STOCK HANYA DARI PRODUCT ACCURATE
            // =========================================================================
            $allStocks = collect();

            // 1. Ambil stok langsung dari ProductAccurate
            foreach ($accurate->warehouseStocks as $ws) {
                $allStocks->push($ws);
            }

            $groupedStocks = $allStocks->groupBy('warehouse_id');
            $warehouses = \App\Models\Warehouse::where('business_unit_id', $accurate->business_unit_id)->get();

            // Jika ada warehouse yang terkait pada stock atau SN tetapi belum ada di koleksi warehouse
            $extraWhIds = $groupedStocks->keys()->merge($groupedSns->keys())->diff($warehouses->pluck('id'))->filter();
            if ($extraWhIds->isNotEmpty()) {
                $extraWarehouses = \App\Models\Warehouse::whereIn('id', $extraWhIds)->get();
                $warehouses = $warehouses->merge($extraWarehouses);
            }

            $activeSnSet = [];
            foreach ($groupedSns as $whId => $snsCol) {
                foreach ($snsCol as $snRow) {
                    $activeSnSet[(string) $snRow->serial_number] = true;
                }
            }

            $returnedBuckets = $this->detectReturnedSnsForProduct($accurate, $warehouses, $activeSnSet);
            $unmappedReturned = $returnedBuckets['__unmapped__'] ?? [];

            $candidateRows = [];
            foreach ($warehouses as $wh) {
                $whSns = isset($groupedSns[$wh->id]) ? $groupedSns[$wh->id] : collect();
                $whStockItems = isset($groupedStocks[$wh->id]) ? $groupedStocks[$wh->id] : collect();

                $totalStock = $whStockItems->sum('stock');
                $whReturnedSns = $returnedBuckets[$wh->id] ?? [];

                $candidateRows[] = [
                    'warehouse_id' => $wh->id,
                    'warehouse_name' => $wh->name ?? 'Gudang Tidak Diketahui',
                    'stock' => $totalStock,
                    'is_current_user_warehouse' => $wh->id === $userWarehouseId,
                    'sns' => $whSns->map(function ($sn) {
                        return [
                            'serial_number' => $sn->serial_number,
                            'hpp' => $sn->hpp ?? 0,
                            'vendor_name' => $sn->vendor ? $sn->vendor->vendor_name : 'Tidak ada',
                            'receipt_date' => $sn->receipt_date ?? null,
                            'is_return' => false,
                        ];
                    })->toArray(),
                    'returned_sns' => $whReturnedSns,
                ];
            }

            // Pasangkan SN retur yang belum terpetakan ke gudang yang stok fisiknya lebih besar dari SN terdata
            if (!empty($unmappedReturned)) {
                foreach ($candidateRows as &$row) {
                    if (empty($unmappedReturned)) {
                        break;
                    }
                    $accounted = count($row['sns']) + count($row['returned_sns']);
                    $gap = (int) $row['stock'] - $accounted;
                    if ($gap > 0) {
                        $slice = array_splice($unmappedReturned, 0, $gap);
                        $row['returned_sns'] = array_merge($row['returned_sns'], $slice);
                    }
                }
                unset($row);
            }

            $this->stockData = [];
            foreach ($candidateRows as $row) {
                if ($row['stock'] > 0 || count($row['sns']) > 0 || count($row['returned_sns']) > 0) {
                    $this->stockData[] = $row;
                }
            }

            // Deteksi selisih antara stok fisik tercatat dengan jumlah Serial Number (SN/IMEI) aktif + retur
            $this->hasSnMismatch = false;
            if ($this->selectedProductHasSn) {
                foreach ($this->stockData as $whData) {
                    $knownCount = count($whData['sns']) + count($whData['returned_sns'] ?? []);
                    if ($whData['stock'] > $knownCount) {
                        $this->hasSnMismatch = true;
                        break;
                    }
                }
            }
        } else {
            $this->stockData = [];
            $this->selectedProduct = '';
            $this->selectedProductBu = '';
            $this->selectedProductPrice = 0;
            $this->selectedProductCost = 0;
            $this->selectedProductHasSn = false;
            $this->selectedProductSku = '';
            $this->hasSnMismatch = false;
            $this->isSyncingSn = false;
            $this->dispatch('toast', title: 'Gagal', message: 'Data produk tidak ditemukan.', type: 'error');
        }
    }

    public function resetCheck()
    {
        $this->searchQuery = '';
        $this->searchResults = [];
        $this->stockData = [];
        $this->selectedProduct = '';
        $this->selectedProductBu = '';
        $this->selectedProductId = null;
        $this->selectedProductType = null;
        $this->selectedProductPrice = 0;
        $this->selectedProductCost = 0;
        $this->selectedProductHasSn = false;
        $this->selectedProductSku = '';
        $this->hasSnMismatch = false;
        $this->isSyncingSn = false;
    }

    /**
     * Sinkronisasi On-Demand Serial Number (SN/IMEI) langsung dari Accurate Online
     * Berguna terutama pasca-transfer barang (Item Transfer) antar-gudang.
     */
    public function syncSnFromAccurate()
    {
        if (!$this->selectedProductSku) {
            $this->dispatch('toast', title: 'Gagal', message: 'Pilih produk terlebih dahulu sebelum melakukan sinkronisasi.', type: 'error');
            return;
        }

        $this->isSyncingSn = true;

        try {
            $accurate = \App\Models\ProductAccurate::with('businessUnit')->find($this->selectedProductId);
            $dbSource = $accurate?->businessUnit?->code ?? null;

            /** @var \App\Services\SerialNumberSyncService $service */
            $service = app(\App\Services\SerialNumberSyncService::class);
            $snCount = $service->syncFromAccurate((string) $this->selectedProductSku, $dbSource);

            // Perbarui stok per gudang pada tabel warehouse_stocks agar sinkron dengan jumlah SN aktif
            if ($accurate && $this->selectedProductHasSn) {
                $snCountsPerWh = \App\Models\ProductSerialNumber::where('item_no', $accurate->item_no)
                    ->where('business_unit_id', $accurate->business_unit_id)
                    ->where('status', 'Available')
                    ->groupBy('warehouse_id')
                    ->select('warehouse_id', \Illuminate\Support\Facades\DB::raw('count(*) as total'))
                    ->pluck('total', 'warehouse_id');

                foreach ($snCountsPerWh as $whId => $totalSn) {
                    if ($whId) {
                        \App\Models\WarehouseStock::updateOrCreate(
                            [
                                'warehouse_id' => $whId,
                                'variant_id'   => $accurate->id,
                                'variant_type' => get_class($accurate),
                            ],
                            [
                                'stock' => (int) $totalSn,
                            ]
                        );
                    }
                }
            }

            // Muat ulang data stok & serial number yang baru saja disinkronkan
            $this->selectProduct($this->selectedProductId, $this->selectedProductType);

            if ($snCount > 0) {
                $this->dispatch('toast', 
                    title: 'Sinkronisasi Berhasil', 
                    message: "Berhasil menyinkronkan {$snCount} Serial Number untuk SKU {$this->selectedProductSku} dari Accurate Online.", 
                    type: 'success'
                );
            } else {
                $this->dispatch('toast', 
                    title: 'Sinkronisasi Selesai', 
                    message: "Data Serial Number sudah sesuai dengan Accurate Online (tidak ditemukan nomor seri baru).", 
                    type: 'info'
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Manual Sync SN from CekStock failed for SKU {$this->selectedProductSku}: " . $e->getMessage());
            $this->dispatch('toast', 
                title: 'Gagal Sinkronisasi', 
                message: 'Kendala saat menghubungi Accurate API: ' . $e->getMessage(), 
                type: 'error'
            );
        } finally {
            $this->isSyncingSn = false;
        }
    }

    /**
     * Deteksi SN retur secara read-only dari order retur minus (qty < 0) yang belum terjual kembali.
     */
    private function detectReturnedSnsForProduct(\App\Models\ProductAccurate $accurate, $warehouses, array $activeSnSet): array
    {
        $buckets = ['__unmapped__' => []];
        $warehousesById = $warehouses->keyBy('id');

        $productSnPool = \App\Models\ProductSerialNumber::where('item_no', $accurate->item_no)
            ->where('business_unit_id', $accurate->business_unit_id)
            ->pluck('serial_number')
            ->filter()
            ->values()
            ->toArray();

        $returnItems = \App\Models\OrderItem::with(['order.branch', 'order.handledBy'])
            ->where('qty', '<', 0)
            ->whereNotNull('serial_number')
            ->where('serial_number', '!=', '')
            ->whereHas('order', function ($q) use ($accurate) {
                $q->where('order_status', '!=', 'CANCELLED')
                    ->where('business_unit_id', $accurate->business_unit_id);
            })
            ->where(function ($q) use ($accurate, $productSnPool) {
                $q->where(function ($vQ) use ($accurate) {
                    $vQ->where('product_variant_type', \App\Models\ProductAccurate::class)
                        ->where('product_variant_id', $accurate->id);
                });
                if (!empty($productSnPool)) {
                    $q->orWhereIn('serial_number', $productSnPool);
                }
            })
            ->orderByDesc('id')
            ->get();

        if ($returnItems->isEmpty()) {
            return $buckets;
        }

        // Kumpulkan event retur terbaru per SN
        $latestReturnBySn = [];
        $minRetItemId = PHP_INT_MAX;
        foreach ($returnItems as $retItem) {
            $sns = array_filter(array_map('trim', explode(',', (string) $retItem->serial_number)));
            foreach ($sns as $sn) {
                if (isset($activeSnSet[$sn]) || isset($latestReturnBySn[$sn])) {
                    continue;
                }
                $latestReturnBySn[$sn] = $retItem;
                if ($retItem->id < $minRetItemId) {
                    $minRetItemId = $retItem->id;
                }
            }
        }

        if (empty($latestReturnBySn)) {
            return $buckets;
        }

        $candidateSns = array_keys($latestReturnBySn);

        // Cek apakah ada penjualan positif yang lebih baru setelah retur tersebut
        $laterSales = \App\Models\OrderItem::query()
            ->where('qty', '>', 0)
            ->where('id', '>', $minRetItemId)
            ->whereHas('order', function ($q) {
                $q->where('order_status', '!=', 'CANCELLED');
            })
            ->where(function ($q) use ($candidateSns) {
                $q->whereIn('serial_number', $candidateSns)
                    ->orWhereExists(function ($sub) use ($candidateSns) {
                        $sub->selectRaw('1')
                            ->from('order_item_serial_numbers')
                            ->whereColumn('order_item_serial_numbers.order_item_id', 'order_items.id')
                            ->whereIn('order_item_serial_numbers.serial_number', $candidateSns);
                    });
            })
            ->get(['id', 'serial_number']);

        $maxSaleIdBySn = [];
        foreach ($laterSales as $sale) {
            $saleSns = array_filter(array_map('trim', explode(',', (string) $sale->serial_number)));
            foreach ($saleSns as $s) {
                if (isset($latestReturnBySn[$s])) {
                    $maxSaleIdBySn[$s] = max($maxSaleIdBySn[$s] ?? 0, $sale->id);
                }
            }
        }

        $psnMap = \App\Models\ProductSerialNumber::with('vendor')
            ->whereIn('serial_number', $candidateSns)
            ->get()
            ->keyBy('serial_number');

        foreach ($latestReturnBySn as $sn => $retItem) {
            if (($maxSaleIdBySn[$sn] ?? 0) > $retItem->id) {
                continue;
            }

            $psn = $psnMap->get($sn);
            $retOrder = $retItem->order;

            // Tentukan gudang: 1. psn->warehouse_id, 2. handledBy->warehouse_id, 3. nama branch/toko, 4. unmapped
            $targetWhId = null;
            if ($psn && $psn->warehouse_id && $warehousesById->has($psn->warehouse_id)) {
                $targetWhId = $psn->warehouse_id;
            } elseif ($retOrder?->handledBy?->warehouse_id && $warehousesById->has($retOrder->handledBy->warehouse_id)) {
                $targetWhId = $retOrder->handledBy->warehouse_id;
            } else {
                $branchHint = strtolower(trim((string) ($retOrder?->branch?->name ?? ($retOrder?->shipping_address_snapshot['store'] ?? ''))));
                if ($branchHint !== '') {
                    foreach ($warehouses as $wh) {
                        $whLower = strtolower(trim((string) $wh->name));
                        if ($whLower !== '' && (str_contains($whLower, $branchHint) || str_contains($branchHint, $whLower))) {
                            $targetWhId = $wh->id;
                            break;
                        }
                    }
                }
            }

            $rawVendor = $retItem->getRawOriginal('vendor_name');
            $vendorDisplay = (!empty($rawVendor) && $rawVendor !== 'Vendor tidak ditemukan')
                ? $rawVendor
                : ($psn?->vendor?->vendor_name ?? 'Tidak ada');

            $hppVal = abs((float) ($retItem->unit_hpp ?: ($psn?->hpp ?? 0)));

            $entry = [
                'serial_number' => $sn,
                'hpp' => $hppVal,
                'vendor_name' => $vendorDisplay,
                'receipt_date' => $psn?->receipt_date,
                'is_return' => true,
                'return_order_number' => $retOrder?->order_number,
                'return_date' => $retOrder?->order_date
                    ? \Carbon\Carbon::parse($retOrder->order_date)->format('d/m/Y')
                    : $retItem->created_at?->format('d/m/Y'),
                'return_notes' => $retOrder?->notes,
            ];

            if ($targetWhId !== null) {
                $buckets[$targetWhId][] = $entry;
            } else {
                $buckets['__unmapped__'][] = $entry;
            }
        }

        return $buckets;
    }

    public function render()
    {
        return view('livewire.zoffline.warehouse.cek-stock')->layout($this->workspaceLayout(), ['title' => 'Cek Stok Gudang']);
    }
}
