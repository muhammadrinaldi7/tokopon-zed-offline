<?php

namespace App\Http\Controllers\Crm;

use App\Exports\BuybackDeviceExport;
use App\Exports\BuybackDeviceTemplateExport;
use App\Exports\TradeInPriceExport;
use App\Http\Controllers\Controller;
use App\Imports\BuybackDeviceImport;
use App\Livewire\Admin\Buyback\DeviceIndex;
use App\Models\BusinessUnit;
use App\Models\BuybackDevice;
use App\Models\BuybackTier;
use App\Models\ProductAccurate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BuybackController extends Controller
{
    /**
     * Tentukan apakah user memiliki hak akses lintas Unit Bisnis.
     */
    protected function isGlobalRole(?User $user): bool
    {
        return (bool) ($user && $user->hasAnyRole(['superadmin', 'admin', 'director']));
    }

    /**
     * Resolusi Business Unit aktif dengan isolasi ketat untuk role non-global.
     */
    protected function resolveBusinessUnitId(Request $request): int
    {
        $user = Auth::user();

        if ($this->isGlobalRole($user)) {
            $requestedBu = $request->input('bu');
            if (is_numeric($requestedBu) && (int) $requestedBu > 0) {
                $exists = BusinessUnit::where('id', (int) $requestedBu)->where('is_active', true)->exists();
                if ($exists) {
                    return (int) $requestedBu;
                }
            }

            $active = $user?->getActiveBusinessUnitId();
            if ($active) {
                return (int) $active;
            }

            return (int) (BusinessUnit::where('code', 'second')->value('id')
                ?? BusinessUnit::where('is_active', true)->value('id')
                ?? 2);
        }

        return (int) ($user?->getActiveBusinessUnitId() ?? $user?->business_unit_id ?? 2);
    }

    protected function buildDeviceFilteredQuery(int $buId, Request $request)
    {
        $query = ProductAccurate::where('business_unit_id', $buId);

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('item_no', 'like', '%' . $search . '%');
            });
        }

        $brand = trim((string) $request->input('brand', ''));
        if ($brand !== '') {
            $query->where('brandName', $brand);
        }

        $category = trim((string) $request->input('category', ''));
        if ($category !== '') {
            $query->where('categoryName', $category);
        }

        $proyek = trim((string) $request->input('proyek', ''));
        if ($proyek !== '') {
            $query->where('proyek', $proyek);
        }

        $os = trim((string) $request->input('os', ''));
        if ($os !== '') {
            $query->where('os', $os);
        }

        $priceStatus = trim((string) $request->input('price_status', 'all'));
        if ($priceStatus === 'has_buy') {
            $query->whereNotNull('buy_price')->where('buy_price', '>', 0);
        } elseif ($priceStatus === 'no_buy') {
            $query->where(function ($q) {
                $q->whereNull('buy_price')->orWhere('buy_price', '<=', 0);
            });
        } elseif ($priceStatus === 'has_custom_sell') {
            $query->whereNotNull('custom_sell_price')->where('custom_sell_price', '>', 0);
        }

        return $query;
    }

    protected function hasDeviceFilter(Request $request): bool
    {
        return trim((string) $request->input('search', '')) !== ''
            || trim((string) $request->input('brand', '')) !== ''
            || trim((string) $request->input('category', '')) !== ''
            || trim((string) $request->input('proyek', '')) !== ''
            || trim((string) $request->input('os', '')) !== ''
            || !in_array(trim((string) $request->input('price_status', 'all')), ['', 'all'], true);
    }

    // =========================================================================
    // 1. HARGA BUYBACK & TRADE-IN PERANGKAT (/crm/buyback/devices)
    // =========================================================================

    public function devices(Request $request): Response
    {
        $user = Auth::user();
        $buId = $this->resolveBusinessUnitId($request);
        $canSwitchBu = $this->isGlobalRole($user);

        $baseQuery = ProductAccurate::where('business_unit_id', $buId);

        $stats = [
            'total_skus' => (clone $baseQuery)->count(),
            'with_buy_price' => (clone $baseQuery)->whereNotNull('buy_price')->where('buy_price', '>', 0)->count(),
            'with_custom_sell_price' => (clone $baseQuery)->whereNotNull('custom_sell_price')->where('custom_sell_price', '>', 0)->count(),
        ];

        $devices = $this->buildDeviceFilteredQuery($buId, $request)
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ProductAccurate $d) => [
                'id' => $d->id,
                'item_no' => $d->item_no,
                'name' => $d->name,
                'brandName' => $d->brandName,
                'categoryName' => $d->categoryName,
                'proyek' => $d->proyek,
                'os' => $d->os,
                'base_price' => (float) ($d->base_price ?? 0),
                'buy_price' => (float) ($d->buy_price ?? 0),
                'custom_sell_price' => $d->custom_sell_price !== null ? (float) $d->custom_sell_price : null,
                'group_key' => $d->getTradeInGroupKey(),
            ]);

        return Inertia::render('Buyback/Devices', [
            'devices' => $devices,
            'stats' => $stats,
            'filterOptions' => [
                'brands' => (clone $baseQuery)->whereNotNull('brandName')->where('brandName', '!=', '')->distinct()->pluck('brandName')->sort()->values()->all(),
                'categories' => (clone $baseQuery)->whereNotNull('categoryName')->where('categoryName', '!=', '')->distinct()->pluck('categoryName')->sort()->values()->all(),
                'proyeks' => (clone $baseQuery)->whereNotNull('proyek')->where('proyek', '!=', '')->distinct()->pluck('proyek')->sort()->values()->all(),
                'osList' => (clone $baseQuery)->whereNotNull('os')->where('os', '!=', '')->distinct()->pluck('os')->sort()->values()->all(),
            ],
            'filters' => [
                'bu' => $buId,
                'search' => (string) $request->input('search', ''),
                'brand' => (string) $request->input('brand', ''),
                'category' => (string) $request->input('category', ''),
                'proyek' => (string) $request->input('proyek', ''),
                'os' => (string) $request->input('os', ''),
                'price_status' => (string) $request->input('price_status', 'all'),
            ],
            'activeBusinessUnitId' => $buId,
            'canSwitchBu' => $canSwitchBu,
        ]);
    }

    public function updateDevice(Request $request, ProductAccurate $product): JsonResponse
    {
        $buId = $this->resolveBusinessUnitId($request);

        if ((int) $product->business_unit_id !== $buId) {
            return response()->json([
                'success' => false,
                'message' => 'Perangkat tidak berada pada Unit Bisnis terpilih.',
            ], 403);
        }

        $buyPrice = DeviceIndex::parsePriceCell($request->input('buy_price')) ?? 0;
        $customSellPrice = DeviceIndex::parsePriceCell($request->input('custom_sell_price')) ?? 0;

        if ($buyPrice < 0 || $customSellPrice < 0) {
            return response()->json([
                'success' => false,
                'message' => 'Nominal harga tidak boleh negatif.',
            ], 422);
        }

        $payload = [
            'buy_price' => $buyPrice,
            'custom_sell_price' => $customSellPrice > 0 ? $customSellPrice : null,
        ];

        $syncedSiblings = 0;
        $applyToColorGroup = filter_var($request->input('apply_to_color_group', false), FILTER_VALIDATE_BOOLEAN);

        if ($applyToColorGroup) {
            $targetGroupKey = $product->getTradeInGroupKey();
            $attrs = ProductAccurate::parseTradeInAttributes($product->name, $product->proyek, $buId);

            $candidatesQuery = ProductAccurate::where('business_unit_id', $buId);
            if (!empty($product->brandName)) {
                $candidatesQuery->where('brandName', $product->brandName);
            }
            if (!empty($attrs['model'])) {
                $candidatesQuery->where('name', 'like', '%' . $attrs['model'] . '%');
            }

            $matchingIds = $candidatesQuery->get(['id', 'name', 'proyek', 'business_unit_id'])
                ->filter(fn (ProductAccurate $item) => $item->getTradeInGroupKey() === $targetGroupKey)
                ->pluck('id')
                ->all();

            if (!empty($matchingIds)) {
                ProductAccurate::where('business_unit_id', $buId)
                    ->whereIn('id', $matchingIds)
                    ->update($payload);
                $syncedSiblings = max(0, count($matchingIds) - 1);
            } else {
                $product->update($payload);
            }
        } else {
            $product->update($payload);
        }

        $msg = 'Harga perangkat berhasil diperbarui.';
        if ($syncedSiblings > 0) {
            $msg .= " Disamakan juga ke {$syncedSiblings} varian warna lainnya.";
        }

        return response()->json([
            'success' => true,
            'message' => $msg,
            'synced_siblings' => $syncedSiblings,
            'device' => [
                'id' => $product->id,
                'buy_price' => (float) $buyPrice,
                'custom_sell_price' => $customSellPrice > 0 ? (float) $customSellPrice : null,
            ],
        ]);
    }

    public function exportDevices(Request $request)
    {
        $format = strtolower(trim((string) $request->input('format', 'xlsx')));

        if ($format === 'template_csv' || $format === 'template_xlsx') {
            $headings = ['ID', 'SKU', 'Nama Barang', 'Buy Price', 'Custom Sell Price'];
            $sampleRows = collect([
                [101, '1782741761464', 'HP 2ND IPHONE 11 - 128GB - BLACK - INTER', 2600000, 3550000],
                [102, '1782741761465', 'HP 2ND IPHONE 13 - 128GB - MIDNIGHT - RESMI', 5800000, 7250000],
            ]);

            if ($format === 'template_csv') {
                $csvFileName = 'template_import_harga_tradein.csv';
                return response()->streamDownload(function () use ($headings, $sampleRows) {
                    $file = fopen('php://output', 'w');
                    fputs($file, "\xEF\xBB\xBF");
                    fputcsv($file, $headings, ';');
                    foreach ($sampleRows as $row) {
                        fputcsv($file, $row, ';');
                    }
                    fclose($file);
                }, $csvFileName, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="' . $csvFileName . '"',
                ]);
            }

            return Excel::download(
                new TradeInPriceExport($sampleRows, $headings),
                'template_import_harga_tradein.xlsx'
            );
        }

        $buId = $this->resolveBusinessUnitId($request);
        $query = $this->buildDeviceFilteredQuery($buId, $request)
            ->select('id', 'item_no', 'name', 'brandName', 'categoryName', 'proyek', 'os', 'base_price', 'buy_price', 'custom_sell_price', 'business_unit_id');

        if (!$this->hasDeviceFilter($request)) {
            $totalCount = (clone $query)->count();
            if ($totalCount > 1500) {
                return back()->with(
                    'error',
                    "Data terlalu besar ({$totalCount} produk). Silakan pilih filter Merek, OS, Proyek, atau Kategori terlebih dahulu sebelum mengekspor."
                );
            }
        }

        if ($format === 'csv') {
            $csvFileName = 'buyback_devices_' . date('Ymd_His') . '.csv';
            $columns = ['ID', 'SKU', 'Nama Barang', 'Merek', 'Kategori', 'Proyek', 'OS', 'Harga Accurate', 'Buy Price', 'Custom Sell Price'];

            return response()->streamDownload(function () use ($query, $columns) {
                $file = fopen('php://output', 'w');
                fputs($file, "\xEF\xBB\xBF");
                fputcsv($file, $columns, ';');

                foreach ($query->orderBy('name')->cursor() as $device) {
                    fputcsv($file, [
                        $device->id,
                        $device->item_no,
                        $device->name,
                        $device->brandName ?: '-',
                        $device->categoryName ?: '-',
                        $device->proyek ?: '-',
                        $device->os ?: '-',
                        (int) round((float) ($device->base_price ?? 0)),
                        (int) round((float) ($device->buy_price ?? 0)),
                        (int) round((float) ($device->custom_sell_price ?? 0)),
                    ], ';');
                }

                fclose($file);
            }, $csvFileName, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $csvFileName . '"',
            ]);
        }

        $items = $query->orderBy('name')->get();

        if ($format === 'xlsx_grouped') {
            $headings = [
                'ID',
                'SKU',
                'Nama Barang (Tanpa Warna)',
                'Merek',
                'Kategori',
                'Proyek',
                'OS',
                'Jumlah Warna',
                'Harga Accurate',
                'Buy Price',
                'Custom Sell Price',
            ];

            $rows = $items->groupBy(fn (ProductAccurate $device) => $device->getTradeInGroupKey())
                ->map(function ($group) use ($buId) {
                    $first = $group->first();
                    $attrs = ProductAccurate::parseTradeInAttributes($first->name, $first->proyek, $buId);
                    $displayName = ($attrs['color'] !== null || $group->count() > 1)
                        ? $attrs['grouped_name']
                        : $first->name;

                    $accuratePrice = (int) round((float) ($group->max('base_price') ?? 0));
                    $buyPrice = (int) round((float) ($group->first(fn ($i) => ($i->buy_price ?? 0) > 0)?->buy_price ?? 0));
                    $customSellPrice = (int) round((float) ($group->first(fn ($i) => ($i->custom_sell_price ?? 0) > 0)?->custom_sell_price ?? 0));

                    return [
                        $first->id,
                        $first->item_no,
                        $displayName,
                        $first->brandName ?: '-',
                        $first->categoryName ?: '-',
                        $first->proyek ?: '-',
                        $first->os ?: '-',
                        $group->count(),
                        $accuratePrice,
                        $buyPrice,
                        $customSellPrice,
                    ];
                })
                ->values();

            return Excel::download(
                new TradeInPriceExport($rows, $headings),
                'tradein_devices_tanpa_warna_' . date('Ymd_His') . '.xlsx'
            );
        }

        $headings = [
            'ID',
            'SKU',
            'Nama Barang',
            'Merek',
            'Kategori',
            'Proyek',
            'OS',
            'Harga Accurate',
            'Buy Price',
            'Custom Sell Price',
        ];

        $rows = $items->map(fn (ProductAccurate $device) => [
            $device->id,
            $device->item_no,
            $device->name,
            $device->brandName ?: '-',
            $device->categoryName ?: '-',
            $device->proyek ?: '-',
            $device->os ?: '-',
            (int) round((float) ($device->base_price ?? 0)),
            (int) round((float) ($device->buy_price ?? 0)),
            (int) round((float) ($device->custom_sell_price ?? 0)),
        ]);

        return Excel::download(
            new TradeInPriceExport($rows, $headings),
            'tradein_devices_' . date('Ymd_His') . '.xlsx'
        );
    }

    public function importDevices(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        $uploadedFile = $request->file('file');
        $filePath = $uploadedFile->getRealPath();
        $extension = strtolower((string) $uploadedFile->getClientOriginalExtension());

        try {
            [$header, $rawRows] = $this->extractSheetRows($filePath, $extension);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca file Excel/CSV: ' . $e->getMessage(),
            ], 422);
        }

        if (empty($header) || !is_array($header)) {
            return response()->json([
                'success' => false,
                'message' => 'Format header file Excel/CSV tidak valid.',
            ], 422);
        }

        $normalizedHeaders = array_map(function ($col) {
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string) $col);
            return strtolower(trim((string) preg_replace('/\s+/', ' ', $clean)));
        }, $header);

        $headerMap = array_flip($normalizedHeaders);

        $idCol = $this->resolveColumnIndex($headerMap, ['id']);
        $skuCol = $this->resolveColumnIndex($headerMap, ['sku', 'item_no', 'no item', 'no. item']);
        $buyPriceCol = $this->resolveColumnIndex($headerMap, ['buy price', 'buy_price', 'harga beli', 'buy price (beli)']);
        $sellPriceCol = $this->resolveColumnIndex($headerMap, [
            'custom sell price',
            'custom_sell_price',
            'sell price',
            'harga jual',
            'harga jual custom',
            'custom sell price (jual)',
        ]);

        if ($idCol === null && $skuCol === null) {
            return response()->json([
                'success' => false,
                'message' => 'File wajib memiliki kolom "ID" atau "SKU".',
            ], 422);
        }

        if ($buyPriceCol === null && $sellPriceCol === null) {
            return response()->json([
                'success' => false,
                'message' => 'File wajib memiliki minimal salah satu kolom harga: "Buy Price" atau "Custom Sell Price".',
            ], 422);
        }

        $buId = $this->resolveBusinessUnitId($request);
        $syncColorGroup = filter_var($request->input('sync_color_group', false), FILTER_VALIDATE_BOOLEAN);

        $parsedById = [];
        $pendingBySku = [];

        foreach ($rawRows as $row) {
            if (!is_array($row) || count(array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '')) === 0) {
                continue;
            }

            $rawId = $idCol !== null ? trim((string) ($row[$idCol] ?? '')) : '';
            $rawSku = $skuCol !== null ? trim((string) ($row[$skuCol] ?? '')) : '';

            $buyVal = $buyPriceCol !== null ? DeviceIndex::parsePriceCell($row[$buyPriceCol] ?? null) : null;
            $sellVal = $sellPriceCol !== null ? DeviceIndex::parsePriceCell($row[$sellPriceCol] ?? null) : null;

            if ($buyVal === null && $sellVal === null) {
                continue;
            }

            $entry = [
                'has_buy' => $buyVal !== null,
                'buy_price' => $buyVal,
                'has_sell' => $sellVal !== null,
                'custom_sell_price' => $sellVal,
            ];

            if ($rawId !== '' && is_numeric($rawId)) {
                $parsedById[(int) $rawId] = $entry;
            } elseif ($rawSku !== '') {
                $pendingBySku[$rawSku] = $entry;
            }
        }

        if (!empty($pendingBySku)) {
            $skuToId = ProductAccurate::where('business_unit_id', $buId)
                ->whereIn('item_no', array_keys($pendingBySku))
                ->pluck('id', 'item_no')
                ->toArray();

            foreach ($pendingBySku as $sku => $entry) {
                if (isset($skuToId[$sku])) {
                    $parsedById[(int) $skuToId[$sku]] = $entry;
                } else {
                    $parsedById[-1 * (count($parsedById) + 1)] = $entry;
                }
            }
        }

        $totalRows = count($parsedById);
        if ($totalRows === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data baris harga yang valid di dalam file.',
            ], 422);
        }

        if ($totalRows > 20000) {
            return response()->json([
                'success' => false,
                'message' => "File terlalu besar ({$totalRows} baris). Maksimal 20.000 baris per import.",
            ], 422);
        }

        $chunks = array_chunk($parsedById, 250, true);
        $updatedCount = 0;
        $unchangedCount = 0;
        $skippedCount = 0;
        $groupSyncedCount = 0;
        $groupPropagationMap = [];

        foreach ($chunks as $chunk) {
            $positiveIds = array_values(array_filter(array_keys($chunk), fn ($id) => $id > 0));

            $existingProducts = !empty($positiveIds)
                ? ProductAccurate::where('business_unit_id', $buId)
                    ->whereIn('id', $positiveIds)
                    ->get(['id', 'name', 'proyek', 'brandName', 'buy_price', 'custom_sell_price', 'business_unit_id'])
                    ->keyBy('id')
                : collect();

            $toUpdate = [];

            foreach ($chunk as $id => $entry) {
                if ($id <= 0 || !$existingProducts->has($id)) {
                    $skippedCount++;
                    continue;
                }

                /** @var ProductAccurate $prod */
                $prod = $existingProducts->get($id);
                $changes = [];

                if ($entry['has_buy']) {
                    $currentBuy = (int) round((float) ($prod->buy_price ?? 0));
                    $newBuy = (int) $entry['buy_price'];
                    if ($currentBuy !== $newBuy) {
                        $changes['buy_price'] = $newBuy;
                    }
                }

                if ($entry['has_sell']) {
                    $currentSell = (int) round((float) ($prod->custom_sell_price ?? 0));
                    $newSell = (int) $entry['custom_sell_price'];
                    if ($currentSell !== $newSell) {
                        $changes['custom_sell_price'] = $newSell > 0 ? $newSell : null;
                    }
                }

                if (!empty($changes)) {
                    $toUpdate[$id] = $changes;

                    if ($syncColorGroup) {
                        $groupKey = $prod->getTradeInGroupKey();
                        if (!isset($groupPropagationMap[$groupKey])) {
                            $groupPropagationMap[$groupKey] = [
                                'brandName' => $prod->brandName,
                                'model' => ProductAccurate::parseTradeInAttributes($prod->name, $prod->proyek, $buId)['model'],
                                'changes' => [],
                                'explicit_ids' => [],
                            ];
                        }
                        $groupPropagationMap[$groupKey]['changes'] = array_merge(
                            $groupPropagationMap[$groupKey]['changes'],
                            $changes
                        );
                        $groupPropagationMap[$groupKey]['explicit_ids'][] = $id;
                    }
                } else {
                    $unchangedCount++;
                }
            }

            if (!empty($toUpdate)) {
                DB::transaction(function () use ($toUpdate, $buId) {
                    foreach ($toUpdate as $id => $changes) {
                        ProductAccurate::where('business_unit_id', $buId)
                            ->where('id', $id)
                            ->update($changes);
                    }
                });
                $updatedCount += count($toUpdate);
            }
        }

        if ($syncColorGroup && !empty($groupPropagationMap)) {
            foreach ($groupPropagationMap as $groupKey => $meta) {
                if (empty($meta['changes'])) {
                    continue;
                }

                $siblingQuery = ProductAccurate::where('business_unit_id', $buId)
                    ->whereNotIn('id', $meta['explicit_ids']);

                if (!empty($meta['brandName'])) {
                    $siblingQuery->where('brandName', $meta['brandName']);
                }
                if (!empty($meta['model'])) {
                    $siblingQuery->where('name', 'like', '%' . $meta['model'] . '%');
                }

                $siblingIds = $siblingQuery->get(['id', 'name', 'proyek', 'business_unit_id'])
                    ->filter(fn (ProductAccurate $item) => $item->getTradeInGroupKey() === $groupKey)
                    ->pluck('id')
                    ->all();

                if (!empty($siblingIds)) {
                    ProductAccurate::where('business_unit_id', $buId)
                        ->whereIn('id', $siblingIds)
                        ->update($meta['changes']);
                    $groupSyncedCount += count($siblingIds);
                }
            }
        }

        $msg = "Berhasil mengupdate {$updatedCount} perangkat.";
        if ($groupSyncedCount > 0) {
            $msg .= " (+{$groupSyncedCount} varian warna grup ikut disamakan).";
        }

        return response()->json([
            'success' => true,
            'message' => $msg,
            'summary' => [
                'total' => $totalRows,
                'updated' => $updatedCount,
                'group_synced' => $groupSyncedCount,
                'unchanged' => $unchangedCount,
                'skipped' => $skippedCount,
            ],
        ]);
    }

    // =========================================================================
    // 2. BUYBACK TIER & ATURAN POTONGAN (/crm/buyback/tiers)
    // =========================================================================

    public function tiers(Request $request): Response
    {
        $user = Auth::user();
        $buId = $this->resolveBusinessUnitId($request);
        $canSwitchBu = $this->isGlobalRole($user);
        $search = trim((string) $request->input('search', ''));

        $tiersQuery = BuybackTier::with([
            'devices.productAccurate:id,item_no,name,business_unit_id',
        ])->withCount('devices');

        if ($search !== '') {
            $tiersQuery->where('name', 'like', '%' . $search . '%');
        }

        $tiers = $tiersQuery->orderBy('name')->get()->map(function (BuybackTier $tier) {
            $ruleCategories = [];
            foreach ($tier->getRulesByCategory() as $catName => $catData) {
                $ruleCategories[] = [
                    'category' => $catName,
                    'is_multiple' => (bool) ($catData['is_multiple'] ?? false),
                    'items' => collect($catData['items'] ?? [])->map(fn ($item) => [
                        'name' => (string) ($item['name'] ?? ''),
                        'type' => ($item['type'] ?? 'fixed') === 'percentage' ? 'percentage' : 'fixed',
                        'value' => (float) ($item['value'] ?? 0),
                        'description' => (string) ($item['description'] ?? ''),
                    ])->values()->all(),
                ];
            }

            $specificDevices = $tier->devices
                ->filter(fn (BuybackDevice $d) => $d->product_accurate_id && $d->productAccurate)
                ->map(fn (BuybackDevice $d) => [
                    'mapping_id' => $d->id,
                    'product_accurate_id' => $d->product_accurate_id,
                    'item_no' => $d->productAccurate->item_no,
                    'name' => $d->productAccurate->name,
                    'business_unit_id' => $d->productAccurate->business_unit_id,
                ])
                ->values()
                ->all();

            $generic = $tier->devices->first(fn (BuybackDevice $d) => $d->product_accurate_id === null);

            return [
                'id' => $tier->id,
                'name' => $tier->name,
                'devices_count' => (int) $tier->devices_count,
                'rule_categories' => $ruleCategories,
                'specific_devices' => $specificDevices,
                'generic_mapping' => [
                    'os_name' => $generic?->os_name ?? '',
                    'category_name' => $generic?->category_name ?? '',
                    'brand_name' => $generic?->brand_name ?? '',
                ],
                'updated_at_human' => $tier->updated_at ? $tier->updated_at->diffForHumans() : '-',
            ];
        })->values()->all();

        $baseQuery = ProductAccurate::where('business_unit_id', $buId);

        return Inertia::render('Buyback/Tiers', [
            'tiers' => $tiers,
            'dropdownOptions' => [
                'osList' => (clone $baseQuery)->whereNotNull('os')->where('os', '!=', '')->distinct()->pluck('os')->sort()->values()->all(),
                'categories' => (clone $baseQuery)->whereNotNull('categoryName')->where('categoryName', '!=', '')->distinct()->pluck('categoryName')->sort()->values()->all(),
                'brands' => (clone $baseQuery)->whereNotNull('brandName')->where('brandName', '!=', '')->distinct()->pluck('brandName')->sort()->values()->all(),
            ],
            'filters' => [
                'bu' => $buId,
                'search' => $search,
            ],
            'activeBusinessUnitId' => $buId,
            'canSwitchBu' => $canSwitchBu,
        ]);
    }

    public function storeTier(Request $request): JsonResponse
    {
        $validated = $this->validateTierPayload($request);
        $tier = $this->persistTierWithMappings(new BuybackTier(), $validated);

        return response()->json([
            'success' => true,
            'message' => 'Tier buyback baru berhasil ditambahkan.',
            'tier_id' => $tier->id,
        ], 201);
    }

    public function updateTier(Request $request, BuybackTier $tier): JsonResponse
    {
        $validated = $this->validateTierPayload($request);
        $this->persistTierWithMappings($tier, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Tier buyback berhasil diperbarui.',
            'tier_id' => $tier->id,
        ]);
    }

    public function duplicateTier(BuybackTier $tier): JsonResponse
    {
        $copy = BuybackTier::create([
            'name' => $tier->name . ' (Salinan)',
            'rules' => $tier->rules,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tier berhasil diduplikasi.',
            'tier_id' => $copy->id,
        ]);
    }

    public function destroyTier(BuybackTier $tier): JsonResponse
    {
        DB::transaction(function () use ($tier) {
            BuybackDevice::where('buyback_tier_id', $tier->id)->delete();
            $tier->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Tier buyback dan pemetaannya berhasil dihapus.',
        ]);
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 2) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $buId = $this->resolveBusinessUnitId($request);
        $tierId = $request->input('tier_id');
        $excludeIds = collect(explode(',', (string) $request->input('exclude_ids', '')))
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $query = ProductAccurate::where('business_unit_id', $buId)
            ->where(function ($sub) use ($q) {
                $sub->where('name', 'like', '%' . $q . '%')
                    ->orWhere('item_no', 'like', '%' . $q . '%');
            })
            ->whereNotIn('id', function ($subQuery) use ($tierId) {
                $subQuery->select('product_accurate_id')
                    ->from('buyback_devices')
                    ->whereNotNull('product_accurate_id');
                if (is_numeric($tierId) && (int) $tierId > 0) {
                    $subQuery->where('buyback_tier_id', '!=', (int) $tierId);
                }
            });

        if (!empty($excludeIds)) {
            $query->whereNotIn('id', $excludeIds);
        }

        $items = $query->orderBy('name')
            ->limit(25)
            ->get(['id', 'item_no', 'name', 'brandName', 'base_price', 'buy_price'])
            ->map(fn (ProductAccurate $p) => [
                'id' => $p->id,
                'item_no' => $p->item_no,
                'name' => $p->name,
                'brandName' => $p->brandName,
                'base_price' => (float) ($p->base_price ?? 0),
                'buy_price' => (float) ($p->buy_price ?? 0),
            ]);

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    // =========================================================================
    // 3. MAPPING PERANGKAT KE TIER (/crm/buyback/mapped-devices)
    // =========================================================================

    public function mappedDevices(Request $request): Response
    {
        $user = Auth::user();
        $buId = $this->resolveBusinessUnitId($request);
        $canSwitchBu = $this->isGlobalRole($user);
        $search = trim((string) $request->input('search', ''));

        $tiersQuery = BuybackTier::with([
            'devices.productAccurate:id,item_no,name,brandName,categoryName,os,base_price,buy_price,business_unit_id',
        ])->withCount('devices');

        if ($search !== '') {
            $tiersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhereHas('devices.productAccurate', function ($pq) use ($search) {
                        $pq->where('name', 'like', '%' . $search . '%')
                            ->orWhere('item_no', 'like', '%' . $search . '%');
                    });
            });
        }

        $tiers = $tiersQuery->orderBy('name')->get()->map(function (BuybackTier $tier) {
            $genericMappings = $tier->devices
                ->filter(fn (BuybackDevice $d) => $d->product_accurate_id === null)
                ->map(fn (BuybackDevice $d) => [
                    'id' => $d->id,
                    'os_name' => $d->os_name,
                    'category_name' => $d->category_name,
                    'brand_name' => $d->brand_name,
                    'is_active' => (bool) $d->is_active,
                ])
                ->values()
                ->all();

            $specificDevices = $tier->devices
                ->filter(fn (BuybackDevice $d) => $d->product_accurate_id !== null)
                ->map(fn (BuybackDevice $d) => [
                    'id' => $d->id,
                    'product_accurate_id' => $d->product_accurate_id,
                    'item_no' => $d->productAccurate?->item_no ?? '-',
                    'name' => $d->productAccurate?->name ?? 'SKU Tidak Ditemukan',
                    'brandName' => $d->productAccurate?->brandName,
                    'categoryName' => $d->productAccurate?->categoryName,
                    'base_price' => (float) ($d->productAccurate?->base_price ?? 0),
                    'buy_price' => (float) ($d->productAccurate?->buy_price ?? 0),
                    'is_active' => (bool) $d->is_active,
                ])
                ->values()
                ->all();

            return [
                'id' => $tier->id,
                'name' => $tier->name,
                'devices_count' => (int) $tier->devices_count,
                'generic_mappings' => $genericMappings,
                'specific_devices' => $specificDevices,
            ];
        })->values()->all();

        return Inertia::render('Buyback/MappedDevices', [
            'tiers' => $tiers,
            'filters' => [
                'bu' => $buId,
                'search' => $search,
            ],
            'activeBusinessUnitId' => $buId,
            'canSwitchBu' => $canSwitchBu,
        ]);
    }

    public function assignMappedDevices(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'buyback_tier_id' => 'required|integer|exists:buyback_tiers,id',
            'product_accurate_ids' => 'required|array|min:1',
            'product_accurate_ids.*' => 'integer|exists:product_accurates,id',
        ]);

        $tierId = (int) $validated['buyback_tier_id'];
        $productIds = array_values(array_unique(array_map('intval', $validated['product_accurate_ids'])));

        DB::transaction(function () use ($tierId, $productIds) {
            foreach ($productIds as $pid) {
                BuybackDevice::updateOrCreate(
                    ['product_accurate_id' => $pid],
                    [
                        'buyback_tier_id' => $tierId,
                        'is_active' => true,
                    ]
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => count($productIds) . ' SKU perangkat berhasil dipetakan ke tier.',
            'assigned_count' => count($productIds),
        ]);
    }

    public function destroyMappedDevice(BuybackDevice $buybackDevice): JsonResponse
    {
        $buybackDevice->delete();

        return response()->json([
            'success' => true,
            'message' => 'Mapping perangkat berhasil dihapus.',
        ]);
    }

    public function exportMappedDevices(Request $request)
    {
        if (filter_var($request->input('template', false), FILTER_VALIDATE_BOOLEAN)) {
            return Excel::download(
                new BuybackDeviceTemplateExport(),
                'template_buyback_devices_' . date('Ymd_His') . '.xlsx'
            );
        }

        return Excel::download(
            new BuybackDeviceExport(),
            'buyback_devices_' . date('Ymd_His') . '.xlsx'
        );
    }

    public function importMappedDevices(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        try {
            Excel::import(new BuybackDeviceImport(), $request->file('file'));

            return response()->json([
                'success' => true,
                'message' => 'Data mapping perangkat berhasil diimport.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses file: ' . $e->getMessage(),
            ], 422);
        }
    }

    // =========================================================================
    // INTERNAL HELPERS
    // =========================================================================

    protected function validateTierPayload(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'rule_categories' => 'nullable|array',
            'rule_categories.*.category' => 'nullable|string|max:120',
            'rule_categories.*.is_multiple' => 'nullable|boolean',
            'rule_categories.*.items' => 'nullable|array',
            'rule_categories.*.items.*.name' => 'nullable|string|max:255',
            'rule_categories.*.items.*.type' => 'nullable|string|in:fixed,percentage',
            'rule_categories.*.items.*.value' => 'nullable|numeric',
            'rule_categories.*.items.*.description' => 'nullable|string|max:500',
            'selected_product_ids' => 'nullable|array',
            'selected_product_ids.*' => 'integer|exists:product_accurates,id',
            'mapping_os' => 'nullable|string|max:100',
            'mapping_category' => 'nullable|string|max:150',
            'mapping_brand' => 'nullable|string|max:150',
        ]);
    }

    protected function persistTierWithMappings(BuybackTier $tier, array $validated): BuybackTier
    {
        $rulesJson = [];
        foreach ($validated['rule_categories'] ?? [] as $catData) {
            $category = trim((string) ($catData['category'] ?? ''));
            if ($category === '') {
                continue;
            }

            $items = [];
            foreach ($catData['items'] ?? [] as $item) {
                $itemName = trim((string) ($item['name'] ?? ''));
                if ($itemName === '') {
                    continue;
                }
                $items[] = [
                    'name' => $itemName,
                    'type' => ($item['type'] ?? 'fixed') === 'percentage' ? 'percentage' : 'fixed',
                    'value' => (float) ($item['value'] ?? 0),
                    'description' => trim((string) ($item['description'] ?? '')),
                ];
            }

            if (!empty($items)) {
                $rulesJson[$category] = [
                    'is_multiple' => (bool) ($catData['is_multiple'] ?? false),
                    'items' => $items,
                ];
            }
        }

        $newDeviceIds = array_values(array_unique(array_map('intval', $validated['selected_product_ids'] ?? [])));
        $mappingOs = trim((string) ($validated['mapping_os'] ?? ''));
        $mappingCategory = trim((string) ($validated['mapping_category'] ?? ''));
        $mappingBrand = trim((string) ($validated['mapping_brand'] ?? ''));

        return DB::transaction(function () use ($tier, $validated, $rulesJson, $newDeviceIds, $mappingOs, $mappingCategory, $mappingBrand) {
            $tier->fill([
                'name' => trim($validated['name']),
                'rules' => $rulesJson,
            ]);
            $tier->save();

            // Sinkronisasi mapping perangkat spesifik
            $existingDeviceIds = BuybackDevice::where('buyback_tier_id', $tier->id)
                ->whereNotNull('product_accurate_id')
                ->pluck('product_accurate_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $toDelete = array_diff($existingDeviceIds, $newDeviceIds);
            if (!empty($toDelete)) {
                BuybackDevice::where('buyback_tier_id', $tier->id)
                    ->whereIn('product_accurate_id', $toDelete)
                    ->delete();
            }

            foreach ($newDeviceIds as $productId) {
                BuybackDevice::updateOrCreate(
                    ['product_accurate_id' => $productId],
                    [
                        'buyback_tier_id' => $tier->id,
                        'is_active' => true,
                    ]
                );
            }

            // Sinkronisasi Generic Mapping (OS / Kategori / Brand)
            if ($mappingOs !== '' || $mappingCategory !== '' || $mappingBrand !== '') {
                BuybackDevice::updateOrCreate(
                    [
                        'buyback_tier_id' => $tier->id,
                        'product_accurate_id' => null,
                    ],
                    [
                        'os_name' => $mappingOs !== '' ? $mappingOs : null,
                        'category_name' => $mappingCategory !== '' ? $mappingCategory : null,
                        'brand_name' => $mappingBrand !== '' ? $mappingBrand : null,
                        'is_active' => true,
                    ]
                );
            } else {
                BuybackDevice::where('buyback_tier_id', $tier->id)
                    ->whereNull('product_accurate_id')
                    ->delete();
            }

            return $tier;
        });
    }

    protected function resolveColumnIndex(array $headerMap, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            if (array_key_exists($candidate, $headerMap)) {
                return $headerMap[$candidate];
            }
        }

        return null;
    }

    protected function extractSheetRows(string $filePath, string $extension): array
    {
        $filePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $filePath);

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            try {
                $reader = IOFactory::createReaderForFile($filePath);
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($filePath);
                $sheetData = $spreadsheet->getActiveSheet()->toArray(null, false, false, false);
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);
            } catch (\Throwable $e) {
                if ($extension === 'xlsx' && class_exists(\ZipArchive::class)) {
                    $sheetData = $this->readXlsxViaZipFallback($filePath);
                } else {
                    throw $e;
                }
            }

            if (empty($sheetData)) {
                return [null, []];
            }

            $header = array_shift($sheetData);
            return [$header, $sheetData];
        }

        $file = fopen($filePath, 'r');
        if (!$file) {
            return [null, []];
        }

        $firstLine = fgets($file);
        if ($firstLine === false) {
            fclose($file);
            return [null, []];
        }

        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = strpos($firstLine, ';') !== false ? ';' : ',';
        rewind($file);

        $headerLine = fgets($file);
        $headerLine = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headerLine);
        $header = str_getcsv($headerLine, $delimiter);

        $rows = [];
        while (($row = fgetcsv($file, 4096, $delimiter)) !== false) {
            $rows[] = $row;
        }
        fclose($file);

        return [$header, $rows];
    }

    protected function readXlsxViaZipFallback(string $filePath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Tidak dapat membuka arsip file XLSX.');
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $ssDoc = @simplexml_load_string($ssXml);
            if ($ssDoc !== false) {
                foreach ($ssDoc->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $txt = '';
                        foreach ($si->r as $run) {
                            $txt .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $txt;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            return [];
        }

        $sheetDoc = @simplexml_load_string($sheetXml);
        if ($sheetDoc === false || !isset($sheetDoc->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($sheetDoc->sheetData->row as $rowNode) {
            $rowArr = [];
            $maxColIdx = -1;
            foreach ($rowNode->c as $c) {
                $ref = (string) ($c['r'] ?? '');
                $colLetters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
                $colIdx = 0;
                for ($i = 0, $len = strlen($colLetters); $i < $len; $i++) {
                    $colIdx = $colIdx * 26 + (ord($colLetters[$i]) - 64);
                }
                $colIdx = max(0, $colIdx - 1);
                $maxColIdx = max($maxColIdx, $colIdx);

                $type = (string) ($c['t'] ?? '');
                $val = null;
                if ($type === 's') {
                    $sIdx = (int) ($c->v ?? 0);
                    $val = $sharedStrings[$sIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($c->is->t ?? '');
                } elseif (isset($c->v)) {
                    $val = (string) $c->v;
                }
                $rowArr[$colIdx] = $val;
            }

            if ($maxColIdx >= 0) {
                $normalized = [];
                for ($i = 0; $i <= $maxColIdx; $i++) {
                    $normalized[$i] = $rowArr[$i] ?? null;
                }
                $rows[] = $normalized;
            }
        }

        return $rows;
    }
}
