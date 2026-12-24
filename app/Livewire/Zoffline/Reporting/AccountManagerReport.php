<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Exports\AccountManagerPromoExport;
use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\MarketingPromo;
use App\Models\ProductAccurate;
use App\Models\Promo;
use App\Services\MarketingPromoAnalysisService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class AccountManagerReport extends Component
{
    use ResolvesWorkspaceLayout;

    public string $businessUnitFilter = '';
    public string $branchFilter = '';
    public string $activeTab = 'ig';
    public ?int $selectedPromoId = null;
    public ?int $selectedRealPromoId = null;
    public string $realPromoStatusFilter = 'all';
    public string $promoSearch = '';
    public bool $showPromoList = true;

    // Custom Comparison Range State
    public bool $useCustomRange = false;
    public ?string $customBeforeStart = null;
    public ?string $customBeforeEnd = null;
    public ?string $customPromoStart = null;
    public ?string $customPromoEnd = null;
    public ?string $customRangeError = null;

    // Form Modal State
    public bool $showForm = false;
    public ?int $promoId = null;
    public string $name = '';
    public ?string $formBusinessUnitId = null;
    public ?string $posted_at = null;
    public ?string $start_date = null;
    public ?string $end_date = null;
    public string $scope = 'sku';
    public string $brand_name = '';
    public string $notes = '';
    /** @var array<int, int> */
    public array $selectedSkuIds = [];
    public string $skuSearch = '';

    public function mount(): void
    {
        $this->businessUnitFilter = (string) (Auth::user()->getActiveBusinessUnitId() ?? 'all');

        $firstPromo = $this->promosQuery()->first();
        if ($firstPromo) {
            $this->selectedPromoId = $firstPromo->id;
        }

        $firstRealPromo = $this->realPromosQuery()->first();
        if ($firstRealPromo) {
            $this->selectedRealPromoId = $firstRealPromo->id;
        }
    }

    public function switchTab(string $tab): void
    {
        if (! in_array($tab, ['ig', 'real'], true)) {
            return;
        }

        $this->activeTab = $tab;
        $this->promoSearch = '';
        $this->resetCustomRange();

        if ($tab === 'ig' && ! $this->selectedPromoId) {
            $this->selectedPromoId = $this->promosQuery()->first()?->id;
        }

        if ($tab === 'real' && ! $this->selectedRealPromoId) {
            $this->selectedRealPromoId = $this->realPromosQuery()->first()?->id;
        }
    }

    public function togglePromoList(): void
    {
        $this->showPromoList = ! $this->showPromoList;
    }

    public function updatedBusinessUnitFilter(): void
    {
        $this->branchFilter = '';
        $this->resetCustomRange();
        $this->selectedPromoId = $this->promosQuery()->first()?->id;
        $this->selectedRealPromoId = $this->realPromosQuery()->first()?->id;
    }

    public function updatedRealPromoStatusFilter(): void
    {
        $this->resetCustomRange();
    }

    public function selectPromo(int $id): void
    {
        $this->selectedPromoId = $id;
        $this->resetCustomRange();
    }

    public function selectRealPromo(int $id): void
    {
        $this->selectedRealPromoId = $id;
        $this->resetCustomRange();
    }

    public function enableCustomRange(MarketingPromoAnalysisService $analysisService): void
    {
        $this->customRangeError = null;
        $defaultPeriods = null;

        if ($this->activeTab === 'ig' && $this->selectedPromoId) {
            $promo = MarketingPromo::find($this->selectedPromoId);
            if ($promo) {
                $defaultPeriods = $analysisService->periods($promo);
            }
        } elseif ($this->activeTab === 'real' && $this->selectedRealPromoId) {
            $promo = Promo::find($this->selectedRealPromoId);
            if ($promo) {
                $defaultPeriods = $analysisService->realPromoPeriods($promo);
            }
        }

        if ($defaultPeriods && ! empty($defaultPeriods['before']) && ! empty($defaultPeriods['promo'])) {
            $this->customBeforeStart = $defaultPeriods['before']['start']->format('Y-m-d');
            $this->customBeforeEnd = $defaultPeriods['before']['end']->format('Y-m-d');
            $this->customPromoStart = $defaultPeriods['promo']['start']->format('Y-m-d');
            $this->customPromoEnd = $defaultPeriods['promo']['end']->format('Y-m-d');
        } elseif ($defaultPeriods && ! empty($defaultPeriods['official']['start']) && ! empty($defaultPeriods['official']['end'])) {
            $pStart = $defaultPeriods['official']['start']->copy();
            $pEnd = $defaultPeriods['official']['end']->copy();
            $days = max(1, (int) $pStart->diffInDays($pEnd) + 1);
            $bEnd = $pStart->copy()->subDay();
            $bStart = $bEnd->copy()->subDays($days - 1);

            $this->customBeforeStart = $bStart->format('Y-m-d');
            $this->customBeforeEnd = $bEnd->format('Y-m-d');
            $this->customPromoStart = $pStart->format('Y-m-d');
            $this->customPromoEnd = $pEnd->format('Y-m-d');
        } else {
            $pEnd = now()->subDay()->startOfDay();
            $pStart = $pEnd->copy()->subDays(6);
            $bEnd = $pStart->copy()->subDay();
            $bStart = $bEnd->copy()->subDays(6);

            $this->customBeforeStart = $bStart->format('Y-m-d');
            $this->customBeforeEnd = $bEnd->format('Y-m-d');
            $this->customPromoStart = $pStart->format('Y-m-d');
            $this->customPromoEnd = $pEnd->format('Y-m-d');
        }

        $this->useCustomRange = true;
    }

    public function applyCustomRange(): void
    {
        $this->customRangeError = null;

        if (! $this->customBeforeStart || ! $this->customBeforeEnd || ! $this->customPromoStart || ! $this->customPromoEnd) {
            $this->customRangeError = 'Lengkapi tanggal mulai dan berakhir untuk kedua periode perbandingan.';

            return;
        }

        try {
            $bStart = Carbon::parse($this->customBeforeStart)->startOfDay();
            $bEnd = Carbon::parse($this->customBeforeEnd)->startOfDay();
            $pStart = Carbon::parse($this->customPromoStart)->startOfDay();
            $pEnd = Carbon::parse($this->customPromoEnd)->startOfDay();
        } catch (\Throwable) {
            $this->customRangeError = 'Format tanggal tidak valid.';

            return;
        }

        if ($bEnd->lt($bStart)) {
            $this->customRangeError = 'Tanggal akhir periode pembanding tidak boleh lebih awal dari tanggal mulainya.';

            return;
        }

        if ($pEnd->lt($pStart)) {
            $this->customRangeError = 'Tanggal akhir periode promo tidak boleh lebih awal dari tanggal mulainya.';

            return;
        }

        $this->useCustomRange = true;
    }

    public function resetCustomRange(): void
    {
        $this->useCustomRange = false;
        $this->customBeforeStart = null;
        $this->customBeforeEnd = null;
        $this->customPromoStart = null;
        $this->customPromoEnd = null;
        $this->customRangeError = null;
    }

    /**
     * @return array<string, ?string>|null
     */
    private function currentCustomRange(): ?array
    {
        if (! $this->useCustomRange || $this->customRangeError !== null) {
            return null;
        }

        if (! $this->customBeforeStart || ! $this->customBeforeEnd || ! $this->customPromoStart || ! $this->customPromoEnd) {
            return null;
        }

        return [
            'before_start' => $this->customBeforeStart,
            'before_end' => $this->customBeforeEnd,
            'promo_start' => $this->customPromoStart,
            'promo_end' => $this->customPromoEnd,
        ];
    }

    public function openCreateForm(): void
    {
        $this->resetForm();
        $this->formBusinessUnitId = ($this->businessUnitFilter && $this->businessUnitFilter !== 'all')
            ? $this->businessUnitFilter
            : null;
        $this->showForm = true;
    }

    public function openEditForm(int $id): void
    {
        $promo = MarketingPromo::with('skus')->findOrFail($id);
        $this->resetValidation();
        $this->promoId = $promo->id;
        $this->name = $promo->name;
        $this->formBusinessUnitId = $promo->business_unit_id ? (string) $promo->business_unit_id : null;
        $this->posted_at = $promo->posted_at?->format('Y-m-d');
        $this->start_date = $promo->start_date?->format('Y-m-d');
        $this->end_date = $promo->end_date?->format('Y-m-d');
        $this->scope = $promo->scope ?: 'sku';
        $this->brand_name = (string) ($promo->brand_name ?? '');
        $this->notes = (string) ($promo->notes ?? '');
        $this->selectedSkuIds = $promo->skus->pluck('product_accurate_id')->map(fn ($v) => (int) $v)->all();
        $this->skuSearch = '';
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetValidation();
    }

    public function addSku(int $productId): void
    {
        if (! in_array($productId, $this->selectedSkuIds, true)) {
            $this->selectedSkuIds[] = $productId;
        }
    }

    public function removeSku(int $productId): void
    {
        $this->selectedSkuIds = array_values(array_filter(
            $this->selectedSkuIds,
            fn ($id) => (int) $id !== $productId
        ));
    }

    public function updatedFormBusinessUnitId(): void
    {
        $this->skuSearch = '';
    }

    public function savePromo(): void
    {
        $this->posted_at = $this->posted_at ?: null;
        $this->start_date = $this->start_date ?: null;
        $this->end_date = $this->end_date ?: null;
        $this->formBusinessUnitId = $this->formBusinessUnitId ?: null;

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'formBusinessUnitId' => ['nullable', 'exists:business_units,id'],
            'posted_at' => ['nullable', 'date', 'required_without:start_date'],
            'start_date' => ['nullable', 'date', 'required_without:posted_at', 'before_or_equal:end_date'],
            'end_date' => ['required', 'date'],
            'scope' => ['required', 'in:sku,brand'],
            'brand_name' => ['required_if:scope,brand', 'nullable', 'string', 'max:100'],
            'selectedSkuIds' => ['required_if:scope,sku', 'array'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->scope === 'sku') {
            $rules['selectedSkuIds'][] = 'min:1';
        }

        if ($this->posted_at && ! $this->start_date) {
            $rules['posted_at'][] = 'before_or_equal:end_date';
        }

        $this->validate($rules, [
            'name.required' => 'Nama promo wajib diisi.',
            'posted_at.required_without' => 'Isi minimal salah satu: Tanggal Posting atau Tanggal Mulai.',
            'start_date.required_without' => 'Isi minimal salah satu: Tanggal Mulai atau Tanggal Posting.',
            'start_date.before_or_equal' => 'Tanggal mulai tidak boleh melebihi tanggal berakhir.',
            'posted_at.before_or_equal' => 'Tanggal posting tidak boleh melebihi tanggal berakhir.',
            'end_date.required' => 'Tanggal berakhir promo wajib diisi.',
            'brand_name.required_if' => 'Pilih brand untuk mode Semua Produk Brand.',
            'selectedSkuIds.required_if' => 'Pilih minimal 1 SKU produk untuk mode Pilih SKU.',
            'selectedSkuIds.min' => 'Pilih minimal 1 SKU produk untuk mode Pilih SKU.',
        ]);

        $promo = DB::transaction(function () {
            $payload = [
                'name' => trim($this->name),
                'business_unit_id' => $this->formBusinessUnitId ? (int) $this->formBusinessUnitId : null,
                'posted_at' => $this->posted_at,
                'start_date' => $this->start_date,
                'end_date' => $this->end_date,
                'scope' => $this->scope,
                'brand_name' => $this->scope === 'brand' ? trim($this->brand_name) : null,
                'notes' => trim($this->notes) ?: null,
            ];

            if ($this->promoId) {
                $promo = MarketingPromo::findOrFail($this->promoId);
                $promo->update($payload);
            } else {
                $payload['created_by'] = Auth::id();
                $promo = MarketingPromo::create($payload);
            }

            $promo->skus()->delete();
            if ($this->scope === 'sku' && ! empty($this->selectedSkuIds)) {
                $rows = collect($this->selectedSkuIds)
                    ->unique()
                    ->map(fn ($skuId) => ['product_accurate_id' => (int) $skuId])
                    ->all();
                $promo->skus()->createMany($rows);
            }

            return $promo;
        });

        $this->selectedPromoId = $promo->id;
        $this->showForm = false;
        session()->flash('am_success', 'Promo "' . $promo->name . '" berhasil disimpan.');
    }

    public function deletePromo(int $id): void
    {
        $promo = MarketingPromo::findOrFail($id);
        $deletedName = $promo->name;
        $promo->delete();

        if ($this->selectedPromoId === $id) {
            $this->selectedPromoId = $this->promosQuery()->first()?->id;
        }

        session()->flash('am_success', 'Promo "' . $deletedName . '" dihapus.');
    }

    public function exportExcel(MarketingPromoAnalysisService $analysisService)
    {
        $customRange = $this->currentCustomRange();

        if ($this->activeTab === 'real') {
            if (! $this->selectedRealPromoId) {
                return null;
            }

            $promo = Promo::with(['businessUnit', 'brand', 'branches'])->findOrFail($this->selectedRealPromoId);
            $analysis = $analysisService->analyzeRealPromo($promo, $this->branchFilter ?: null, null, $customRange);
            $slug = Str::slug($promo->name) ?: 'promo-riil';
            $fileName = 'analisis_promo_riil_' . $slug . '_' . now()->format('Ymd') . '.xlsx';

            return Excel::download(new AccountManagerPromoExport($promo, $analysis), $fileName);
        }

        if (! $this->selectedPromoId) {
            return null;
        }

        $promo = MarketingPromo::with('businessUnit')->findOrFail($this->selectedPromoId);
        $analysis = $analysisService->analyze($promo, $this->branchFilter ?: null, null, $customRange);

        $slug = Str::slug($promo->name) ?: 'promo';
        $fileName = 'analisis_promo_ig_' . $slug . '_' . now()->format('Ymd') . '.xlsx';

        return Excel::download(new AccountManagerPromoExport($promo, $analysis), $fileName);
    }

    public function formatRange(?Carbon $start, ?Carbon $end): string
    {
        if (! $start || ! $end) {
            return '-';
        }

        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        if ($start->isSameDay($end)) {
            return $start->day . ' ' . $months[$start->month] . ' ' . $start->year;
        }

        if ($start->year === $end->year && $start->month === $end->month) {
            return $start->day . '–' . $end->day . ' ' . $months[$end->month] . ' ' . $end->year;
        }

        if ($start->year === $end->year) {
            return $start->day . ' ' . $months[$start->month] . '–' . $end->day . ' ' . $months[$end->month] . ' ' . $end->year;
        }

        return $start->day . ' ' . $months[$start->month] . ' ' . $start->year
            . '–' . $end->day . ' ' . $months[$end->month] . ' ' . $end->year;
    }

    public function formatDate(?Carbon $date): string
    {
        if (! $date) {
            return '-';
        }

        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        return $date->day . ' ' . $months[$date->month] . ' ' . $date->year;
    }

    private function promosQuery(bool $applySearch = true)
    {
        $search = trim($this->promoSearch);

        return MarketingPromo::with('businessUnit')
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($q) {
                $q->where('business_unit_id', (int) $this->businessUnitFilter);
            })
            ->when($applySearch && $this->activeTab === 'ig' && $search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', '%' . $search . '%')
                        ->orWhere('brand_name', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('end_date')
            ->orderByDesc('id');
    }

    private function realPromosQuery(bool $applySearch = true)
    {
        $search = trim($this->promoSearch);

        return Promo::with(['businessUnit', 'brand', 'branches'])
            ->withCount(['skus', 'bundleSkus'])
            ->when($this->businessUnitFilter && $this->businessUnitFilter !== 'all', function ($q) {
                $buId = (int) $this->businessUnitFilter;
                $q->where(function ($sub) use ($buId) {
                    $sub->where('business_unit_id', $buId)
                        ->orWhereNull('business_unit_id');
                });
            })
            ->when($applySearch && $this->activeTab === 'real' && $search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', '%' . $search . '%')
                        ->orWhere('code', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('is_active')
            ->orderByDesc('end_date')
            ->orderByDesc('id');
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->promoId = null;
        $this->name = '';
        $this->formBusinessUnitId = null;
        $this->posted_at = null;
        $this->start_date = null;
        $this->end_date = null;
        $this->scope = 'sku';
        $this->brand_name = '';
        $this->notes = '';
        $this->selectedSkuIds = [];
        $this->skuSearch = '';
    }

    public function render(MarketingPromoAnalysisService $analysisService)
    {
        $businessUnits = BusinessUnit::orderBy('name')->get();

        $branchQuery = Branch::query();
        if ($this->businessUnitFilter && $this->businessUnitFilter !== 'all') {
            $branchQuery->where('business_unit_id', (int) $this->businessUnitFilter);
        }
        $availableBranches = $branchQuery->orderBy('name')->pluck('name');

        $igPromoCount = $this->promosQuery(false)->count();
        $realPromoCount = $this->realPromosQuery(false)->count();

        $promos = $this->promosQuery()->withCount('skus')->get()->map(function ($promo) use ($analysisService) {
            $promo->computed_periods = $analysisService->periods($promo);

            return $promo;
        });

        $realPromos = $this->realPromosQuery()->get()->map(function ($promo) use ($analysisService) {
            $promo->computed_periods = $analysisService->realPromoPeriods($promo);

            return $promo;
        });

        if ($this->realPromoStatusFilter !== 'all') {
            $realPromos = $realPromos->filter(function ($promo) {
                $status = $promo->computed_periods['status'] ?? '';

                return match ($this->realPromoStatusFilter) {
                    'running' => $status === 'PROMO BERJALAN',
                    'finished' => $status === 'PROMO SELESAI',
                    'other' => in_array($status, ['BELUM MULAI', 'BELUM ADA DATA', 'NON-AKTIF', 'TANPA JADWAL'], true),
                    default => true,
                };
            })->values();
        }

        $selectedPromo = null;
        $selectedRealPromo = null;
        $analysis = null;
        $customRange = $this->currentCustomRange();

        if ($this->activeTab === 'ig') {
            if ($this->selectedPromoId) {
                $selectedPromo = $promos->firstWhere('id', $this->selectedPromoId)
                    ?? MarketingPromo::with('businessUnit')->find($this->selectedPromoId);
            }
            if (! $selectedPromo && $promos->isNotEmpty()) {
                $selectedPromo = $promos->first();
                $this->selectedPromoId = $selectedPromo->id;
            }
            if ($selectedPromo) {
                $analysis = $analysisService->analyze($selectedPromo, $this->branchFilter ?: null, null, $customRange);
            }
        } else {
            if ($this->selectedRealPromoId) {
                $selectedRealPromo = $realPromos->firstWhere('id', $this->selectedRealPromoId);
            }
            if (! $selectedRealPromo && $realPromos->isNotEmpty()) {
                $selectedRealPromo = $realPromos->first();
                $this->selectedRealPromoId = $selectedRealPromo->id;
            }
            if ($selectedRealPromo) {
                $analysis = $analysisService->analyzeRealPromo($selectedRealPromo, $this->branchFilter ?: null, null, $customRange);
            }
        }

        $skuResults = collect();
        if ($this->showForm && $this->scope === 'sku' && mb_strlen(trim($this->skuSearch)) >= 2) {
            $term = trim($this->skuSearch);
            $skuResults = ProductAccurate::query()
                ->whereIn(DB::raw('UPPER(TRIM(categoryName))'), MarketingPromoAnalysisService::CATEGORIES)
                ->when($this->formBusinessUnitId, fn ($q) => $q->where('business_unit_id', (int) $this->formBusinessUnitId))
                ->where(function ($q) use ($term) {
                    $q->where('name', 'like', '%' . $term . '%')
                        ->orWhere('item_no', 'like', '%' . $term . '%');
                })
                ->orderBy('name')
                ->limit(30)
                ->get(['id', 'item_no', 'name', 'brandName', 'categoryName']);
        }

        $selectedSkus = ! empty($this->selectedSkuIds)
            ? ProductAccurate::whereIn('id', $this->selectedSkuIds)
                ->orderBy('name')
                ->get(['id', 'item_no', 'name', 'brandName', 'categoryName'])
            : collect();

        $availableBrands = ProductAccurate::query()
            ->whereIn(DB::raw('UPPER(TRIM(categoryName))'), MarketingPromoAnalysisService::CATEGORIES)
            ->when($this->formBusinessUnitId, fn ($q) => $q->where('business_unit_id', (int) $this->formBusinessUnitId))
            ->whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName');

        return view('livewire.zoffline.reporting.account-manager-report', [
            'businessUnits' => $businessUnits,
            'availableBranches' => $availableBranches,
            'promos' => $promos,
            'realPromos' => $realPromos,
            'igPromoCount' => $igPromoCount,
            'realPromoCount' => $realPromoCount,
            'selectedPromo' => $selectedPromo,
            'selectedRealPromo' => $selectedRealPromo,
            'analysis' => $analysis,
            'skuResults' => $skuResults,
            'selectedSkus' => $selectedSkus,
            'availableBrands' => $availableBrands,
        ])->layout($this->workspaceLayout(), ['title' => 'Laporan Account Marketing']);
    }
}
