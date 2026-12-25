<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Exports\SalesReportExport;
use App\Exports\SalesUnitDetailReportExport;
use App\Exports\SalesVendorReportExport;
use App\Models\BusinessUnit;
use App\Models\Order;
use App\Services\OrderHppResolverService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class SalesReport extends Component
{
    use ResolvesWorkspaceLayout, WithPagination;

    public $activeTab = 'transactions';
    public $dateRange = 'this_month';
    public $startDate;
    public $endDate;
    public $search = '';
    public $businessUnitFilter = '';
    public $branchFilter = '';
    public $vendorFilter = '';
    public $proyekFilter = [];
    public $csvSeparator = ';';

    // Accurate Return Sync Modal Properties
    public $showSyncModal = false;
    public $syncBuCode = 'syihab';
    public $syncStartDate;
    public $syncEndDate;
    public $syncPreviewData = null;
    public $isSyncLoading = false;
    public $syncResultMessage = null;
    public $syncResultType = 'success';

    public function mount()
    {
        $this->businessUnitFilter = (string)(Auth::user()->getActiveBusinessUnitId() ?? '');
        $this->setDateRange();
    }

    public function updatedBusinessUnitFilter()
    {
        $this->branchFilter = '';
        $this->resetPage();
    }

    public function updatedActiveTab()
    {
        $this->resetPage();
    }

    public function updatedVendorFilter()
    {
        $this->resetPage();
    }

    public function updatedProyekFilter()
    {
        $this->resetPage();
    }

    public function updatedDateRange()
    {
        if ($this->dateRange !== 'custom') {
            $this->setDateRange();
        }
        $this->resetPage();
    }

    public function updatedStartDate()
    {
        $this->dateRange = 'custom';
        $this->resetPage();
    }
    public function updatedEndDate()
    {
        $this->dateRange = 'custom';
        $this->resetPage();
    }
    public function updatedSearch()
    {
        $this->resetPage();
    }
    public function updatedBranchFilter()
    {
        $this->resetPage();
    }

    private function setDateRange()
    {
        $now = now();
        switch ($this->dateRange) {
            case 'today':
                $this->startDate = $now->copy()->startOfDay()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfDay()->format('Y-m-d');
                break;
            case 'yesterday':
                $this->startDate = $now->copy()->subDay()->startOfDay()->format('Y-m-d');
                $this->endDate = $now->copy()->subDay()->endOfDay()->format('Y-m-d');
                break;
            case 'this_week':
                $this->startDate = $now->copy()->startOfWeek()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfWeek()->format('Y-m-d');
                break;
            case 'last_30_days':
                $this->startDate = $now->copy()->subDays(29)->startOfDay()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfDay()->format('Y-m-d');
                break;
            case 'this_month':
                $this->startDate = $now->copy()->startOfMonth()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfMonth()->format('Y-m-d');
                break;
            case 'last_month':
                $this->startDate = $now->copy()->subMonth()->startOfMonth()->format('Y-m-d');
                $this->endDate = $now->copy()->subMonth()->endOfMonth()->format('Y-m-d');
                break;
            case 'this_year':
                $this->startDate = $now->copy()->startOfYear()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfYear()->format('Y-m-d');
                break;
        }
    }

    private function buildBaseOrdersQuery()
    {
        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();

        return Order::query()
            ->whereBetween('orders.order_date', [$start, $end])
            ->whereIn('orders.order_status', ['COMPLETED', 'piutang'])
            ->when($this->search, function ($query) {
                if ($this->activeTab === 'transactions') {
                    $query->where(function ($q) {
                        $q->where('orders.order_number', 'like', '%' . $this->search . '%')
                            ->orWhere('orders.accurate_invoice_no', 'like', '%' . $this->search . '%')
                            ->orWhereHas('user', function ($qc) {
                                $qc->where('name', 'like', '%' . $this->search . '%');
                            })
                            ->orWhereHas('salesBy', function ($qs) {
                                $qs->where('name', 'like', '%' . $this->search . '%');
                            });
                    });
                }
            })
            ->when($this->branchFilter, function ($query) {
                $query->where('orders.shipping_address_snapshot->store', $this->branchFilter);
            })
            ->when($this->vendorFilter, function ($query) {
                if ($this->vendorFilter === 'unknown') {
                    $query->whereHas('items', function ($qi) {
                        $qi->where(function ($sub) {
                            $sub->whereNull('vendor_name')
                                ->orWhere('vendor_name', '')
                                ->orWhere('vendor_name', 'Vendor tidak ditemukan')
                                ->orWhere('vendor_name', 'Tanpa Vendor / Unknown');
                        })->where(function ($sub2) {
                            $sub2->whereNull('serial_number')->orWhere('serial_number', '');
                        });
                    });
                } else {
                    $targetVendor = $this->vendorFilter;
                    $snList = \App\Models\ProductSerialNumber::whereHas('vendor', function ($qv) use ($targetVendor) {
                        $qv->where('vendor_name', $targetVendor);
                    })->pluck('serial_number')->all();

                    $query->whereHas('items', function ($qi) use ($targetVendor, $snList) {
                        $qi->where(function ($qSub) use ($targetVendor, $snList) {
                            $qSub->where('vendor_name', 'like', '%' . $targetVendor . '%');

                            if (!empty($snList)) {
                                $qSub->orWhereHas('serialNumbers', function ($qsn) use ($snList) {
                                    $qsn->whereIn('serial_number', $snList);
                                });
                                foreach (array_chunk($snList, 500) as $chunk) {
                                    $qSub->orWhereIn('order_items.serial_number', $chunk);
                                }
                            }
                        });
                    });
                }
            })
            ->when(!empty($this->proyekFilter), function ($query) {
                $query->whereHas('items', function ($iq) {
                    $iq->whereHasMorph('variant', [\App\Models\ProductAccurate::class], function ($vq) {
                        $vq->whereIn('proyek', $this->proyekFilter);
                    });
                });
            })
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($query) {
                $query->where('orders.business_unit_id', $this->businessUnitFilter);
            });
    }

    public function getOrdersQueryProperty()
    {
        return $this->buildBaseOrdersQuery()
            ->with(['user', 'salesBy', 'payments.paymentMethod', 'payments.paymentMethodRate', 'items.variant', 'promos'])
            ->latest('orders.order_date');
    }

    private function extractItemSerialNumbers($item): array
    {
        $sns = array_values(array_filter(array_map('trim', explode(',', (string) ($item->serial_number ?? '')))));
        if (empty($sns) && $item->relationLoaded('serialNumbers')) {
            $sns = $item->serialNumbers
                ->pluck('serial_number')
                ->map(fn($sn) => trim((string) $sn))
                ->filter()
                ->values()
                ->all();
        }
        return $sns;
    }

    /**
     * Prefetch metadata vendor/HPP serial number khusus 1 batch order agar hemat memori
     * dan tidak melampaui batas placeholder MySQL WHERE IN pada rentang 1 tahun.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection, 2: \Illuminate\Support\Collection, 3: \Illuminate\Support\Collection, 4: \Illuminate\Support\Collection}
     */
    private function prefetchSnMetaForOrders($orders): array
    {
        $allSns = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                foreach ($this->extractItemSerialNumbers($item) as $sn) {
                    $allSns[$sn] = true;
                }
            }
        }

        if (empty($allSns)) {
            return [collect(), collect(), collect(), collect(), collect()];
        }

        $snList = array_keys($allSns);
        $snVendors = collect();
        $snVendorsByBu = collect();
        $sellPhones = collect();
        $sellPhonesByBu = collect();
        $inspections = collect();

        foreach (array_chunk($snList, 500) as $snChunk) {
            foreach (\App\Models\ProductSerialNumber::select(['id', 'serial_number', 'business_unit_id', 'vendor_id', 'hpp'])
                ->with('vendor:id,vendor_name')
                ->whereIn('serial_number', $snChunk)
                ->get() as $row) {
                $buKey = ($row->business_unit_id ?? '') . '|' . $row->serial_number;
                if (!$snVendorsByBu->has($buKey)) {
                    $snVendorsByBu->put($buKey, $row);
                }
                if (!$snVendors->has($row->serial_number)) {
                    $snVendors->put($row->serial_number, $row);
                } else {
                    $existing = $snVendors->get($row->serial_number);
                    $existingScore = ($existing->vendor ? 2 : 0) + ((float) ($existing->hpp ?? 0) > 0 ? 1 : 0);
                    $rowScore = ($row->vendor ? 2 : 0) + ((float) ($row->hpp ?? 0) > 0 ? 1 : 0);
                    if ($rowScore > $existingScore) {
                        $snVendors->put($row->serial_number, $row);
                    }
                }
            }

            foreach (\App\Models\SellPhone::select(['id', 'imei', 'business_unit_id', 'user_id', 'bank_account_name', 'appraised_value'])
                ->with('user:id,name')
                ->whereIn('imei', $snChunk)
                ->where('status', 'COMPLETED')
                ->orderByDesc('id')
                ->get() as $sp) {
                $buKey = ($sp->business_unit_id ?? '') . '|' . $sp->imei;
                if (!$sellPhonesByBu->has($buKey)) {
                    $sellPhonesByBu->put($buKey, $sp);
                }
                if (!$sellPhones->has($sp->imei)) {
                    $sellPhones->put($sp->imei, $sp);
                }
            }

            foreach (\App\Models\DeviceInspection::select(['id', 'imei', 'inspectable_type', 'inspectable_id'])
                ->with([
                    'inspectable.purchaseOrder:id,vendor_id',
                    'inspectable.purchaseOrder.vendor:id,vendor_name',
                ])
                ->whereIn('imei', $snChunk)
                ->where('inspectable_type', \App\Models\PurchaseOrderItem::class)
                ->orderByDesc('id')
                ->get() as $insp) {
                if (!$inspections->has($insp->imei)) {
                    $inspections->put($insp->imei, $insp);
                }
            }
        }

        return [$snVendors, $sellPhones, $inspections, $snVendorsByBu, $sellPhonesByBu];
    }

    /**
     * Resolusi vendor & HPP asli per 1 IMEI/SN dengan prioritas Buyback (same-BU) -> PO Inspection -> ProductSerialNumber (same-BU lalu fallback cross-BU).
     *
     * @return array{vendor: string|null, hpp: float}
     */
    private function resolveSingleSnVendorAndHpp(
        string $sn,
        ?int $orderBuId,
        bool $allowCrossBuBuyback,
        $inspections,
        $sellPhones,
        $sellPhonesByBu,
        $snVendors,
        $snVendorsByBu
    ): array {
        $vendor = null;
        $hpp = 0.0;
        $buKey = ($orderBuId ?: '') . '|' . $sn;

        // 1. Buyback / SellPhone
        $sp = ($orderBuId && $sellPhonesByBu->has($buKey))
            ? $sellPhonesByBu->get($buKey)
            : ($allowCrossBuBuyback ? $sellPhones->get($sn) : null);

        if ($sp) {
            $customerName = $sp->bank_account_name ?: ($sp->user?->name ?? 'Customer');
            $vendor = 'Customer: ' . $customerName;
            if ((float) ($sp->appraised_value ?? 0) > 0) {
                $hpp = (float) $sp->appraised_value;
            }
        }

        // 2. PO Inspection
        $insp = $inspections->get($sn);
        if ($insp && $insp->inspectable?->purchaseOrder?->vendor) {
            if (!$vendor) {
                $vendor = $insp->inspectable->purchaseOrder->vendor->vendor_name;
            }
            if ($hpp <= 0 && (float) ($insp->inspectable->unit_price ?? 0) > 0) {
                $hpp = (float) $insp->inspectable->unit_price;
            }
        }

        // 3. ProductSerialNumber (same-BU dulu, lalu fallback cross-BU)
        $psn = ($orderBuId && $snVendorsByBu->has($buKey))
            ? $snVendorsByBu->get($buKey)
            : $snVendors->get($sn);

        if ($psn) {
            if (!$vendor && $psn->vendor?->vendor_name) {
                $vendor = $psn->vendor->vendor_name;
            }
            if ($hpp <= 0 && (float) ($psn->hpp ?? 0) > 0) {
                $hpp = (float) $psn->hpp;
            }
        }

        if ($orderBuId && $snVendorsByBu->has($buKey) && $snVendors->has($sn)) {
            $fallbackPsn = $snVendors->get($sn);
            if (!$vendor && $fallbackPsn?->vendor?->vendor_name) {
                $vendor = $fallbackPsn->vendor->vendor_name;
            }
            if ($hpp <= 0 && (float) ($fallbackPsn?->hpp ?? 0) > 0) {
                $hpp = (float) $fallbackPsn->hpp;
            }
        }

        return [
            'vendor' => $vendor,
            'hpp' => $hpp,
        ];
    }

    private function allocateAmountAcrossSlots(float $total, int $slotCount, int $idx, float &$tracker): float
    {
        if ($slotCount <= 1 || $idx === $slotCount - 1) {
            return $total - $tracker;
        }

        $part = round($total / $slotCount);
        $tracker += $part;
        return $part;
    }

    private function streamTransactionsRows(callable $onRow): void
    {
        $this->buildBaseOrdersQuery()
            ->with([
                'user.profile',
                'salesBy',
                'payments.paymentMethod',
                'payments.paymentMethodRate',
                'handledBy',
                'items.variant',
                'items.promos',
                'promos.skus',
                'promos.bundleSkus',
            ])
            ->chunkByIdDesc(350, function ($orders) use ($onRow) {
                [$snVendors, $sellPhones, $inspections] = $this->prefetchSnMetaForOrders($orders);

                foreach ($orders as $order) {
                    $branch = $order->shipping_address_snapshot['store'] ?? 'Unknown';

                    $orderPayments = [];
                    if ($order->payments && $order->payments->count() > 0) {
                        foreach ($order->payments as $payment) {
                            $pmName = $payment->paymentMethod ? $payment->paymentMethod->name : 'Unknown Payment';
                            $pmrPct = $payment->paymentMethodRate ? $payment->paymentMethodRate->mdr_percentage : 0;
                            $pmrName = $payment->paymentMethodRate ? $payment->paymentMethodRate->name : '-';
                            $mdrAmt = round(($payment->amount * $pmrPct) / 100);

                            $key = $pmName . '|' . $pmrPct . '|' . $pmrName;
                            if (!isset($orderPayments[$key])) {
                                $orderPayments[$key] = [
                                    'name' => $pmName,
                                    'amount' => 0,
                                    'mdr_pct' => $pmrPct,
                                    'mdr_amount' => 0,
                                    'mdr_name' => $pmrName,
                                    'no_kontrak' => $payment->no_kontrak ?? '-'
                                ];
                            }
                            $orderPayments[$key]['amount'] += $payment->amount;
                            $orderPayments[$key]['mdr_amount'] += $mdrAmt;
                        }
                    } else {
                        $defaultPaymentName = 'Unknown Payment';
                        if (str_starts_with($order->order_number, 'RET-')) {
                            $defaultPaymentName = 'Sales Return (Accurate)';
                        } elseif (str_starts_with($order->order_number, 'WR-')) {
                            $defaultPaymentName = 'Ganti Unit (Accurate)';
                        }

                        $key = $defaultPaymentName . '|0|-';
                        $orderPayments[$key] = [
                            'name' => $defaultPaymentName,
                            'amount' => $order->grand_total,
                            'mdr_pct' => 0,
                            'mdr_amount' => 0,
                            'mdr_name' => '-',
                            'no_kontrak' => '-'
                        ];
                    }
                    $orderPayments = array_values($orderPayments);

                    $itemPromoData = [];
                    $totalOrderActualSubtotal = 0;
                    $itemCount = $order->items->count();

                    foreach ($order->items as $item) {
                        $itemPromosTotal = $item->promos->sum('pivot.discount_amount');
                        $promoNamesArray = $item->promos->pluck('name')->unique()->toArray();
                        $promoNamesStr = !empty($promoNamesArray) ? implode(', ', $promoNamesArray) : '-';

                        $actualItemSubtotal = $item->subtotal - ($item->discount_amount ?? 0) - $itemPromosTotal;

                        $itemPromoData[$item->id] = [
                            'promo_names' => $promoNamesStr,
                            'promo_total' => $itemPromosTotal,
                            'actual_subtotal' => $actualItemSubtotal
                        ];

                        $totalOrderActualSubtotal += $actualItemSubtotal;
                    }

                    if ($totalOrderActualSubtotal == 0) $totalOrderActualSubtotal = 1;

                    $allocatedPaymentsTracker = [];
                    $allocatedMdrTracker = [];
                    $allocatedCouponTracker = 0;
                    $allocatedLoyaltyTracker = 0;
                    $currentIndex = 0;

                    $orderCouponDiscount = (float)($order->coupon_discount_amount ?? 0);
                    $orderLoyaltyDiscount = (float)($order->loyalty_discount_amount ?? 0);
                    $orderCouponCode = $order->coupon_code ?: '-';

                    if ($itemCount > 0) {
                        foreach ($order->items as $item) {
                            $currentIndex++;
                            $isLastItem = ($currentIndex === $itemCount);

                            $actualItemSubtotal = $itemPromoData[$item->id]['actual_subtotal'];
                            $weight = $actualItemSubtotal / $totalOrderActualSubtotal;

                            if ($isLastItem) {
                                $itemCouponDiscount = max(0, $orderCouponDiscount - $allocatedCouponTracker);
                                $itemLoyaltyDiscount = max(0, $orderLoyaltyDiscount - $allocatedLoyaltyTracker);
                            } else {
                                $itemCouponDiscount = round($orderCouponDiscount * $weight);
                                $allocatedCouponTracker += $itemCouponDiscount;

                                $itemLoyaltyDiscount = round($orderLoyaltyDiscount * $weight);
                                $allocatedLoyaltyTracker += $itemLoyaltyDiscount;
                            }

                            $variant = $item->variant;
                            $sku = $variant?->item_no ?? $variant?->sku ?? $variant?->accurateData?->item_no ?? '-';
                            $name = $variant?->name ?? $variant?->product?->name ?? $item->product_name ?? 'Unknown Product';
                            $merk = $variant?->brandName ?? $variant?->accurateData?->brandName ?? $variant?->product?->brand?->name ?? 'Unknown';
                            $category = $variant?->categoryName ?? $variant?->accurateData?->categoryName ?? 'Unknown';
                            $snList = array_filter(array_map('trim', explode(',', $item->serial_number ?? '')));
                            $vendor = '-';
                            $itemModal = 0;

                            if (!empty($item->vendor_name) && $item->vendor_name !== 'Vendor tidak ditemukan') {
                                $vendor = $item->vendor_name;
                                if (!empty($snList)) {
                                    foreach ($snList as $sn) {
                                        $snHpp = (float)($snVendors->get($sn)?->hpp ?? 0);
                                        $itemModal += ($item->qty < 0) ? -$snHpp : $snHpp;
                                    }
                                } else {
                                    $baseCost = (float)($variant?->base_cost ?? $variant?->accurateData?->base_cost ?? 0);
                                    $itemModal = $baseCost * (float)$item->qty;
                                }
                            } elseif (!empty($snList)) {
                                $vendorNames = [];
                                foreach ($snList as $sn) {
                                    $snHpp = 0;
                                    if (isset($inspections[$sn]) && $inspections[$sn]->inspectable?->purchaseOrder?->vendor) {
                                        $vendorNames[] = $inspections[$sn]->inspectable->purchaseOrder->vendor->vendor_name;
                                    } elseif (isset($sellPhones[$sn])) {
                                        $sp = $sellPhones[$sn];
                                        $customerName = $sp->bank_account_name ?: ($sp->user?->name ?? 'Customer');
                                        $vendorNames[] = 'Customer: ' . $customerName;
                                        if ((float)$sp->appraised_value > 0) {
                                            $snHpp = (float)$sp->appraised_value;
                                        }
                                    } elseif ($snVendors->has($sn) && $snVendors->get($sn)->vendor) {
                                        $vendorNames[] = $snVendors->get($sn)->vendor->vendor_name;
                                    }

                                    if ($snHpp <= 0) {
                                        $snHpp = (float)($snVendors->get($sn)?->hpp ?? 0);
                                    }
                                    $itemModal += ($item->qty < 0) ? -$snHpp : $snHpp;
                                }
                                $vendorNames = array_unique(array_filter($vendorNames));
                                $vendor = !empty($vendorNames) ? implode(', ', $vendorNames) : ($variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? '-');
                            } else {
                                $baseCost = (float)($variant?->base_cost ?? $variant?->accurateData?->base_cost ?? 0);
                                $itemModal = $baseCost * (float)$item->qty;
                                $vendor = $variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? '-';
                            }

                            $itemHpp = (isset($item->unit_hpp) && (float)$item->unit_hpp != 0)
                                ? (float)$item->unit_hpp
                                : ($item->qty != 0 ? round($itemModal / abs($item->qty), 2) : $itemModal);

                            $promoNamesStr = $itemPromoData[$item->id]['promo_names'];
                            $itemPromosTotal = $itemPromoData[$item->id]['promo_total'];
                            $penjualanBersih = round($actualItemSubtotal - $itemCouponDiscount - $itemLoyaltyDiscount);
                            $proyek = $variant?->proyek ?? '-';

                            $rowData = [
                                $order->order_date ? $order->order_date->format('d-m-Y') : $order->created_at->format('d-m-Y'),
                                $order->order_number,
                                $order->accurate_invoice_no ?? '-',
                                $order->accurate_so_number ?? '-',
                                $order->handledBy ? $order->handledBy->name : '-',
                                $order->salesBy ? $order->salesBy->name : '-',
                                $order->user ? $order->user->name : 'Walk-in',
                                $order->user && $order->user->profile ? ($order->user->profile->phone_number ?? '-') : '-',
                                $branch,
                                $proyek,
                                $sku,
                                $name,
                                $merk,
                                $category,
                                $vendor,
                                $item->serial_number ?? '-',
                                str_replace(["\n", "\r", "\t"], ' ', $order->notes ?? ''),
                                $item->qty,
                                $item->price_at_checkout,
                                $item->discount_amount ?? 0,
                                $promoNamesStr,
                                $itemPromosTotal,
                                $orderCouponCode,
                                $itemCouponDiscount,
                                $itemLoyaltyDiscount,
                                $item->subtotal,
                                $penjualanBersih,
                                $itemHpp,
                            ];

                            $itemTotalPembayaranKotor = 0;
                            for ($i = 0; $i < 4; $i++) {
                                if (isset($orderPayments[$i])) {
                                    $upm = $orderPayments[$i];

                                    if ($isLastItem) {
                                        $allocatedNominalKotor = $upm['amount'] - ($allocatedPaymentsTracker[$i] ?? 0);
                                        $allocatedMdr = $upm['mdr_amount'] - ($allocatedMdrTracker[$i] ?? 0);
                                    } else {
                                        $allocatedNominalKotor = round($upm['amount'] * $weight);
                                        if (!isset($allocatedPaymentsTracker[$i])) $allocatedPaymentsTracker[$i] = 0;
                                        $allocatedPaymentsTracker[$i] += $allocatedNominalKotor;

                                        $allocatedMdr = round($upm['mdr_amount'] * $weight);
                                        if (!isset($allocatedMdrTracker[$i])) $allocatedMdrTracker[$i] = 0;
                                        $allocatedMdrTracker[$i] += $allocatedMdr;
                                    }

                                    $nominalBersih = $allocatedNominalKotor - $allocatedMdr;

                                    $rowData[] = $upm['name'];
                                    $rowData[] = $nominalBersih;
                                    $rowData[] = $upm['mdr_pct'];
                                    $rowData[] = $allocatedMdr;
                                    $rowData[] = $upm['mdr_name'];
                                    $rowData[] = $upm['no_kontrak'];

                                    $itemTotalPembayaranKotor += $allocatedNominalKotor;
                                } else {
                                    $rowData[] = '-';
                                    $rowData[] = 0;
                                    $rowData[] = 0;
                                    $rowData[] = 0;
                                    $rowData[] = '-';
                                    $rowData[] = '-';
                                }
                            }

                            $rowData[] = $itemTotalPembayaranKotor;
                            $onRow($rowData);
                        }
                    } else {
                        $promoNames = $order->promos->pluck('name')->toArray();
                        $promoNamesStr = !empty($promoNames) ? implode(', ', $promoNames) : '-';
                        $itemPromosTotal = $order->promos->sum('pivot.discount_applied');

                        $rowData = [
                            $order->order_date ? $order->order_date->format('d-m-Y') : $order->created_at->format('d-m-Y'),
                            $order->order_number,
                            $order->accurate_invoice_no ?? '-',
                            $order->accurate_so_number ?? '-',
                            $order->handledBy ? $order->handledBy->name : '-',
                            $order->salesBy ? $order->salesBy->name : '-',
                            $order->user ? $order->user->name : 'Walk-in',
                            $order->user && $order->user->profile ? ($order->user->profile->phone_number ?? '-') : '-',
                            $branch,
                            '-',
                            '-',
                            '-',
                            '-',
                            '-',
                            '-',
                            str_replace(["\n", "\r", "\t"], ' ', $order->notes ?? ''),
                            0,
                            0,
                            0,
                            $promoNamesStr,
                            $itemPromosTotal,
                            $order->coupon_code ?: '-',
                            (float)($order->coupon_discount_amount ?? 0),
                            (float)($order->loyalty_discount_amount ?? 0),
                            0,
                            0,
                            0,
                        ];

                        $itemTotalPembayaranKotor = 0;
                        for ($i = 0; $i < 4; $i++) {
                            if (isset($orderPayments[$i])) {
                                $upm = $orderPayments[$i];
                                $nominalBersih = round($upm['amount'] - $upm['mdr_amount']);

                                $rowData[] = $upm['name'];
                                $rowData[] = $nominalBersih;
                                $rowData[] = $upm['mdr_pct'];
                                $rowData[] = $upm['mdr_amount'];
                                $rowData[] = $upm['mdr_name'];
                                $rowData[] = $upm['no_kontrak'];

                                $itemTotalPembayaranKotor += $upm['amount'];
                            } else {
                                $rowData[] = '-';
                                $rowData[] = 0;
                                $rowData[] = 0;
                                $rowData[] = 0;
                                $rowData[] = '-';
                                $rowData[] = '-';
                            }
                        }

                        $rowData[] = $itemTotalPembayaranKotor;
                        $onRow($rowData);
                    }
                }

                unset($orders, $snVendors, $sellPhones, $inspections);
            }, 'orders.id', 'id');
    }

    public function exportCsvOpsi3()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $csvFileName = 'laporan_penjualan_' . $this->startDate . '_sd_' . $this->endDate . '.csv';
        $separator = $this->csvSeparator;

        return response()->streamDownload(function () use ($separator) {
            $file = fopen('php://output', 'w');

            fputcsv($file, [
                'TANGGAL',
                'NO. ORDER',
                'NO. INVOICE',
                'NO. SALES ORDER(SO)',
                'KASIR',
                'SALES',
                'PELANGGAN',
                'TELEPON',
                'CABANG',
                'PROYEK',
                'SKU',
                'NAMA PRODUK',
                'MERK PRODUK',
                'CATEGORY',
                'VENDOR',
                'SN (SerialNumber)',
                'CATATAN',
                'QTY',
                'HARGA SATUAN (Rp)',
                'DISKON ITEM (Rp)',
                'NAMA PROMO',
                'DISKON PROMO (Rp)',
                'KODE VOUCHER',
                'DISKON VOUCHER (Rp)',
                'DISKON POIN (Rp)',
                'SUBTOTAL ITEM (Rp)',
                'PENJUALAN BERSIH',
                'MODAL (Rp)',
                'METODE 1',
                'NOMINAL 1 (Rp)',
                'MDR 1 (%)',
                'BEBAN MDR 1 (Rp)',
                'TIPE BEBAN MDR 1',
                'NO KONTRAK 1',
                'METODE 2',
                'NOMINAL 2 (Rp)',
                'MDR 2 (%)',
                'BEBAN MDR 2 (Rp)',
                'TIPE BEBAN MDR 2',
                'NO KONTRAK 2',
                'METODE 3',
                'NOMINAL 3 (Rp)',
                'MDR 3 (%)',
                'BEBAN MDR 3 (Rp)',
                'TIPE BEBAN MDR 3',
                'NO KONTRAK 3',
                'METODE 4',
                'NOMINAL 4 (Rp)',
                'MDR 4 (%)',
                'BEBAN MDR 4 (Rp)',
                'TIPE BEBAN MDR 4',
                'NO KONTRAK 4',
                'TOTAL PEMBAYARAN'
            ], $separator);

            $this->streamTransactionsRows(function (array $row) use ($file, $separator) {
                fputcsv($file, $row, $separator);
            });

            fclose($file);
        }, $csvFileName);
    }

    public function exportExcelOpsi3()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $rows = [];
        $exceededLimit = false;
        $maxExcelRows = 25000;

        $this->streamTransactionsRows(function (array $row) use (&$rows, &$exceededLimit, $maxExcelRows) {
            if (count($rows) >= $maxExcelRows) {
                $exceededLimit = true;
                return;
            }
            $rows[] = $row;
        });

        if ($exceededLimit) {
            $this->dispatch('toast', title: 'Data Terlalu Besar untuk Excel', message: 'Jumlah baris melebihi 25.000 baris. Gunakan tombol Export CSV untuk mengunduh seluruh data 1 tahun tanpa batas memori.', type: 'warning');
            return;
        }

        $excelFileName = 'laporan_penjualan_' . $this->startDate . '_sd_' . $this->endDate . '.xlsx';

        return Excel::download(new SalesReportExport($rows), $excelFileName);
    }

    public function openSyncModal()
    {
        $bu = \App\Models\BusinessUnit::find(Auth::user()->getActiveBusinessUnitId());
        $this->syncBuCode = $bu?->code ?? 'syihab';
        $this->syncStartDate = $this->startDate;
        $this->syncEndDate = $this->endDate;
        $this->syncPreviewData = null;
        $this->syncResultMessage = null;
        $this->showSyncModal = true;
        $this->loadSyncPreview();
    }

    public function closeSyncModal()
    {
        $this->showSyncModal = false;
        $this->syncPreviewData = null;
        $this->syncResultMessage = null;
    }

    public function loadSyncPreview()
    {
        $this->isSyncLoading = true;
        $this->syncResultMessage = null;

        Log::info("[SalesReport] Memulai loadSyncPreview Accurate", [
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'active_bu_id' => Auth::user()?->getActiveBusinessUnitId(),
            'selected_bu_code' => $this->syncBuCode,
            'sync_start_date' => $this->syncStartDate,
            'sync_end_date' => $this->syncEndDate,
        ]);

        try {
            $syncService = app(\App\Services\AccurateReturnSyncService::class);
            $this->syncPreviewData = $syncService->previewReturns($this->syncStartDate, $this->syncEndDate, $this->syncBuCode);

            Log::info("[SalesReport] loadSyncPreview Accurate Berhasil", [
                'total_count' => $this->syncPreviewData['summary']['total_count'] ?? 0,
                'ready_to_sync_count' => $this->syncPreviewData['summary']['ready_to_sync_count'] ?? 0,
                'already_synced_count' => $this->syncPreviewData['summary']['already_synced_count'] ?? 0,
                'ready_to_sync_total_amount' => $this->syncPreviewData['summary']['ready_to_sync_total_amount'] ?? 0,
            ]);
        } catch (\Exception $e) {
            Log::error("[SalesReport] loadSyncPreview Accurate Gagal: " . $e->getMessage(), [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->syncResultMessage = "Gagal memuat pratinjau dari Accurate: " . $e->getMessage();
            $this->syncResultType = 'error';
            $this->syncPreviewData = null;
        } finally {
            $this->isSyncLoading = false;
        }
    }

    public function executeSyncReturns()
    {
        $this->isSyncLoading = true;
        $this->syncResultMessage = null;

        Log::info("[SalesReport] Memulai eksekusi executeSyncReturns Accurate", [
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'active_bu_id' => Auth::user()?->getActiveBusinessUnitId(),
            'selected_bu_code' => $this->syncBuCode,
            'sync_start_date' => $this->syncStartDate,
            'sync_end_date' => $this->syncEndDate,
        ]);

        try {
            $syncService = app(\App\Services\AccurateReturnSyncService::class);
            $result = $syncService->syncAllReturns($this->syncStartDate, $this->syncEndDate, $this->syncBuCode, Auth::id());

            $syncedCount = $result['synced_count'];
            $skippedCount = $result['skipped_count'] ?? 0;
            $failedCount = $result['failed_count'] ?? 0;
            $totalAmountFormatted = number_format($result['total_synced_amount'], 0, ',', '.');

            Log::info("[SalesReport] Eksekusi executeSyncReturns Accurate Selesai", [
                'synced_count' => $syncedCount,
                'skipped_count' => $skippedCount,
                'failed_count' => $failedCount,
                'total_synced_amount' => $result['total_synced_amount'],
                'synced_items' => $result['synced_items'],
                'skipped_items' => $result['skipped_items'],
                'failed_items' => $result['failed_items'],
            ]);

            // Otomatis sesuaikan filter tanggal tabel utama agar data retur yang baru ditarik langsung terlihat
            $this->startDate = $this->syncStartDate;
            $this->endDate = $this->syncEndDate;
            $this->dateRange = 'custom';

            $bu = BusinessUnit::where('code', $this->syncBuCode)->first();
            $activeBuId = Auth::user()?->getActiveBusinessUnitId();

            $msg = "Berhasil menyinkronkan {$syncedCount} transaksi retur (Total Nilai: Rp {$totalAmountFormatted}) untuk periode {$this->syncStartDate} s/d {$this->syncEndDate}. Filter tabel otomatis disesuaikan!";

            if ($bu && $activeBuId != $bu->id) {
                $msg .= " (Perhatian: Unit Usaha aktif Anda saat ini berbeda dengan '{$bu->name}'. Silakan beralih ke Unit Usaha '{$bu->name}' untuk melihat data ini pada tabel).";
                Log::warning("[SalesReport] Unit Usaha aktif user (ID: {$activeBuId}) tidak sama dengan Unit Usaha yang disinkronkan (ID: {$bu->id} - {$bu->name})");
            }

            $this->syncResultMessage = $msg;
            $this->syncResultType = 'success';

            // Reload preview data to show synced state
            $this->syncPreviewData = $syncService->previewReturns($this->syncStartDate, $this->syncEndDate, $this->syncBuCode);

            // Naikkan versi cache laporan agar data retur yang baru disinkronkan langsung tampil
            Cache::put('sales_report_cache_ver', ((int) Cache::get('sales_report_cache_ver', 1)) + 1, 86400);

            // Reset pagination for main table
            $this->resetPage();
        } catch (\Exception $e) {
            Log::error("[SalesReport] Error saat executeSyncReturns Accurate: " . $e->getMessage(), [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->syncResultMessage = "Terjadi kesalahan saat sinkronisasi: " . $e->getMessage();
            $this->syncResultType = 'error';
        } finally {
            $this->isSyncLoading = false;
        }
    }

    private function streamVendorRows(callable $onRow): void
    {
        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();

        Order::with(['items.variant', 'items.promos', 'user', 'salesBy', 'handledBy'])
            ->whereBetween('orders.order_date', [$start, $end])
            ->whereIn('orders.order_status', ['COMPLETED', 'piutang'])
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($query) {
                $query->where('orders.business_unit_id', $this->businessUnitFilter);
            })
            ->when($this->branchFilter, function ($query) {
                $query->where('orders.shipping_address_snapshot->store', $this->branchFilter);
            })
            ->when(!empty($this->proyekFilter), function ($query) {
                $query->whereHas('items', function ($iq) {
                    $iq->whereHasMorph('variant', [\App\Models\ProductAccurate::class], function ($vq) {
                        $vq->whereIn('proyek', $this->proyekFilter);
                    });
                });
            })
            ->chunkByIdDesc(350, function ($orders) use ($onRow) {
                [$snVendors, $sellPhones, $inspections] = $this->prefetchSnMetaForOrders($orders);

                foreach ($orders as $order) {
                    $branch = $order->shipping_address_snapshot['store'] ?? 'Unknown';

                    foreach ($order->items as $item) {
                        $variant = $item->variant;
                        $sku = $variant?->item_no ?? $variant?->sku ?? '-';
                        $productName = $variant?->name ?? $variant?->product?->name ?? $item->product_name ?? 'Unknown Product';

                        $itemPromosTotal = $item->promos->sum('pivot.discount_amount');
                        $actualItemSubtotal = $item->subtotal - ($item->discount_amount ?? 0) - $itemPromosTotal;
                        $penjualanBersih = round($actualItemSubtotal / 1.11);

                        $vendorNames = [];
                        $itemModal = 0;

                        if (!empty($item->vendor_name) && $item->vendor_name !== 'Vendor tidak ditemukan') {
                            $vendorDisplay = $item->vendor_name;
                            if ($item->serial_number) {
                                $sns = array_filter(array_map('trim', explode(',', $item->serial_number)));
                                foreach ($sns as $sn) {
                                    $snHpp = (float)($snVendors->get($sn)?->hpp ?? 0);
                                    $itemModal += ($item->qty < 0) ? -$snHpp : $snHpp;
                                }
                            } else {
                                $baseCost = (float)($variant?->base_cost ?? $variant?->accurateData?->base_cost ?? 0);
                                $itemModal = $baseCost * (float)$item->qty;
                            }
                        } elseif ($item->serial_number) {
                            $sns = array_filter(array_map('trim', explode(',', $item->serial_number)));
                            foreach ($sns as $sn) {
                                $snHpp = 0;
                                if (isset($inspections[$sn]) && $inspections[$sn]->inspectable?->purchaseOrder?->vendor) {
                                    $vendorNames[] = $inspections[$sn]->inspectable->purchaseOrder->vendor->vendor_name;
                                } elseif (isset($sellPhones[$sn])) {
                                    $sp = $sellPhones[$sn];
                                    $customerName = $sp->bank_account_name ?: ($sp->user?->name ?? 'Customer');
                                    $vendorNames[] = 'Customer: ' . $customerName;
                                    if ((float)$sp->appraised_value > 0) {
                                        $snHpp = (float)$sp->appraised_value;
                                    }
                                } elseif ($snVendors->has($sn) && $snVendors->get($sn)->vendor) {
                                    $vendorNames[] = $snVendors->get($sn)->vendor->vendor_name;
                                }

                                if ($snHpp <= 0) {
                                    $snHpp = (float)($snVendors->get($sn)?->hpp ?? 0);
                                }
                                $itemModal += ($item->qty < 0) ? -$snHpp : $snHpp;
                            }
                            $vendorNames = array_unique(array_filter($vendorNames));
                            $vendorDisplay = !empty($vendorNames) ? implode(', ', $vendorNames) : ($variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? 'Tanpa Vendor / Unknown');
                        } else {
                            $baseCost = (float)($variant?->base_cost ?? $variant?->accurateData?->base_cost ?? 0);
                            $itemModal = $baseCost * (float)$item->qty;
                            $vendorDisplay = $variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? 'Tanpa Vendor / Unknown';
                        }

                        if ($this->vendorFilter && !str_contains(strtolower($vendorDisplay), strtolower($this->vendorFilter))) {
                            continue;
                        }

                        if ($this->search && $this->activeTab === 'vendor' && !str_contains(strtolower($vendorDisplay), strtolower($this->search))) {
                            continue;
                        }

                        $itemHpp = (isset($item->unit_hpp) && (float)$item->unit_hpp != 0)
                            ? (float)$item->unit_hpp
                            : ($item->qty != 0 ? round($itemModal / abs($item->qty), 2) : $itemModal);

                        $onRow([
                            $vendorDisplay,
                            $branch,
                            $order->order_date ? $order->order_date->format('Y-m-d') : $order->created_at->format('Y-m-d'),
                            $order->order_number,
                            $order->accurate_invoice_no ?? '-',
                            $order->handledBy ? $order->handledBy->name : '-',
                            $order->salesBy ? $order->salesBy->name : '-',
                            $order->user ? $order->user->name : 'Walk-in',
                            $sku,
                            $productName,
                            $item->serial_number ?? '-',
                            $item->qty,
                            str_replace(["\n", "\r", "\t"], ' ', $order->notes ?: ($item->notes ?? '')),
                            $item->price_at_checkout ?? 0,
                            $item->discount_amount ?? 0,
                            $itemPromosTotal,
                            $actualItemSubtotal,
                            $penjualanBersih,
                            $itemHpp,
                        ]);
                    }
                }

                unset($orders, $snVendors, $sellPhones, $inspections);
            }, 'orders.id', 'id');
    }

    public function exportVendorCsv()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $csvFileName = 'laporan_penjualan_per_vendor_' . $this->startDate . '_sd_' . $this->endDate . '.csv';
        $separator = $this->csvSeparator;

        return response()->streamDownload(function () use ($separator) {
            $file = fopen('php://output', 'w');

            fputcsv($file, [
                'VENDOR',
                'CABANG',
                'TANGGAL',
                'NO. ORDER',
                'NO. INVOICE',
                'KASIR',
                'SALES',
                'PELANGGAN',
                'SKU',
                'NAMA PRODUK',
                'SN (SerialNumber)',
                'QTY',
                'CATATAN',
                'HARGA SATUAN (Rp)',
                'DISKON ITEM (Rp)',
                'DISKON PROMO (Rp)',
                'SUBTOTAL ITEM (Rp)',
                'PENJUALAN BERSIH (Rp)',
                'MODAL (Rp)'
            ], $separator);

            $this->streamVendorRows(function (array $row) use ($file, $separator) {
                fputcsv($file, $row, $separator);
            });

            fclose($file);
        }, $csvFileName);
    }

    public function exportVendorExcel()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $rows = [];
        $exceededLimit = false;
        $maxExcelRows = 35000;

        $this->streamVendorRows(function (array $row) use (&$rows, &$exceededLimit, $maxExcelRows) {
            if (count($rows) >= $maxExcelRows) {
                $exceededLimit = true;
                return;
            }
            $rows[] = $row;
        });

        if ($exceededLimit) {
            $this->dispatch('toast', title: 'Data Terlalu Besar untuk Excel', message: 'Jumlah baris melebihi 35.000 baris. Gunakan Export CSV untuk mengunduh seluruh data 1 tahun tanpa batas memori.', type: 'warning');
            return;
        }

        $excelFileName = 'laporan_penjualan_per_vendor_' . $this->startDate . '_sd_' . $this->endDate . '.xlsx';

        return Excel::download(new SalesVendorReportExport($rows), $excelFileName);
    }

    private function matchesUnitDetailFilters(array $unit): bool
    {
        if ($this->vendorFilter) {
            $v = trim((string) ($unit['vendor'] ?? ''));
            if ($this->vendorFilter === 'unknown') {
                if (!in_array($v, ['Tanpa Vendor / Unknown', '-', ''], true)) {
                    return false;
                }
            } else {
                $vf = strtolower(trim($this->vendorFilter));
                if (!str_contains(strtolower($v), $vf)) {
                    return false;
                }
            }
        }

        if ($this->activeTab === 'unit_details' && trim((string) $this->search) !== '') {
            $term = strtolower(trim((string) $this->search));
            $haystack = strtolower(implode(' ', [
                $unit['imei'] ?? '',
                $unit['order_number'] ?? '',
                $unit['invoice_no'] ?? '',
                $unit['so_number'] ?? '',
                $unit['product_name'] ?? '',
                $unit['sku'] ?? '',
                $unit['merk'] ?? '',
                $unit['proyek'] ?? '',
                $unit['vendor'] ?? '',
                $unit['customer_name'] ?? '',
                $unit['sales_name'] ?? '',
                $unit['cashier_name'] ?? '',
                $unit['branch'] ?? '',
            ]));

            if (!str_contains($haystack, $term)) {
                return false;
            }
        }

        return true;
    }

    private function buildUnitDetailOrdersQuery(bool $forExport = false)
    {
        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();

        $relations = $forExport
            ? [
                'user.profile',
                'salesBy',
                'handledBy',
                'businessUnit',
                'payments.paymentMethod',
                'payments.paymentMethodRate',
                'items.variant',
                'items.promos',
                'items.serialNumbers',
            ]
            : [
                'user:id,name',
                'salesBy:id,name',
                'items.variant',
                'items.promos',
                'items.serialNumbers',
            ];

        $query = Order::with($relations)
            ->whereBetween('orders.order_date', [$start, $end])
            ->whereIn('orders.order_status', ['COMPLETED', 'piutang', 'PIUTANG'])
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($q) {
                $q->where('orders.business_unit_id', $this->businessUnitFilter);
            })
            ->when($this->branchFilter, function ($q) {
                $q->where('orders.shipping_address_snapshot->store', $this->branchFilter);
            })
            ->when(!empty($this->proyekFilter), function ($q) {
                $q->whereHas('items', function ($iq) {
                    $iq->whereHasMorph('variant', [\App\Models\ProductAccurate::class], function ($vq) {
                        $vq->whereIn('proyek', $this->proyekFilter);
                    });
                });
            });

        // Pushdown superset filter vendor ke SQL (tidak menyaring 'unknown' agar 0 false negative)
        if ($this->vendorFilter && $this->vendorFilter !== 'unknown') {
            $vLike = '%' . trim((string) $this->vendorFilter) . '%';
            $customerTerm = preg_replace('/^customer:\s*/i', '', trim((string) $this->vendorFilter));
            $cLike = '%' . ($customerTerm !== '' ? $customerTerm : trim((string) $this->vendorFilter)) . '%';

            $query->whereHas('items', function ($iq) use ($vLike, $cLike) {
                $iq->where(function ($sub) use ($vLike, $cLike) {
                    $sub->where('order_items.vendor_name', 'like', $vLike)
                        ->orWhereHasMorph('variant', [\App\Models\ProductAccurate::class], function ($vq) use ($vLike) {
                            $vq->where('vendor_name', 'like', $vLike);
                        })
                        ->orWhereExists(function ($ex) use ($vLike) {
                            $ex->select(DB::raw(1))
                                ->from('order_item_serial_numbers as oisn')
                                ->join('product_serial_numbers as psn', 'psn.serial_number', '=', 'oisn.serial_number')
                                ->join('vendors as vnd', 'vnd.id', '=', 'psn.vendor_id')
                                ->whereColumn('oisn.order_item_id', 'order_items.id')
                                ->where('vnd.vendor_name', 'like', $vLike);
                        })
                        ->orWhereExists(function ($ex) use ($vLike) {
                            $ex->select(DB::raw(1))
                                ->from('order_item_serial_numbers as oisn')
                                ->join('device_inspections as di', 'di.imei', '=', 'oisn.serial_number')
                                ->join('purchase_order_items as poi', 'poi.id', '=', 'di.inspectable_id')
                                ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
                                ->join('vendors as vnd', 'vnd.id', '=', 'po.vendor_id')
                                ->whereColumn('oisn.order_item_id', 'order_items.id')
                                ->where('di.inspectable_type', \App\Models\PurchaseOrderItem::class)
                                ->where('vnd.vendor_name', 'like', $vLike);
                        })
                        ->orWhereExists(function ($ex) use ($cLike) {
                            $ex->select(DB::raw(1))
                                ->from('order_item_serial_numbers as oisn')
                                ->join('sell_phones as sp', 'sp.imei', '=', 'oisn.serial_number')
                                ->leftJoin('users as spu', 'spu.id', '=', 'sp.user_id')
                                ->whereColumn('oisn.order_item_id', 'order_items.id')
                                ->where('sp.status', 'COMPLETED')
                                ->where(function ($sw) use ($cLike) {
                                    $sw->where('sp.bank_account_name', 'like', $cLike)
                                        ->orWhere('spu.name', 'like', $cLike);
                                });
                        });
                });
            });
        }

        // Pushdown superset pencarian ke SQL khusus tab Detail Per Unit (IMEI)
        if ($this->activeTab === 'unit_details' && trim((string) $this->search) !== '') {
            $term = trim((string) $this->search);
            $like = '%' . $term . '%';
            $customerSearch = preg_replace('/^customer:\s*/i', '', $term);
            $cLike = '%' . ($customerSearch !== '' ? $customerSearch : $term) . '%';

            $query->where(function ($sq) use ($like, $cLike) {
                $sq->where('orders.order_number', 'like', $like)
                    ->orWhere('orders.accurate_invoice_no', 'like', $like)
                    ->orWhere('orders.accurate_so_number', 'like', $like)
                    ->orWhere('orders.shipping_address_snapshot', 'like', $like)
                    ->orWhereHas('user', fn($u) => $u->where('name', 'like', $like))
                    ->orWhereHas('salesBy', fn($u) => $u->where('name', 'like', $like))
                    ->orWhereHas('handledBy', fn($u) => $u->where('name', 'like', $like))
                    ->orWhereHas('items', function ($iq) use ($like, $cLike) {
                        $iq->where('order_items.serial_number', 'like', $like)
                            ->orWhere('order_items.product_name', 'like', $like)
                            ->orWhere('order_items.vendor_name', 'like', $like)
                            ->orWhereHas('serialNumbers', fn($snq) => $snq->where('serial_number', 'like', $like))
                            ->orWhereHasMorph('variant', [\App\Models\ProductAccurate::class], function ($vq) use ($like) {
                                $vq->where('name', 'like', $like)
                                    ->orWhere('item_no', 'like', $like)
                                    ->orWhere('brandName', 'like', $like)
                                    ->orWhere('proyek', 'like', $like)
                                    ->orWhere('vendor_name', 'like', $like);
                            })
                            ->orWhereExists(function ($ex) use ($like) {
                                $ex->select(DB::raw(1))
                                    ->from('order_item_serial_numbers as oisn')
                                    ->join('product_serial_numbers as psn', 'psn.serial_number', '=', 'oisn.serial_number')
                                    ->join('vendors as vnd', 'vnd.id', '=', 'psn.vendor_id')
                                    ->whereColumn('oisn.order_item_id', 'order_items.id')
                                    ->where('vnd.vendor_name', 'like', $like);
                            })
                            ->orWhereExists(function ($ex) use ($like) {
                                $ex->select(DB::raw(1))
                                    ->from('order_item_serial_numbers as oisn')
                                    ->join('device_inspections as di', 'di.imei', '=', 'oisn.serial_number')
                                    ->join('purchase_order_items as poi', 'poi.id', '=', 'di.inspectable_id')
                                    ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
                                    ->join('vendors as vnd', 'vnd.id', '=', 'po.vendor_id')
                                    ->whereColumn('oisn.order_item_id', 'order_items.id')
                                    ->where('di.inspectable_type', \App\Models\PurchaseOrderItem::class)
                                    ->where('vnd.vendor_name', 'like', $like);
                            })
                            ->orWhereExists(function ($ex) use ($cLike) {
                                $ex->select(DB::raw(1))
                                    ->from('order_item_serial_numbers as oisn')
                                    ->join('sell_phones as sp', 'sp.imei', '=', 'oisn.serial_number')
                                    ->leftJoin('users as spu', 'spu.id', '=', 'sp.user_id')
                                    ->whereColumn('oisn.order_item_id', 'order_items.id')
                                    ->where('sp.status', 'COMPLETED')
                                    ->where(function ($sw) use ($cLike) {
                                        $sw->where('sp.bank_account_name', 'like', $cLike)
                                            ->orWhere('spu.name', 'like', $cLike);
                                    });
                            });
                    });
            });
        }

        return $query;
    }

    private function streamUnitDetailItems(callable $onUnit, bool $forExport = true, ?array $onlyOrderIds = null): void
    {
        $buCrossBuybackMap = BusinessUnit::pluck('requires_inbound_qc', 'id')->all();

        $processOrders = function ($orders) use ($onUnit, $buCrossBuybackMap, $forExport) {
                [$snVendors, $sellPhones, $inspections, $snVendorsByBu, $sellPhonesByBu] = $this->prefetchSnMetaForOrders($orders);

                foreach ($orders as $order) {
                    $orderBuId = $order->business_unit_id ? (int) $order->business_unit_id : null;
                    $allowCrossBuBuyback = (bool) ($buCrossBuybackMap[$orderBuId] ?? ($orderBuId === 2));
                    $branch = $order->shipping_address_snapshot['store'] ?? 'Unknown';
                    $orderDateFormatted = $order->order_date
                        ? $order->order_date->format('d-m-Y')
                        : ($order->created_at ? $order->created_at->format('d-m-Y') : '-');
                    $invoiceNo = $order->accurate_invoice_no ?? '-';
                    $soNumber = $order->accurate_so_number ?? '-';
                    $cashierName = $forExport && $order->handledBy ? $order->handledBy->name : '-';
                    $salesName = $order->salesBy ? $order->salesBy->name : '-';
                    $customerName = $order->user ? $order->user->name : 'Walk-in';
                    $customerPhone = $forExport && $order->user && $order->user->profile ? ($order->user->profile->phone_number ?? '-') : '-';
                    $orderNotes = $forExport ? str_replace(["\n", "\r", "\t"], ' ', $order->notes ?? '') : '';
                    $couponCode = $order->coupon_code ?: '-';

                    // Label metode pembayaran & total beban MDR nota (hanya dihitung untuk Export; tabel web tidak menampilkan MDR/metode)
                    $paymentMethodLabel = '-';
                    $totalOrderMdr = 0.0;
                    if ($forExport) {
                        $paymentNames = [];
                        if ($order->payments && $order->payments->count() > 0) {
                            foreach ($order->payments as $payment) {
                                $pmName = $payment->paymentMethod?->name ?? 'Unknown Payment';
                                $paymentNames[$pmName] = true;
                                $pmrPct = (float) ($payment->paymentMethodRate?->mdr_percentage ?? $payment->paymentMethod?->mdr_percentage ?? 0);
                                $totalOrderMdr += round(((float) $payment->amount * $pmrPct) / 100);
                            }
                            $paymentMethodLabel = implode(', ', array_keys($paymentNames));
                        } elseif (str_starts_with((string) $order->order_number, 'RET-')) {
                            $paymentMethodLabel = 'Sales Return (Accurate)';
                        } elseif (str_starts_with((string) $order->order_number, 'WR-')) {
                            $paymentMethodLabel = 'Ganti Unit (Accurate)';
                        }
                    }

                    $items = $order->items;
                    $itemCount = $items->count();
                    if ($itemCount === 0) {
                        continue;
                    }

                    // Hitung bobot proporsional per item (berbasis abs subtotal bersih) agar kupon, poin, & MDR klop Rp 0 selisih
                    $itemWeights = [];
                    $totalAbsItemNet = 0.0;
                    foreach ($items as $item) {
                        $itemPromosSum = (float) $item->promos->sum('pivot.discount_amount');
                        $rawActual = abs((float) $item->subtotal) - abs((float) ($item->discount_amount ?? 0)) - abs($itemPromosSum);
                        $absBasis = max(0.0, $rawActual);
                        $itemWeights[$item->id] = $absBasis;
                        $totalAbsItemNet += $absBasis;
                    }

                    $orderCouponDiscount = abs((float) ($order->coupon_discount_amount ?? 0));
                    $orderLoyaltyDiscount = abs((float) ($order->loyalty_discount_amount ?? 0));
                    $allocatedOrderCoupon = 0.0;
                    $allocatedOrderLoyalty = 0.0;
                    $allocatedOrderMdr = 0.0;
                    $currentIdx = 0;

                    foreach ($items as $item) {
                        $currentIdx++;
                        $isLastItem = ($currentIdx === $itemCount);
                        $weight = $totalAbsItemNet > 0
                            ? ($itemWeights[$item->id] / $totalAbsItemNet)
                            : (1.0 / $itemCount);

                        if ($isLastItem) {
                            $itemCouponDiscount = $orderCouponDiscount - $allocatedOrderCoupon;
                            $itemLoyaltyDiscount = $orderLoyaltyDiscount - $allocatedOrderLoyalty;
                            $itemMdr = $totalOrderMdr - $allocatedOrderMdr;
                        } else {
                            $itemCouponDiscount = round($orderCouponDiscount * $weight);
                            $allocatedOrderCoupon += $itemCouponDiscount;

                            $itemLoyaltyDiscount = round($orderLoyaltyDiscount * $weight);
                            $allocatedOrderLoyalty += $itemLoyaltyDiscount;

                            $itemMdr = round($totalOrderMdr * $weight);
                            $allocatedOrderMdr += $itemMdr;
                        }

                        $variant = $item->variant;
                        $proyek = trim((string) ($variant?->proyek ?? '')) ?: '-';
                        if (!empty($this->proyekFilter) && !in_array($proyek, $this->proyekFilter, true)) {
                            continue;
                        }

                        $sku = $variant?->item_no ?? $variant?->sku ?? $variant?->accurateData?->item_no ?? '-';
                        $productName = $variant?->name ?? $variant?->product?->name ?? $item->product_name ?? 'Unknown Product';
                        $merk = $variant?->brandName ?? $variant?->accurateData?->brandName ?? $variant?->product?->brand?->name ?? 'Unknown';
                        $category = $variant?->categoryName ?? $variant?->accurateData?->categoryName ?? 'Unknown';
                        $rawItemVendor = trim((string) ($item->getRawOriginal('vendor_name') ?? ''));
                        $variantVendor = trim((string) ($variant?->vendor_name ?? $variant?->accurateData?->vendor_name ?? ''));
                        $isReturn = ((float) $item->qty < 0 || (float) $item->subtotal < 0 || str_starts_with((string) $order->order_number, 'RET-'));

                        $absItemSubtotal = abs((float) $item->subtotal);
                        $absItemDiscount = abs((float) ($item->discount_amount ?? 0));
                        $unitPrice = abs((float) ($item->price_at_checkout ?? 0));

                        $snList = $this->extractItemSerialNumbers($item);

                        if (!empty($snList)) {
                            $absQtyInt = (int) round(abs((float) $item->qty));
                            $slotCount = max(count($snList), $absQtyInt, 1);
                            $slots = [];
                            for ($s = 0; $s < $slotCount; $s++) {
                                $slots[] = $snList[$s] ?? null;
                            }

                            // Resolusi vendor & HPP asli masing-masing IMEI
                            $resolvedSlots = [];
                            $resolvedHppSum = 0.0;
                            $unresolvedHppCount = 0;
                            foreach ($slots as $slotSn) {
                                if ($slotSn !== null) {
                                    $res = $this->resolveSingleSnVendorAndHpp(
                                        $slotSn,
                                        $orderBuId,
                                        $allowCrossBuBuyback,
                                        $inspections,
                                        $sellPhones,
                                        $sellPhonesByBu,
                                        $snVendors,
                                        $snVendorsByBu
                                    );
                                } else {
                                    $res = ['vendor' => null, 'hpp' => 0.0];
                                }

                                if ($res['hpp'] > 0) {
                                    $resolvedHppSum += $res['hpp'];
                                } else {
                                    $unresolvedHppCount++;
                                }

                                if (!$res['vendor']) {
                                    if ($rawItemVendor !== '' && $rawItemVendor !== 'Vendor tidak ditemukan' && (count($snList) === 1 || !str_contains($rawItemVendor, ','))) {
                                        $res['vendor'] = $rawItemVendor;
                                    } elseif ($variantVendor !== '') {
                                        $res['vendor'] = $variantVendor;
                                    } else {
                                        $res['vendor'] = 'Tanpa Vendor / Unknown';
                                    }
                                }

                                $resolvedSlots[] = $res;
                            }

                            // Fallback HPP untuk IMEI yang tidak punya HPP individual di DB
                            if ($unresolvedHppCount > 0) {
                                $fallbackPerUnitHpp = 0.0;
                                $snapshotTotalHpp = abs((float) ($item->total_hpp ?? 0));
                                $snapshotUnitHpp = abs((float) ($item->unit_hpp ?? 0));

                                if ($snapshotTotalHpp > 0 && $snapshotTotalHpp > $resolvedHppSum) {
                                    $fallbackPerUnitHpp = ($snapshotTotalHpp - $resolvedHppSum) / $unresolvedHppCount;
                                } elseif ($snapshotUnitHpp > 0) {
                                    $fallbackPerUnitHpp = $snapshotUnitHpp;
                                } else {
                                    $fallbackPerUnitHpp = OrderHppResolverService::extractVariantBaseCost($variant);
                                }

                                foreach ($resolvedSlots as &$slotRes) {
                                    if ($slotRes['hpp'] <= 0) {
                                        $slotRes['hpp'] = $fallbackPerUnitHpp;
                                    }
                                }
                                unset($slotRes);
                            }

                            // Pisahkan promo spesifik per-SN dan promo bersama (shared)
                            $snPromoMap = [];
                            $sharedPromoTotal = 0.0;
                            $sharedPromoNames = [];
                            $activeSlotSns = array_values(array_filter($slots));

                            foreach ($item->promos as $promo) {
                                $pDiscount = abs((float) ($promo->pivot->discount_amount ?? 0));
                                $pName = trim((string) ($promo->name ?? ''));
                                $pSnRaw = trim((string) ($promo->pivot->serial_number ?? ''));
                                $matchedSns = $pSnRaw !== ''
                                    ? array_values(array_filter(array_map('trim', explode(',', $pSnRaw))))
                                    : [];
                                $matchedSlotSns = !empty($matchedSns)
                                    ? array_values(array_intersect($matchedSns, $activeSlotSns))
                                    : [];

                                if (!empty($matchedSlotSns)) {
                                    $mCount = count($matchedSlotSns);
                                    $mTracker = 0.0;
                                    foreach ($matchedSlotSns as $mi => $mSn) {
                                        $part = $this->allocateAmountAcrossSlots($pDiscount, $mCount, $mi, $mTracker);
                                        $snPromoMap[$mSn]['discount'] = ($snPromoMap[$mSn]['discount'] ?? 0.0) + $part;
                                        if ($pName !== '') {
                                            $snPromoMap[$mSn]['names'][] = $pName;
                                        }
                                    }
                                } else {
                                    $sharedPromoTotal += $pDiscount;
                                    if ($pName !== '') {
                                        $sharedPromoNames[] = $pName;
                                    }
                                }
                            }

                            $subtotalTracker = 0.0;
                            $discountTracker = 0.0;
                            $sharedPromoTracker = 0.0;
                            $couponTracker = 0.0;
                            $loyaltyTracker = 0.0;
                            $mdrTracker = 0.0;

                            foreach ($slots as $idx => $slotSn) {
                                $absSlotSubtotal = $this->allocateAmountAcrossSlots($absItemSubtotal, $slotCount, $idx, $subtotalTracker);
                                $absSlotDiscount = $this->allocateAmountAcrossSlots($absItemDiscount, $slotCount, $idx, $discountTracker);
                                $absSlotSharedPromo = $this->allocateAmountAcrossSlots($sharedPromoTotal, $slotCount, $idx, $sharedPromoTracker);
                                $absSlotSnPromo = $slotSn !== null ? abs((float) ($snPromoMap[$slotSn]['discount'] ?? 0.0)) : 0.0;
                                $absSlotPromo = $absSlotSharedPromo + $absSlotSnPromo;
                                $absSlotCoupon = $this->allocateAmountAcrossSlots($itemCouponDiscount, $slotCount, $idx, $couponTracker);
                                $absSlotLoyalty = $this->allocateAmountAcrossSlots($itemLoyaltyDiscount, $slotCount, $idx, $loyaltyTracker);
                                $absSlotMdr = $this->allocateAmountAcrossSlots($itemMdr, $slotCount, $idx, $mdrTracker);

                                $promoNames = array_values(array_unique(array_merge(
                                    $sharedPromoNames,
                                    $slotSn !== null ? ($snPromoMap[$slotSn]['names'] ?? []) : []
                                )));

                                $absSlotNet = max(0.0, round($absSlotSubtotal - $absSlotDiscount - $absSlotPromo - $absSlotCoupon - $absSlotLoyalty));
                                $slotSubtotalOut = $isReturn ? -round($absSlotSubtotal) : round($absSlotSubtotal);
                                $slotNetOut = $isReturn ? -$absSlotNet : $absSlotNet;
                                $slotMdrOut = $isReturn ? -round($absSlotMdr) : round($absSlotMdr);

                                $slotHppAbs = round(abs((float) ($resolvedSlots[$idx]['hpp'] ?? 0.0)));
                                $totalHppOut = $isReturn ? -$slotHppAbs : $slotHppAbs;
                                $margin = round($slotNetOut - $totalHppOut);
                                $marginPct = $slotNetOut != 0 ? round(($margin / abs($slotNetOut)) * 100, 2) : 0.0;
                                $netProfitAfterMdr = round($margin - $slotMdrOut);

                                $unitRecord = [
                                    'order_id' => $order->id,
                                    'date' => $orderDateFormatted,
                                    'order_number' => $order->order_number,
                                    'invoice_no' => $invoiceNo,
                                    'so_number' => $soNumber,
                                    'branch' => $branch,
                                    'proyek' => $proyek,
                                    'cashier_name' => $cashierName,
                                    'sales_name' => $salesName,
                                    'customer_name' => $customerName,
                                    'customer_phone' => $customerPhone,
                                    'sku' => $sku,
                                    'product_name' => $productName,
                                    'merk' => $merk,
                                    'category' => $category,
                                    'imei' => $slotSn ?? '-',
                                    'is_serialized' => $slotSn !== null,
                                    'vendor' => $resolvedSlots[$idx]['vendor'],
                                    'qty' => $isReturn ? -1 : 1,
                                    'unit_price' => round($unitPrice),
                                    'discount_item' => round($absSlotDiscount),
                                    'promo_names' => !empty($promoNames) ? implode(', ', $promoNames) : '-',
                                    'discount_promo' => round($absSlotPromo),
                                    'coupon_code' => $couponCode,
                                    'discount_coupon' => round($absSlotCoupon),
                                    'discount_loyalty' => round($absSlotLoyalty),
                                    'subtotal' => $slotSubtotalOut,
                                    'net_sales' => $slotNetOut,
                                    'unit_hpp' => $slotHppAbs,
                                    'total_hpp' => $totalHppOut,
                                    'margin' => $margin,
                                    'margin_pct' => $marginPct,
                                    'payment_method' => $paymentMethodLabel,
                                    'mdr' => $slotMdrOut,
                                    'net_profit_after_mdr' => $netProfitAfterMdr,
                                    'notes' => $orderNotes,
                                ];

                                if ($this->matchesUnitDetailFilters($unitRecord)) {
                                    $onUnit($unitRecord);
                                }
                            }
                        } else {
                            // Item Non-IMEI (aksesoris, jasa, dll): tetap 1 baris dengan HPP satuan & total terpisah
                            $rawQty = (float) $item->qty;
                            $qtyOut = ($isReturn && $rawQty > 0) ? -$rawQty : $rawQty;
                            $absQty = max(1.0, abs($qtyOut));

                            $promoNames = $item->promos->pluck('name')->map(fn($n) => trim((string) $n))->filter()->unique()->values()->all();
                            $absItemPromo = abs((float) $item->promos->sum('pivot.discount_amount'));
                            $absNet = max(0.0, round($absItemSubtotal - $absItemDiscount - $absItemPromo - $itemCouponDiscount - $itemLoyaltyDiscount));

                            $subtotalOut = $isReturn ? -round($absItemSubtotal) : round($absItemSubtotal);
                            $netOut = $isReturn ? -$absNet : $absNet;
                            $mdrOut = $isReturn ? -round($itemMdr) : round($itemMdr);

                            $snapshotTotalHpp = abs((float) ($item->total_hpp ?? 0));
                            $snapshotUnitHpp = abs((float) ($item->unit_hpp ?? 0));
                            if ($snapshotTotalHpp > 0) {
                                $totalHppAbs = round($snapshotTotalHpp);
                                $unitHppAbs = $snapshotUnitHpp > 0 ? round($snapshotUnitHpp) : round($snapshotTotalHpp / $absQty);
                            } elseif ($snapshotUnitHpp > 0) {
                                $unitHppAbs = round($snapshotUnitHpp);
                                $totalHppAbs = round($snapshotUnitHpp * $absQty);
                            } else {
                                $baseCost = OrderHppResolverService::extractVariantBaseCost($variant);
                                $unitHppAbs = round($baseCost);
                                $totalHppAbs = round($baseCost * $absQty);
                            }

                            $totalHppOut = $isReturn ? -$totalHppAbs : $totalHppAbs;
                            $margin = round($netOut - $totalHppOut);
                            $marginPct = $netOut != 0 ? round(($margin / abs($netOut)) * 100, 2) : 0.0;
                            $netProfitAfterMdr = round($margin - $mdrOut);

                            $vendor = ($rawItemVendor !== '' && $rawItemVendor !== 'Vendor tidak ditemukan')
                                ? $rawItemVendor
                                : ($variantVendor !== '' ? $variantVendor : 'Tanpa Vendor / Unknown');

                            $unitRecord = [
                                'order_id' => $order->id,
                                'date' => $orderDateFormatted,
                                'order_number' => $order->order_number,
                                'invoice_no' => $invoiceNo,
                                'so_number' => $soNumber,
                                'branch' => $branch,
                                'proyek' => $proyek,
                                'cashier_name' => $cashierName,
                                'sales_name' => $salesName,
                                'customer_name' => $customerName,
                                'customer_phone' => $customerPhone,
                                'sku' => $sku,
                                'product_name' => $productName,
                                'merk' => $merk,
                                'category' => $category,
                                'imei' => '-',
                                'is_serialized' => false,
                                'vendor' => $vendor,
                                'qty' => $qtyOut,
                                'unit_price' => round($unitPrice),
                                'discount_item' => round($absItemDiscount),
                                'promo_names' => !empty($promoNames) ? implode(', ', $promoNames) : '-',
                                'discount_promo' => round($absItemPromo),
                                'coupon_code' => $couponCode,
                                'discount_coupon' => round($itemCouponDiscount),
                                'discount_loyalty' => round($itemLoyaltyDiscount),
                                'subtotal' => $subtotalOut,
                                'net_sales' => $netOut,
                                'unit_hpp' => $unitHppAbs,
                                'total_hpp' => $totalHppOut,
                                'margin' => $margin,
                                'margin_pct' => $marginPct,
                                'payment_method' => $paymentMethodLabel,
                                'mdr' => $mdrOut,
                                'net_profit_after_mdr' => $netProfitAfterMdr,
                                'notes' => $orderNotes,
                            ];

                            if ($this->matchesUnitDetailFilters($unitRecord)) {
                                $onUnit($unitRecord);
                            }
                        }
                    }
                }

                unset($orders, $snVendors, $snVendorsByBu, $sellPhones, $sellPhonesByBu, $inspections);
        };

        $query = $this->buildUnitDetailOrdersQuery($forExport);

        if ($onlyOrderIds !== null) {
            if (empty($onlyOrderIds)) {
                return;
            }
            $orders = $query->whereIn('orders.id', $onlyOrderIds)->orderByDesc('orders.id')->get();
            $processOrders($orders);
            return;
        }

        $query->chunkByIdDesc(350, $processOrders, 'orders.id', 'id');
    }

    private function formatUnitDetailExportRow(array $u): array
    {
        return [
            (string) $u['date'],
            (string) $u['order_number'],
            (string) $u['invoice_no'],
            (string) $u['so_number'],
            (string) $u['branch'],
            (string) $u['proyek'],
            (string) $u['cashier_name'],
            (string) $u['sales_name'],
            (string) $u['customer_name'],
            (string) $u['customer_phone'],
            (string) $u['sku'],
            (string) $u['product_name'],
            (string) $u['merk'],
            (string) $u['category'],
            (string) $u['imei'],
            (string) $u['vendor'],
            $u['qty'],
            (float) $u['unit_price'],
            (float) $u['discount_item'],
            (string) $u['promo_names'],
            (float) $u['discount_promo'],
            (string) $u['coupon_code'],
            (float) $u['discount_coupon'],
            (float) $u['discount_loyalty'],
            (float) $u['subtotal'],
            (float) $u['net_sales'],
            (float) $u['unit_hpp'],
            (float) $u['total_hpp'],
            (float) $u['margin'],
            (float) $u['margin_pct'],
            (string) $u['payment_method'],
            (float) $u['mdr'],
            (float) $u['net_profit_after_mdr'],
            (string) $u['notes'],
        ];
    }

    public function exportUnitDetailCsv()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $csvFileName = 'laporan_penjualan_detail_imei_' . $this->startDate . '_sd_' . $this->endDate . '.csv';
        $separator = $this->csvSeparator;
        $headings = (new SalesUnitDetailReportExport([]))->headings();

        return response()->streamDownload(function () use ($separator, $headings) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headings, $separator);

            $this->streamUnitDetailItems(function (array $unit) use ($file, $separator) {
                fputcsv($file, $this->formatUnitDetailExportRow($unit), $separator);
            });

            fclose($file);
        }, $csvFileName);
    }

    public function exportUnitDetailExcel()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $rows = [];
        $exceededLimit = false;
        $maxExcelRows = 35000;

        $this->streamUnitDetailItems(function (array $unit) use (&$rows, &$exceededLimit, $maxExcelRows) {
            if (count($rows) >= $maxExcelRows) {
                $exceededLimit = true;
                return;
            }
            $rows[] = $this->formatUnitDetailExportRow($unit);
        });

        if ($exceededLimit) {
            $this->dispatch('toast', title: 'Data Terlalu Besar untuk Excel', message: 'Jumlah baris melebihi 35.000 baris. Gunakan tombol CSV Detail IMEI untuk mengunduh seluruh data tanpa batas memori.', type: 'warning');
            return;
        }

        $excelFileName = 'laporan_penjualan_detail_imei_' . $this->startDate . '_sd_' . $this->endDate . '.xlsx';

        return Excel::download(new SalesUnitDetailReportExport($rows), $excelFileName);
    }

    /**
     * @return array{paginator: LengthAwarePaginator, summary: array<string, mixed>}
     */
    private function buildPaginatedUnitDetails(int $perPage = 25): array
    {
        @ini_set('max_execution_time', 180);
        @set_time_limit(180);

        $currentPage = Paginator::resolveCurrentPage('page');
        $offset = max(0, ($currentPage - 1) * $perPage);
        $endOffset = $offset + $perPage;

        $cacheVer = (int) Cache::get('sales_report_cache_ver', 1);
        $searchKey = $this->activeTab === 'unit_details' ? trim((string) $this->search) : '';
        $cacheKey = 'sales_report_unit_idx_v1_' . $cacheVer . '_' . md5(json_encode([
            $this->startDate,
            $this->endDate,
            $this->businessUnitFilter,
            $this->branchFilter,
            $this->vendorFilter,
            $this->proyekFilter,
            $searchKey,
        ]));

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['summary'], $cached['order_counts'])) {
            $targetOrderIds = [];
            $running = 0;
            $startOffsetInFirstOrder = 0;
            $capturedStart = false;

            foreach ($cached['order_counts'] as $entry) {
                $oid = (int) ($entry['id'] ?? 0);
                $cnt = (int) ($entry['c'] ?? 0);
                if ($cnt <= 0) {
                    continue;
                }
                $orderEnd = $running + $cnt;
                if ($orderEnd > $offset && $running < $endOffset) {
                    if (!$capturedStart) {
                        $startOffsetInFirstOrder = $running;
                        $capturedStart = true;
                    }
                    $targetOrderIds[] = $oid;
                }
                $running = $orderEnd;
                if ($running >= $endOffset) {
                    break;
                }
            }

            $pageItems = [];
            if (!empty($targetOrderIds)) {
                $localIdx = 0;
                $sliceStart = max(0, $offset - $startOffsetInFirstOrder);
                $sliceEnd = $sliceStart + $perPage;

                $this->streamUnitDetailItems(function (array $unit) use (&$localIdx, $sliceStart, $sliceEnd, &$pageItems) {
                    if ($localIdx >= $sliceStart && $localIdx < $sliceEnd) {
                        $pageItems[] = $unit;
                    }
                    $localIdx++;
                }, forExport: false, onlyOrderIds: $targetOrderIds);
            }

            $paginator = new LengthAwarePaginator(
                $pageItems,
                (int) ($cached['summary']['total_rows'] ?? 0),
                $perPage,
                $currentPage,
                [
                    'path' => Paginator::resolveCurrentPath(),
                    'pageName' => 'page',
                ]
            );

            return [
                'paginator' => $paginator,
                'summary' => $cached['summary'],
            ];
        }

        $pageItems = [];
        $totalRows = 0;
        $orderIds = [];
        $orderCounts = [];
        $totalQty = 0.0;
        $totalNet = 0.0;
        $totalHpp = 0.0;
        $totalMargin = 0.0;

        $this->streamUnitDetailItems(function (array $unit) use (
            $offset,
            $endOffset,
            &$pageItems,
            &$totalRows,
            &$orderIds,
            &$orderCounts,
            &$totalQty,
            &$totalNet,
            &$totalHpp,
            &$totalMargin
        ) {
            if ($totalRows >= $offset && $totalRows < $endOffset) {
                $pageItems[] = $unit;
            }
            $totalRows++;
            $oid = (int) $unit['order_id'];
            $orderIds[$oid] = true;
            $orderCounts[$oid] = ($orderCounts[$oid] ?? 0) + 1;
            $totalQty += (float) $unit['qty'];
            $totalNet += (float) $unit['net_sales'];
            $totalHpp += (float) $unit['total_hpp'];
            $totalMargin += (float) $unit['margin'];
        }, forExport: false);

        $summary = [
            'total_rows' => $totalRows,
            'order_count' => count($orderIds),
            'total_qty' => $totalQty,
            'total_net' => $totalNet,
            'total_hpp' => $totalHpp,
            'total_margin' => $totalMargin,
            'margin_pct' => $totalNet != 0 ? round(($totalMargin / abs($totalNet)) * 100, 2) : 0.0,
        ];

        $orderCountsList = [];
        foreach ($orderCounts as $oid => $cnt) {
            $orderCountsList[] = ['id' => $oid, 'c' => $cnt];
        }

        Cache::put($cacheKey, [
            'summary' => $summary,
            'order_counts' => $orderCountsList,
        ], 60);

        $paginator = new LengthAwarePaginator(
            $pageItems,
            $totalRows,
            $perPage,
            $currentPage,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        return [
            'paginator' => $paginator,
            'summary' => $summary,
        ];
    }

    public function getVendorSummaryProperty()
    {
        @ini_set('max_execution_time', 180);
        @set_time_limit(180);

        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();
        $buCrossBuybackMap = BusinessUnit::pluck('requires_inbound_qc', 'id')->all();

        $vendorData = [];

        Order::with(['items.variant', 'items.promos', 'items.serialNumbers'])
            ->whereBetween('orders.order_date', [$start, $end])
            ->whereIn('orders.order_status', ['COMPLETED', 'piutang', 'PIUTANG'])
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($query) {
                $query->where('orders.business_unit_id', $this->businessUnitFilter);
            })
            ->when($this->branchFilter, function ($query) {
                $query->where('orders.shipping_address_snapshot->store', $this->branchFilter);
            })
            ->when(!empty($this->proyekFilter), function ($query) {
                $query->whereHas('items', function ($iq) {
                    $iq->whereHasMorph('variant', [\App\Models\ProductAccurate::class], function ($vq) {
                        $vq->whereIn('proyek', $this->proyekFilter);
                    });
                });
            })
            ->chunkById(400, function ($orders) use (&$vendorData, $buCrossBuybackMap) {
                [$snVendors, $sellPhones, $inspections, $snVendorsByBu, $sellPhonesByBu] = $this->prefetchSnMetaForOrders($orders);

                foreach ($orders as $order) {
                    $orderBuId = $order->business_unit_id ? (int) $order->business_unit_id : null;
                    $allowCrossBuBuyback = (bool) ($buCrossBuybackMap[$orderBuId] ?? ($orderBuId === 2));
                    $branch = $order->shipping_address_snapshot['store'] ?? 'Unknown Store';

                    foreach ($order->items as $item) {
                        $itemVendors = [];
                        $sns = $this->extractItemSerialNumbers($item);
                        $rawVendor = trim((string) ($item->getRawOriginal('vendor_name') ?? ''));
                        $variantVendor = $item->variant?->vendor_name ?? $item->variant?->accurateData?->vendor_name ?? 'Tanpa Vendor / Unknown';
                        $sign = ((float) $item->qty < 0) ? -1 : 1;

                        if (!empty($sns)) {
                            foreach ($sns as $sn) {
                                $res = $this->resolveSingleSnVendorAndHpp(
                                    $sn,
                                    $orderBuId,
                                    $allowCrossBuBuyback,
                                    $inspections,
                                    $sellPhones,
                                    $sellPhonesByBu,
                                    $snVendors,
                                    $snVendorsByBu
                                );
                                $vendorName = $res['vendor'];
                                if (!$vendorName) {
                                    if ($rawVendor !== '' && $rawVendor !== 'Vendor tidak ditemukan' && (count($sns) === 1 || !str_contains($rawVendor, ','))) {
                                        $vendorName = $rawVendor;
                                    } else {
                                        $vendorName = $variantVendor;
                                    }
                                }
                                $itemVendors[$vendorName] = ($itemVendors[$vendorName] ?? 0) + $sign;
                            }
                        } elseif ($rawVendor !== '' && $rawVendor !== 'Vendor tidak ditemukan') {
                            $vendors = array_filter(array_map('trim', explode(',', $rawVendor)));
                            $vCount = max(1, count($vendors));
                            $perVendorQty = $item->qty / $vCount;
                            foreach ($vendors as $v) {
                                $itemVendors[$v] = ($itemVendors[$v] ?? 0) + $perVendorQty;
                            }
                        } else {
                            $itemVendors[$variantVendor] = $item->qty;
                        }

                        $totalSnCount = array_sum(array_map('abs', $itemVendors));
                        if ($totalSnCount <= 0) $totalSnCount = 1;

                        $itemPromosTotal = $item->promos->sum('pivot.discount_amount');
                        $actualItemSubtotal = $item->subtotal - ($item->discount_amount ?? 0) - $itemPromosTotal;

                        $orderHeaderDiscount = (float)(($order->coupon_discount_amount ?? 0) + ($order->loyalty_discount_amount ?? 0));
                        if ($orderHeaderDiscount > 0 && (float)$order->total_amount > 0) {
                            $itemOrderDiscount = round(($item->subtotal / $order->total_amount) * $orderHeaderDiscount);
                            $actualItemSubtotal = max(0, $actualItemSubtotal - $itemOrderDiscount);
                        }

                        $priceAtCheckout = $item->price_at_checkout ?? 0;
                        $grossItemTotal = $priceAtCheckout * $item->qty;
                        $discountItemTotal = $grossItemTotal - $actualItemSubtotal;

                        foreach ($itemVendors as $vendorName => $count) {
                            $ratio = abs($count) / $totalSnCount;
                            $allocatedQty = $item->qty * $ratio;
                            $allocatedGross = $grossItemTotal * $ratio;
                            $allocatedDiscount = $discountItemTotal * $ratio;
                            $allocatedNet = $actualItemSubtotal * $ratio;

                            if (!isset($vendorData[$vendorName])) {
                                $vendorData[$vendorName] = [
                                    'vendor_name' => $vendorName,
                                    'qty' => 0,
                                    'gross' => 0,
                                    'discount' => 0,
                                    'net' => 0,
                                    'orders' => [],
                                    'branches' => []
                                ];
                            }

                            $vendorData[$vendorName]['qty'] += $allocatedQty;
                            $vendorData[$vendorName]['gross'] += $allocatedGross;
                            $vendorData[$vendorName]['discount'] += $allocatedDiscount;
                            $vendorData[$vendorName]['net'] += $allocatedNet;
                            $vendorData[$vendorName]['orders'][$order->id] = true;

                            if (!isset($vendorData[$vendorName]['branches'][$branch])) {
                                $vendorData[$vendorName]['branches'][$branch] = [
                                    'qty' => 0,
                                    'gross' => 0,
                                    'net' => 0
                                ];
                            }
                            $vendorData[$vendorName]['branches'][$branch]['qty'] += $allocatedQty;
                            $vendorData[$vendorName]['branches'][$branch]['gross'] += $allocatedGross;
                            $vendorData[$vendorName]['branches'][$branch]['net'] += $allocatedNet;
                        }
                    }
                }

                unset($orders, $snVendors, $sellPhones, $inspections);
            }, 'orders.id', 'id');

        foreach ($vendorData as $vendorName => &$data) {
            $data['transaction_count'] = count($data['orders']);
            unset($data['orders']);
        }
        unset($data);

        if ($this->search && $this->activeTab === 'vendor') {
            $term = strtolower($this->search);
            $vendorData = array_filter($vendorData, function ($item) use ($term) {
                return str_contains(strtolower($item['vendor_name']), $term);
            });
        }

        if ($this->vendorFilter) {
            $vf = strtolower($this->vendorFilter);
            $vendorData = array_filter($vendorData, function ($item) use ($vf) {
                return strtolower($item['vendor_name']) === $vf;
            });
        }

        usort($vendorData, function ($a, $b) {
            return $b['net'] <=> $a['net'];
        });

        return $vendorData;
    }

    public function render()
    {
        $buCacheKey = (string) ($this->businessUnitFilter ?: 'all');

        $availableBranches = Cache::remember("sales_report_branches_{$buCacheKey}", 300, function () {
            $branchQuery = \App\Models\Branch::query();
            if ($this->businessUnitFilter && $this->businessUnitFilter !== 'all') {
                $branchQuery->where('business_unit_id', $this->businessUnitFilter);
            }
            return $branchQuery->orderBy('name')->pluck('name');
        });

        $availableVendors = Cache::remember('sales_report_vendors', 300, function () {
            return \App\Models\Vendor::orderBy('vendor_name')
                ->pluck('vendor_name')
                ->filter()
                ->unique()
                ->values();
        });

        $availableProjects = Cache::remember("sales_report_projects_{$buCacheKey}", 300, function () {
            return \App\Models\ProductAccurate::whereNotNull('proyek')
                ->where('proyek', '!=', '')
                ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($query) {
                    $query->where('business_unit_id', $this->businessUnitFilter);
                })
                ->distinct()
                ->orderBy('proyek')
                ->pluck('proyek')
                ->values();
        });

        $businessUnits = Cache::remember('sales_report_bus', 300, function () {
            return \App\Models\BusinessUnit::orderBy('name')->get();
        });

        // Isolasi query: hanya jalankan query tabel & KPI sesuai tab aktif
        $orders = null;
        $ordersCount = 0;
        $totalGross = 0.0;
        $totalNet = 0.0;

        if ($this->activeTab === 'transactions') {
            $orders = $this->ordersQuery->paginate(20);
            $ordersCount = $orders->total();

            // Hitung summary langsung di SQL (hemat RAM & cepat untuk rentang 1 tahun).
            // Kolom legacy mdr_amount di tabel orders sudah dihapus; MDR dihitung dari order_payments selaras Order::getMdrAmountAttribute().
            $summaryRow = (clone $this->buildBaseOrdersQuery())
                ->selectRaw('COALESCE(SUM(orders.total_amount), 0) as total_gross, COALESCE(SUM(orders.grand_total), 0) as total_grand')
                ->first();
            $totalGross = (float) ($summaryRow->total_gross ?? 0);
            $totalGrandTotal = (float) ($summaryRow->total_grand ?? 0);

            $totalMdr = (float) DB::table('order_payments')
                ->joinSub((clone $this->buildBaseOrdersQuery())->select('orders.id'), 'filtered_orders', function ($join) {
                    $join->on('order_payments.order_id', '=', 'filtered_orders.id');
                })
                ->leftJoin('payment_method_rates', 'order_payments.payment_method_rate_id', '=', 'payment_method_rates.id')
                ->leftJoin('payment_methods', 'order_payments.payment_method_id', '=', 'payment_methods.id')
                ->selectRaw('COALESCE(SUM(ROUND((order_payments.amount * COALESCE(payment_method_rates.mdr_percentage, payment_methods.mdr_percentage, 0)) / 100)), 0) as total_mdr')
                ->value('total_mdr');

            $totalNet = $totalGrandTotal - $totalMdr;
        }

        // Hanya hitung rekap vendor / detail IMEI saat tab terkait dibuka agar setiap tab ringan
        $vendorSummary = $this->activeTab === 'vendor' ? $this->vendorSummary : [];
        $unitDetails = null;
        $unitDetailSummary = [];
        if ($this->activeTab === 'unit_details') {
            $detailResult = $this->buildPaginatedUnitDetails(25);
            $unitDetails = $detailResult['paginator'];
            $unitDetailSummary = $detailResult['summary'];
        }

        return view('livewire.zoffline.reporting.sales-report', [
            'orders' => $orders,
            'vendorSummary' => $vendorSummary,
            'unitDetails' => $unitDetails,
            'unitDetailSummary' => $unitDetailSummary,
            'businessUnits' => $businessUnits,
            'availableBranches' => $availableBranches,
            'availableVendors' => $availableVendors,
            'availableProjects' => $availableProjects,
            'summary' => [
                'count' => $ordersCount,
                'gross' => $totalGross,
                'net' => $totalNet
            ]
        ])->layout($this->workspaceLayout(), ['title' => 'Laporan Penjualan']);
    }
}
