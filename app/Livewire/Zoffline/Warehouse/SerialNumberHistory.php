<?php

namespace App\Livewire\Zoffline\Warehouse;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Services\SerialNumberHistoryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

class SerialNumberHistory extends Component
{
    use ResolvesWorkspaceLayout;

    public string $sn = '';
    public $productSn = null;
    public $allProductSns = [];
    public array $history = [];
    public ?array $latestStockEvent = null;
    public $latestWarranty = null;
    public array $anomalies = [];
    public array $summary = [];

    // Filter & Urutan Timeline
    public string $filterMode = 'valid'; // valid | all | qc_warranty | warehouse
    public string $sortOrder = 'desc';   // desc (Terbaru di Atas) | asc (Terlama di Atas)

    public function mount()
    {
        $this->sn = trim((string) request()->query('sn', ''));
        $this->loadHistory();
    }

    public function loadHistory()
    {
        $activeBuId = Auth::user()?->getActiveBusinessUnitId();
        $data = app(SerialNumberHistoryService::class)->build($this->sn, $activeBuId);

        $this->productSn = $data['product_sn'];
        $this->allProductSns = $data['all_product_sns'];
        $this->history = $data['events'];
        $this->latestStockEvent = $data['latest_stock_event'];
        $this->latestWarranty = $data['latest_warranty'];
        $this->anomalies = $data['anomalies'];
        $this->summary = $data['summary'];
    }

    public function setFilterMode(string $mode): void
    {
        if (in_array($mode, ['valid', 'all', 'qc_warranty', 'warehouse'], true)) {
            $this->filterMode = $mode;
        }
    }

    public function toggleSortOrder(): void
    {
        $this->sortOrder = $this->sortOrder === 'desc' ? 'asc' : 'desc';
    }

    #[Computed]
    public function filteredHistory(): array
    {
        $items = collect($this->history);

        if ($this->filterMode === 'valid') {
            $items = $items->filter(fn($item) => $item['group'] === 'valid');
        } elseif ($this->filterMode === 'qc_warranty') {
            $items = $items->filter(fn($item) => $item['group'] === 'qc_warranty' || in_array($item['type'], ['warranty_replacement', 'return_in'], true));
        } elseif ($this->filterMode === 'warehouse') {
            $items = $items->filter(fn($item) => $item['group'] === 'warehouse' || $item['type'] === 'inbound');
        }

        $items = $items->values()->all();

        usort($items, function ($a, $b) {
            $ta = $a['date'] instanceof \Carbon\Carbon ? $a['date']->timestamp : strtotime((string) $a['date']);
            $tb = $b['date'] instanceof \Carbon\Carbon ? $b['date']->timestamp : strtotime((string) $b['date']);
            return $this->sortOrder === 'desc' ? ($tb <=> $ta) : ($ta <=> $tb);
        });

        return $items;
    }

    public function render()
    {
        return view('livewire.zoffline.warehouse.serial-number-history')->layout($this->workspaceLayout(), ['title' => 'Riwayat Serial Number']);
    }
}
