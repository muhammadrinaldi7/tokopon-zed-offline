<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\EcommerceFlashSale;
use App\Models\EcommerceFlashSaleItem;
use App\Models\OnlineStockReservation;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\WarehouseStock;
use App\Services\FlashSalePricingService;
use App\Services\OnlineStockService;
use App\Services\SecondUnitShowcaseService;
use App\Support\ProductMediaHelper;
use App\Support\ProductSpecificationHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FlashSaleController extends Controller
{
    public function __construct(
        protected FlashSalePricingService $pricingService,
        protected OnlineStockService $onlineStockService,
        protected SecondUnitShowcaseService $secondUnitService
    ) {}

    /**
     * Tampilan utama Manajemen Flash Sale Kilat (Inertia React)
     */
    public function index(Request $request): Response
    {
        $now = Carbon::now();
        $hasEnhanced = $this->pricingService->hasEnhancedColumns();
        $hasCycleCol = $this->pricingService->hasCountdownCycleColumn();

        $itemRelations = [
            'productAccurate.product',
            'productAccurate.media',
            'productAccurate.mediaSource.media',
        ];
        if ($hasEnhanced) {
            $itemRelations[] = 'productSerialNumber.warehouse';
        }

        $rawFlashSales = EcommerceFlashSale::with([
            'businessUnit:id,name,code,mobile_category',
            'items' => function ($q) use ($itemRelations) {
                $q->with($itemRelations);
            },
        ])
        ->orderByDesc('id')
        ->get();

        // Tentukan sesi prioritas utama (#1 tampil di countdown storefront) per BU scope
        $primaryIds = [];
        $ongoingByScope = $rawFlashSales
            ->filter(fn($fs) => $fs->is_active && $now->between($fs->start_time, $fs->end_time))
            ->groupBy(fn($fs) => $fs->business_unit_id ? 'bu_' . $fs->business_unit_id : 'all');

        foreach ($ongoingByScope as $scopeSales) {
            $sorted = $scopeSales->sort(function ($a, $b) use ($now) {
                $remCmp = $a->resolveSecondsRemaining($now) <=> $b->resolveSecondsRemaining($now);
                if ($remCmp !== 0) {
                    return $remCmp;
                }
                return ($a->end_time?->getTimestamp() ?? 0) <=> ($b->end_time?->getTimestamp() ?? 0);
            })->values();

            $withStock = $sorted->first(function ($fs) {
                return $fs->items->contains(fn($it) => $it->is_active && (int) $it->quota_stock > (int) $it->sold_stock);
            });
            $chosen = $withStock ?? $sorted->first();
            if ($chosen) {
                $primaryIds[$chosen->id] = true;
            }
        }

        $flashSales = $rawFlashSales->map(function ($fs) use ($now, $hasEnhanced, $hasCycleCol, $primaryIds) {
            $isOngoing = $fs->is_active && $now->between($fs->start_time, $fs->end_time);
            $isUpcoming = $now->lt($fs->start_time);

            $statusKey = $isOngoing ? 'ongoing' : ($isUpcoming ? 'upcoming' : 'ended');
            $statusLabel = $isOngoing ? 'Sedang Berlangsung' : ($isUpcoming ? 'Akan Datang' : 'Telah Berakhir');

            $urgency = $fs->resolveUrgencyMeta($now);
            $effectiveEnd = $fs->resolveEffectiveEndTime($now);

            $bu = $fs->businessUnit;
            $buCode = $bu?->code;
            $isSecondSession = $bu && (
                strtoupper((string) $bu->mobile_category) === 'SECOND'
                || strtoupper((string) $bu->code) === 'SECOND'
                || str_contains(strtoupper((string) $bu->name), 'SECOND')
            );

            $items = $fs->items->map(function ($item) use ($hasEnhanced) {
                $prod = $item->productAccurate;
                $sn = $hasEnhanced ? $item->productSerialNumber : null;
                $isUnitSpecific = $sn !== null || ($hasEnhanced && !empty($item->product_serial_number_id));
                $defaultThumb = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300&q=80';
                $imageUrl = $prod?->getEffectiveCoverUrl($defaultThumb) ?? $defaultThumb;

                $normalPrice = $isUnitSpecific && $sn && (float) $sn->sell_price > 0
                    ? (float) $sn->sell_price
                    : (float) ($item->original_price ?: ($prod?->base_price ?? $item->flash_sale_price));

                $salePrice = (float) $item->flash_sale_price;
                $discountPercent = ($normalPrice > 0 && $salePrice < $normalPrice)
                    ? (int) round((($normalPrice - $salePrice) / $normalPrice) * 100)
                    : 0;

                $hpp = null;
                if ($isUnitSpecific && $sn && $sn->hpp !== null && (float) $sn->hpp > 0) {
                    $hpp = (float) $sn->hpp;
                } elseif (!$isUnitSpecific && $prod && $prod->base_cost !== null && (float) $prod->base_cost > 0) {
                    $hpp = (float) $prod->base_cost;
                }

                $isBelowHpp = $hpp !== null && $hpp > 0 && $salePrice < $hpp;

                return [
                    'id' => $item->id,
                    'product_accurate_id' => $item->product_accurate_id,
                    'product_serial_number_id' => $hasEnhanced ? ($item->product_serial_number_id ? (int) $item->product_serial_number_id : null) : null,
                    'is_unit_specific' => $isUnitSpecific,
                    'unit_code' => $isUnitSpecific && $item->product_serial_number_id ? 'UNIT-' . $item->product_serial_number_id : null,
                    'masked_imei' => $sn ? $this->secondUnitService->maskImei((string) $sn->serial_number) : null,
                    'warehouse_name' => $sn?->warehouse?->name,
                    'pricing_type' => $hasEnhanced ? $item->getNormalizedPricingType() : EcommerceFlashSaleItem::PRICING_FIXED,
                    'discount_value' => $hasEnhanced && $item->discount_value !== null ? (float) $item->discount_value : null,
                    'batch_group_key' => $hasEnhanced ? $item->batch_group_key : null,
                    'name' => $prod?->name ?? 'Produk',
                    'item_no' => $prod?->item_no ?? '',
                    'thumbnail' => $imageUrl,
                    'flash_sale_price' => $salePrice,
                    'formatted_flash_sale_price' => 'Rp ' . number_format($salePrice, 0, ',', '.'),
                    'original_price' => $normalPrice > 0 ? $normalPrice : null,
                    'formatted_original_price' => $normalPrice > 0 ? 'Rp ' . number_format($normalPrice, 0, ',', '.') : null,
                    'discount_percent' => $discountPercent,
                    'hpp' => $hpp,
                    'formatted_hpp' => $hpp !== null ? 'Rp ' . number_format($hpp, 0, ',', '.') : null,
                    'is_below_hpp' => $isBelowHpp,
                    'quota_stock' => (int) $item->quota_stock,
                    'sold_stock' => (int) ($item->sold_stock ?? 0),
                    'is_active' => (bool) $item->is_active,
                ];
            });

            return [
                'id' => $fs->id,
                'title' => $fs->title,
                'start_time' => $fs->start_time?->format('d M Y, H:i'),
                'end_time' => $fs->end_time?->format('d M Y, H:i'),
                'start_time_iso' => $fs->start_time?->format('Y-m-d\TH:i'),
                'end_time_iso' => $fs->end_time?->format('Y-m-d\TH:i'),
                'countdown_cycle_hours' => $hasCycleCol ? $urgency['countdown_cycle_hours'] : null,
                'effective_end_time' => $effectiveEnd?->format('d M Y, H:i'),
                'effective_end_time_iso' => $effectiveEnd?->toIso8601String(),
                'seconds_remaining' => $isOngoing ? $urgency['seconds_remaining'] : 0,
                'is_rolling_countdown' => $isOngoing && $hasCycleCol && $urgency['is_rolling_countdown'],
                'is_primary_live' => isset($primaryIds[$fs->id]),
                'is_active' => (bool) $fs->is_active,
                'status' => $statusKey,
                'status_label' => $statusLabel,
                'business_unit_id' => $fs->business_unit_id,
                'business_unit_code' => $buCode,
                'business_unit_name' => $bu?->name ?? 'Semua Store',
                'is_second_session' => (bool) $isSecondSession,
                'items_count' => $items->count(),
                'items' => $items,
            ];
        });

        $stats = [
            'total_events' => $flashSales->count(),
            'ongoing_count' => $flashSales->where('status', 'ongoing')->count(),
            'upcoming_count' => $flashSales->where('status', 'upcoming')->count(),
            'total_products' => $flashSales->sum('items_count'),
        ];

        return Inertia::render('FlashSale/Index', [
            'flashSales' => $flashSales,
            'stats' => $stats,
        ]);
    }

    /**
     * Buat atau perbarui sesi event Flash Sale
     */
    public function storeEvent(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id' => 'nullable|exists:ecommerce_flash_sales,id',
            'title' => 'required|string|max:255',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'countdown_cycle_hours' => 'nullable|integer|min:1|max:72',
            'business_unit_id' => 'nullable|exists:business_units,id',
            'is_active' => 'boolean',
        ]);

        $id = $validated['id'] ?? null;
        unset($validated['id']);

        if (!$this->pricingService->hasCountdownCycleColumn()) {
            unset($validated['countdown_cycle_hours']);
        } else {
            $validated['countdown_cycle_hours'] = !empty($validated['countdown_cycle_hours'])
                ? (int) $validated['countdown_cycle_hours']
                : null;
        }

        EcommerceFlashSale::updateOrCreate(['id' => $id], $validated);

        $action = $id ? 'diperbarui' : 'dibuat';
        return redirect()->back()->with('success', "Sesi Flash Sale berhasil {$action}.");
    }

    /**
     * Toggle status aktif sesi Flash Sale
     */
    public function toggleEvent(EcommerceFlashSale $flashSale): JsonResponse
    {
        $flashSale->update(['is_active' => !$flashSale->is_active]);

        $statusStr = $flashSale->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'success' => true,
            'is_active' => $flashSale->is_active,
            'message' => "Sesi Flash Sale '{$flashSale->title}' berhasil {$statusStr}.",
        ]);
    }

    /**
     * Hapus sesi Flash Sale beserta produk di dalamnya
     */
    public function destroyEvent(EcommerceFlashSale $flashSale): RedirectResponse
    {
        $title = $flashSale->title;
        $flashSale->items()->delete();
        $flashSale->delete();

        return redirect()->back()->with('success', "Sesi Flash Sale '{$title}' dan seluruh produk promo di dalamnya berhasil dihapus.");
    }

    /**
     * Tambah atau perbarui produk item tunggal dalam Flash Sale (backward-compatible)
     */
    public function storeItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'flash_sale_id' => 'required|exists:ecommerce_flash_sales,id',
            'product_accurate_id' => 'required|exists:product_accurates,id',
            'flash_sale_price' => 'required|numeric|min:1',
            'original_price' => 'nullable|numeric|min:0',
            'quota_stock' => 'required|integer|min:1',
        ]);

        $match = [
            'flash_sale_id' => $validated['flash_sale_id'],
            'product_accurate_id' => $validated['product_accurate_id'],
        ];
        if ($this->pricingService->hasEnhancedColumns()) {
            $match['product_serial_number_id'] = null;
        }

        $payload = [
            'flash_sale_price' => (float) $validated['flash_sale_price'],
            'original_price' => !empty($validated['original_price']) ? (float) $validated['original_price'] : null,
            'quota_stock' => (int) $validated['quota_stock'],
            'is_active' => true,
        ];
        if ($this->pricingService->hasEnhancedColumns()) {
            $payload['pricing_type'] = EcommerceFlashSaleItem::PRICING_FIXED;
            $payload['discount_value'] = null;
            $payload['min_margin_guard'] = true;
        }

        EcommerceFlashSaleItem::updateOrCreate($match, $payload);

        return redirect()->back()->with('success', 'Produk promo Flash Sale berhasil disimpan.');
    }

    /**
     * Simpan item Flash Sale secara massal (multi-varian warna SKU atau per-IMEI unit Second)
     * lengkap dengan guardrail HPP (HTTP 422 bila ada item di bawah HPP tanpa override eksplisit).
     */
    public function storeItemsBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'flash_sale_id' => 'required|exists:ecommerce_flash_sales,id',
            'target_mode' => 'required|in:sku_batch,second_units',
            'pricing_type' => 'required|in:fixed_price,discount_amount,discount_percent',
            'pricing_value' => 'required|numeric|gt:0',
            'quota_stock' => 'nullable|integer|min:1',
            'product_ids' => 'required_if:target_mode,sku_batch|array|min:1',
            'product_ids.*' => 'integer|exists:product_accurates,id',
            'unit_ids' => 'required_if:target_mode,second_units|array|min:1',
            'unit_ids.*' => 'integer|exists:product_serial_numbers,id',
            'allow_below_hpp' => 'nullable|boolean',
            'min_margin_guard' => 'nullable|boolean',
        ]);

        $flashSaleId = (int) $validated['flash_sale_id'];
        $targetMode = $validated['target_mode'];
        $pricingType = $validated['pricing_type'];
        $pricingValue = (float) $validated['pricing_value'];
        $allowBelowHpp = (bool) ($validated['allow_below_hpp'] ?? false);

        if ($pricingType === EcommerceFlashSaleItem::PRICING_DISCOUNT_PERCENT && $pricingValue > 99) {
            return response()->json([
                'success' => false,
                'message' => 'Persentase diskon maksimal 99%.',
            ], 422);
        }

        $hasEnhanced = $this->pricingService->hasEnhancedColumns();
        if ($targetMode === 'second_units' && !$hasEnhanced) {
            return response()->json([
                'success' => false,
                'message' => 'Skema database Flash Sale belum dimigrasi untuk mode per-IMEI. Jalankan php artisan migrate terlebih dahulu.',
            ], 422);
        }

        $preparedRows = [];
        $belowHppItems = [];
        $invalidPriceItems = [];

        if ($targetMode === 'sku_batch') {
            $productIds = array_values(array_unique(array_map('intval', $validated['product_ids'])));
            $products = ProductAccurate::whereIn('id', $productIds)->get()->keyBy('id');
            $quota = max(1, (int) ($validated['quota_stock'] ?? 10));

            foreach ($productIds as $pId) {
                $prod = $products->get($pId);
                if (!$prod) {
                    continue;
                }

                $normalPrice = (float) ($prod->base_price ?? 0);
                $salePrice = FlashSalePricingService::computePromoPrice($normalPrice, $pricingType, $pricingValue);
                $hpp = ($prod->base_cost !== null && (float) $prod->base_cost > 0)
                    ? (float) $prod->base_cost
                    : null;

                if ($salePrice <= 0) {
                    $invalidPriceItems[] = [
                        'id' => $prod->id,
                        'name' => $prod->name,
                        'reason' => 'Harga promo menghasilkan nilai Rp 0 atau negatif.',
                    ];
                    continue;
                }

                if ($normalPrice > 0 && $salePrice >= $normalPrice) {
                    $invalidPriceItems[] = [
                        'id' => $prod->id,
                        'name' => $prod->name,
                        'reason' => 'Harga promo harus lebih rendah dari harga normal (Rp ' . number_format($normalPrice, 0, ',', '.') . ').',
                    ];
                    continue;
                }

                if ($hpp !== null && $salePrice < $hpp) {
                    $belowHppItems[] = [
                        'target_type' => 'sku',
                        'id' => $prod->id,
                        'name' => $prod->name,
                        'item_no' => $prod->item_no,
                        'normal_price' => $normalPrice,
                        'flash_sale_price' => $salePrice,
                        'hpp' => $hpp,
                        'margin' => $salePrice - $hpp,
                    ];
                }

                $preparedRows[] = [
                    'product_accurate_id' => $prod->id,
                    'product_serial_number_id' => null,
                    'original_price' => $normalPrice > 0 ? $normalPrice : null,
                    'flash_sale_price' => $salePrice,
                    'quota_stock' => $quota,
                ];
            }
        } else {
            $unitIds = array_values(array_unique(array_map('intval', $validated['unit_ids'])));
            $serialNumbers = ProductSerialNumber::with('productAccurate')
                ->whereIn('id', $unitIds)
                ->get()
                ->keyBy('id');

            $unavailableMap = $this->pricingService->getUnavailableSerialNumberMap($unitIds);

            foreach ($unitIds as $snId) {
                $sn = $serialNumbers->get($snId);
                if (!$sn) {
                    continue;
                }

                if (isset($unavailableMap[$snId])) {
                    return response()->json([
                        'success' => false,
                        'message' => "Unit UNIT-{$snId} sedang tidak tersedia (sudah terjual atau sedang direservasi).",
                    ], 422);
                }

                $normalPrice = (float) ($sn->sell_price ?? 0);
                if ($normalPrice <= 0) {
                    return response()->json([
                        'success' => false,
                        'message' => "Unit UNIT-{$snId} belum memiliki harga jual per-IMEI (> 0).",
                    ], 422);
                }

                $productId = (int) ($sn->product_accurate_id ?: 0);
                if ($productId <= 0 && !empty($sn->item_no)) {
                    $productId = (int) ProductAccurate::where('item_no', $sn->item_no)
                        ->when($sn->business_unit_id, fn($q) => $q->where('business_unit_id', $sn->business_unit_id))
                        ->value('id');
                }
                if ($productId <= 0) {
                    return response()->json([
                        'success' => false,
                        'message' => "Master SKU untuk unit UNIT-{$snId} tidak ditemukan.",
                    ], 422);
                }

                $salePrice = FlashSalePricingService::computePromoPrice($normalPrice, $pricingType, $pricingValue);
                $hpp = ($sn->hpp !== null && (float) $sn->hpp > 0) ? (float) $sn->hpp : null;
                $prodName = $sn->productAccurate?->name ?? ($sn->item_no ?: "UNIT-{$snId}");

                if ($salePrice <= 0) {
                    $invalidPriceItems[] = [
                        'id' => $snId,
                        'name' => "{$prodName} (UNIT-{$snId})",
                        'reason' => 'Harga promo menghasilkan nilai Rp 0 atau negatif.',
                    ];
                    continue;
                }

                if ($salePrice >= $normalPrice) {
                    $invalidPriceItems[] = [
                        'id' => $snId,
                        'name' => "{$prodName} (UNIT-{$snId})",
                        'reason' => 'Harga promo harus lebih rendah dari harga jual unit (Rp ' . number_format($normalPrice, 0, ',', '.') . ').',
                    ];
                    continue;
                }

                if ($hpp !== null && $salePrice < $hpp) {
                    $belowHppItems[] = [
                        'target_type' => 'unit',
                        'id' => $snId,
                        'unit_code' => "UNIT-{$snId}",
                        'masked_imei' => $this->secondUnitService->maskImei((string) $sn->serial_number),
                        'name' => $prodName,
                        'normal_price' => $normalPrice,
                        'flash_sale_price' => $salePrice,
                        'hpp' => $hpp,
                        'margin' => $salePrice - $hpp,
                    ];
                }

                $preparedRows[] = [
                    'product_accurate_id' => $productId,
                    'product_serial_number_id' => $snId,
                    'original_price' => $normalPrice,
                    'flash_sale_price' => $salePrice,
                    'quota_stock' => 1, // Unit fisik unik selalu berkuota 1
                ];
            }
        }

        if (!empty($invalidPriceItems)) {
            return response()->json([
                'success' => false,
                'code' => 'invalid_price',
                'message' => $invalidPriceItems[0]['reason'],
                'invalid_items' => $invalidPriceItems,
            ], 422);
        }

        if (empty($preparedRows)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada target valid yang bisa disimpan.',
            ], 422);
        }

        if (!empty($belowHppItems) && !$allowBelowHpp) {
            return response()->json([
                'success' => false,
                'code' => 'hpp_warning',
                'message' => 'Harga promo berada di bawah HPP pada ' . count($belowHppItems) . ' item. Centang konfirmasi override di bawah HPP untuk melanjutkan.',
                'below_hpp_items' => $belowHppItems,
            ], 422);
        }

        $batchGroupKey = count($preparedRows) > 1 ? 'FSB-' . Str::upper(Str::random(10)) : null;
        $discountValue = $pricingType === EcommerceFlashSaleItem::PRICING_FIXED ? null : $pricingValue;
        $hasBatchCol = $this->pricingService->hasBatchGroupColumn();

        DB::transaction(function () use (
            $flashSaleId,
            $preparedRows,
            $pricingType,
            $discountValue,
            $allowBelowHpp,
            $batchGroupKey,
            $hasEnhanced,
            $hasBatchCol
        ) {
            foreach ($preparedRows as $row) {
                $match = ['flash_sale_id' => $flashSaleId];
                if ($hasEnhanced && !empty($row['product_serial_number_id'])) {
                    $match['product_serial_number_id'] = $row['product_serial_number_id'];
                } else {
                    $match['product_accurate_id'] = $row['product_accurate_id'];
                    if ($hasEnhanced) {
                        $match['product_serial_number_id'] = null;
                    }
                }

                $data = [
                    'product_accurate_id' => $row['product_accurate_id'],
                    'flash_sale_price' => $row['flash_sale_price'],
                    'original_price' => $row['original_price'],
                    'quota_stock' => $row['quota_stock'],
                    'is_active' => true,
                ];

                if ($hasEnhanced) {
                    $data['product_serial_number_id'] = $row['product_serial_number_id'];
                    $data['pricing_type'] = $pricingType;
                    $data['discount_value'] = $discountValue;
                    $data['min_margin_guard'] = !$allowBelowHpp;
                }
                if ($hasBatchCol) {
                    $data['batch_group_key'] = $batchGroupKey;
                }

                EcommerceFlashSaleItem::updateOrCreate($match, $data);
            }
        });

        $count = count($preparedRows);
        $label = $targetMode === 'second_units' ? 'unit IMEI' : 'SKU produk';

        return response()->json([
            'success' => true,
            'saved_count' => $count,
            'batch_group_key' => $batchGroupKey,
            'below_hpp_override' => !empty($belowHppItems) && $allowBelowHpp,
            'message' => "{$count} {$label} berhasil ditambahkan ke sesi Flash Sale.",
        ]);
    }

    /**
     * Perbarui harga promo, skema diskon, kuota, dan status aktif item Flash Sale
     */
    public function updateItem(Request $request, EcommerceFlashSaleItem $item): JsonResponse
    {
        $validated = $request->validate([
            'pricing_type' => 'required|in:fixed_price,discount_amount,discount_percent',
            'pricing_value' => 'required|numeric|gt:0',
            'quota_stock' => 'nullable|integer|min:1',
            'is_active' => 'nullable|boolean',
            'allow_below_hpp' => 'nullable|boolean',
        ]);

        $pricingType = $validated['pricing_type'];
        $pricingValue = (float) $validated['pricing_value'];
        $allowBelowHpp = (bool) ($validated['allow_below_hpp'] ?? false);

        if ($pricingType === EcommerceFlashSaleItem::PRICING_DISCOUNT_PERCENT && $pricingValue > 99) {
            return response()->json([
                'success' => false,
                'message' => 'Persentase diskon maksimal 99%.',
            ], 422);
        }

        $hasEnhanced = $this->pricingService->hasEnhancedColumns();
        $relations = ['productAccurate'];
        if ($hasEnhanced) {
            $relations[] = 'productSerialNumber';
        }
        $item->load($relations);

        $prod = $item->productAccurate;
        $sn = $hasEnhanced ? $item->productSerialNumber : null;
        $isUnitSpecific = $hasEnhanced && !empty($item->product_serial_number_id);

        $normalPrice = ($isUnitSpecific && $sn && (float) $sn->sell_price > 0)
            ? (float) $sn->sell_price
            : (float) ($item->original_price ?: ($prod?->base_price ?? 0));

        $hpp = null;
        if ($isUnitSpecific && $sn && $sn->hpp !== null && (float) $sn->hpp > 0) {
            $hpp = (float) $sn->hpp;
        } elseif (!$isUnitSpecific && $prod && $prod->base_cost !== null && (float) $prod->base_cost > 0) {
            $hpp = (float) $prod->base_cost;
        }

        $salePrice = FlashSalePricingService::computePromoPrice($normalPrice, $pricingType, $pricingValue);
        if ($salePrice <= 0) {
            return response()->json([
                'success' => false,
                'code' => 'invalid_price',
                'message' => 'Harga promo menghasilkan nilai Rp 0 atau negatif.',
            ], 422);
        }

        if ($normalPrice > 0 && $salePrice >= $normalPrice) {
            return response()->json([
                'success' => false,
                'code' => 'invalid_price',
                'message' => 'Harga promo harus lebih rendah dari harga normal (Rp ' . number_format($normalPrice, 0, ',', '.') . ').',
            ], 422);
        }

        if ($hpp !== null && $salePrice < $hpp && !$allowBelowHpp) {
            return response()->json([
                'success' => false,
                'code' => 'hpp_warning',
                'message' => 'Harga promo berada di bawah HPP (Rp ' . number_format($hpp, 0, ',', '.') . '). Centang konfirmasi override untuk melanjutkan.',
                'hpp' => $hpp,
                'flash_sale_price' => $salePrice,
                'normal_price' => $normalPrice,
            ], 422);
        }

        $soldStock = (int) ($item->sold_stock ?? 0);
        if ($isUnitSpecific) {
            $quota = 1;
        } else {
            $quota = array_key_exists('quota_stock', $validated) && $validated['quota_stock'] !== null
                ? (int) $validated['quota_stock']
                : (int) $item->quota_stock;
            $minQuota = max(1, $soldStock);
            if ($quota < $minQuota) {
                return response()->json([
                    'success' => false,
                    'message' => "Kuota stok tidak boleh kurang dari jumlah terjual ({$soldStock}).",
                ], 422);
            }
        }

        $data = [
            'flash_sale_price' => $salePrice,
            'original_price' => $normalPrice > 0 ? $normalPrice : $item->original_price,
            'quota_stock' => $quota,
            'is_active' => array_key_exists('is_active', $validated) && $validated['is_active'] !== null
                ? (bool) $validated['is_active']
                : (bool) $item->is_active,
        ];

        if ($hasEnhanced) {
            $data['pricing_type'] = $pricingType;
            $data['discount_value'] = $pricingType === EcommerceFlashSaleItem::PRICING_FIXED ? null : $pricingValue;
            $data['min_margin_guard'] = !$allowBelowHpp;
        }

        $item->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Item promo Flash Sale berhasil diperbarui.',
            'item' => [
                'id' => $item->id,
                'flash_sale_price' => (float) $item->flash_sale_price,
                'original_price' => $item->original_price ? (float) $item->original_price : null,
                'pricing_type' => $hasEnhanced ? $item->getNormalizedPricingType() : EcommerceFlashSaleItem::PRICING_FIXED,
                'discount_value' => $hasEnhanced && $item->discount_value !== null ? (float) $item->discount_value : null,
                'quota_stock' => (int) $item->quota_stock,
                'sold_stock' => $soldStock,
                'is_active' => (bool) $item->is_active,
            ],
        ]);
    }

    /**
     * Hapus produk item dari Flash Sale
     */
    public function destroyItem(EcommerceFlashSaleItem $item): RedirectResponse
    {
        $item->delete();
        return redirect()->back()->with('success', 'Produk promo berhasil dihapus dari sesi Flash Sale.');
    }

    /**
     * API pencarian produk untuk form item Flash Sale (terfilter BU, non-addon, & stok online)
     */
    public function searchProducts(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('q', ''));
        $businessUnitId = is_numeric($request->input('business_unit_id'))
            ? (int) $request->input('business_unit_id')
            : null;
        $onlyInStock = filter_var($request->input('only_in_stock', true), FILTER_VALIDATE_BOOLEAN);

        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        $query = ProductAccurate::with(['media', 'mediaSource.media', 'product', 'businessUnit:id,name,code,mobile_category'])
            ->where(function ($q) {
                $q->where('is_addon', false)->orWhereNull('is_addon');
            });

        if ($businessUnitId) {
            $query->where('business_unit_id', $businessUnitId);
        }

        $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $search) ?: [])), 0, 6);
        foreach ($tokens as $tok) {
            $like = '%' . mb_strtolower($tok) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
            });
        }

        $candidates = $query->orderBy('name')->take(60)->get();
        $stockMap = $this->computeOnlineStockMap($candidates, $businessUnitId);

        $results = $candidates
            ->map(function (ProductAccurate $prod) use ($stockMap) {
                $defaultThumb = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=200&q=80';
                $imageUrl = $prod->getEffectiveCoverUrl($defaultThumb) ?? $defaultThumb;
                $basePrice = (float) ($prod->base_price ?? 0);
                $baseCost = ($prod->base_cost !== null && (float) $prod->base_cost > 0)
                    ? (float) $prod->base_cost
                    : null;
                $onlineStock = (int) ($stockMap[$prod->id] ?? 0);

                return [
                    'id' => $prod->id,
                    'name' => $prod->name,
                    'item_no' => $prod->item_no,
                    'brand' => $prod->brandName,
                    'category' => $prod->categoryName,
                    'business_unit_id' => $prod->business_unit_id,
                    'business_unit_code' => $prod->businessUnit?->code,
                    'base_price' => $basePrice,
                    'formatted_price' => 'Rp ' . number_format($basePrice, 0, ',', '.'),
                    'base_cost' => $baseCost,
                    'formatted_cost' => $baseCost !== null ? 'Rp ' . number_format($baseCost, 0, ',', '.') : null,
                    'stock' => $onlineStock,
                    'is_second' => $this->secondUnitService->isSecondProduct($prod),
                    'storage' => $this->extractStorageToken((string) $prod->name),
                    'thumbnail' => $imageUrl,
                ];
            })
            ->when($onlyInStock, fn($col) => $col->filter(fn($item) => $item['stock'] > 0))
            ->take(15)
            ->values();

        return response()->json($results);
    }

    /**
     * Ambil daftar SKU saudara (model & kapasitas memori sama, warna berbeda) dalam BU yang sama
     * untuk memudahkan pemilihan multi-varian warna sekaligus.
     */
    public function variantTargets(Request $request): JsonResponse
    {
        $productId = (int) $request->input('product_id', 0);
        if ($productId <= 0) {
            return response()->json(['source' => null, 'suggested_query' => '', 'storage' => null, 'targets' => []]);
        }

        $source = ProductAccurate::with(['businessUnit:id,name,code,mobile_category', 'media', 'mediaSource.media'])
            ->find($productId);

        if (!$source) {
            return response()->json(['source' => null, 'suggested_query' => '', 'storage' => null, 'targets' => []]);
        }

        $baseModel = $this->extractBaseModelKeyword((string) $source->name);
        $storage = $this->extractStorageToken((string) $source->name);
        $customSearch = trim((string) $request->input('search', ''));
        $searchQuery = $customSearch !== '' ? $customSearch : $baseModel;

        if ($searchQuery === '') {
            return response()->json([
                'source' => $this->formatVariantRow($source, $this->computeOnlineStockMap(collect([$source]), $source->business_unit_id)),
                'suggested_query' => '',
                'storage' => $storage,
                'targets' => [],
            ]);
        }

        $query = ProductAccurate::with(['businessUnit:id,name,code,mobile_category', 'media', 'mediaSource.media'])
            ->where('id', '!=', $source->id)
            ->where(function ($q) {
                $q->where('is_addon', false)->orWhereNull('is_addon');
            });

        if ($source->business_unit_id) {
            $query->where('business_unit_id', $source->business_unit_id);
        }

        $matched = ProductSpecificationHelper::filterTargetProducts($query, $searchQuery, 60);

        // Jika tidak ada custom search dan SKU sumber punya token memori (misal 256GB),
        // prioritaskan/saring varian dengan memori sama agar 1 klik langsung cocok semua warna.
        if ($customSearch === '' && $storage !== null) {
            $normStorage = strtoupper(str_replace(' ', '', $storage));
            $sameStorage = $matched->filter(function (ProductAccurate $p) use ($normStorage) {
                $candidateStorage = $this->extractStorageToken((string) $p->name);
                return $candidateStorage !== null
                    && strtoupper(str_replace(' ', '', $candidateStorage)) === $normStorage;
            })->values();

            if ($sameStorage->isNotEmpty()) {
                $matched = $sameStorage;
            }
        }

        $allForStock = $matched->concat([$source]);
        $stockMap = $this->computeOnlineStockMap($allForStock, $source->business_unit_id);

        return response()->json([
            'source' => $this->formatVariantRow($source, $stockMap),
            'suggested_query' => $baseModel,
            'storage' => $storage,
            'targets' => $matched->map(fn(ProductAccurate $p) => $this->formatVariantRow($p, $stockMap))->values()->all(),
        ]);
    }

    /**
     * Pencarian unit fisik Second per-IMEI (Available, sell_price > 0, gudang online, belum ter-reserve).
     */
    public function searchSecondUnits(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('q', ''));
        $businessUnitId = is_numeric($request->input('business_unit_id'))
            ? (int) $request->input('business_unit_id')
            : null;
        $minAgingDays = is_numeric($request->input('min_aging_days'))
            ? max(0, (int) $request->input('min_aging_days'))
            : null;
        $limit = max(1, min((int) $request->input('limit', 40), 100));

        // Tentukan daftar gudang online unit Second
        $targetBuIds = $businessUnitId;
        if (!$targetBuIds) {
            $secondBuIds = BusinessUnit::query()
                ->where(function ($q) {
                    $q->whereRaw("UPPER(COALESCE(mobile_category, '')) = 'SECOND'")
                        ->orWhereRaw("UPPER(COALESCE(code, '')) = 'SECOND'")
                        ->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%SECOND%'");
                })
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();
            $targetBuIds = !empty($secondBuIds) ? $secondBuIds : null;
        }

        $onlineWarehouseIds = $this->onlineStockService
            ->getOnlineWarehouses($targetBuIds, 'any')
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (empty($onlineWarehouseIds)) {
            return response()->json([]);
        }

        $nowStr = now()->toDateTimeString();
        $snQuery = ProductSerialNumber::query()
            ->with([
                'warehouse:id,name,city,business_unit_id',
                'productAccurate.media',
                'productAccurate.mediaSource.media',
            ])
            ->where('status', 'Available')
            ->whereNotNull('sell_price')
            ->where('sell_price', '>', 0)
            ->whereIn('warehouse_id', $onlineWarehouseIds);

        if (Schema::hasTable('online_stock_reservations')) {
            $snQuery->whereRaw(
                "NOT EXISTS (SELECT 1 FROM online_stock_reservations osr WHERE osr.product_serial_number_id = product_serial_numbers.id AND UPPER(osr.status) = 'ACTIVE' AND (osr.expires_at IS NULL OR osr.expires_at > ?))",
                [$nowStr]
            );
        }

        if ($search !== '') {
            $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $search) ?: [])), 0, 6);
            foreach ($tokens as $tok) {
                $like = '%' . mb_strtolower($tok) . '%';
                $snQuery->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(product_serial_numbers.serial_number) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_serial_numbers.item_no, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(product_serial_numbers.price_notes, '')) LIKE ?", [$like])
                        ->orWhereHas('productAccurate', function ($paQ) use ($like) {
                            $paQ->whereRaw('LOWER(name) LIKE ?', [$like])
                                ->orWhereRaw("LOWER(COALESCE(brandName, '')) LIKE ?", [$like])
                                ->orWhereRaw("LOWER(COALESCE(item_no, '')) LIKE ?", [$like]);
                        });
                });
            }
        }

        $hasReceiptDate = Schema::hasColumn('product_serial_numbers', 'receipt_date');
        $rows = $snQuery->orderBy('id', 'desc')->take(max($limit * 2, 80))->get();
        $today = Carbon::now();
        $defaultThumb = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=200&q=80';

        $formatted = $rows
            ->map(function (ProductSerialNumber $sn) use ($hasReceiptDate, $today, $defaultThumb) {
                $prod = $sn->productAccurate;
                $rawDate = ($hasReceiptDate && !empty($sn->receipt_date))
                    ? $sn->receipt_date
                    : $sn->created_at;
                $agingDays = null;
                $receiptDateFormatted = null;
                if ($rawDate) {
                    try {
                        $parsed = Carbon::parse($rawDate);
                        $agingDays = max(0, (int) $parsed->diffInDays($today));
                        $receiptDateFormatted = $parsed->format('Y-m-d');
                    } catch (\Throwable) {
                        $agingDays = null;
                    }
                }

                $sellPrice = (float) $sn->sell_price;
                $hpp = ($sn->hpp !== null && (float) $sn->hpp > 0) ? (float) $sn->hpp : null;

                return [
                    'unit_id' => $sn->id,
                    'unit_code' => 'UNIT-' . $sn->id,
                    'masked_imei' => $this->secondUnitService->maskImei((string) $sn->serial_number),
                    'product_accurate_id' => $sn->product_accurate_id ?: $prod?->id,
                    'name' => $prod?->name ?? ($sn->item_no ?: "Unit {$sn->id}"),
                    'item_no' => $prod?->item_no ?? $sn->item_no,
                    'brand' => $prod?->brandName ?? '',
                    'warehouse_id' => $sn->warehouse_id,
                    'warehouse_name' => $sn->warehouse?->name ?? 'Gudang Online',
                    'city' => $sn->warehouse?->city,
                    'sell_price' => $sellPrice,
                    'formatted_price' => 'Rp ' . number_format($sellPrice, 0, ',', '.'),
                    'hpp' => $hpp,
                    'formatted_hpp' => $hpp !== null ? 'Rp ' . number_format($hpp, 0, ',', '.') : null,
                    'qc_status' => $sn->qc_status,
                    'price_notes' => $sn->price_notes,
                    'aging_days' => $agingDays,
                    'receipt_date' => $receiptDateFormatted,
                    'thumbnail' => $prod?->getEffectiveCoverUrl($defaultThumb) ?? $defaultThumb,
                ];
            })
            ->when($minAgingDays !== null && $minAgingDays > 0, fn($col) => $col->filter(fn($u) => ($u['aging_days'] ?? 0) >= $minAgingDays))
            ->take($limit)
            ->values();

        return response()->json($formatted);
    }

    /**
     * Ekstrak kata kunci dasar model (hapus prefix "HP", kapasitas memori, warna umum, tag kondisi)
     * hingga 6 kata agar varian tier seperti "PRO MAX" tidak terpotong.
     */
    protected function extractBaseModelKeyword(string $rawName): string
    {
        $upper = strtoupper(trim($rawName));
        if ($upper === '') {
            return '';
        }

        $cleaned = preg_replace('/\b(HP\s*2ND|SECOND|2ND|RESMI|INTER|IBOX|TAM|GARANSI|NEW|BARU)\b/i', ' ', $upper) ?? $upper;
        $cleaned = preg_replace('/^\s*HP\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d+\s*\/\s*\d+\s*(GB|TB|MB)?\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d+\s*(GB|TB|MB)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(BLACK|WHITE|SILVER|GOLD|BLUE|RED|GREEN|PINK|PURPLE|YELLOW|ORANGE|GRAY|GREY|MIDNIGHT|STARLIGHT|SAGE|GRAPHITE|TITANIUM|NATURAL|DESERT|ULTRAMARINE|TEAL|CORAL|LAVENDER|CREAM|MINT|HITAM|PUTIH|BIRU|MERAH|HIJAU|UNGU)\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/[-_|\/]+/', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        $words = array_values(array_filter(explode(' ', $cleaned)));
        return implode(' ', array_slice($words, 0, 6));
    }

    /**
     * Ekstrak token kapasitas memori (mis. 128GB, 256GB, 1TB, 8/256GB) dari nama produk.
     */
    protected function extractStorageToken(string $rawName): ?string
    {
        if (preg_match('/\b(\d+\s*\/\s*\d+\s*(?:GB|TB)|\d+\s*(?:GB|TB))\b/i', $rawName, $matches)) {
            return strtoupper(preg_replace('/\s+/', '', $matches[1]) ?? $matches[1]);
        }
        return null;
    }

    /**
     * Hitung stok online (non-second dari warehouse_stocks, second dari SN priced & available) secara batch.
     *
     * @param \Illuminate\Support\Collection<int, ProductAccurate> $products
     * @return array<int, int>
     */
    protected function computeOnlineStockMap($products, ?int $businessUnitId = null): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $productIds = $products->pluck('id')->map(fn($id) => (int) $id)->unique()->values()->all();
        $secondIds = [];
        $regularIds = [];

        foreach ($products as $p) {
            if ($p->has_sn && $this->secondUnitService->isSecondProduct($p)) {
                $secondIds[] = (int) $p->id;
            } else {
                $regularIds[] = (int) $p->id;
            }
        }

        $buScope = $businessUnitId ?: $products->pluck('business_unit_id')->filter()->unique()->values()->all();
        $onlineWarehouseIds = $this->onlineStockService
            ->getOnlineWarehouses($buScope ?: null, 'any')
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $stockMap = array_fill_keys($productIds, 0);
        if (empty($onlineWarehouseIds)) {
            return $stockMap;
        }

        if (!empty($regularIds) && Schema::hasTable('warehouse_stocks')) {
            $regularRows = WarehouseStock::query()
                ->selectRaw('variant_id, SUM(stock) as total_stock')
                ->whereIn('variant_id', $regularIds)
                ->whereIn('variant_type', [ProductAccurate::class, 'App\\Models\\ProductAccurate', 'ProductAccurate'])
                ->whereIn('warehouse_id', $onlineWarehouseIds)
                ->groupBy('variant_id')
                ->pluck('total_stock', 'variant_id');

            foreach ($regularRows as $vId => $qty) {
                $stockMap[(int) $vId] = max(0, (int) $qty);
            }
        }

        if (!empty($secondIds)) {
            $metrics = $this->secondUnitService->getBatchPricedSecondMetrics(
                $secondIds,
                $onlineWarehouseIds,
                $onlineWarehouseIds
            );
            foreach ($secondIds as $sId) {
                $m = $metrics[$sId] ?? null;
                if ($m) {
                    $stockMap[$sId] = max((int) ($m['delivery_stock'] ?? 0), (int) ($m['pickup_stock_total'] ?? 0));
                }
            }
        }

        return $stockMap;
    }

    /**
     * @param array<int, int> $stockMap
     */
    protected function formatVariantRow(ProductAccurate $prod, array $stockMap): array
    {
        $defaultThumb = 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=200&q=80';
        $basePrice = (float) ($prod->base_price ?? 0);
        $baseCost = ($prod->base_cost !== null && (float) $prod->base_cost > 0)
            ? (float) $prod->base_cost
            : null;

        return [
            'id' => $prod->id,
            'name' => $prod->name,
            'item_no' => $prod->item_no,
            'brand' => $prod->brandName,
            'business_unit_id' => $prod->business_unit_id,
            'business_unit_code' => $prod->businessUnit?->code,
            'storage' => $this->extractStorageToken((string) $prod->name),
            'base_price' => $basePrice,
            'formatted_price' => 'Rp ' . number_format($basePrice, 0, ',', '.'),
            'base_cost' => $baseCost,
            'formatted_cost' => $baseCost !== null ? 'Rp ' . number_format($baseCost, 0, ',', '.') : null,
            'stock' => (int) ($stockMap[$prod->id] ?? 0),
            'thumbnail' => $prod->getEffectiveCoverUrl($defaultThumb) ?? $defaultThumb,
        ];
    }
}
