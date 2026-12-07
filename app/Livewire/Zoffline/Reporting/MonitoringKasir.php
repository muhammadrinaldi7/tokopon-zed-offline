<?php

namespace App\Livewire\Zoffline\Reporting;

use Livewire\Component;
use App\Models\Order;
use App\Models\OrderCashSettlement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;

#[Layout('layouts.z')]
class MonitoringKasir extends Component
{
    public $showModal = false;
    public $selectedKasirId = null;
    public $kasirOrders = [];
    public $formSettle = [];

    public function openModalDetail($kasirId)
    {
        $this->selectedKasirId = $kasirId;
        $this->loadKasirOrders();
        $this->showModal = true;
    }

    public function closeModalDetail()
    {
        $this->showModal = false;
        $this->selectedKasirId = null;
        $this->kasirOrders = [];
        $this->formSettle = [];
    }

    public function loadKasirOrders()
    {
        if (!$this->selectedKasirId) return;

        $query = Order::with(['payments.paymentMethod', 'cashSettlement.monitoringBy'])
            ->excludeReturnOrders()
            ->whereNotIn('order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
            ->whereDoesntHave('approvalRequests', function ($q) {
                $q->whereIn('request_type', ['ORDER_CANCELLATION', 'cancellation'])
                  ->where('status', 'PENDING');
            })
            ->whereHas('payments.paymentMethod', function ($q) {
                $q->where('name', 'like', '%TUNAI%')
                  ->orWhere('name', 'like', '%CASH%')
                  ->orWhere('category', 'like', '%CASH%');
            })
            ->where('business_unit_id', 2)
            ->where('handled_by', $this->selectedKasirId)
            ->where(function ($q) {
                $q->whereDate('order_date', today())
                  ->orWhere(function ($sub) {
                      $sub->whereNull('order_date')->whereDate('created_at', today());
                  });
            });

        if (Auth::user()->branch_id) {
            $query->where('branch_id', Auth::user()->branch_id);
        }

        $orders = $query->get();

        $this->kasirOrders = [];
        foreach ($orders as $order) {
            $nominalTunai = $order->payments->filter(function ($payment) {
                $paymentName = strtoupper(optional($payment->paymentMethod)->name);
                $paymentCategory = strtoupper(optional($payment->paymentMethod)->category);
                return str_contains($paymentName, 'TUNAI') || str_contains($paymentName, 'CASH') || str_contains($paymentCategory, 'CASH');
            })->sum('amount');

            $this->kasirOrders[] = [
                'order_id' => $order->id,
                'order_number' => $order->order_number ?? 'Order #' . $order->id,
                'nominal_tunai' => $nominalTunai,
                'settlement' => $order->cashSettlement ? [
                    'nominal_settle' => $order->cashSettlement->nominal_settle,
                    'monitoring_by_name' => optional($order->cashSettlement->monitoringBy)->name,
                    'selisih' => $order->cashSettlement->selisih
                ] : null
            ];

            if (!$order->cashSettlement) {
                $this->formSettle[$order->id] = $nominalTunai;
            }
        }
    }

    public function terimaSettlement($orderId)
    {
        if (Auth::user()->getActiveBusinessUnitId() != 2) {
            abort(403, 'Unauthorized action.');
        }

        $nominalSettle = $this->formSettle[$orderId] ?? 0;
        // Konversi jika kosong/string menjadi float, hilangkan titik atau koma
        $nominalSettle = (float) str_replace(['.', ','], '', $nominalSettle);

        $order = Order::with('payments.paymentMethod')->find($orderId);
        if (!$order) return;

        $nominalTunai = $order->payments->filter(function ($payment) {
            $paymentName = strtoupper(optional($payment->paymentMethod)->name);
            $paymentCategory = strtoupper(optional($payment->paymentMethod)->category);
            return str_contains($paymentName, 'TUNAI') || str_contains($paymentName, 'CASH') || str_contains($paymentCategory, 'CASH');
        })->sum('amount');

        \App\Models\OrderCashSettlement::updateOrCreate(
            ['order_id' => $orderId],
            [
                'handled_by' => $order->handled_by,
                'nominal_tunai' => $nominalTunai,
                'nominal_settle' => $nominalSettle,
                'selisih' => $nominalSettle - $nominalTunai,
                'monitoring_by' => Auth::id(),
                'status' => 'settled'
            ]
        );

        $this->loadKasirOrders();
    }

    private function getSettlementRecapByMonitoring(): array
    {
        $today = today()->format('Y-m-d');

        $query = OrderCashSettlement::query()
            ->join('orders', 'order_cash_settlements.order_id', '=', 'orders.id')
            ->leftJoin('users as monitors', 'order_cash_settlements.monitoring_by', '=', 'monitors.id')
            ->where('orders.business_unit_id', 2)
            ->whereNotIn('orders.order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft', 'RETURNED', 'returned'])
            ->where(function ($q) {
                $q->whereNull('orders.order_number')
                  ->orWhere('orders.order_number', 'not like', 'RET-%');
            })
            ->whereDate('order_cash_settlements.created_at', $today);

        if (Auth::user()->branch_id) {
            $query->where('orders.branch_id', Auth::user()->branch_id);
        }

        $rows = $query
            ->select([
                'order_cash_settlements.monitoring_by',
                'monitors.name as monitoring_name',
                DB::raw('COUNT(order_cash_settlements.id) as jumlah_struk'),
                DB::raw('SUM(order_cash_settlements.nominal_tunai) as total_tunai'),
                DB::raw('SUM(order_cash_settlements.nominal_settle) as total_settle'),
            ])
            ->groupBy('order_cash_settlements.monitoring_by', 'monitors.name')
            ->orderByDesc('total_settle')
            ->orderBy('monitors.name')
            ->get();

        $recap = $rows->map(function ($row) {
            return [
                'monitoring_by' => $row->monitoring_by,
                'nama'          => $row->monitoring_name ?? 'Admin / Unknown',
                'jumlah_struk'  => (int) $row->jumlah_struk,
                'total_tunai'   => (float) $row->total_tunai,
                'total_settle'  => (float) $row->total_settle,
            ];
        })->values()->toArray();

        $grandTotal = [
            'jumlah_struk'  => array_sum(array_column($recap, 'jumlah_struk')),
            'total_tunai'   => array_sum(array_column($recap, 'total_tunai')),
            'total_settle'  => array_sum(array_column($recap, 'total_settle')),
        ];

        return [$recap, $grandTotal];
    }

