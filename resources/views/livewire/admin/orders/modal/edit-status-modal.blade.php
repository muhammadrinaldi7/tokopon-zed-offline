{{-- ═══════════════════════════════════════════════════════════
      MODAL: Edit Status Transaksi (Order / SellPhone / PO)
 ═══════════════════════════════════════════════════════════ --}}
@if ($showEditStatusModal && $editTargetId)
    @php
        $statusOptions = match ($editTargetType) {
            'order'          => $orderStatusesMap,
            'sell_phone'     => $sellPhoneStatusesMap,
            'purchase_order' => $poStatusesMap,
            default          => [],
        };
        $typeBadge = match ($editTargetType) {
            'order'          => 'PENJUALAN (ORDER)',
            'sell_phone'     => 'PEMBELIAN HP / TRADE-IN',
            'purchase_order' => 'PO SUPPLIER',
            default          => 'TRANSAKSI',
        };
        $isCancelTarget = in_array($editNewStatus, ['CANCELLED', 'REJECTED', 'DRAFT'], true);
        $isCompleteTarget = $editNewStatus === 'COMPLETED';
    @endphp
    <div wire:key="modal-edit-transaction-status" class="fixed inset-0 z-[110] flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 max-w-xl w-full overflow-hidden flex flex-col max-h-[92vh]">
            {{-- Header --}}
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-slate-50 shrink-0">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-700 text-[10px] font-black uppercase tracking-wider">
                            {{ $typeBadge }}
                        </span>
                        <h3 class="font-extrabold text-gray-900 text-base">Edit Status Transaksi</h3>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5 font-mono">
                        {{ $editTargetCode }} &bull; {{ $editTargetParty }}
                    </p>
                </div>
                <button type="button" wire:click="closeEditStatusModal"
                    class="p-1.5 text-gray-400 hover:text-gray-600 hover:bg-gray-200 rounded-lg transition">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Body --}}
            <div class="p-6 overflow-y-auto space-y-4">
                {{-- Status Saat Ini -> Status Baru --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-gray-50 p-4 rounded-xl border border-gray-200">
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1">Status Saat Ini</p>
                        <span class="inline-block px-3 py-1 rounded-lg text-xs font-black bg-white border border-gray-300 text-gray-800">
                            {{ $statusOptions[$editCurrentStatus] ?? $editCurrentStatus }}
                        </span>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">
                            Ubah Ke Status Baru <span class="text-rose-500">*</span>
                        </label>
                        <select wire:model.live="editNewStatus"
                            class="w-full px-3 py-2 bg-white border border-blue-300 rounded-lg text-xs font-bold text-gray-900 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                            @foreach ($statusOptions as $val => $lbl)
                                <option value="{{ $val }}">{{ $lbl }} ({{ $val }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @error('editNewStatus')
                    <div class="p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-xs font-bold text-rose-700">
                        {{ $message }}
                    </div>
                @enderror

                {{-- Peringatan Dampak Otomatis (Accurate / Trade-In) --}}
                @if (!empty($editImpactWarnings))
                    <div class="p-3.5 bg-amber-50 border border-amber-300 rounded-xl space-y-1.5 text-xs text-amber-950">
                        <p class="font-black uppercase text-[10px] tracking-wider text-amber-800 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            Perhatian Sinkronisasi Accurate & Relasi
                        </p>
                        @foreach ($editImpactWarnings as $warn)
                            <p class="leading-relaxed">{{ $warn }}</p>
                        @endforeach
                    </div>
                @endif

                {{-- Opsi Sinkronisasi Stok & SN Lokal jika dibatalkan --}}
                @if ($isCancelTarget && in_array($editTargetType, ['order', 'sell_phone'], true))
                    <div class="p-3.5 bg-rose-50/70 border border-rose-200 rounded-xl">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" wire:model="editSyncStockAndSn"
                                class="mt-0.5 w-4 h-4 text-rose-600 border-rose-300 rounded focus:ring-rose-500">
                            <span class="text-xs text-rose-900 leading-relaxed">
                                @if ($editTargetType === 'order')
                                    <strong>Kembalikan Status SN/IMEI & Stok Gudang Lokal:</strong>
                                    Ubah SN pada item order kembali ke <b>Available</b> dan tambah stok gudang lokal (+qty). <em>(Jangan centang jika SN sudah diretur / terjual di transaksi lain.)</em>
                                @else
                                    <strong>Hapus Stok SN/IMEI Buyback & Kurangi Stok Gudang Lokal (-1):</strong>
                                    Hanya diizinkan jika unit masih berstatus <b>Available</b> di gudang.
                                @endif
                            </span>
                        </label>
                    </div>
                @endif

                {{-- Opsi Lepas Unit Trade-In jika Order dibatalkan / di-draft --}}
                @if ($editTargetType === 'order' && $isCancelTarget && $editHasLinkedTradeIn)
                    <div class="p-3.5 bg-indigo-50/70 border border-indigo-200 rounded-xl">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" wire:model="editReleaseTradeIn"
                                class="mt-0.5 w-4 h-4 text-indigo-600 border-indigo-300 rounded focus:ring-indigo-500">
                            <span class="text-xs text-indigo-900 leading-relaxed">
                                <strong>Lepas Unit Trade-In & Kembalikan ke TRADE_IN_READY:</strong>
                                Unit trade-in yang terhubung akan dilepas dari order ini, nominal trade-in direset ke 0,
                                dan unit muncul lagi di daftar Trade-In POS sehingga bisa ditarik pada transaksi lain.
                            </span>
                        </label>
                    </div>
                @endif

                {{-- Peringatan saat SellPhone diubah ke TRADE_IN_READY --}}
                @if ($editTargetType === 'sell_phone' && $editNewStatus === 'TRADE_IN_READY')
                    <div class="p-3.5 bg-indigo-50 border border-indigo-200 rounded-xl text-xs text-indigo-900 leading-relaxed">
                        <p class="font-black uppercase text-[10px] tracking-wider text-indigo-700 mb-1">Kembali ke Antrean Trade-In POS</p>
                        Relasi order, tipe & nominal trade-in, serta rekening refund akan dikosongkan otomatis.
                        Pastikan order terkait sudah dibatalkan / direset ke Draft agar unit tidak dipakai ganda.
                    </div>
                @endif

                {{-- Input Opsional Nomor Faktur Accurate saat ubah ke COMPLETED --}}
                @if ($isCompleteTarget && in_array($editTargetType, ['order', 'sell_phone'], true))
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">
                            No. Faktur Accurate (Opsional — isi jika sudah diinput manual di Accurate)
                        </label>
                        <input type="text" wire:model="editAccurateRefInput"
                            placeholder="{{ $editTargetType === 'order' ? 'Contoh: SI.2026.12.0001' : 'Contoh: PI.2026.12.0001' }}"
                            class="w-full px-3.5 py-2 bg-gray-50 border border-gray-300 rounded-xl text-xs font-mono font-bold focus:bg-white focus:border-blue-500">
                    </div>
                @endif

                {{-- Alasan Perubahan Status (Wajib) --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1.5">
                        Alasan Perubahan Status <span class="text-rose-500">*</span>
                    </label>
                    <textarea wire:model="editStatusReason" rows="2"
                        placeholder="Jelaskan alasan edit status (akan tercatat permanen di Audit Log)..."
                        class="w-full px-3.5 py-2.5 bg-gray-50 border border-gray-300 rounded-xl text-sm focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"></textarea>
                    @error('editStatusReason')
                        <p class="text-xs text-rose-600 font-bold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Audit Trail Terakhir --}}
                @if (!empty($editAuditLogs))
                    <div class="border-t border-gray-100 pt-3">
                        <p class="text-[10px] font-black text-gray-400 uppercase tracking-wider mb-2">Riwayat Perubahan Status Terakhir</p>
                        <div class="space-y-1.5 max-h-36 overflow-y-auto">
                            @foreach ($editAuditLogs as $log)
                                <div class="p-2.5 bg-slate-50 border border-slate-200 rounded-lg text-[11px]">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold text-slate-800">
                                            {{ $log['from'] ?: '-' }} &rarr; <span class="text-blue-700">{{ $log['to'] ?: '-' }}</span>
                                        </span>
                                        <span class="text-[10px] text-slate-400 font-mono">{{ $log['at'] }}</span>
                                    </div>
                                    <p class="text-slate-600 mt-0.5">{{ $log['reason'] }}</p>
                                    <p class="text-[10px] text-slate-400 mt-0.5">Oleh: {{ $log['actor'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- Footer --}}
            <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-end gap-2 shrink-0">
                <button type="button" wire:click="closeEditStatusModal"
                    class="px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-bold text-xs rounded-xl hover:bg-gray-100 transition">
                    Batal
                </button>
                <button type="button" wire:click="saveEditedStatus" wire:loading.attr="disabled"
                    class="px-5 py-2.5 bg-[#1c69d4] hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                    Simpan Perubahan Status
                </button>
            </div>
        </div>
    </div>
@endif
