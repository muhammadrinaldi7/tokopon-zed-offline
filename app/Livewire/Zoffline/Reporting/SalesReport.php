<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Exports\SalesReportExport;
use App\Exports\SalesVendorReportExport;
use App\Models\BusinessUnit;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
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
                    })->pluck('serial_number')->toArray();

                    $query->whereHas('items', function ($qi) use ($targetVendor, $snList) {
                        $qi->where(function ($qSub) use ($targetVendor, $snList) {
                            $qSub->where('vendor_name', 'like', '%' . $targetVendor . '%');

                            if (!empty($snList)) {
                                $qSub->orWhere(function ($qSnMatch) use ($snList) {
                                    $qSnMatch->whereHas('serialNumbers', function ($qsn) use ($snList) {
                                        $qsn->whereIn('serial_number', $snList);
                                    });
                                    foreach (array_chunk($snList, 50) as $chunk) {
                                        $qSnMatch->orWhere(function ($qc) use ($chunk) {
                                            foreach ($chunk as $sn) {
                                                $qc->orWhere('order_items.serial_number', 'like', '%' . $sn . '%');
                                            }
                                        });
                                    }
                                });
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

    /**
     * Prefetch metadata vendor/HPP serial number khusus 1 batch order agar hemat memori
     * dan tidak melampaui batas placeholder MySQL WHERE IN pada rentang 1 tahun.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection, 2: \Illuminate\Support\Collection}
     */
    private function prefetchSnMetaForOrders($orders): array
    {
        $allSns = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->serial_number) {
                    foreach (array_filter(array_map('trim', explode(',', $item->serial_number))) as $sn) {
                        $allSns[$sn] = true;
                    }
                }
            }
        }

        if (empty($allSns)) {
            return [collect(), collect(), collect()];
        }

        $snList = array_keys($allSns);
        $snVendors = collect();
        $sellPhones = collect();
        $inspections = collect();

        foreach (array_chunk($snList, 500) as $snChunk) {
            foreach (\App\Models\ProductSerialNumber::with('vendor')->whereIn('serial_number', $snChunk)->get() as $row) {
                $snVendors->put($row->serial_number, $row);
            }

            foreach (\App\Models\SellPhone::with('user')
                ->whereIn('imei', $snChunk)
                ->where('status', 'COMPLETED')
                ->latest()
                ->get() as $sp) {
                if (!$sellPhones->has($sp->imei)) {
                    $sellPhones->put($sp->imei, $sp);
                }
            }

            foreach (\App\Models\DeviceInspection::with('inspectable.purchaseOrder.vendor')
                ->whereIn('imei', $snChunk)
                ->where('inspectable_type', \App\Models\PurchaseOrderItem::class)
                ->latest()
                ->get() as $insp) {
                if (!$inspections->has($insp->imei)) {
                    $inspections->put($insp->imei, $insp);
                }
            }
        }

        return [$snVendors, $sellPhones, $inspections];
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

    public function getVendorSummaryProperty()
    {
        @ini_set('max_execution_time', 180);
        @set_time_limit(180);

        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();

        $vendorData = [];

        Order::with(['items.variant', 'items.promos'])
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
            ->chunkById(400, function ($orders) use (&$vendorData) {
                [$snVendors, $sellPhones, $inspections] = $this->prefetchSnMetaForOrders($orders);

                foreach ($orders as $order) {
                    $branch = $order->shipping_address_snapshot['store'] ?? 'Unknown Store';

                    foreach ($order->items as $item) {
                        $itemVendors = [];
                        if (!empty($item->vendor_name) && $item->vendor_name !== 'Vendor tidak ditemukan') {
                            $vendors = array_filter(array_map('trim', explode(',', $item->vendor_name)));
                            $vCount = max(1, count($vendors));
                            $perVendorQty = $item->qty / $vCount;
                            foreach ($vendors as $v) {
                                $itemVendors[$v] = ($itemVendors[$v] ?? 0) + $perVendorQty;
                            }
                        } elseif ($item->serial_number) {
                            $sns = array_filter(array_map('trim', explode(',', $item->serial_number)));
                            foreach ($sns as $sn) {
                                $vendorName = null;
                                if (isset($inspections[$sn]) && $inspections[$sn]->inspectable?->purchaseOrder?->vendor) {
                                    $vendorName = $inspections[$sn]->inspectable->purchaseOrder->vendor->vendor_name;
                                } elseif (isset($sellPhones[$sn])) {
                                    $sp = $sellPhones[$sn];
                                    $cName = $sp->bank_account_name ?: ($sp->user?->name ?? 'Customer');
                                    $vendorName = 'Customer: ' . $cName;
                                } elseif ($snVendors->has($sn) && $snVendors->get($sn)->vendor) {
                                    $vendorName = $snVendors->get($sn)->vendor->vendor_name;
                                }

                                $vendorName = $vendorName ?? 'Tanpa Vendor / Unknown';
                                $itemVendors[$vendorName] = ($itemVendors[$vendorName] ?? 0) + 1;
                            }
                        } else {
                            $fallbackVendor = $item->variant?->vendor_name ?? $item->variant?->accurateData?->vendor_name ?? 'Tanpa Vendor / Unknown';
                            $itemVendors[$fallbackVendor] = $item->qty;
                        }

                        $totalSnCount = array_sum($itemVendors);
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
                            $ratio = $count / $totalSnCount;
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
        $orders = $this->ordersQuery->paginate(20);

        $branchQuery = \App\Models\Branch::query();
        if ($this->businessUnitFilter && $this->businessUnitFilter !== 'all') {
            $branchQuery->where('business_unit_id', $this->businessUnitFilter);
        }
        $availableBranches = $branchQuery->orderBy('name')->pluck('name');

        $availableVendors = \App\Models\Vendor::orderBy('vendor_name')
            ->pluck('vendor_name')
            ->filter()
            ->unique()
            ->values();

        $availableProjects = \App\Models\ProductAccurate::whereNotNull('proyek')
            ->where('proyek', '!=', '')
            ->orderBy('proyek')
            ->pluck('proyek')
            ->unique()
            ->values();

        $businessUnits = \App\Models\BusinessUnit::orderBy('name')->get();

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

        // Hanya hitung rekap vendor saat tab Vendor dibuka agar tab Transaksi tidak ikut scan 1 tahun penuh
        $vendorSummary = $this->activeTab === 'vendor' ? $this->vendorSummary : [];

        return view('livewire.zoffline.reporting.sales-report', [
            'orders' => $orders,
            'vendorSummary' => $vendorSummary,
            'businessUnits' => $businessUnits,
            'availableBranches' => $availableBranches,
            'availableVendors' => $availableVendors,
            'availableProjects' => $availableProjects,
            'summary' => [
                'count' => $orders->total(),
                'gross' => $totalGross,
                'net' => $totalNet
            ]
        ])->layout($this->workspaceLayout(), ['title' => 'Laporan Penjualan']);
    }
}
