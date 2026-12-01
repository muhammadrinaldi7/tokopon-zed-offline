<?php

namespace App\Livewire\Zoffline\Warehouse;

use App\Models\ProductSerialNumber;
use Livewire\Component;
use Livewire\Attributes\Layout;

class CheckSerialNumber extends Component
{
    public $keyword = '';
    public $result = null;
    public $hasSearched = false;

    #[Layout('layouts.z')]
    public function render()
    {
        return view('livewire.zoffline.warehouse.check-serial-number');
    }

    public function search()
    {
        $this->validate([
            'keyword' => 'required|string|min:3'
        ], [
            'keyword.required' => 'Silakan masukkan Serial Number (IMEI).',
            'keyword.min' => 'Masukkan minimal 3 karakter.'
        ]);

        $this->hasSearched = true;
        $trimmed = trim($this->keyword);
        $activeBuId = \Illuminate\Support\Facades\Auth::user()?->getActiveBusinessUnitId();

        $matches = ProductSerialNumber::with(['warehouse', 'productAccurate', 'businessUnit'])
            ->where('serial_number', $trimmed)
            ->orderByDesc('id')
            ->get();

        $this->result = $activeBuId
            ? ($matches->firstWhere('business_unit_id', $activeBuId) ?? $matches->first())
            : $matches->first();

        // Reset the input so scanner can scan the next one easily
        $this->keyword = '';
    }
}
