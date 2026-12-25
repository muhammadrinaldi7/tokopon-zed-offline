<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\Warranty;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use App\Exports\WarrantyReportExport;
use Maatwebsite\Excel\Facades\Excel;

class WarrantyReport extends Component
{
    use ResolvesWorkspaceLayout, WithPagination;

    public $dateRange = 'this_month';
    public $startDate;
    public $endDate;
    public $search = '';
    public $businessUnitFilter = '';
    public $branchId;
    public $csvSeparator = ';';
    public $activationStatus = 'activated';

    public function mount()
    {
        $this->setDateRange();
    }

    public function updatedBusinessUnitFilter()
    {
        $this->branchId = '';
        $this->resetPage();
    }

    public function updatedBranchId()
    {
        $this->resetPage();
    }
    public function updatedActivationStatus()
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

    public function getWarrantiesQueryProperty()
    {
        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->endOfDay();

        return \App\Models\OrderItemSerialNumber::with([
            'orderItem.order.salesBy',
            'orderItem.order.user',
            'orderItem.order.branch',
            'orderItem.order.businessUnit',
            'orderItem.variant',
            'warranty.policy',
            'warranty.deviceInspection.inspector'
        ])
            ->whereHas('orderItem.order', function ($q) use ($start, $end) {
                $q->whereBetween('created_at', [$start, $end]);
            })
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($query) {
                $query->whereHas('orderItem.order', function ($q) {
                    $q->where('business_unit_id', $this->businessUnitFilter);
                });
            })
            ->when($this->activationStatus === 'activated', function($q) {
                $q->whereHas('warranty');
            })
            ->when($this->activationStatus === 'unactivated', function($q) {
                $q->whereDoesntHave('warranty');
            })
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('serial_number', 'like', '%' . $this->search . '%')
                        ->orWhereHas('orderItem.order.user', function ($qc) {
                            $qc->where('name', 'like', '%' . $this->search . '%');
                        })
                        ->orWhereHas('orderItem.order.salesBy', function ($qs) {
                            $qs->where('name', 'like', '%' . $this->search . '%');
                        })
                        ->orWhereHas('warranty.deviceInspection.inspector', function ($qi) {
                            $qi->where('name', 'like', '%' . $this->search . '%');
                        });
                });
            })
            ->when($this->branchId, function ($query) {
                $query->whereHas('orderItem.order', function ($q) {
                    $q->where('branch_id', $this->branchId);
                });
            })
            ->latest('id');
    }

    protected function streamWarrantyRows(callable $onRow): void
    {
        $this->warrantiesQuery
            ->reorder()
            ->chunkByIdDesc(400, function ($warranties) use ($onRow) {
                foreach ($warranties as $w) {
                    $order = $w->orderItem?->order;
                    $orderDate = $order?->order_date ? $order->order_date->format('Y-m-d') : ($order?->created_at ? $order->created_at->format('Y-m-d') : '-');
                    $category = $w->orderItem?->variant?->categoryName ?? '-';
                    $productName = $w->orderItem?->variant?->name ?? '-';

                    $orderNumber = $order?->order_number ?? '-';
                    $businessUnit = $order?->businessUnit?->name ?? '-';
                    $branch = $order?->branch?->name ?? '-';
                    $customerName = $order?->user?->name ?? '-';
                    $policyName = $w->warranty?->policy?->name ?? '-';
                    $inspector = $w->warranty?->deviceInspection?->inspector?->name ?? '-';
                    $promotor = $order?->salesBy?->name ?? '-';

                    $activatedAt = $w->warranty && $w->warranty->activated_at ? $w->warranty->activated_at->format('Y-m-d H:i:s') : '-';

                    $status = 'BELUM AKTIVASI';
                    if ($w->warranty) {
                        $rawStatus = strtoupper($w->warranty->status);
                        $status = $rawStatus === 'ACTIVE' ? 'AKTIF' : $rawStatus;
                    }

                    $onRow([
                        'order_date' => $orderDate,
                        'activated_at' => $activatedAt,
                        'order_number' => $orderNumber,
                        'business_unit' => $businessUnit,
                        'branch' => $branch,
                        'serial_number' => $w->serial_number,
                        'category' => $category,
                        'product_name' => $productName,
                        'customer_name' => $customerName,
                        'policy_name' => $policyName,
                        'inspector' => $inspector,
                        'promotor' => $promotor,
                        'status' => $status,
                    ]);
                }

                unset($warranties);
            }, 'order_item_serial_numbers.id', 'id');
    }

    public function exportExcel()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $rows = [];
        $this->streamWarrantyRows(function (array $row) use (&$rows) {
            $rows[] = $row;
        });

        if (empty($rows)) {
            $this->dispatch('toast', title: 'Perhatian', message: 'Tidak ada data garansi untuk diexport sesuai filter yang dipilih.', type: 'warning');
            return;
        }

        $filename = 'laporan_aktivasi_garansi_' . $this->startDate . '_sd_' . $this->endDate . '.xlsx';
        return Excel::download(new WarrantyReportExport($rows), $filename);
    }

    public function exportCsv()
    {
        @ini_set('max_execution_time', 300);
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        if (!(clone $this->warrantiesQuery)->exists()) {
            $this->dispatch('toast', title: 'Perhatian', message: 'Tidak ada data garansi untuk diexport sesuai filter yang dipilih.', type: 'warning');
            return;
        }

        $csvFileName = 'laporan_aktivasi_garansi_' . $this->startDate . '_sd_' . $this->endDate . '.csv';
        $separator = $this->csvSeparator;

        return response()->streamDownload(function () use ($separator) {
            $file = fopen('php://output', 'w');

            // Output UTF-8 BOM
            fputs($file, "\xEF\xBB\xBF");

            $headers = [
                'Tgl Transaksi',
                'Tgl Aktivasi',
                'No. Order',
                'Unit Bisnis',
                'Cabang',
                'SN / Perangkat',
                'Kategori',
                'Nama Barang',
                'Nama Pelanggan',
                'Tipe Garansi',
                'Inspektur (QC)',
                'Promotor (Sales)',
                'Status'
            ];

            fputcsv($file, $headers, $separator);

            $this->streamWarrantyRows(function (array $row) use ($file, $separator) {
                fputcsv($file, [
                    $row['order_date'],
                    $row['activated_at'],
                    $row['order_number'],
                    $row['business_unit'],
                    $row['branch'],
                    $row['serial_number'],
                    $row['category'],
                    $row['product_name'],
                    $row['customer_name'],
                    $row['policy_name'],
                    $row['inspector'],
                    $row['promotor'],
                    $row['status']
                ], $separator);
            });

            fclose($file);
        }, $csvFileName, [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename={$csvFileName}",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ]);
    }

    public function render()
    {
        $businessUnits = BusinessUnit::orderBy('name')->get();

        $branchQuery = Branch::query();
        if ($this->businessUnitFilter && $this->businessUnitFilter !== 'all') {
            $branchQuery->where('business_unit_id', $this->businessUnitFilter);
        }
        $branches = $branchQuery->orderBy('name')->get();
        
        $baseQuery = clone $this->warrantiesQuery;

        $warranties = $this->warrantiesQuery->paginate(20);
        $totalActivations = $warranties->total();

        // Hitung Performa per chunk agar hemat RAM untuk rentang 1 tahun
        $inspectors = collect();
        $promotors = collect();

        $baseQuery->reorder()
            ->with([
                'warranty.deviceInspection.inspector:id,name',
                'orderItem.order.salesBy:id,name',
            ])
            ->chunkById(500, function ($chunk) use (&$inspectors, &$promotors) {
                foreach ($chunk as $w) {
                    if ($w->warranty && $w->warranty->deviceInspection && $w->warranty->deviceInspection->inspector) {
                        $name = $w->warranty->deviceInspection->inspector->name;
                        $inspectors[$name] = ($inspectors[$name] ?? 0) + 1;
                    }
                    if ($w->orderItem && $w->orderItem->order && $w->orderItem->order->salesBy) {
                        $name = $w->orderItem->order->salesBy->name;
                        $promotors[$name] = ($promotors[$name] ?? 0) + 1;
                    }
                }
                unset($chunk);
            }, 'order_item_serial_numbers.id', 'id');

        $topInspectors = $inspectors->sortDesc()->take(5);
        $topPromotors = $promotors->sortDesc()->take(5);

        return view('livewire.zoffline.reporting.warranty-report', [
            'warranties' => $warranties,
            'totalActivations' => $totalActivations,
            'topInspectors' => $topInspectors,
            'topPromotors' => $topPromotors,
            'businessUnits' => $businessUnits,
            'branches' => $branches,
        ])->layout($this->workspaceLayout(), ['title' => 'Laporan Garansi']);
    }
}
