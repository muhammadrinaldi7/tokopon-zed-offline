<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Models\Order;
use App\Models\OrderCashSettlement;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\User;
use Carbon\Carbon;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MonitoringKasirReport extends Component
{
    use ResolvesWorkspaceLayout, WithPagination;

    public $activeTab = 'settled';
    public $dateRange = 'today';
    public $startDate;
    public $endDate;
    public $search = '';
    public $businessUnitFilter = '';
    public $branchFilter = '';
    public $kasirFilter = '';
    public $csvSeparator = ';';

    // Modal detail & settle untuk transaksi yang belum di-settle
    public $showUnsettledModal = false;
    public $selectedModalDate = null;
    public $selectedModalBranchId = null;
    public $selectedModalKasirId = null;
    public $selectedModalTitle = '';
    public $selectedMonitoringBy = null;
    public $unsettledOrders = [];
    public $formSettle = [];

    public function mount()
    {
        $this->setDateRange();
    }

    public function setActiveTab(string $tab)
    {
        if (in_array($tab, ['settled', 'unsettled'], true)) {
            $this->activeTab = $tab;
            $this->resetPage();
        }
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

    public function updatedBusinessUnitFilter()
    {
        $this->branchFilter = '';
        $this->kasirFilter = '';
        $this->resetPage();
    }

    public function updatedBranchFilter()
    {
        $this->kasirFilter = '';
        $this->resetPage();
    }

    public function updatedKasirFilter()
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

    public function getAvailableBusinessUnitsProperty()
    {
        return BusinessUnit::pluck('name')->toArray();
    }

    public function getAvailableBranchesProperty()
    {
        if (!empty($this->businessUnitFilter)) {
            return Branch::whereHas('businessUnit', function ($q) {
                $q->where('name', $this->businessUnitFilter);
            })->pluck('name')->toArray();
        }
        return Branch::pluck('name')->toArray();
    }

    public function getAvailableCashiersProperty()
    {
        $branchId = null;
        if (!empty($this->branchFilter)) {
            $branchId = Branch::where('name', $this->branchFilter)->value('id');
        }

        $orderHandledIds = Order::query()
            ->where('business_unit_id', 2)
            ->excludeReturnOrders()
            ->whereNotNull('handled_by')
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->distinct()
            ->pluck('handled_by');

        $settlementHandledIds = OrderCashSettlement::query()
            ->join('orders', 'order_cash_settlements.order_id', '=', 'orders.id')
            ->when($branchId, fn($q) => $q->where('orders.branch_id', $branchId))
            ->distinct()
            ->pluck('order_cash_settlements.handled_by');

        $ids = $orderHandledIds->merge($settlementHandledIds)->unique()->values();

        return User::whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function getBaseQuery()
    {
        $query = OrderCashSettlement::query()
            ->select('order_cash_settlements.*')
            ->join('orders', 'order_cash_settlements.order_id', '=', 'orders.id')
            ->whereNotIn('orders.order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
            ->whereDate('order_cash_settlements.created_at', '>=', $this->startDate)
            ->whereDate('order_cash_settlements.created_at', '<=', $this->endDate);

        if (!empty($this->businessUnitFilter)) {
            $query->whereHas('order.businessUnit', function ($q) {
                $q->where('name', $this->businessUnitFilter);
            });
        }

        if (!empty($this->branchFilter)) {
            $query->whereHas('order.branch', function ($q) {
                $q->where('name', $this->branchFilter);
            });
        }

        if (!empty($this->kasirFilter)) {
            $query->where('order_cash_settlements.handled_by', $this->kasirFilter);
        }

        if (!empty($this->search)) {
            $query->where(function ($q) {
                $q->whereHas('handledBy', function ($sub) {
                    $sub->where('name', 'like', '%' . $this->search . '%');
                })->orWhereHas('monitoringBy', function ($sub) {
                    $sub->where('name', 'like', '%' . $this->search . '%');
                })->orWhere('orders.order_number', 'like', '%' . $this->search . '%');
            });
        }

        return $query;
    }

    /**
     * Base query transaksi tunai (Business Unit ID 2) yang belum memiliki settlement.
     */
    private function getUnsettledBaseQuery(bool $applyDateRange = true)
    {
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
            });

        if ($applyDateRange) {
            $query->whereRaw('COALESCE(DATE(orders.order_date), DATE(orders.created_at)) >= ?', [$this->startDate])
                  ->whereRaw('COALESCE(DATE(orders.order_date), DATE(orders.created_at)) <= ?', [$this->endDate]);
        }

        if (!empty($this->branchFilter)) {
            $query->where('branches.name', $this->branchFilter);
        }

        if (!empty($this->kasirFilter)) {
            $query->where('orders.handled_by', $this->kasirFilter);
        }

        if (!empty($this->search)) {
            $query->where(function ($q) {
                $q->where('orders.order_number', 'like', '%' . $this->search . '%')
                  ->orWhere('cashiers.name', 'like', '%' . $this->search . '%');
            });
        }

        return $query;
    }

    public function getUnsettledGroupedQuery()
    {
        $dateSql = 'COALESCE(DATE(orders.order_date), DATE(orders.created_at))';

        return clone $this->getUnsettledBaseQuery()
            ->select([
                DB::raw("{$dateSql} as date"),
                'orders.branch_id',
                'branches.name as branch_name',
                'orders.handled_by',
                'cashiers.name as kasir_name',
                DB::raw('SUM(order_payments.amount) as total_tunai'),
                DB::raw('COUNT(DISTINCT orders.id) as total_struk'),
            ])
            ->groupBy(
                DB::raw($dateSql),
                'orders.branch_id',
                'branches.name',
                'orders.handled_by',
                'cashiers.name'
            )
            ->orderBy('date', 'desc')
            ->orderBy('cashiers.name', 'asc');
    }

    public function getGroupedQuery()
    {
        return clone $this->getBaseQuery()
            ->leftJoin('branches', 'orders.branch_id', '=', 'branches.id')
            ->select([
                DB::raw('DATE(order_cash_settlements.created_at) as date'),
                'branches.name as branch_name',
                'order_cash_settlements.handled_by',
                'order_cash_settlements.monitoring_by',
                DB::raw('SUM(order_cash_settlements.nominal_tunai) as total_tunai'),
                DB::raw('SUM(order_cash_settlements.nominal_settle) as total_settle'),
                DB::raw('SUM(order_cash_settlements.selisih) as total_selisih'),
                DB::raw('COUNT(order_cash_settlements.id) as total_struk')
            ])
            ->with(['handledBy', 'monitoringBy'])
            ->groupBy(
                DB::raw('DATE(order_cash_settlements.created_at)'),
                'branches.name',
                'order_cash_settlements.handled_by',
                'order_cash_settlements.monitoring_by'
            )
            ->orderBy('date', 'desc');
    }

    public function getDetailedQuery()
    {
        return clone $this->getBaseQuery()
            ->with(['handledBy', 'monitoringBy', 'order.branch'])
            ->orderBy('order_cash_settlements.created_at', 'desc')
            ->orderBy('order_cash_settlements.id', 'desc');
    }

    public function getSummaryProperty()
    {
        $query = clone $this->getBaseQuery();

        return [
            'total_settlements' => $query->count(),
            'total_tunai'       => (float) $query->sum('order_cash_settlements.nominal_tunai'),
            'total_settle'      => (float) $query->sum('order_cash_settlements.nominal_settle'),
            'total_selisih'     => (float) $query->sum('order_cash_settlements.selisih'),
        ];
    }

    public function getUnsettledSummaryProperty()
    {
        $query = clone $this->getUnsettledBaseQuery();

        return [
            'total_struk' => (int) (clone $query)->distinct('orders.id')->count('orders.id'),
            'total_tunai' => (float) (clone $query)->sum('order_payments.amount'),
        ];
    }

    public function getPastUnsettledAlertProperty()
    {
        $today = now()->format('Y-m-d');
        $dateSql = 'COALESCE(DATE(orders.order_date), DATE(orders.created_at))';

        $query = $this->getUnsettledBaseQuery(false)
            ->whereRaw("{$dateSql} < ?", [$today]);

        $totalStruk = (int) (clone $query)->distinct('orders.id')->count('orders.id');
        if ($totalStruk === 0) {
            return null;
        }

        $stats = (clone $query)->selectRaw("SUM(order_payments.amount) as total_tunai, MIN({$dateSql}) as min_date, MAX({$dateSql}) as max_date")->first();

        return [
            'total_struk' => $totalStruk,
            'total_tunai' => (float) ($stats->total_tunai ?? 0),
            'min_date'    => $stats->min_date,
            'max_date'    => $stats->max_date,
        ];
    }

    public function focusPastUnsettled()
    {
        $alert = $this->pastUnsettledAlert;
        $this->activeTab = 'unsettled';

        if ($alert && !empty($alert['min_date']) && !empty($alert['max_date'])) {
            $this->dateRange = 'custom';
            $this->startDate = $alert['min_date'];
            $this->endDate = $alert['max_date'];
        } else {
            $this->dateRange = 'yesterday';
            $this->setDateRange();
        }

        $this->resetPage();
    }

    public function openUnsettledDetail(string $date, $branchId = null, $kasirId = null)
    {
        $this->selectedModalDate = $date;
        $this->selectedModalBranchId = ($branchId !== '' && $branchId !== null) ? (int) $branchId : null;
        $this->selectedModalKasirId = ($kasirId !== '' && $kasirId !== null) ? (int) $kasirId : null;
        $this->selectedMonitoringBy = Auth::id();
        $this->loadUnsettledModalOrders();
        $this->showUnsettledModal = true;
    }

    public function closeUnsettledModal()
    {
        $this->showUnsettledModal = false;
        $this->selectedModalDate = null;
        $this->selectedModalBranchId = null;
        $this->selectedModalKasirId = null;
        $this->selectedModalTitle = '';
        $this->selectedMonitoringBy = null;
        $this->unsettledOrders = [];
        $this->formSettle = [];
    }

    private function getAvailableMonitoringUsersQuery()
    {
        $query = User::with('branch')
            ->whereHas('roles', function ($q) {
                $q->whereNotIn('name', ['customer', 'user']);
            });

        if ($this->selectedModalBranchId !== null) {
            $query->where(function ($q) {
                $q->where('branch_id', $this->selectedModalBranchId)
                  ->orWhereNull('branch_id')
                  ->orWhere('id', Auth::id());
            });
        }

        return $query->orderBy('name');
    }

    public function getAvailableMonitoringUsersProperty(): array
    {
        return $this->getAvailableMonitoringUsersQuery()
            ->get(['id', 'name', 'branch_id'])
            ->map(function (User $u) {
                return [
                    'id'          => $u->id,
                    'name'        => $u->name,
                    'branch_name' => optional($u->branch)->name ?? 'Pusat / Semua Cabang',
                ];
            })
            ->values()
            ->toArray();
    }

    private function calculateCashAmount(Order $order): float
    {
        return (float) $order->payments->filter(function ($payment) {
            if ((float) $payment->amount <= 0) {
                return false;
            }
            $paymentName = strtoupper((string) optional($payment->paymentMethod)->name);
            $paymentCategory = strtoupper((string) optional($payment->paymentMethod)->category);
            return str_contains($paymentName, 'TUNAI') || str_contains($paymentName, 'CASH') || str_contains($paymentCategory, 'CASH');
        })->sum('amount');
    }

    public function loadUnsettledModalOrders()
    {
        if (!$this->selectedModalDate) {
            $this->unsettledOrders = [];
            return;
        }

        $query = Order::with(['payments.paymentMethod', 'handledBy', 'branch', 'cashSettlement'])
            ->where('business_unit_id', 2)
            ->excludeReturnOrders()
            ->whereNotIn('order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
            ->whereDoesntHave('approvalRequests', function ($q) {
                $q->whereIn('request_type', ['ORDER_CANCELLATION', 'cancellation'])
                  ->where('status', 'PENDING');
            })
            ->whereDoesntHave('cashSettlement')
            ->whereHas('payments', function ($pq) {
                $pq->where('amount', '>', 0)
                   ->whereHas('paymentMethod', function ($q) {
                       $q->where('name', 'like', '%TUNAI%')
                         ->orWhere('name', 'like', '%CASH%')
                         ->orWhere('category', 'like', '%CASH%');
                   });
            })
            ->whereRaw('COALESCE(DATE(order_date), DATE(created_at)) = ?', [$this->selectedModalDate]);

        if ($this->selectedModalBranchId !== null) {
            $query->where('branch_id', $this->selectedModalBranchId);
        } else {
            $query->whereNull('branch_id');
        }

        if ($this->selectedModalKasirId !== null) {
            $query->where('handled_by', $this->selectedModalKasirId);
        } else {
            $query->whereNull('handled_by');
        }

        $orders = $query->orderBy('created_at', 'asc')->get();

        $kasirName = optional(optional($orders->first())->handledBy)->name ?? 'Unknown Kasir';
        $branchName = optional(optional($orders->first())->branch)->name ?? '-';
        $formattedDate = Carbon::parse($this->selectedModalDate)->format('d M Y');
        $this->selectedModalTitle = "Transaksi Tunai Belum Settle - {$kasirName} ({$branchName} · {$formattedDate})";

        $this->unsettledOrders = [];
        $this->formSettle = [];

        foreach ($orders as $order) {
            $nominalTunai = $this->calculateCashAmount($order);

            $this->unsettledOrders[] = [
                'order_id'      => $order->id,
                'order_number'  => $order->order_number ?? 'Order #' . $order->id,
                'order_time'    => $order->created_at ? $order->created_at->format('H:i') : '-',
                'nominal_tunai' => $nominalTunai,
            ];

            $this->formSettle[$order->id] = (string) (int) round($nominalTunai);
        }
    }

    public function terimaSettlement($orderId)
    {
        $user = Auth::user();
        if (!$user || !$user->can('monitoring-kasir')) {
            $this->dispatch('toast', title: 'Akses Ditolak', message: 'Anda tidak memiliki izin monitoring-kasir untuk melakukan settlement.', type: 'error');
            return;
        }

        $order = Order::with(['payments.paymentMethod', 'cashSettlement'])
            ->where('business_unit_id', 2)
            ->excludeReturnOrders()
            ->whereNotIn('order_status', ['CANCELLED', 'cancelled', 'DELETED', 'deleted', 'DRAFT', 'draft'])
            ->whereDoesntHave('approvalRequests', function ($q) {
                $q->whereIn('request_type', ['ORDER_CANCELLATION', 'cancellation'])
                  ->where('status', 'PENDING');
            })
            ->find($orderId);

        if (!$order) {
            $this->dispatch('toast', title: 'Gagal', message: 'Transaksi tidak ditemukan atau tidak valid untuk settlement.', type: 'error');
            $this->loadUnsettledModalOrders();
            return;
        }

        if ($order->cashSettlement) {
            $this->dispatch('toast', title: 'Info', message: "Transaksi {$order->order_number} sudah di-settle sebelumnya.", type: 'info');
            $this->loadUnsettledModalOrders();
            if (empty($this->unsettledOrders)) {
                $this->closeUnsettledModal();
            }
            return;
        }

        if (!$order->handled_by) {
            $this->dispatch('toast', title: 'Gagal', message: "Transaksi {$order->order_number} tidak memiliki data kasir (handled_by).", type: 'error');
            return;
        }

        $monitoringById = $this->selectedMonitoringBy ? (int) $this->selectedMonitoringBy : $user->id;
        $isValidMonitoringUser = ($monitoringById === $user->id)
            || $this->getAvailableMonitoringUsersQuery()->where('id', $monitoringById)->exists();

        if (!$isValidMonitoringUser) {
            $this->dispatch('toast', title: 'Gagal', message: 'Petugas monitoring yang dipilih tidak valid untuk cabang ini.', type: 'error');
            return;
        }

        $rawNominal = (string) ($this->formSettle[$orderId] ?? '0');
        $nominalSettle = (float) preg_replace('/\D/', '', $rawNominal);
        $nominalTunai = $this->calculateCashAmount($order);

        OrderCashSettlement::updateOrCreate(
            ['order_id' => $order->id],
            [
                'handled_by'     => $order->handled_by,
                'nominal_tunai'  => $nominalTunai,
                'nominal_settle' => $nominalSettle,
                'selisih'        => $nominalSettle - $nominalTunai,
                'monitoring_by'  => $monitoringById,
                'status'         => 'settled',
            ]
        );

        $this->dispatch('toast', title: 'Berhasil Disettle', message: "Penerimaan tunai untuk {$order->order_number} berhasil dicatat.", type: 'success');

        $this->loadUnsettledModalOrders();
        if (empty($this->unsettledOrders)) {
            $this->closeUnsettledModal();
        }
    }

    public function exportXls()
    {
        $filters = [
            'tab'                => $this->activeTab,
            'startDate'          => $this->startDate,
            'endDate'            => $this->endDate,
            'businessUnitFilter' => $this->businessUnitFilter,
            'branchFilter'       => $this->branchFilter,
            'kasirFilter'        => $this->kasirFilter,
            'search'             => $this->search,
        ];

        $prefix = $this->activeTab === 'unsettled'
            ? 'Laporan_Cash_Belum_Settle_'
            : 'Laporan_Monitoring_Kasir_';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\MonitoringKasirExport($filters),
            $prefix . date('Y-m-d_H-i') . '.xlsx'
        );
    }

    public function render()
    {
        $unsettledSummary = $this->unsettledSummary;

        return view('livewire.zoffline.reporting.monitoring-kasir-report', [
            'settlements'        => $this->activeTab === 'settled' ? $this->getGroupedQuery()->paginate(15) : null,
            'unsettledGroups'    => $this->activeTab === 'unsettled' ? $this->getUnsettledGroupedQuery()->paginate(15) : null,
            'availableBranches'  => $this->availableBranches,
            'availableBusinessUnits' => $this->availableBusinessUnits,
            'availableCashiers'  => $this->availableCashiers,
            'availableMonitoringUsers' => $this->showUnsettledModal ? $this->availableMonitoringUsers : [],
            'summary'            => $this->summary,
            'unsettledSummary'   => $unsettledSummary,
            'pastUnsettledAlert' => $this->pastUnsettledAlert,
        ])->layout($this->workspaceLayout(), ['title' => 'Laporan Monitoring Kasir']);
    }
}
