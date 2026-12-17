@props([
    'model',
    'live' => false,
    'wireKey' => null,
    'id' => null,
    'placeholder' => 'Contoh: 11.500.000',
    'prefix' => 'Rp',
    'inputClass' => 'w-full pl-11 pr-4 py-3 bg-white border border-gray-300 rounded-xl text-base font-black text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none tabular-nums',
])

<div class="relative"
    @if ($wireKey) wire:key="{{ $wireKey }}" @endif
    x-data="{
        rawVal: @if ($live) @entangle($model).live @else @entangle($model) @endif,
        get formattedVal() {
            if (this.rawVal === null || this.rawVal === undefined) return '';
            const digits = String(this.rawVal).replace(/\D/g, '');
            if (digits === '') return '';
            return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },
        set formattedVal(val) {
            if (!val) {
                this.rawVal = '';
                return;
            }
            const digits = String(val).replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            this.rawVal = digits;
        }
    }"
>
    @if ($prefix)
        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-xs font-bold text-gray-400">
            {{ $prefix }}
        </span>
    @endif
    <input
        @if ($id) id="{{ $id }}" @endif
        type="text"
        inputmode="numeric"
        x-model="formattedVal"
        @keydown="
            if ($event.ctrlKey || $event.metaKey || ['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End', 'Enter'].includes($event.key)) return;
            if (!/[0-9]/.test($event.key)) $event.preventDefault();
        "
        placeholder="{{ $placeholder }}"
        {{ $attributes->merge(['class' => $inputClass]) }}
    >
</div>
