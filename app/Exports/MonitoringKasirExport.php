<?php

namespace App\Exports;

use App\Models\Order;
use App\Models\OrderCashSettlement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MonitoringKasirExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    protected $filters;
    protected bool $isUnsettled;

    public function __construct(array $filters)
    {
        $this->filters = $filters;
        $this->isUnsettled = ($filters['tab'] ?? 'settled') === 'unsettled';
    }

    public function query()
    {
        if ($this->isUnsettled) {
            $query = Order::query()
                ->join('order_payments', 'orders.id', '=', 'order_payments.order_id')
                ->join('payment_methods', 'order_payments.payment_method_id', '=', 'payment_methods.id')
                ->leftJoin('order_cash_settlements', 'orders.id', '=', 'order_cash_settlements.order_id')
                ->leftJoin('branches', 'orders.branch_id', '=', 'branches.id')
                ->leftJoin('users as cashiers', 'orders.handled_by', '=', 'cashiers.id')
                ->where('orders.business_unit_id', 2)
                ->excludeReturnOrders()
                ->whereNotIn('orders.order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
                ->whereDoesntHave('approvalRequests', function ($q) {
                    $q->whereIn('request_type', ['ORDER_CANCELLATION', 'cancellation'])
                      ->where('status', 'PENDING');
                })
                ->whereNull('order_cash_settlements.id')
                ->where('order_payments.amount', '>', 0)
                ->where(function ($q) {
                    $q->where('payment_methods.name', 'like', '%TUNAI%')
                      ->orWhere('payment_methods.name', 'like', '%CASH%')
                      ->orWhere('payment_methods.category', 'like', '%CASH%');
                })
                ->whereRaw('COALESCE(DATE(orders.order_date), DATE(orders.created_at)) >= ?', [$this->filters['startDate']])
                ->whereRaw('COALESCE(DATE(orders.order_date), DATE(orders.created_at)) <= ?', [$this->filters['endDate']]);

            if (!empty($this->filters['branchFilter'])) {
                $query->where('branches.name', $this->filters['branchFilter']);
            }

            if (!empty($this->filters['kasirFilter'])) {
                $query->where('orders.handled_by', $this->filters['kasirFilter']);
            }

            if (!empty($this->filters['search'])) {
                $search = $this->filters['search'];
                $query->where(function ($q) use ($search) {
                    $q->where('orders.order_number', 'like', '%' . $search . '%')
                      ->orWhere('cashiers.name', 'like', '%' . $search . '%');
                });
            }

            return $query->select([
                    'orders.id',
                    'orders.order_number',
                    'orders.order_date',
                    'orders.created_at',
                    'branches.name as branch_name',
                    'cashiers.name as kasir_name',
                    DB::raw('SUM(order_payments.amount) as nominal_tunai'),
                ])
                ->groupBy(
                    'orders.id',
                    'orders.order_number',
                    'orders.order_date',
                    'orders.created_at',
                    'branches.name',
                    'cashiers.name'
                )
                ->orderByRaw('COALESCE(DATE(orders.order_date), DATE(orders.created_at)) desc')
                ->orderBy('orders.id', 'desc');
        }

        $query = OrderCashSettlement::query()
            ->select('order_cash_settlements.*')
            ->join('orders', 'order_cash_settlements.order_id', '=', 'orders.id')
            ->whereNotIn('orders.order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
            ->whereDate('order_cash_settlements.created_at', '>=', $this->filters['startDate'])
            ->whereDate('order_cash_settlements.created_at', '<=', $this->filters['endDate']);

        if (!empty($this->filters['businessUnitFilter'])) {
            $query->whereHas('order.businessUnit', function ($q) {
                $q->where('name', $this->filters['businessUnitFilter']);
            });
        }

        if (!empty($this->filters['branchFilter'])) {
            $query->whereHas('order.branch', function ($q) {
                $q->where('name', $this->filters['branchFilter']);
            });
        }

        if (!empty($this->filters['kasirFilter'])) {
            $query->where('order_cash_settlements.handled_by', $this->filters['kasirFilter']);
        }

        if (!empty($this->filters['search'])) {
            $query->where(function ($q) {
                $q->whereHas('handledBy', function ($sub) {
                    $sub->where('name', 'like', '%' . $this->filters['search'] . '%');
                })->orWhereHas('monitoringBy', function ($sub) {
                    $sub->where('name', 'like', '%' . $this->filters['search'] . '%');
                })->orWhere('orders.order_number', 'like', '%' . $this->filters['search'] . '%');
            });
        }

        return $query->with(['handledBy', 'monitoringBy', 'order.branch'])
            ->orderBy('order_cash_settlements.created_at', 'desc')
            ->orderBy('order_cash_settlements.id', 'desc');
    }

    public function headings(): array
    {
        return [
            'ID',
            $this->isUnsettled ? 'Tanggal Transaksi' : 'Tanggal Settle',
            'No Order',
            'Cabang',
            'Kasir (FL)',
            'Penerima (Monitoring By)',
            'Nominal Tunai Sistem',
            'Nominal Settle Fisik',
            'Selisih',
            'Status'
        ];
    }

    public function map($row): array
    {
        if ($this->isUnsettled) {
            $txDate = $row->order_date
                ? Carbon::parse($row->order_date)->format('Y-m-d')
                : ($row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '');
            $nominalTunai = (float) ($row->nominal_tunai ?? 0);

            return [
                $row->id,
                $txDate,
                $row->order_number ?? ('Order #' . $row->id),
                $row->branch_name ?? '-',
                $row->kasir_name ?? 'Unknown Kasir',
                '-',
                $nominalTunai,
                0,
                -$nominalTunai,
                'BELUM SETTLE'
            ];
        }

        return [
            $row->id,
            $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '',
            $row->order ? $row->order->order_number : '-',
            ($row->order && $row->order->branch) ? $row->order->branch->name : '-',
            $row->handledBy ? $row->handledBy->name : '-',
            $row->monitoringBy ? $row->monitoringBy->name : '-',
            $row->nominal_tunai,
            $row->nominal_settle,
            $row->selisih,
            strtoupper($row->status)
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
