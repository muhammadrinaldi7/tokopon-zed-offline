<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\ProductVariant;
use App\Models\SellPhone;
use Illuminate\Database\Eloquent\Model;

class OrderHppResolverService
{
    /**
     * Resolve unit_hpp and total_hpp for a single order item.
     *
     * @param Model|null $variant ProductAccurate or ProductVariant
     * @param array|string|null $serialNumbers Array of SN strings or comma-separated string
     * @param int|null $businessUnitId Business Unit ID of the order
     * @param float|int $qty Quantity of item (can be negative for returns)
     * @param bool $isReturn Whether this item is considered a return
     * @return array ['unit_hpp' => float, 'total_hpp' => float]
     */
    public static function resolve(
        ?Model $variant,
        $serialNumbers = [],
        ?int $businessUnitId = null,
        $qty = 1,
        bool $isReturn = false
    ): array {
        $qty = (float)$qty;
        if ($qty < 0) {
            $isReturn = true;
        }

        // Parse serial numbers
        $cleanSns = [];
        if (is_array($serialNumbers)) {
            $cleanSns = array_values(array_filter(array_map('trim', $serialNumbers)));
        } elseif (is_string($serialNumbers) && !empty($serialNumbers)) {
            $cleanSns = array_values(array_filter(array_map('trim', explode(',', $serialNumbers))));
        }

        // 1. SN-based item
        if (!empty($cleanSns)) {
            $totalHpp = 0.0;
            $countSns = count($cleanSns);
            $vendorNames = [];

            foreach ($cleanSns as $sn) {
                $snHpp = 0.0;
                $snVendor = null;

                $bu = $businessUnitId ? \App\Models\BusinessUnit::find($businessUnitId) : null;
                $allowCrossBuBuyback = $bu ? (bool) $bu->requires_inbound_qc : ($businessUnitId == 2);

                // Priority 0 (Khusus Retur): Ambil HPP & vendor terakhir dari penjualan positif non-CANCELLED sebelumnya
                if ($isReturn) {
                    $lastSaleItem = OrderItem::query()
                        ->where('qty', '>', 0)
                        ->where(function ($q) use ($sn) {
                            $q->where('serial_number', $sn)
                              ->orWhereExists(function ($sub) use ($sn) {
                                  $sub->selectRaw('1')
                                      ->from('order_item_serial_numbers')
                                      ->whereColumn('order_item_serial_numbers.order_item_id', 'order_items.id')
                                      ->where('order_item_serial_numbers.serial_number', $sn);
                              });
                        })
                        ->whereHas('order', function ($q) {
                            $q->where('order_status', '!=', 'CANCELLED');
                        })
                        ->when($businessUnitId, function ($q) use ($businessUnitId) {
                            $q->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM orders WHERE orders.id = order_items.order_id AND orders.business_unit_id = ?) THEN 0 ELSE 1 END', [(int) $businessUnitId]);
                        })
                        ->orderByDesc('id')
                        ->first();

                    if ($lastSaleItem) {
                        if ((float) ($lastSaleItem->unit_hpp ?? 0) > 0) {
                            $snHpp = (float) $lastSaleItem->unit_hpp;
                        }
                        $rawSaleVendor = $lastSaleItem->getRawOriginal('vendor_name');
                        if (!empty($rawSaleVendor) && $rawSaleVendor !== 'Vendor tidak ditemukan') {
                            $snVendor = $rawSaleVendor;
                        }
                    }
                }

                // Priority 1: Check if this SN was a Buyback in SellPhone (isi yang masih kosong)
                if ($snHpp <= 0 || !$snVendor) {
                    $sellPhone = SellPhone::where('imei', $sn)
                        ->where('status', 'COMPLETED')
                        ->where('appraised_value', '>', 0)
                        ->when($businessUnitId && !$allowCrossBuBuyback, function ($q) use ($businessUnitId) {
                            $q->where('business_unit_id', $businessUnitId);
                        })
                        ->when($businessUnitId && $allowCrossBuBuyback, function ($q) use ($businessUnitId) {
                            $q->orderByRaw('CASE WHEN business_unit_id = ? THEN 0 ELSE 1 END', [(int) $businessUnitId]);
                        })
                        ->latest()
                        ->first();

                    if ($sellPhone && (float)$sellPhone->appraised_value > 0) {
                        if ($snHpp <= 0) {
                            $snHpp = (float)$sellPhone->appraised_value;
                        }
                        if (!$snVendor) {
                            $customerName = $sellPhone->bank_account_name ?: ($sellPhone->user?->name ?? 'Customer');
                            $snVendor = 'Customer: ' . $customerName;
                        }
                    }
                }

                if ($snHpp <= 0 || !$snVendor) {
                    // Priority 2: Check in product_serial_numbers for the same BU
                    $psn = null;
                    if ($businessUnitId) {
                        $psn = ProductSerialNumber::with('vendor')
                            ->where('serial_number', $sn)
                            ->where('business_unit_id', $businessUnitId)
                            ->first();
                    }

                    // Priority 3: Cross-BU Fallback
                    if (!$psn || ((float)($psn->hpp ?? 0) <= 0 && !$psn->vendor)) {
                        $psnFallback = ProductSerialNumber::with('vendor')->where('serial_number', $sn)->first();
                        if ($psnFallback) {
                            if (!$psn) {
                                $psn = $psnFallback;
                            } else {
                                if ((float)($psn->hpp ?? 0) <= 0 && (float)($psnFallback->hpp ?? 0) > 0) {
                                    $psn->hpp = $psnFallback->hpp;
                                }
                                if (!$psn->vendor && $psnFallback->vendor) {
                                    $psn->setRelation('vendor', $psnFallback->vendor);
                                }
                            }
                        }
                    }

                    if ($snHpp <= 0 && $psn && (float)($psn->hpp ?? 0) > 0) {
                        $snHpp = (float)$psn->hpp;
                    }
                    if (!$snVendor && $psn?->vendor?->vendor_name) {
                        $snVendor = $psn->vendor->vendor_name;
                    }

                    // Priority 3b: Check in DeviceInspection -> PurchaseOrderItem -> PurchaseOrder -> Vendor
                    if ($snHpp <= 0 || !$snVendor) {
                        $inspection = \App\Models\DeviceInspection::with('inspectable.purchaseOrder.vendor')
                            ->where('imei', $sn)
                            ->where('inspectable_type', \App\Models\PurchaseOrderItem::class)
                            ->latest()
                            ->first();
                        if (!$snVendor && $inspection?->inspectable?->purchaseOrder?->vendor) {
                            $snVendor = $inspection->inspectable->purchaseOrder->vendor->vendor_name;
                        }
                        if ($snHpp <= 0 && (float) ($inspection?->inspectable?->unit_price ?? 0) > 0) {
                            $snHpp = (float) $inspection->inspectable->unit_price;
                        }
                    }
                }

                // Priority 4: Fallback to ProductAccurate base_cost -> buy_price
                if ($snHpp <= 0) {
                    $snHpp = self::extractVariantBaseCost($variant);
                }

                if (!$snVendor) {
                    $snVendor = $variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? null;
                }

                if ($snVendor) {
                    $vendorNames[] = $snVendor;
                }

                $totalHpp += abs($snHpp);
            }

            $unitHpp = $countSns > 0 ? ($totalHpp / $countSns) : $totalHpp;

            if ($isReturn && $totalHpp > 0) {
                $totalHpp = -abs($totalHpp);
            }

            $vendorNames = array_unique(array_filter($vendorNames));
            $resolvedVendor = !empty($vendorNames) ? implode(', ', $vendorNames) : ($variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? null);

            return [
                'unit_hpp' => round($unitHpp, 2),
                'total_hpp' => round($totalHpp, 2),
                'vendor_name' => $resolvedVendor,
            ];
        }

        // 2. Non-SN item (Accessories, etc.)
        $unitHpp = self::extractVariantBaseCost($variant);
        $totalHpp = $unitHpp * $qty;
        $resolvedVendor = $variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? null;

        if ($isReturn && $totalHpp > 0) {
            $totalHpp = -$totalHpp;
        }

        return [
            'unit_hpp' => round($unitHpp, 2),
            'total_hpp' => round($totalHpp, 2),
            'vendor_name' => $resolvedVendor,
        ];
    }

    /**
     * Extract base_cost from variant, with fallback to buy_price if base_cost is 0.
     */
    public static function extractVariantBaseCost(?Model $variant): float
    {
        if (!$variant) {
            return 0.0;
        }

        // Direct base_cost
        $baseCost = (float)($variant->base_cost ?? $variant->accurateData?->base_cost ?? 0);
        if ($baseCost > 0) {
            return $baseCost;
        }

        // Fallback to buy_price (master accurate purchase price)
        $buyPrice = (float)($variant->buy_price ?? $variant->accurateData?->buy_price ?? 0);
        if ($buyPrice > 0) {
            return $buyPrice;
        }

        return 0.0;
    }
}
