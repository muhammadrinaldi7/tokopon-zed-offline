<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\Paginator;
use Livewire\Component;
use Livewire\WithPagination;

class ProductReport extends Component
{
    use ResolvesWorkspaceLayout, WithPagination;

    public $dateRange = 'this_month';
    public $startDate;
    public $endDate;


    public $search = '';
    public $branchFilter = '';
    public $businessUnitFilter = '';

    public function mount()
    {
        $this->setDateRange();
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
    public function updatedBusinessUnitFilter()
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
            case 'this_month':
                $this->startDate = $now->copy()->startOfMonth()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfMonth()->format('Y-m-d');
                break;
            case 'this_year':
                $this->startDate = $now->copy()->startOfYear()->format('Y-m-d');
                $this->endDate = $now->copy()->endOfYear()->format('Y-m-d');
                break;
        }
    }

    /**
     * Agregasi kinerja produk per batch (chunkById) tanpa N+1 $item->order
     * dan aman dari OOM pada rentang tanggal 1 tahun.
     */
    private function aggregateProductRows(bool $includeRamStorage = true)
    {
        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();
        $bFilter = $this->branchFilter ? strtolower($this->branchFilter) : '';
        $search = $this->search ? strtolower($this->search) : '';

        $grouped = [];

        OrderItem::query()
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.created_at', [$start, $end])
            ->where('orders.order_status', 'COMPLETED')
            ->when($this->businessUnitFilter, function ($q) {
                $q->where('orders.business_unit_id', $this->businessUnitFilter);
            })
            ->select([
                'order_items.id',
                'order_items.order_id',
                'order_items.product_variant_type',
                'order_items.product_variant_id',
                'order_items.qty',
                'order_items.price_at_checkout',
                'order_items.discount_amount',
                'order_items.promo_discount_amount',
                'orders.shipping_address_snapshot as order_shipping_snapshot',
            ])
            ->with(['variant'])
            ->chunkById(500, function ($items) use (&$grouped, $bFilter, $search, $includeRamStorage) {
                foreach ($items as $item) {
                    $snapshot = is_string($item->order_shipping_snapshot)
                        ? json_decode($item->order_shipping_snapshot, true)
                        : (is_array($item->order_shipping_snapshot) ? $item->order_shipping_snapshot : []);
                    $branch = $snapshot['store'] ?? 'Unknown';

                    if ($bFilter !== '' && !str_contains(strtolower($branch), $bFilter)) {
                        continue;
                    }

                    $key = $item->product_variant_type . '_' . $item->product_variant_id . '_' . $branch;

                    if (!isset($grouped[$key])) {
                        $variant = $item->variant;
                        $sku = $variant->sku ?? ($variant->item_no ?? ($variant->imei ?? ($variant->code ?? '-')));
                        $name = $variant->name ?? ($variant->product ? $variant->product->name : 'Unknown Product');

                        if ($includeRamStorage && (isset($variant->ram) || isset($variant->storage))) {
                            $name .= ' (' . ($variant->ram ?? '') . '/' . ($variant->storage ?? '') . ')';
                        }

                        if ($search !== '' && !str_contains(strtolower($name), $search) && !str_contains(strtolower($sku), $search)) {
                            continue;
                        }

                        $grouped[$key] = [
                            'sku' => $sku,
                            'name' => $name,
                            'branch' => $branch,
                            'total_qty' => 0,
                            'gross_revenue' => 0,
                            'total_discount' => 0,
                            'net_revenue' => 0,
                        ];
                    }

                    $gross = (float) $item->price_at_checkout * (float) $item->qty;
                    $discount = (float) ((int) $item->discount_amount + (int) $item->promo_discount_amount);

                    $grouped[$key]['total_qty'] += (float) $item->qty;
                    $grouped[$key]['gross_revenue'] += $gross;
                    $grouped[$key]['total_discount'] += $discount;
                    $grouped[$key]['net_revenue'] += ($gross - $discount);
                }

                unset($items);
            }, 'order_items.id', 'id');

        return collect($grouped)
            ->map(fn ($row) => (object) $row)
            ->sortByDesc('total_qty')
            ->values();
    }

    public function getProductsProperty()
    {
        $sortedProducts = $this->aggregateProductRows(true);

        $page = $this->getPage();
        $perPage = 20;

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $sortedProducts->forPage($page, $perPage),
            $sortedProducts->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );
    }

    public function exportCsv()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $products = $this->aggregateProductRows(false);

        $csvFileName = 'kinerja_produk_' . $this->startDate . '_sd_' . $this->endDate . '.csv';

        return response()->streamDownload(function () use ($products) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                'SKU',
                'NAMA PRODUK',
                'CABANG/GUDANG',
                'TERJUAL (Qty)',
                'GROSS REVENUE (Rp)',
                'TOTAL DISKON (Rp)',
                'NET REVENUE (Rp)'
            ]);

            foreach ($products as $product) {
                fputcsv($file, [
                    $product->sku,
                    $product->name,
                    $product->branch,
                    $product->total_qty,
                    $product->gross_revenue,
                    $product->total_discount,
                    $product->net_revenue
                ]);
            }
            fclose($file);
        }, $csvFileName);
    }

    public function render()
    {
        return view('livewire.zoffline.reporting.product-report', [
            'products' => $this->products
        ])->layout($this->workspaceLayout(), ['title' => 'Laporan Kinerja Produk']);
    }
}
