{{-- ═══════════════════════════════════════════════════════════
     MODAL: Daftar Trade-In Siap Proses (GSK -> GSK)
═══════════════════════════════════════════════════════════ --}}
@if ($showTradeInModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
        <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[85vh] flex flex-col overflow-hidden">
            <div class="px-6 py-4 bg-linear-to-r from-indigo-600 to-purple-600 text-white flex items-center justify-between shrink-0">
                <div>
                    <h3 class="text-lg font-black flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                        </svg>
                        Tarik Kredit Trade-In (GSK)
                    </h3>
                    <p class="text-xs text-indigo-100 mt-0.5">Daftar pembelian SellPhone mode Tukar Tambah yang sudah Approved & siap digunakan di POS.</p>
                </div>
                <button type="button" wire:click="closeTradeInModal"
                    class="p-1.5 rounded-xl bg-white/15 hover:bg-white/25 text-white transition cursor-pointer">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto flex-1 space-y-3 bg-gray-50/60">
                @forelse($this->readyTradeInList as $sp)
                    <div class="bg-white border border-indigo-100 rounded-2xl p-4 shadow-xs hover:border-indigo-400 hover:shadow-md transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-indigo-100 text-indigo-700 font-mono">#TPD-{{ str_pad($sp->id, 4, '0', STR_PAD_LEFT) }}</span>
                                <span class="font-bold text-gray-900 text-sm">{{ $sp->user->name ?? 'Customer' }}</span>
                                @if($sp->user?->profile?->phone_number)
                                    <span class="text-xs text-gray-500 font-mono">({{ $sp->user->profile->phone_number }})</span>
                                @endif
                            </div>
                            <div class="text-xs font-semibold text-gray-700">
                                {{ $sp->phone_model ?: ($sp->productAccurate->name ?? 'HP Bekas') }}
                            </div>
                            <div class="text-[11px] text-gray-500 font-mono">
                                IMEI: <strong>{{ $sp->imei ?: '-' }}</strong> • {{ $sp->created_at?->format('d/m/Y H:i') }}
                            </div>
                        </div>
                        <div class="flex sm:flex-col items-center sm:items-end justify-between gap-2 shrink-0">
                            <div class="text-right">
                                <span class="text-[10px] uppercase font-bold text-gray-400 block">Nilai Tukar Tambah</span>
                                <span class="text-base font-black text-emerald-600">Rp {{ number_format($sp->appraised_value, 0, ',', '.') }}</span>
                            </div>
                            <button type="button" wire:click="loadTradeIn({{ $sp->id }})"
                                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer">
                                Gunakan Trade-In
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="py-12 text-center text-gray-400">
                        <p class="font-bold text-sm text-gray-500">Belum ada transaksi Trade-In yang siap diproses.</p>
                        <p class="text-xs mt-1">Pastikan FL menginput pembelian di SellPhone dengan mode <strong>Tukar Tambah (Trade-In)</strong> dan sudah di-Approve.</p>
                    </div>
                @endforelse
            </div>

            <div class="px-6 py-3.5 bg-white border-t border-gray-100 flex justify-end shrink-0">
                <button type="button" wire:click="closeTradeInModal"
                    class="px-5 py-2 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl transition cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>
@endif
