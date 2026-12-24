<div>
    @if(count($businessUnits) > 0)
        <div class="flex items-center gap-1.5 sm:gap-2 bg-[#EFF6FF]/80 hover:bg-[#EFF6FF] border border-[#BFDBFE] rounded-xl px-2.5 sm:px-3 py-1.5 transition-colors">
            <svg class="w-3.5 h-3.5 text-[#1c69d4] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
            </svg>
            <span class="text-[11px] font-semibold text-slate-500 hidden xl:block">Unit:</span>
            <select wire:model.live="activeUnitId"
                class="bg-transparent text-xs font-bold text-[#1c69d4] border-none focus:ring-0 cursor-pointer appearance-none outline-none p-0 pr-4 max-w-[120px] sm:max-w-[180px] truncate"
                style="background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%231c69d4%22%20d%3D%22M287%2069.4a17.6%2017.6%200%200%200-13-5.4H18.4c-5%200-9.3%201.8-12.9%205.4A17.6%2017.6%200%200%200%200%2082.2c0%205%201.8%209.3%205.4%2012.9l128%20127.9c3.6%203.6%207.8%205.4%2012.8%205.4s9.2-1.8%2012.8-5.4L287%2095c3.5-3.5%205.4-7.8%205.4-12.8%200-5-1.9-9.2-5.5-12.8z%22%2F%3E%3C%2Fsvg%3E'); background-repeat: no-repeat; background-position: right center; background-size: 8px auto;">
                @foreach($businessUnits as $bu)
                    <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
</div>
