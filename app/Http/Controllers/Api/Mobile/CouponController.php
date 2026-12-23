<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\EcommerceCoupon;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Services\EcommerceCouponService;
use App\Services\FlashSalePricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    protected EcommerceCouponService $couponService;

    public function __construct(EcommerceCouponService $couponService)
    {
        $this->couponService = $couponService;
    }

    /**
     * Dapatkan daftar voucher publik yang tersedia untuk pengguna dan keranjang saat ini.
     */
    public function available(Request $request): JsonResponse
    {
        $subtotal = (float) $request->query('subtotal', 0);
        $shippingCost = (float) $request->query('shipping_cost', 0);
        $businessUnitId = $request->query('business_unit_id') ? (int) $request->query('business_unit_id') : null;
        $user = $this->resolveCustomerUser($request);

        $rawItems = $request->input('items', []);
        if (!is_array($rawItems)) {
            $rawItems = [];
        }
        $productIdsQuery = $request->query('product_ids');
        if (empty($rawItems) && !empty($productIdsQuery)) {
            $parsedIds = is_array($productIdsQuery)
                ? $productIdsQuery
                : explode(',', (string) $productIdsQuery);
            foreach ($parsedIds as $pid) {
                if (is_numeric($pid) && (int) $pid > 0) {
                    $rawItems[] = ['product_id' => (int) $pid, 'subtotal' => 0];
                }
            }
        }

        $context = [
            'fulfillment_type' => $request->query('fulfillment_type'),
            'items' => $this->hydrateCartItemsForCoupon($rawItems),
        ];

        $coupons = $this->couponService->getAvailableCoupons($user, $subtotal, $shippingCost, $businessUnitId, $context);

        $formatted = $coupons->map(function (EcommerceCoupon $coupon) {
            $typeLabel = match ($coupon->type) {
                EcommerceCoupon::TYPE_PRODUCT_PERCENT => 'Diskon Persen Produk',
                EcommerceCoupon::TYPE_PRODUCT_FIXED => 'Potongan Harga Produk',
                EcommerceCoupon::TYPE_SHIPPING_PERCENT => 'Diskon Ongkir Persen',
                EcommerceCoupon::TYPE_SHIPPING_FIXED => 'Potongan Ongkos Kirim',
                default => 'Voucher Diskon',
            };

            return [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'title' => $coupon->title,
                'description' => $coupon->description,
                'type' => $coupon->type,
                'discount_type_label' => $typeLabel,
                'discount_value' => (float) $coupon->discount_value,
                'max_discount_amount' => $coupon->max_discount_amount !== null ? (float) $coupon->max_discount_amount : null,
                'min_purchase_amount' => (float) $coupon->min_purchase_amount,
                'formatted_min_purchase' => 'Rp ' . number_format($coupon->min_purchase_amount, 0, ',', '.'),
                'scope_type' => $coupon->scope_type ?: EcommerceCoupon::SCOPE_ALL,
                'scope_values' => $coupon->scope_values,
                'allow_stack_flash_sale' => (bool) ($coupon->allow_stack_flash_sale ?? false),
                'fulfillment_scope' => $coupon->fulfillment_scope ?: EcommerceCoupon::FULFILLMENT_ALL,
                'first_order_only' => (bool) ($coupon->first_order_only ?? false),
                'start_date' => $coupon->start_date?->toIso8601String(),
                'end_date' => $coupon->end_date?->toIso8601String(),
                'is_eligible' => (bool) $coupon->is_eligible,
                'ineligibility_reason' => $coupon->ineligibility_reason,
                'potential_discount' => (float) $coupon->potential_discount,
                'formatted_potential_discount' => 'Rp ' . number_format($coupon->potential_discount, 0, ',', '.'),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar voucher berhasil dimuat.',
            'data' => $formatted,
        ]);
    }

    /**
     * Validasi kode voucher sebelum checkout (live check/apply).
     * Voucher privat / CS Quick tetap valid di sini selama kodenya diketahui user.
     */
    public function validateCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'subtotal' => 'required|numeric|min:0',
            'shipping_cost' => 'nullable|numeric|min:0',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'fulfillment_type' => 'nullable|string|max:30',
            'items' => 'nullable|array',
            'items.*.product_id' => 'nullable|integer',
            'items.*.product_accurate_id' => 'nullable|integer',
            'items.*.unit_id' => 'nullable|integer',
            'items.*.qty' => 'nullable|integer|min:1',
            'items.*.subtotal' => 'nullable|numeric|min:0',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer',
            'phone' => 'nullable|string|max:30',
        ]);

        $subtotal = (float) $validated['subtotal'];
        $shippingCost = (float) ($validated['shipping_cost'] ?? 0);
        $businessUnitId = isset($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null;
        $user = $this->resolveCustomerUser($request);

        $rawItems = $validated['items'] ?? [];
        if (empty($rawItems) && !empty($validated['product_ids'])) {
            foreach ($validated['product_ids'] as $pid) {
                $rawItems[] = ['product_id' => (int) $pid, 'subtotal' => 0];
            }
        }

        $context = [
            'fulfillment_type' => $validated['fulfillment_type'] ?? null,
            'items' => $this->hydrateCartItemsForCoupon($rawItems),
        ];

        $result = $this->couponService->validateCoupon(
            $validated['code'],
            $user,
            $subtotal,
            $shippingCost,
            $businessUnitId,
            $context
        );

        if (!$result['valid']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'data' => null,
            ], 422);
        }

        $coupon = $result['coupon'];

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'coupon_id' => $coupon->id,
                'code' => $coupon->code,
                'title' => $coupon->title,
                'type' => $coupon->type,
                'discount_type' => $result['discount_type'],
                'discount_amount' => (float) $result['discount'],
                'formatted_discount_amount' => 'Rp ' . number_format($result['discount'], 0, ',', '.'),
                'scope_type' => $coupon->scope_type ?: EcommerceCoupon::SCOPE_ALL,
                'allow_stack_flash_sale' => (bool) ($coupon->allow_stack_flash_sale ?? false),
                'fulfillment_scope' => $coupon->fulfillment_scope ?: EcommerceCoupon::FULFILLMENT_ALL,
                'first_order_only' => (bool) ($coupon->first_order_only ?? false),
            ],
        ]);
    }

    /**
     * Lengkapi metadata item keranjang (brand, category, status Flash Sale aktif) langsung dari DB.
     *
     * @param array<int, array<string, mixed>> $rawItems
     * @return array<int, array{product_id: int, brand: ?string, category: ?string, subtotal: float, is_flash_sale: bool}>
     */
    protected function hydrateCartItemsForCoupon(array $rawItems): array
    {
        if (empty($rawItems)) {
            return [];
        }

        $productIds = [];
        $unitIds = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $pId = (int) ($item['product_id'] ?? $item['product_accurate_id'] ?? 0);
            $uId = (int) ($item['unit_id'] ?? 0);
            if ($pId > 0) {
                $productIds[] = $pId;
            }
            if ($uId > 0) {
                $unitIds[] = $uId;
            }
        }

        $products = !empty($productIds)
            ? ProductAccurate::whereIn('id', array_values(array_unique($productIds)))
                ->get(['id', 'brandName', 'categoryName', 'base_price'])
                ->keyBy('id')
            : collect();

        $serialNumbers = !empty($unitIds)
            ? ProductSerialNumber::whereIn('id', array_values(array_unique($unitIds)))
                ->get(['id', 'product_accurate_id', 'sell_price'])
                ->keyBy('id')
            : collect();

        $pricingService = app(FlashSalePricingService::class);
        $normalPriceMap = [];
        foreach ($products as $p) {
            $normalPriceMap[(int) $p->id] = (float) ($p->base_price ?? 0);
        }
        $skuFlashMap = $pricingService->resolveForProducts($products->keys()->all(), $normalPriceMap);

        $unitRows = [];
        foreach ($serialNumbers as $sn) {
            if ((float) ($sn->sell_price ?? 0) > 0) {
                $unitRows[] = [
                    'unit_id' => (int) $sn->id,
                    'product_accurate_id' => (int) ($sn->product_accurate_id ?? 0),
                    'normal_price' => (float) $sn->sell_price,
                ];
            }
        }
        $unitFlashMap = $pricingService->resolveForSecondUnits($unitRows);

        $hydrated = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $pId = (int) ($item['product_id'] ?? $item['product_accurate_id'] ?? 0);
            $uId = (int) ($item['unit_id'] ?? 0);
            $prod = $products->get($pId);
            $sn = $uId > 0 ? $serialNumbers->get($uId) : null;

            if (!$prod && $sn && $sn->product_accurate_id) {
                $pId = (int) $sn->product_accurate_id;
                $prod = ProductAccurate::select(['id', 'brandName', 'categoryName', 'base_price'])->find($pId);
            }

            $qty = max(1, (int) ($item['qty'] ?? 1));
            $itemSubtotal = isset($item['subtotal']) && (float) $item['subtotal'] > 0
                ? (float) $item['subtotal']
                : (($sn && (float) $sn->sell_price > 0)
                    ? (float) $sn->sell_price * $qty
                    : ($prod ? (float) $prod->base_price * $qty : 0.0));

            $isFlashSale = $uId > 0
                ? isset($unitFlashMap[$uId])
                : isset($skuFlashMap[$pId]);

            $hydrated[] = [
                'product_id' => $pId,
                'brand' => $prod?->brandName,
                'category' => $prod?->categoryName,
                'subtotal' => $itemSubtotal,
                'is_flash_sale' => $isFlashSale,
            ];
        }

        return $hydrated;
    }

    /**
     * Temukan user HANYA dari token autentikasi Sanctum (Anti-IDOR, tidak mengizinkan lookup user lain via ?phone=).
     */
    protected function resolveCustomerUser(Request $request): ?User
    {
        return $request->user('sanctum') ?? $request->user();
    }
}