    public function render()
    {
        if (Auth::user()->getActiveBusinessUnitId() != 2) {
            abort(403, 'Unauthorized action.');
        }

        $branchName = Auth::user()->branch->name ?? 'Semua Cabang';

        $query = Order::with(['handledBy', 'payments.paymentMethod', 'cashSettlement'])
            ->excludeReturnOrders()
            ->whereNotIn('order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
            ->whereDoesntHave('approvalRequests', function ($q) {
                $q->whereIn('request_type', ['ORDER_CANCELLATION', 'cancellation'])
                  ->where('status', 'PENDING');
            })
            ->whereHas('payments.paymentMethod', function ($q) {
                $q->where('name', 'like', '%TUNAI%')
                  ->orWhere('name', 'like', '%CASH%')
                  ->orWhere('category', 'like', '%CASH%');
            })
            ->where('business_unit_id', 2)
            ->where(function ($q) {
                $q->whereDate('order_date', today())
                  ->orWhere(function ($sub) {
                      $sub->whereNull('order_date')->whereDate('created_at', today());
                  });
            });

        if (Auth::user()->branch_id) {
            $query->where('branch_id', Auth::user()->branch_id);
        }

        $orders = $query->get();

        $monitoringData = $orders->groupBy('handled_by')->map(function ($group) {
            $nominalTunai = $group->flatMap->payments->filter(function ($payment) {
                $paymentName = strtoupper(optional($payment->paymentMethod)->name);
                $paymentCategory = strtoupper(optional($payment->paymentMethod)->category);
                return str_contains($paymentName, 'TUNAI') || str_contains($paymentName, 'CASH') || str_contains($paymentCategory, 'CASH');
            })->sum('amount');

            $hasSettlement = false;
            $nominalSettle = $group->sum(function ($order) use (&$hasSettlement) {
                if ($order->cashSettlement) {
                    $hasSettlement = true;
                    return $order->cashSettlement->nominal_settle;
                }
                return 0;
            });
            $selisih = $group->sum(function ($order) {
                return $order->cashSettlement ? $order->cashSettlement->selisih : 0;
            });

            return [
                'kasir_id' => $group->first()->handled_by,
                'nama' => $group->first()->handledBy->name ?? 'Unknown Kasir',
                'jumlah_struk' => $group->count(),
                'nominal_tunai' => $nominalTunai,
                'nominal_settle' => $hasSettlement ? $nominalSettle : null,
                'selisih' => $hasSettlement ? $selisih : null,
            ];
        })->values()->toArray();

        [$monitoringRecap, $monitoringGrandTotal] = $this->getSettlementRecapByMonitoring();

        return view('livewire.zoffline.reporting.monitoring-kasir', [
            'monitoringData'       => $monitoringData,
            'monitoringRecap'      => $monitoringRecap,
            'monitoringGrandTotal' => $monitoringGrandTotal,
            'branchName'           => $branchName,
        ]);
    }
}
