<?php

use App\Models\ApprovalRequest;
use App\Models\BusinessUnit;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.admin', ['title' => 'Dashboard Admin - TokoPun'])] class extends Component {
    #[Computed]
    public function activeBuId(): ?int
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        $buId = method_exists($user, 'getActiveBusinessUnitId')
            ? $user->getActiveBusinessUnitId()
            : ($user->business_unit_id ?? null);

        return $buId ? (int) $buId : null;
    }

    #[Computed]
    public function activeBuName(): string
    {
        $buId = $this->activeBuId;
        if (!$buId) {
            return 'Semua Unit Usaha';
        }

        return BusinessUnit::where('id', $buId)->value('name') ?: 'Semua Unit Usaha';
    }

    protected function validSalesOrderQuery()
    {
        return Order::query()
            ->when($this->activeBuId, fn ($q, $buId) => $q->where('business_unit_id', $buId))
            ->whereNotIn('order_status', ['CANCELLED', 'paid', 'down_payment', 'DELETED', 'PIUTANG']);
    }

    #[Computed]
    public function salesToday(): float
    {
        return (float) $this->validSalesOrderQuery()
            ->whereDate('order_date', Carbon::today())
            ->sum('grand_total');
    }

    #[Computed]
    public function ordersTodayCount(): int
    {
        return (int) Order::query()
            ->when($this->activeBuId, fn ($q, $buId) => $q->where('business_unit_id', $buId))
            ->whereDate('order_date', Carbon::today())
            ->whereNotIn('order_status', ['CANCELLED', 'DELETED'])
            ->count();
    }

    #[Computed]
    public function salesThisMonth(): float
    {
        return (float) $this->validSalesOrderQuery()
            ->where('order_date', '>=', Carbon::now()->startOfMonth())
            ->sum('grand_total');
    }

    #[Computed]
    public function ordersThisMonth(): int
    {
        return (int) Order::query()
            ->when($this->activeBuId, fn ($q, $buId) => $q->where('business_unit_id', $buId))
            ->where('order_date', '>=', Carbon::now()->startOfMonth())
            ->whereNotIn('order_status', ['CANCELLED', 'DELETED'])
            ->count();
    }

    #[Computed]
    public function avgOrderValue(): float
    {
        $count = $this->ordersThisMonth;
        if ($count <= 0) {
            return 0.0;
        }

        return $this->salesThisMonth / $count;
    }

    #[Computed]
    public function pendingOrdersCount(): int
    {
        return (int) Order::query()
            ->when($this->activeBuId, fn ($q, $buId) => $q->where('business_unit_id', $buId))
            ->whereIn('order_status', ['PENDING', 'PROCESSING', 'pending', 'processing'])
            ->count();
    }

    #[Computed]
    public function pendingAccurateCount(): int
    {
        try {
            return (int) Order::query()
                ->when($this->activeBuId, fn ($q, $buId) => $q->where('business_unit_id', $buId))
                ->where('order_status', 'COMPLETED')
                ->where(function ($q) {
                    $q->whereNull('accurate_invoice_no')
                        ->orWhere('accurate_invoice_no', '')
                        ->orWhere('accurate_sync_status', 'PENDING');
                })
                ->where('created_at', '>=', now()->subDays(7))
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    #[Computed]
    public function pendingApprovalsCount(): int
    {
        try {
            if (!Schema::hasTable('approval_requests')) {
                return 0;
            }

            $buId = $this->activeBuId;
            return (int) ApprovalRequest::query()
                ->where('status', 'PENDING')
                ->when(
                    $buId && Schema::hasColumn('approval_requests', 'business_unit_id'),
                    fn ($q) => $q->where('business_unit_id', $buId)
                )
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    #[Computed]
    public function totalCustomers(): int
    {
        return (int) User::whereHas('roles', function ($q) {
            $q->whereIn('name', ['user', 'customer']);
        })->count();
    }

    #[Computed]
    public function totalProducts(): int
    {
        $buId = $this->activeBuId;

        return (int) Product::query()
            ->when($buId, function ($q) use ($buId) {
                $q->where(function ($sq) use ($buId) {
                    $sq->where('business_unit_id', $buId)
                        ->orWhereNull('business_unit_id');
                });
            })
            ->count();
    }

    #[Computed]
    public function recentOrders()
    {
        return Order::with('user')
            ->when($this->activeBuId, fn ($q, $buId) => $q->where('business_unit_id', $buId))
            ->orderByDesc('created_at')
            ->take(8)
            ->get();
    }
};
?>

<div class="space-y-5">
    {{-- Tier 1: Compact Executive Header Bar --}}
    <section class="bg-white rounded-2xl border border-slate-200/80 p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 shadow-2xs">
        <div class="min-w-0">
            <div class="flex items-center flex-wrap gap-2 mb-1.5">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE]">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#1c69d4]"></span>
                    {{ $this->activeBuName }}
                </span>
                <span class="text-xs font-medium text-slate-400">
                    {{ Carbon::now()->locale('id')->translatedFormat('l, d F Y') }}
                </span>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">
                Selamat datang, {{ explode(' ', auth()->user()->name ?? 'Admin')[0] }}
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Ringkasan performa penjualan, antrean operasional, dan pintasan modul Backoffice.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @can('view-pos')
                <a href="{{ route('zoffline.pos') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#1c69d4] hover:bg-[#1557B0] text-white text-xs font-bold shadow-xs shadow-[#1c69d4]/20 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    </svg>
                    Buka Kasir POS
                </a>
            @endcan

            @can('manage-orders')
                <a href="{{ route('admin.orders.management') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold transition-colors">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                    </svg>
                    Kelola Transaksi
                </a>
            @endcan

            @can('view-reporting')
                <a href="{{ route('admin.reporting.index') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold transition-colors">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    Pusat Laporan
                </a>
            @endcan

            @can('manage-new-catalog')
                <a href="{{ route('admin.products') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold transition-colors">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                    Katalog Produk
                </a>
            @endcan
        </div>
    </section>

    {{-- Tier 2: 4 Clean KPI Cards --}}
    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- KPI 1: Omset Hari Ini --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:border-emerald-200 transition-colors">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omset Hari Ini</p>
                    <p class="text-xl font-black text-slate-900 tracking-tight mt-1.5 truncate">
                        Rp {{ number_format($this->salesToday, 0, ',', '.') }}
                    </p>
                </div>
                <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <p class="text-[11.5px] text-slate-500 mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between">
                <span>Transaksi masuk hari ini</span>
                <span class="font-bold text-emerald-700">{{ number_format($this->ordersTodayCount, 0, ',', '.') }} trx</span>
            </p>
        </div>

        {{-- KPI 2: Omset Bulan Ini --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:border-[#BFDBFE] transition-colors">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omset Bulan Ini</p>
                    <p class="text-xl font-black text-slate-900 tracking-tight mt-1.5 truncate">
                        Rp {{ number_format($this->salesThisMonth, 0, ',', '.') }}
                    </p>
                </div>
                <div class="w-10 h-10 rounded-xl bg-[#EFF6FF] border border-[#BFDBFE] text-[#1c69d4] flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                    </svg>
                </div>
            </div>
            <p class="text-[11.5px] text-slate-500 mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between">
                <span>Rata-rata per transaksi</span>
                <span class="font-bold text-[#1c69d4]">Rp {{ number_format($this->avgOrderValue, 0, ',', '.') }}</span>
            </p>
        </div>

        {{-- KPI 3: Pesanan Bulan Ini --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:border-sky-200 transition-colors">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pesanan Bulan Ini</p>
                    <p class="text-xl font-black text-slate-900 tracking-tight mt-1.5 truncate">
                        {{ number_format($this->ordersThisMonth, 0, ',', '.') }}
                        <span class="text-xs font-semibold text-slate-400">Trx</span>
                    </p>
                </div>
                <div class="w-10 h-10 rounded-xl bg-sky-50 border border-sky-100 text-sky-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                    </svg>
                </div>
            </div>
            <p class="text-[11.5px] text-slate-500 mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between">
                <span>Menunggu proses</span>
                <span class="font-bold {{ $this->pendingOrdersCount > 0 ? 'text-amber-600' : 'text-slate-600' }}">
                    {{ number_format($this->pendingOrdersCount, 0, ',', '.') }} trx
                </span>
            </p>
        </div>

        {{-- KPI 4: Katalog & Pelanggan --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:border-slate-300 transition-colors">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Katalog &amp; Pelanggan</p>
                    <p class="text-xl font-black text-slate-900 tracking-tight mt-1.5 truncate">
                        {{ number_format($this->totalProducts, 0, ',', '.') }}
                        <span class="text-xs font-semibold text-slate-400">Produk</span>
                    </p>
                </div>
                <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200/80 text-slate-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </div>
            </div>
            <p class="text-[11.5px] text-slate-500 mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between">
                <span>Pelanggan terdaftar</span>
                <span class="font-bold text-slate-700">{{ number_format($this->totalCustomers, 0, ',', '.') }} user</span>
            </p>
        </div>
    </section>

    {{-- Tier 3: 12-Column Balanced Workspace --}}
    <section class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        {{-- Left: Recent Transactions Table (8 cols) --}}
        <div class="xl:col-span-8 bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Transaksi Terbaru</h2>
                    <p class="text-[11.5px] text-slate-400 mt-0.5">8 transaksi terakhir pada unit usaha aktif.</p>
                </div>
                @can('manage-orders')
                    <a href="{{ route('admin.orders.management') }}" wire:navigate
                        class="inline-flex items-center gap-1 text-xs font-bold text-[#1c69d4] hover:text-[#1557B0] transition-colors shrink-0">
                        <span>Lihat Semua</span>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </a>
                @endcan
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200/70">
                            <th class="px-5 py-3 text-[11px] font-bold text-slate-500 uppercase tracking-wider">No. Order</th>
                            <th class="px-5 py-3 text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pelanggan</th>
                            <th class="px-5 py-3 text-[11px] font-bold text-slate-500 uppercase tracking-wider">Waktu</th>
                            <th class="px-5 py-3 text-[11px] font-bold text-slate-500 uppercase tracking-wider">Nominal</th>
                            <th class="px-5 py-3 text-[11px] font-bold text-slate-500 uppercase tracking-wider text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($this->recentOrders as $order)
                            @php
                                $statusStr = strtolower((string) $order->order_status);
                                $statusConfig = match (true) {
                                    in_array($statusStr, ['completed', 'selesai'], true) => [
                                        'bg' => 'bg-emerald-50',
                                        'text' => 'text-emerald-700',
                                        'border' => 'border-emerald-200/80',
                                        'label' => 'Selesai',
                                    ],
                                    in_array($statusStr, ['pending', 'menunggu_pembayaran'], true) => [
                                        'bg' => 'bg-amber-50',
                                        'text' => 'text-amber-700',
                                        'border' => 'border-amber-200/80',
                                        'label' => 'Pending',
                                    ],
                                    in_array($statusStr, ['processing', 'diproses'], true) => [
                                        'bg' => 'bg-[#EFF6FF]',
                                        'text' => 'text-[#1c69d4]',
                                        'border' => 'border-[#BFDBFE]',
                                        'label' => 'Diproses',
                                    ],
                                    in_array($statusStr, ['cancelled', 'failed', 'batal', 'deleted'], true) => [
                                        'bg' => 'bg-rose-50',
                                        'text' => 'text-rose-700',
                                        'border' => 'border-rose-200/80',
                                        'label' => 'Batal',
                                    ],
                                    default => [
                                        'bg' => 'bg-slate-50',
                                        'text' => 'text-slate-600',
                                        'border' => 'border-slate-200',
                                        'label' => ucfirst(strtolower((string) $order->order_status)),
                                    ],
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="font-mono text-xs font-bold text-[#1c69d4]">{{ $order->order_number }}</span>
                                    <span class="ml-1.5 inline-flex items-center px-1.5 py-0.2 rounded bg-slate-100 text-[9.5px] font-bold uppercase text-slate-500">
                                        {{ $order->order_channel ?? 'POS' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <p class="text-xs font-bold text-slate-800 truncate max-w-[180px]">
                                        {{ $order->user->name ?? 'Guest / Kasir' }}
                                    </p>
                                    @if ($order->user && $order->user->email)
                                        <p class="text-[11px] text-slate-400 truncate max-w-[180px]">{{ $order->user->email }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <p class="text-xs font-semibold text-slate-700">{{ $order->created_at?->format('d M Y') }}</p>
                                    <p class="text-[11px] text-slate-400">{{ $order->created_at?->format('H:i') }}</p>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <p class="text-xs font-extrabold text-slate-900 font-mono">
                                        Rp {{ number_format($order->grand_total, 0, ',', '.') }}
                                    </p>
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10.5px] font-bold border {{ $statusConfig['bg'] }} {{ $statusConfig['text'] }} {{ $statusConfig['border'] }}">
                                        {{ $statusConfig['label'] }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-14 text-center">
                                    <p class="text-sm font-bold text-slate-700">Belum ada transaksi</p>
                                    <p class="text-xs text-slate-400 mt-1">Transaksi penjualan pada unit usaha ini akan tampil di sini.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Right: Actionable Operational Queue + Quick Launch (4 cols) --}}
        <div class="xl:col-span-4 space-y-5">
            {{-- Card A: Perlu Tindak Lanjut --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-slate-900">Perlu Tindak Lanjut</h2>
                    <p class="text-[11.5px] text-slate-400 mt-0.5">Antrean prioritas yang perlu dipantau hari ini.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @can('manage-orders')
                        <a href="{{ route('admin.orders.management') }}" wire:navigate
                            class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50 transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-8 h-8 rounded-lg bg-amber-50 border border-amber-200/70 text-amber-600 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 truncate">Pesanan Pending / Proses</p>
                                    <p class="text-[11px] text-slate-400 truncate">Menunggu verifikasi atau selesai</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold shrink-0 {{ $this->pendingOrdersCount > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500' }}">
                                {{ $this->pendingOrdersCount }}
                            </span>
                        </a>

                        <a href="{{ route('admin.accurate.sales-sync-logs') }}" wire:navigate
                            class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50 transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-8 h-8 rounded-lg bg-[#EFF6FF] border border-[#BFDBFE] text-[#1c69d4] flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 truncate">Faktur Accurate Pending</p>
                                    <p class="text-[11px] text-slate-400 truncate">Order selesai 7 hari belum sinkron</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold shrink-0 {{ $this->pendingAccurateCount > 0 ? 'bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE]' : 'bg-slate-100 text-slate-500' }}">
                                {{ $this->pendingAccurateCount }}
                            </span>
                        </a>
                    @endcan

                    @can('manage-users')
                        <a href="{{ route('admin.approvals.index') }}" wire:navigate
                            class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50 transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-8 h-8 rounded-lg bg-rose-50 border border-rose-200/70 text-rose-600 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 truncate">Persetujuan Transaksi</p>
                                    <p class="text-[11px] text-slate-400 truncate">Permintaan approval menunggu</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold shrink-0 {{ $this->pendingApprovalsCount > 0 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $this->pendingApprovalsCount }}
                            </span>
                        </a>
                    @endcan
                </div>
            </div>

            {{-- Card B: Akses Cepat Modul --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
                <h2 class="text-sm font-bold text-slate-900">Akses Cepat Modul</h2>
                <p class="text-[11.5px] text-slate-400 mt-0.5 mb-3.5">Pintasan ke pekerjaan harian yang paling sering dipakai.</p>

                <div class="grid grid-cols-2 gap-2.5">
                    @can('manage-orders')
                        <a href="{{ route('admin.accurate.sales-invoices') }}" wire:navigate
                            class="p-3 rounded-xl border border-slate-200/80 hover:border-[#BFDBFE] hover:bg-[#EFF6FF]/60 transition-colors group">
                            <span class="block text-xs font-bold text-slate-800 group-hover:text-[#1c69d4]">Faktur Accurate</span>
                            <span class="block text-[10.5px] text-slate-400 mt-0.5">SI &amp; Receipt</span>
                        </a>
                    @endcan

                    @can('view-stock')
                        <a href="{{ route('zoffline.cek-stock') }}" wire:navigate
                            class="p-3 rounded-xl border border-slate-200/80 hover:border-[#BFDBFE] hover:bg-[#EFF6FF]/60 transition-colors group">
                            <span class="block text-xs font-bold text-slate-800 group-hover:text-[#1c69d4]">Cek Stok</span>
                            <span class="block text-[10.5px] text-slate-400 mt-0.5">Per cabang / SN</span>
                        </a>
                    @endcan

                    @canany(['view-pos', 'view-stock'])
                        <a href="{{ route('zoffline.stock-opname.index') }}" wire:navigate
                            class="p-3 rounded-xl border border-slate-200/80 hover:border-[#BFDBFE] hover:bg-[#EFF6FF]/60 transition-colors group">
                            <span class="block text-xs font-bold text-slate-800 group-hover:text-[#1c69d4]">Stock Opname</span>
                            <span class="block text-[10.5px] text-slate-400 mt-0.5">Audit fisik gudang</span>
                        </a>
                    @endcanany

                    @can('manage-trade-in')
                        <a href="{{ route('admin.sell-phones.index') }}" wire:navigate
                            class="p-3 rounded-xl border border-slate-200/80 hover:border-[#BFDBFE] hover:bg-[#EFF6FF]/60 transition-colors group">
                            <span class="block text-xs font-bold text-slate-800 group-hover:text-[#1c69d4]">Pembelian HP</span>
                            <span class="block text-[10.5px] text-slate-400 mt-0.5">Buyback &amp; trade-in</span>
                        </a>
                    @endcan

                    @can('manage-orders')
                        <a href="{{ route('admin.warranty.claims') }}" wire:navigate
                            class="p-3 rounded-xl border border-slate-200/80 hover:border-[#BFDBFE] hover:bg-[#EFF6FF]/60 transition-colors group">
                            <span class="block text-xs font-bold text-slate-800 group-hover:text-[#1c69d4]">Klaim Garansi</span>
                            <span class="block text-[10.5px] text-slate-400 mt-0.5">Antrean layanan</span>
                        </a>
                    @endcan

                    @can('manage-users')
                        <a href="{{ route('admin.roles') }}" wire:navigate
                            class="p-3 rounded-xl border border-slate-200/80 hover:border-[#BFDBFE] hover:bg-[#EFF6FF]/60 transition-colors group">
                            <span class="block text-xs font-bold text-slate-800 group-hover:text-[#1c69d4]">Role &amp; Akses</span>
                            <span class="block text-[10.5px] text-slate-400 mt-0.5">Izin pengguna</span>
                        </a>
                    @endcan
                </div>
            </div>
        </div>
    </section>
</div>
