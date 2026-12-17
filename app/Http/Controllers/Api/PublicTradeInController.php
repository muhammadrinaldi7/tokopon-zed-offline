<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductAccurate;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicTradeInController extends Controller
{
    private const MEDIA_RELATIONS = [
        'media',
        'mediaSource.media',
        'mediaSource.product.media',
        'mediaSource.productVariants.media',
        'mediaSource.secondProductVariants.media',
        'product.media',
        'productVariants.media',
        'secondProductVariants.media',
    ];

    public function __construct(protected SettingService $settingService) {}

    /**
     * Get distinct list of available brands filtered by context (new, second, or old)
     */
    public function getBrands(Request $request): JsonResponse
    {
        $type = $request->query('type', 'all'); // 'new', 'second', 'old', or 'all'
        $secondPriceSource = (string) $this->settingService->get('tradein_second_price_source', 'custom_fallback');
        $excludeAccessories = (bool) $this->settingService->get('tradein_exclude_accessories', true);

        $query = ProductAccurate::query()
            ->whereNotNull('brandName')
            ->where('brandName', '!=', '');

        $this->applyExcludeAccessories($query, $excludeAccessories);

        $allowedBrands = [];

        if ($type === 'new') {
            // HP Baru: BU 1 (Syihab) & Kategori Handphone
            $query->where('business_unit_id', 1)
                ->where('categoryName', 'like', '%Handphone%')
                ->where('base_price', '>', 0);

            $allowedBrands = $this->resolveAllowedBrands('tradein_target_new_allowed_brands', []);
            $this->applyAllowedBrandsFilter($query, $allowedBrands);
            $this->applyAllowedProyeksFilter($query, $this->resolveAllowedProyeks('tradein_target_new_allowed_proyeks'));
        } elseif ($type === 'second') {
            // HP Second: BU 2 (GSK Second) & Kategori HP SECOND (Brand dinamis dari Pengaturan, default ['APPLE'])
            $query->where('business_unit_id', 2)
                ->where('categoryName', 'like', '%HP SECOND%');

            $allowedBrands = $this->resolveAllowedBrands('tradein_target_second_allowed_brands', ['APPLE']);
            $this->applyAllowedBrandsFilter($query, $allowedBrands);
            $this->applySecondSellPriceFilter($query, $secondPriceSource);
            $this->applyAllowedProyeksFilter($query, $this->resolveAllowedProyeks('tradein_target_second_allowed_proyeks'));
        } elseif ($type === 'old') {
            $oldBuIds = $this->resolveOldBusinessUnitIds($request);
            $oldPriceSource = (string) $this->settingService->get('tradein_old_price_source', 'buy_fallback');

            $query->whereIn('business_unit_id', $oldBuIds);
            $allowedBrands = $this->resolveAllowedBrands('tradein_old_allowed_brands', []);
            $this->applyAllowedBrandsFilter($query, $allowedBrands);
            $this->applyOldBuyPriceFilter($query, $oldPriceSource);
            $this->applyAllowedProyeksFilter($query, $this->resolveAllowedProyeks('tradein_old_allowed_proyeks'));

            $query->where(function ($q) {
                $q->where('categoryName', 'like', '%Handphone%')
                    ->orWhere('categoryName', 'like', '%HP SECOND%')
                    ->orWhere('name', 'like', '%HP 2ND%');
            });
        } else {
            // All: Smartphone (BU 1 Handphone ATAU BU 2 HP SECOND)
            $query->where(function ($q) {
                $q->where(function ($q1) {
                    $q1->where('business_unit_id', 1)
                        ->where('categoryName', 'like', '%Handphone%');
                })->orWhere(function ($q2) {
                    $q2->where('business_unit_id', 2)
                        ->where('categoryName', 'like', '%HP SECOND%');
                })->orWhere('name', 'like', '%HP 2ND%');
            });
        }

        $brands = $query->distinct()
            ->pluck('brandName')
            ->map(fn($b) => trim((string) $b))
            ->filter(fn($b) => $b !== '')
            ->unique(fn($b) => strtoupper($b))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return response()->json([
            'status' => 'success',
            'type' => $type,
            'allowed_brands' => $allowedBrands,
            'data' => $brands,
        ]);
    }

    /**
     * Get list of old devices available for trade-in / buyback
     */
    public function getOldDevices(Request $request): JsonResponse
    {
        $brand = $request->query('brand');
        $proyek = $request->query('proyek');
        $search = $request->query('search');
        $limit = min((int) ($request->query('limit', 5000)), 10000);

        $isGrouped = $request->has('grouped')
            ? filter_var($request->query('grouped'), FILTER_VALIDATE_BOOLEAN)
            : (bool) $this->settingService->get('tradein_group_old_devices', true);

        $oldBuIds = $this->resolveOldBusinessUnitIds($request);
        $oldPriceSource = (string) $this->settingService->get('tradein_old_price_source', 'buy_fallback');
        $allowedBrands = $this->resolveAllowedBrands('tradein_old_allowed_brands', []);
        $allowedProyeks = $this->resolveAllowedProyeks('tradein_old_allowed_proyeks');
        $priceStrategy = (string) $this->settingService->get('tradein_old_price_strategy', 'min');
        $excludeAccessories = (bool) $this->settingService->get('tradein_exclude_accessories', true);

        $query = ProductAccurate::query()
            ->whereIn('business_unit_id', $oldBuIds)
            ->where(function ($q) {
                $q->where('categoryName', 'like', '%Handphone%')
                    ->orWhere('categoryName', 'like', '%HP SECOND%')
                    ->orWhere('name', 'like', '%HP 2ND%');
            })
            ->when($brand, function ($q) use ($brand) {
                $q->whereRaw('UPPER(TRIM(brandName)) = ?', [strtoupper(trim((string) $brand))]);
            });

        $this->applyAllowedBrandsFilter($query, $allowedBrands);
        $this->applyAllowedProyeksFilter($query, $allowedProyeks);
        $this->applySingleProyekQueryFilter($query, $proyek);
        $this->applyOldBuyPriceFilter($query, $oldPriceSource);
        $this->applyExcludeAccessories($query, $excludeAccessories);
        $query = $this->applySmartSearch($query, $search);

        $rawDevices = $query->with(self::MEDIA_RELATIONS)
            ->orderBy('name')
            ->take($limit)
            ->get([
                'id',
                'item_no',
                'name',
                'brandName',
                'categoryName',
                'proyek',
                'buy_price',
                'base_price',
                'business_unit_id',
                'media_source_product_id',
            ]);

        if ($isGrouped) {
            $devices = $rawDevices
                ->map(function (ProductAccurate $device) use ($oldPriceSource) {
                    $effectiveBuyPrice = $oldPriceSource === 'buy_only'
                        ? (float) ($device->buy_price ?? 0)
                        : (float) ($device->buy_price > 0 ? $device->buy_price : ($device->base_price ?? 0));
                    $attrs = ProductAccurate::parseTradeInAttributes($device->name, $device->proyek, $device->business_unit_id);
                    return [
                        'model_instance' => $device,
                        'effective_buy_price' => $effectiveBuyPrice,
                        'attrs' => $attrs,
                    ];
                })
                ->filter(fn($item) => $item['effective_buy_price'] > 0)
                ->groupBy(fn($item) => $item['attrs']['group_key'])
                ->map(function ($group) use ($priceStrategy) {
                    $sorted = $priceStrategy === 'max'
                        ? $group->sortByDesc('effective_buy_price')
                        : $group->sortBy('effective_buy_price');

                    $chosen = $sorted->first();
                    /** @var ProductAccurate $rep */
                    $rep = $chosen['model_instance'];
                    $attrs = $chosen['attrs'];
                    $effectiveBuyPrice = (float) $chosen['effective_buy_price'];

                    $colors = $group->pluck('attrs.color')
                        ->filter(fn($c) => $c !== null && $c !== '')
                        ->unique(fn($c) => strtoupper($c))
                        ->values()
                        ->all();

                    $shouldUseColorlessName = ($attrs['color'] !== null) || ($group->count() > 1);
                    $displayName = $shouldUseColorlessName ? $attrs['grouped_name'] : $rep->name;
                    $cleanName = $shouldUseColorlessName
                        ? $attrs['short_name']
                        : (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $rep->name);

                    $isSecond = ($rep->business_unit_id == 2)
                        || (stripos((string) $rep->categoryName, 'SECOND') !== false)
                        || (stripos((string) $rep->name, '2ND') !== false);
                    $mediaData = $this->resolveGroupMedia($group, $rep);

                    return [
                        'id' => $rep->id,
                        'item_no' => $rep->item_no,
                        'business_unit_id' => $rep->business_unit_id,
                        'name' => $displayName,
                        'clean_name' => $cleanName,
                        'model' => $attrs['model'],
                        'storage' => $attrs['storage'],
                        'brand' => $rep->brandName,
                        'category' => $rep->categoryName,
                        'proyek' => $attrs['proyek'],
                        'is_second' => $isSecond,
                        'condition_label' => $isSecond ? 'HP Second (2ND)' : 'Reguler',
                        'variant_count' => $group->count(),
                        'available_colors' => $colors,
                        'buy_price' => $effectiveBuyPrice,
                        'formatted_buy_price' => 'Rp ' . number_format($effectiveBuyPrice, 0, ',', '.'),
                        'image_url' => $mediaData['image_url'],
                        'thumbnail_url' => $mediaData['thumbnail_url'],
                        'gallery' => $mediaData['gallery'],
                    ];
                })
                ->values();
        } else {
            $devices = $rawDevices->map(function (ProductAccurate $device) use ($oldPriceSource) {
                $effectiveBuyPrice = $oldPriceSource === 'buy_only'
                    ? (float) ($device->buy_price ?? 0)
                    : (float) ($device->buy_price > 0 ? $device->buy_price : ($device->base_price ?? 0));
                $attrs = ProductAccurate::parseTradeInAttributes($device->name, $device->proyek, $device->business_unit_id);
                $cleanName = (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $device->name);
                $isSecond = ($device->business_unit_id == 2)
                    || (stripos((string) $device->categoryName, 'SECOND') !== false)
                    || (stripos((string) $device->name, '2ND') !== false);
                $mediaData = $this->resolveDeviceMedia($device);

                return [
                    'id' => $device->id,
                    'item_no' => $device->item_no,
                    'business_unit_id' => $device->business_unit_id,
                    'name' => $device->name,
                    'clean_name' => $cleanName,
                    'model' => $attrs['model'],
                    'storage' => $attrs['storage'],
                    'brand' => $device->brandName,
                    'category' => $device->categoryName,
                    'proyek' => $attrs['proyek'],
                    'is_second' => $isSecond,
                    'condition_label' => $isSecond ? 'HP Second (2ND)' : 'Reguler',
                    'variant_count' => 1,
                    'available_colors' => $attrs['color'] ? [$attrs['color']] : [],
                    'buy_price' => $effectiveBuyPrice,
                    'formatted_buy_price' => 'Rp ' . number_format($effectiveBuyPrice, 0, ',', '.'),
                    'image_url' => $mediaData['image_url'],
                    'thumbnail_url' => $mediaData['thumbnail_url'],
                    'gallery' => $mediaData['gallery'],
                ];
            })->filter(fn($item) => $item['buy_price'] > 0)->values();
        }

        return response()->json([
            'status' => 'success',
            'grouped' => $isGrouped,
            'business_unit_ids' => $oldBuIds,
            'allowed_brands' => $allowedBrands,
            'allowed_proyeks' => $allowedProyeks,
            'price_source_mode' => $oldPriceSource,
            'total' => $devices->count(),
            'data' => $devices,
        ]);
    }

    /**
     * Get list of target devices for trade-in:
     * - target_type = 'new'    -> BU 1 (Syihab), Category 'Handphone', base_price > 0
     * - target_type = 'second' -> BU 2 (GSK Second), Category 'HP SECOND', price per dynamic setting
     */
    public function getTargetDevices(Request $request): JsonResponse
    {
        $targetType = $request->query('target_type', 'new'); // 'new' or 'second'
        $brand = $request->query('brand');
        $proyek = $request->query('proyek');
        $search = $request->query('search');
        $limit = min((int) ($request->query('limit', 5000)), 10000);

        $isGrouped = $request->has('grouped')
            ? filter_var($request->query('grouped'), FILTER_VALIDATE_BOOLEAN)
            : (bool) $this->settingService->get('tradein_group_target_devices', true);

        $secondPriceSource = (string) $this->settingService->get('tradein_second_price_source', 'custom_fallback');
        $accurateMarkupPercent = max(0.0, (float) $this->settingService->get('tradein_second_accurate_markup_percent', 0));
        $accurateRounding = max(0, (int) $this->settingService->get('tradein_second_accurate_rounding', 0));
        $allowedBrands = $targetType === 'second'
            ? $this->resolveAllowedBrands('tradein_target_second_allowed_brands', ['APPLE'])
            : $this->resolveAllowedBrands('tradein_target_new_allowed_brands', []);
        $allowedProyeks = $this->resolveAllowedProyeks(
            $targetType === 'second'
                ? 'tradein_target_second_allowed_proyeks'
                : 'tradein_target_new_allowed_proyeks'
        );
        $priceStrategy = (string) $this->settingService->get('tradein_target_price_strategy', 'min');
        $excludeAccessories = (bool) $this->settingService->get('tradein_exclude_accessories', true);

        $query = ProductAccurate::query();

        if ($targetType === 'second') {
            // HP Second: BU 2 & Kategori HP SECOND (Brand dinamis dari Pengaturan, default ['APPLE'])
            $query->where('business_unit_id', 2)
                ->where('categoryName', 'like', '%HP SECOND%');

            $this->applySecondSellPriceFilter($query, $secondPriceSource);
        } else {
            // HP Baru: BU 1 & Kategori Handphone
            $query->where('business_unit_id', 1)
                ->where('categoryName', 'like', '%Handphone%')
                ->where('base_price', '>', 0);
        }

        $this->applyAllowedBrandsFilter($query, $allowedBrands);
        $this->applyExcludeAccessories($query, $excludeAccessories);

        $query->when($brand, function ($q) use ($brand) {
            $q->whereRaw('UPPER(TRIM(brandName)) = ?', [strtoupper(trim((string) $brand))]);
        });

        if (!empty($allowedProyeks)) {
            $this->applyAllowedProyeksFilter($query, $allowedProyeks);
        } else {
            $query->where(function ($q) {
                $q->whereNull('proyek')
                    ->orWhereRaw('UPPER(TRIM(proyek)) != ?', ['BEACUKAI']);
            });
        }

        $this->applySingleProyekQueryFilter($query, $proyek);

        $query = $this->applySmartSearch($query, $search);

        $rawDevices = $query->with(self::MEDIA_RELATIONS)
            ->orderBy('name')
            ->take($limit)
            ->get([
                'id',
                'item_no',
                'name',
                'brandName',
                'categoryName',
                'proyek',
                'base_price',
                'custom_sell_price',
                'business_unit_id',
                'media_source_product_id',
            ]);

        if ($isGrouped) {
            $devices = $rawDevices
                ->map(function (ProductAccurate $device) use ($secondPriceSource, $accurateMarkupPercent, $accurateRounding) {
                    $effectivePrice = $device->getEffectiveTradeInSellPrice(
                        $secondPriceSource,
                        $accurateMarkupPercent,
                        $accurateRounding
                    );
                    $attrs = ProductAccurate::parseTradeInAttributes($device->name, $device->proyek, $device->business_unit_id);
                    $isUsingCustom = ($device->business_unit_id == 2)
                        && $secondPriceSource !== 'accurate_only'
                        && (($device->custom_sell_price ?? 0) > 0);
                    $isUsingMarkedUpAccurate = ($device->business_unit_id == 2)
                        && !$isUsingCustom
                        && $accurateMarkupPercent > 0;

                    return [
                        'model_instance' => $device,
                        'effective_price' => $effectivePrice,
                        'price_source' => $isUsingCustom
                            ? 'custom'
                            : ($isUsingMarkedUpAccurate ? 'accurate_markup' : 'accurate'),
                        'attrs' => $attrs,
                    ];
                })
                ->filter(fn($item) => $item['effective_price'] > 0)
                ->groupBy(fn($item) => $item['attrs']['group_key'])
                ->map(function ($group) use ($targetType, $priceStrategy) {
                    $sorted = $priceStrategy === 'max'
                        ? $group->sortByDesc('effective_price')
                        : $group->sortBy('effective_price');

                    $chosen = $sorted->first();
                    /** @var ProductAccurate $rep */
                    $rep = $chosen['model_instance'];
                    $attrs = $chosen['attrs'];
                    $effectivePrice = (float) $chosen['effective_price'];

                    $colors = $group->pluck('attrs.color')
                        ->filter(fn($c) => $c !== null && $c !== '')
                        ->unique(fn($c) => strtoupper($c))
                        ->values()
                        ->all();

                    $shouldUseColorlessName = ($attrs['color'] !== null) || ($group->count() > 1);
                    $displayName = $shouldUseColorlessName ? $attrs['grouped_name'] : $rep->name;
                    $cleanName = $shouldUseColorlessName
                        ? $attrs['short_name']
                        : (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $rep->name);
                    $mediaData = $this->resolveGroupMedia($group, $rep);

                    return [
                        'id' => $rep->id,
                        'item_no' => $rep->item_no,
                        'name' => $displayName,
                        'clean_name' => $cleanName,
                        'model' => $attrs['model'],
                        'storage' => $attrs['storage'],
                        'brand' => $rep->brandName,
                        'category' => $rep->categoryName,
                        'proyek' => $attrs['proyek'],
                        'target_type' => $targetType,
                        'condition_label' => $targetType === 'second' ? 'Second / Bekas' : 'Baru / Segel',
                        'variant_count' => $group->count(),
                        'available_colors' => $colors,
                        'price_source' => $chosen['price_source'],
                        'base_price' => $effectivePrice,
                        'formatted_base_price' => 'Rp ' . number_format($effectivePrice, 0, ',', '.'),
                        'image_url' => $mediaData['image_url'],
                        'thumbnail_url' => $mediaData['thumbnail_url'],
                        'gallery' => $mediaData['gallery'],
                    ];
                })
                ->values();
        } else {
            $devices = $rawDevices->map(function (ProductAccurate $device) use ($targetType, $secondPriceSource, $accurateMarkupPercent, $accurateRounding) {
                $effectivePrice = $device->getEffectiveTradeInSellPrice(
                    $secondPriceSource,
                    $accurateMarkupPercent,
                    $accurateRounding
                );
                $attrs = ProductAccurate::parseTradeInAttributes($device->name, $device->proyek, $device->business_unit_id);
                $cleanName = (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $device->name);
                $isUsingCustom = ($device->business_unit_id == 2)
                    && $secondPriceSource !== 'accurate_only'
                    && (($device->custom_sell_price ?? 0) > 0);
                $isUsingMarkedUpAccurate = ($device->business_unit_id == 2)
                    && !$isUsingCustom
                    && $accurateMarkupPercent > 0;
                $mediaData = $this->resolveDeviceMedia($device);

                return [
                    'id' => $device->id,
                    'item_no' => $device->item_no,
                    'name' => $device->name,
                    'clean_name' => $cleanName,
                    'model' => $attrs['model'],
                    'storage' => $attrs['storage'],
                    'brand' => $device->brandName,
                    'category' => $device->categoryName,
                    'proyek' => $attrs['proyek'],
                    'target_type' => $targetType,
                    'condition_label' => $targetType === 'second' ? 'Second / Bekas' : 'Baru / Segel',
                    'variant_count' => 1,
                    'available_colors' => $attrs['color'] ? [$attrs['color']] : [],
                    'price_source' => $isUsingCustom
                        ? 'custom'
                        : ($isUsingMarkedUpAccurate ? 'accurate_markup' : 'accurate'),
                    'base_price' => $effectivePrice,
                    'formatted_base_price' => 'Rp ' . number_format($effectivePrice, 0, ',', '.'),
                    'image_url' => $mediaData['image_url'],
                    'thumbnail_url' => $mediaData['thumbnail_url'],
                    'gallery' => $mediaData['gallery'],
                ];
            })->filter(fn($item) => $item['base_price'] > 0)->values();
        }

        return response()->json([
            'status' => 'success',
            'target_type' => $targetType,
            'grouped' => $isGrouped,
            'allowed_brands' => $allowedBrands,
            'allowed_proyeks' => $allowedProyeks,
            'price_source_mode' => $targetType === 'second' ? $secondPriceSource : 'accurate_only',
            'accurate_markup_percent' => $targetType === 'second' ? $accurateMarkupPercent : 0,
            'accurate_rounding' => $targetType === 'second' ? $accurateRounding : 0,
            'total' => $devices->count(),
            'data' => $devices,
        ]);
    }

    /**
     * Calculate trade-in estimation and generate WhatsApp link
     */
    public function calculate(Request $request): JsonResponse
    {
        $request->validate([
            'old_device_id' => 'required|integer|exists:product_accurates,id',
            'target_device_id' => 'required|integer|exists:product_accurates,id',
            'customer_name' => 'nullable|string|max:100',
            'target_type' => 'nullable|string|in:new,second',
        ]);

        /** @var ProductAccurate $oldDevice */
        $oldDevice = ProductAccurate::with(self::MEDIA_RELATIONS)->findOrFail($request->input('old_device_id'));
        /** @var ProductAccurate $targetDevice */
        $targetDevice = ProductAccurate::with(self::MEDIA_RELATIONS)->findOrFail($request->input('target_device_id'));

        $secondPriceSource = (string) $this->settingService->get('tradein_second_price_source', 'custom_fallback');
        $accurateMarkupPercent = max(0.0, (float) $this->settingService->get('tradein_second_accurate_markup_percent', 0));
        $accurateRounding = max(0, (int) $this->settingService->get('tradein_second_accurate_rounding', 0));
        $groupOld = (bool) $this->settingService->get('tradein_group_old_devices', true);
        $groupTarget = (bool) $this->settingService->get('tradein_group_target_devices', true);

        $oldPrice = (float) ($oldDevice->buy_price > 0 ? $oldDevice->buy_price : ($oldDevice->base_price ?? 0));
        $targetPrice = $targetDevice->getEffectiveTradeInSellPrice(
            $secondPriceSource,
            $accurateMarkupPercent,
            $accurateRounding
        );
        $difference = max(0, $targetPrice - $oldPrice);

        $oldAttrs = ProductAccurate::parseTradeInAttributes($oldDevice->name, $oldDevice->proyek, $oldDevice->business_unit_id);
        $targetAttrs = ProductAccurate::parseTradeInAttributes($targetDevice->name, $targetDevice->proyek, $targetDevice->business_unit_id);

        $oldDisplayName = ($groupOld && $oldAttrs['color'] !== null) ? $oldAttrs['grouped_name'] : $oldDevice->name;
        $oldCleanName = ($groupOld && $oldAttrs['color'] !== null)
            ? $oldAttrs['short_name']
            : (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $oldDevice->name);

        $targetDisplayName = ($groupTarget && $targetAttrs['color'] !== null) ? $targetAttrs['grouped_name'] : $targetDevice->name;
        $targetCleanName = ($groupTarget && $targetAttrs['color'] !== null)
            ? $targetAttrs['short_name']
            : (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $targetDevice->name);

        $targetTypeLabel = $targetDevice->business_unit_id == 2 ? 'HP SECOND' : 'HP BARU';
        $waNumber = config('services.whatsapp.default_phone', '62081156006464');

        $oldProyekLabel = $oldDevice->proyek ?: 'NON-PROYEK';
        $targetProyekLabel = $targetDevice->proyek ?: 'NON-PROYEK';

        $waText = "Halo GSK Store 👋\n"
            . "Saya ingin konsultasi Tukar Tambah HP ({$targetTypeLabel}):\n\n"
            . "HP Lama: {$oldDisplayName} ({$oldProyekLabel})\n"
            // . "   ↳ Estimasi Beli: Rp " . number_format($oldPrice, 0, ',', '.') . "\n\n"
            . "HP Tujuan ({$targetTypeLabel}):\n"
            . "   ↳ {$targetDisplayName} ({$targetProyekLabel})\n"
            // . "   ↳ Harga: Rp " . number_format($targetPrice, 0, ',', '.') . "\n\n"
            . "Estimasi Tambah Bayar: Rp " . number_format($difference, 0, ',', '.') . "\n\n"
            . "Apakah unit ready di cabang terdekat? Terima kasih!";

        $whatsappUrl = "https://wa.me/{$waNumber}?text=" . rawurlencode($waText);

        $oldMedia = $this->resolveDeviceMedia($oldDevice);
        $targetMedia = $this->resolveDeviceMedia($targetDevice);

        return response()->json([
            'status' => 'success',
            'data' => [
                'old_device' => [
                    'id' => $oldDevice->id,
                    'name' => $oldDisplayName,
                    'clean_name' => $oldCleanName,
                    'brand' => $oldDevice->brandName,
                    'proyek' => $oldProyekLabel,
                    'buy_price' => $oldPrice,
                    'formatted_buy_price' => 'Rp ' . number_format($oldPrice, 0, ',', '.'),
                    'image_url' => $oldMedia['image_url'],
                    'thumbnail_url' => $oldMedia['thumbnail_url'],
                    'gallery' => $oldMedia['gallery'],
                ],
                'target_device' => [
                    'id' => $targetDevice->id,
                    'name' => $targetDisplayName,
                    'clean_name' => $targetCleanName,
                    'brand' => $targetDevice->brandName,
                    'proyek' => $targetProyekLabel,
                    'target_type' => $targetDevice->business_unit_id == 2 ? 'second' : 'new',
                    'target_type_label' => $targetTypeLabel,
                    'base_price' => $targetPrice,
                    'formatted_base_price' => 'Rp ' . number_format($targetPrice, 0, ',', '.'),
                    'image_url' => $targetMedia['image_url'],
                    'thumbnail_url' => $targetMedia['thumbnail_url'],
                    'gallery' => $targetMedia['gallery'],
                ],
                'calculation' => [
                    'old_price' => $oldPrice,
                    'target_price' => $targetPrice,
                    'difference' => $difference,
                    'formatted_difference' => 'Rp ' . number_format($difference, 0, ',', '.'),
                ],
                'whatsapp_url' => $whatsappUrl,
            ],
        ]);
    }

    /**
     * Get single device price estimation for direct sell mode
     */
    public function getSingleDevicePrice($id): JsonResponse
    {
        /** @var ProductAccurate $device */
        $device = ProductAccurate::with(self::MEDIA_RELATIONS)->findOrFail($id);
        $groupOld = (bool) $this->settingService->get('tradein_group_old_devices', true);
        $attrs = ProductAccurate::parseTradeInAttributes($device->name, $device->proyek, $device->business_unit_id);

        $displayName = ($groupOld && $attrs['color'] !== null) ? $attrs['grouped_name'] : $device->name;
        $cleanName = ($groupOld && $attrs['color'] !== null)
            ? $attrs['short_name']
            : (string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $device->name);

        $proyekLabel = $device->proyek ?: 'NON-PROYEK';
        $buyPrice = (float) ($device->buy_price > 0 ? $device->buy_price : ($device->base_price ?? 0));
        $waNumber = config('services.whatsapp.default_phone', '62081156006464');

        $waText = "Halo GSK Store 👋\n"
            . "Saya ingin jual HP second saya:\n"
            . "Perangkat: {$displayName} ({$proyekLabel})\n"
            . "Estimasi Harga: Rp " . number_format($buyPrice, 0, ',', '.') . "\n\n"
            . "Bagaimana proses pengecekan fisik di store? Terima kasih!";

        $whatsappUrl = "https://wa.me/{$waNumber}?text=" . rawurlencode($waText);

        $mediaData = $this->resolveDeviceMedia($device);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $device->id,
                'name' => $displayName,
                'clean_name' => $cleanName,
                'brand' => $device->brandName,
                'category' => $device->categoryName,
                'proyek' => $proyekLabel,
                'buy_price' => $buyPrice,
                'formatted_buy_price' => 'Rp ' . number_format($buyPrice, 0, ',', '.'),
                'image_url' => $mediaData['image_url'],
                'thumbnail_url' => $mediaData['thumbnail_url'],
                'gallery' => $mediaData['gallery'],
                'whatsapp_url' => $whatsappUrl,
            ],
        ]);
    }

    /**
     * Resolusi daftar Business Unit ID yang dijadikan acuan daftar & harga beli HP Lama (/old-devices).
     * Default: [2] (Unit Bisnis Second).
     */
    private function resolveOldBusinessUnitIds(Request $request): array
    {
        $override = $request->query('business_unit_id', $request->query('bu_id'));
        if ($override !== null && $override !== '') {
            $rawIds = is_array($override) ? $override : explode(',', (string) $override);
            $parsed = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($id) => $id > 0)));
            if (!empty($parsed)) {
                return $parsed;
            }
        }

        $configured = $this->settingService->get('tradein_old_business_unit_ids', [2]);
        if (is_string($configured)) {
            $decoded = json_decode($configured, true);
            $configured = is_array($decoded) ? $decoded : explode(',', $configured);
        }

        if (is_array($configured)) {
            $parsed = array_values(array_unique(array_filter(array_map('intval', $configured), fn($id) => $id > 0)));
            if (!empty($parsed)) {
                return $parsed;
            }
        }

        return [2];
    }

    /**
     * Resolusi daftar brand (whitelist) yang diizinkan tampil berdasarkan key setting.
     * Jika array kosong [], berarti semua brand diizinkan.
     */
    private function resolveAllowedBrands(string $settingKey, array $default = []): array
    {
        $configured = $this->settingService->get($settingKey, $default);
        if (is_string($configured)) {
            $decoded = json_decode($configured, true);
            $configured = is_array($decoded) ? $decoded : explode(',', $configured);
        }

        if (!is_array($configured)) {
            return $default;
        }

        return array_values(array_unique(array_filter(
            array_map(fn($b) => strtoupper(trim((string) $b)), $configured),
            fn($b) => $b !== ''
        )));
    }

    /**
     * Terapkan filter whitelist brand secara case-insensitive.
     */
    private function applyAllowedBrandsFilter($query, array $allowedBrands): void
    {
        if (empty($allowedBrands)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($allowedBrands), '?'));
        $query->whereRaw("UPPER(TRIM(COALESCE(brandName, ''))) IN ({$placeholders})", $allowedBrands);
    }

    /**
     * Resolusi daftar proyek (whitelist) yang diizinkan tampil berdasarkan key setting.
     * Jika array kosong [], berarti semua proyek diizinkan.
     */
    private function resolveAllowedProyeks(string $settingKey): array
    {
        $configured = $this->settingService->get($settingKey, []);
        if (is_string($configured)) {
            $decoded = json_decode($configured, true);
            $configured = is_array($decoded) ? $decoded : explode(',', $configured);
        }

        if (!is_array($configured)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn($p) => strtoupper(trim((string) $p)), $configured),
            fn($p) => $p !== ''
        )));
    }

    /**
     * Terapkan filter whitelist proyek secara case-insensitive (mendukung 'NON-PROYEK' -> NULL / '' / 'Non-Proyek').
     */
    private function applyAllowedProyeksFilter($query, array $allowedProyeks): void
    {
        if (empty($allowedProyeks)) {
            return;
        }

        $includeNonProyek = in_array('NON-PROYEK', $allowedProyeks, true);
        $namedProyeks = array_values(array_filter($allowedProyeks, fn($p) => $p !== 'NON-PROYEK'));

        $query->where(function ($q) use ($includeNonProyek, $namedProyeks) {
            if ($includeNonProyek) {
                $q->whereNull('proyek')
                    ->orWhereRaw("TRIM(proyek) = ''")
                    ->orWhereRaw("UPPER(TRIM(proyek)) = 'NON-PROYEK'");
            }

            if (!empty($namedProyeks)) {
                $placeholders = implode(',', array_fill(0, count($namedProyeks), '?'));
                $q->orWhereRaw("UPPER(TRIM(proyek)) IN ({$placeholders})", $namedProyeks);
            }
        });
    }

    /**
     * Terapkan filter query parameter ?proyek= secara case-insensitive (mendukung ?proyek=NON-PROYEK).
     */
    private function applySingleProyekQueryFilter($query, ?string $proyek): void
    {
        $clean = strtoupper(trim((string) $proyek));
        if ($clean === '') {
            return;
        }

        $this->applyAllowedProyeksFilter($query, [$clean]);
    }

    /**
     * Terapkan filter harga beli HP Lama (/old-devices) berdasarkan setting dinamis.
     */
    private function applyOldBuyPriceFilter($query, string $oldPriceSource): void
    {
        if ($oldPriceSource === 'buy_only') {
            $query->where('buy_price', '>', 0);
        } else {
            $query->where(function ($q) {
                $q->where('buy_price', '>', 0)
                    ->orWhere('base_price', '>', 0);
            });
        }
    }

    /**
     * Terapkan filter harga jual pada Unit Bisnis Second berdasarkan setting dinamis.
     */
    private function applySecondSellPriceFilter($query, string $secondPriceSource): void
    {
        if ($secondPriceSource === 'custom_only') {
            $query->where('custom_sell_price', '>', 0);
        } elseif ($secondPriceSource === 'accurate_only') {
            $query->where('base_price', '>', 0);
        } else {
            // 'custom_fallback': utamakan custom_sell_price > 0, fallback ke base_price Accurate > 0
            $query->where(function ($q) {
                $q->where('custom_sell_price', '>', 0)
                    ->orWhere('base_price', '>', 0);
            });
        }
    }

    /**
     * Kecualikan item aksesoris yang salah kategori di dalam kategori Handphone / HP SECOND.
     */
    private function applyExcludeAccessories($query, bool $exclude): void
    {
        if (!$exclude) {
            return;
        }

        $query->where(function ($q) {
            $q->whereNull('proyek')
                ->orWhereRaw('UPPER(proyek) != ?', ['ACCESSORIES']);
        })
            ->where(function ($q) {
                $q->whereNull('is_addon')
                    ->orWhere('is_addon', false);
            })
            ->where('name', 'not like', 'CASE -%')
            ->where('name', 'not like', 'CASE %')
            ->where('name', 'not like', 'TG -%')
            ->where('name', 'not like', 'TEMPERED%');
    }

    /**
     * Apply flexible tokenized multi-word search with alias expansion
     */
    private function applySmartSearch($query, ?string $search)
    {
        if (empty($search)) {
            return $query;
        }

        $searchClean = trim($search);
        // Normalize punctuation like () / - to space
        $normalized = preg_replace('/[()\/,\-_]/', ' ', $searchClean);
        $tokens = array_filter(explode(' ', $normalized));

        if (empty($tokens)) {
            return $query;
        }

        // Add Relevance Sorting: Exact substring match gets higher priority
        $query->orderByRaw(
            "CASE 
                WHEN name LIKE ? THEN 1 
                WHEN name LIKE ? THEN 2 
                ELSE 3 
            END",
            ["{$searchClean}%", "%{$searchClean}%"]
        );

        return $query->where(function ($q) use ($tokens, $searchClean) {
            // Priority 1: Direct full substring match
            $q->where('name', 'like', "%{$searchClean}%")
                ->orWhere('item_no', 'like', "%{$searchClean}%")
                ->orWhere(function ($tokenQ) use ($tokens) {
                    // Priority 2: ALL tokens must be matched
                    foreach ($tokens as $token) {
                        $token = trim($token);
                        if (empty($token)) continue;

                        $tokenQ->where(function ($sub) use ($token) {
                            $sub->where('name', 'like', "%{$token}%")
                                ->orWhere('brandName', 'like', "%{$token}%")
                                ->orWhere('item_no', 'like', "%{$token}%")
                                ->orWhere('proyek', 'like', "%{$token}%");

                            $lower = strtolower($token);

                            // Smart alias for iPhone
                            if (in_array($lower, ['ip', 'iph', 'iphone'])) {
                                $sub->orWhere('name', 'like', '%iphone%')
                                    ->orWhere('brandName', 'like', '%apple%');
                            }

                            // Smart regex for ip13, ip14, etc.
                            if (preg_match('/^ip(\d+)$/i', $lower, $matches)) {
                                $num = $matches[1];
                                $sub->orWhere('name', 'like', "%iphone {$num}%")
                                    ->orWhere('name', 'like', "%iphone{$num}%");
                            }

                            // Smart alias for Pro Max
                            if (in_array($lower, ['promax', 'pm'])) {
                                $sub->orWhere('name', 'like', '%pro max%')
                                    ->orWhere('name', 'like', '%promax%');
                            }

                            // Smart alias for Samsung S23 Ultra etc.
                            if (preg_match('/^s(\d+)u$/i', $lower, $matches)) {
                                $num = $matches[1];
                                $sub->orWhere('name', 'like', "%s{$num} ultra%")
                                    ->orWhere('name', 'like', "%s {$num} ultra%");
                            }

                            // Smart alias for GB suffix e.g. "128gb" -> "128"
                            if (preg_match('/^(\d+)gb$/i', $lower, $matches)) {
                                $num = $matches[1];
                                $sub->orWhere('name', 'like', "%{$num}gb%")
                                    ->orWhere('name', 'like', "%{$num} gb%")
                                    ->orWhere('name', 'like', "%{$num}%");
                            }
                        });
                    }
                });
        });
    }

    /**
     * Safely resolve media URL (guards against missing/misconfigured remote disk drivers).
     */
    private function safeMediaUrl($media, string $conversion = ''): ?string
    {
        if (!$media) {
            return null;
        }

        try {
            $url = $media->getFullUrl($conversion);
            return $url !== '' ? $url : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Resolve primary image, thumbnail, and gallery URLs for a single ProductAccurate
     * (mendukung foto milik sendiri, foto pinjaman mediaSource, maupun fallback Product/Variant).
     */
    private function resolveDeviceMedia(ProductAccurate $device): array
    {
        $source = $device->resolveDirectMediaSource();

        $primaryMedia = $device->getFirstMedia('cover')
            ?? $device->getFirstMedia('gallery')
            ?? ($source ? $this->extractPrimaryMediaFromNode($source) : null)
            ?? $device->product?->getFirstMedia('cover')
            ?? $device->productVariants->first()?->getFirstMedia('variant_image')
            ?? $device->secondProductVariants->first()?->getFirstMedia('variant_image');

        $imageUrl = $this->safeMediaUrl($primaryMedia);
        $thumbnailUrl = ($primaryMedia && $primaryMedia->hasGeneratedConversion('thumb'))
            ? ($this->safeMediaUrl($primaryMedia, 'thumb') ?: $imageUrl)
            : $imageUrl;

        $gallery = [];
        if ($device->hasMedia('cover') || $device->hasMedia('gallery')) {
            $gallery = $this->collectNodeDirectGalleryUrls($device);
        } elseif ($source) {
            $gallery = $this->collectAllNodeMediaUrls($source);
        }
        $gallery = array_merge($gallery, $this->collectNodeFallbackMediaUrls($device));

        return [
            'image_url' => $imageUrl,
            'thumbnail_url' => $thumbnailUrl,
            'gallery' => array_values(array_unique(array_filter($gallery))),
        ];
    }

    private function extractPrimaryMediaFromNode(ProductAccurate $node)
    {
        return $node->getFirstMedia('cover')
            ?? $node->getFirstMedia('gallery')
            ?? $node->product?->getFirstMedia('cover')
            ?? $node->productVariants->first()?->getFirstMedia('variant_image')
            ?? $node->secondProductVariants->first()?->getFirstMedia('variant_image');
    }

    private function collectNodeDirectGalleryUrls(ProductAccurate $node): array
    {
        $urls = [];
        foreach ($node->getMedia('cover') as $m) {
            $urls[] = $this->safeMediaUrl($m);
        }
        foreach ($node->getMedia('gallery') as $m) {
            $urls[] = $this->safeMediaUrl($m);
        }
        return $urls;
    }

    private function collectNodeFallbackMediaUrls(ProductAccurate $node): array
    {
        $urls = [];
        if ($node->product) {
            foreach ($node->product->getMedia('cover') as $m) {
                $urls[] = $this->safeMediaUrl($m);
            }
            foreach ($node->product->getMedia('gallery') as $m) {
                $urls[] = $this->safeMediaUrl($m);
            }
        }
        foreach ($node->productVariants as $variant) {
            foreach ($variant->getMedia('variant_image') as $m) {
                $urls[] = $this->safeMediaUrl($m);
            }
        }
        foreach ($node->secondProductVariants as $variant) {
            foreach ($variant->getMedia('variant_image') as $m) {
                $urls[] = $this->safeMediaUrl($m);
            }
        }
        return $urls;
    }

    private function collectAllNodeMediaUrls(ProductAccurate $node): array
    {
        return array_merge(
            $this->collectNodeDirectGalleryUrls($node),
            $this->collectNodeFallbackMediaUrls($node)
        );
    }

    /**
     * Resolve media for a grouped device card, falling back to sibling color variants if the chosen variant has no cover yet.
     */
    private function resolveGroupMedia($group, ProductAccurate $rep): array
    {
        $media = $this->resolveDeviceMedia($rep);
        $gallery = $media['gallery'];

        foreach ($group as $entry) {
            $variant = $entry['model_instance'] ?? null;
            if (!$variant instanceof ProductAccurate || $variant->id === $rep->id) {
                continue;
            }

            $alt = $this->resolveDeviceMedia($variant);
            if ($media['image_url'] === null && $alt['image_url'] !== null) {
                $media['image_url'] = $alt['image_url'];
                $media['thumbnail_url'] = $alt['thumbnail_url'];
            }
            if (!empty($alt['gallery'])) {
                $gallery = array_merge($gallery, $alt['gallery']);
            }
        }

        $media['gallery'] = array_slice(array_values(array_unique(array_filter($gallery))), 0, 10);

        return $media;
    }
}
