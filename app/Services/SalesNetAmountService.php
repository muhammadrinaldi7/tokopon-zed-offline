<?php

namespace App\Services;

use App\Models\Order;

class SalesNetAmountService
{
    /**
     * Hitung Penjualan Bersih per order item (identik dengan logika SalesReport).
     * Pastikan relasi `items.promos` sudah dimuat sebelum memanggil method ini.
     *
     * @return array<int, float>
     */
    public function itemNetAmounts(Order $order): array
    {
        $items = $order->items;
        $itemCount = $items->count();

        if ($itemCount === 0) {
            return [];
        }

        $actualSubtotals = [];
        $totalOrderActualSubtotal = 0.0;

        foreach ($items as $item) {
            $itemPromosTotal = (float) $item->promos->sum('pivot.discount_amount');
            $actual = (float) $item->subtotal - (float) ($item->discount_amount ?? 0) - $itemPromosTotal;
            $actualSubtotals[$item->id] = $actual;
            $totalOrderActualSubtotal += $actual;
        }

        if ($totalOrderActualSubtotal == 0.0) {
            $totalOrderActualSubtotal = 1.0;
        }

        $orderCouponDiscount = (float) ($order->coupon_discount_amount ?? 0);
        $orderLoyaltyDiscount = (float) ($order->loyalty_discount_amount ?? 0);

        $allocatedCoupon = 0.0;
        $allocatedLoyalty = 0.0;
        $currentIndex = 0;
        $results = [];

        foreach ($items as $item) {
            $currentIndex++;
            $isLast = ($currentIndex === $itemCount);
            $actual = $actualSubtotals[$item->id];
            $weight = $actual / $totalOrderActualSubtotal;

            if ($isLast) {
                $itemCoupon = max(0.0, $orderCouponDiscount - $allocatedCoupon);
                $itemLoyalty = max(0.0, $orderLoyaltyDiscount - $allocatedLoyalty);
            } else {
                $itemCoupon = round($orderCouponDiscount * $weight);
                $allocatedCoupon += $itemCoupon;

                $itemLoyalty = round($orderLoyaltyDiscount * $weight);
                $allocatedLoyalty += $itemLoyalty;
            }

            $results[$item->id] = (float) round($actual - $itemCoupon - $itemLoyalty);
        }

        return $results;
    }
}
