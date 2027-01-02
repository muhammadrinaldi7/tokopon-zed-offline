<div>
    <div class="mb-6 flex justify-between items-end">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $promo ? 'Edit Promo' : 'Tambah Promo Baru' }}</h1>
            <p class="text-gray-500 text-sm mt-1">Lengkapi form di bawah ini untuk mengatur promo atau voucher diskon.
            </p>
        </div>
        <a href="{{ route('admin.promos.index') }}" wire:navigate
            class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-xl text-sm font-semibold transition-colors flex items-center gap-2">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali
        </a>
    </div>

    <form wire:submit="save" class="space-y-6">
        {{-- Section 1: Informasi Dasar --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Informasi Promo
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Nama Promo <span
                            class="text-red-500">*</span></label>
                    <input type="text" wire:model="name"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        placeholder="Misal: Cashback 10% Samsung">
                    @error('name')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Kode Voucher</label>
                    <input type="text" wire:model="code"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 uppercase font-mono"
                        placeholder="Opsional (misal: S24CASHBACK)">
                    @error('code')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-bold text-gray-700 mb-2">Deskripsi Promo</label>
                    <textarea wire:model="description" rows="2"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        placeholder="Opsional (misal: Diskon khusus pelanggan setia)"></textarea>
                    @error('description')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>



        {{-- Section 2: Kategori & Akuntansi --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
                Kategori
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Kategori Promo <span
                            class="text-red-500">*</span></label>
                    <select wire:model.live="category"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="internal">Tanggungan Internal Toko</option>
                        <option value="brand">Sponsor Brand (Klaim)</option>
                    </select>
                    @error('category')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                @if ($category === 'brand')
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-2">Brand Sponsor <span
                                class="text-red-500">*</span></label>
                        <select wire:model="brand_id"
                            class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <option value="">-- Pilih Brand --</option>
                            @foreach ($brands as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                        @error('brand_id')
                            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div class="{{ $category !== 'brand' ? 'md:col-span-1' : 'md:col-span-2' }}">
                    <label class="block text-sm font-bold text-gray-700 mb-2">GL Account Accurate (Otomatis)</label>
                    <input type="text" wire:model="accurate_account_no" readonly disabled
                        class="w-full bg-gray-100 text-gray-500 cursor-not-allowed border border-gray-300 rounded-xl px-4 py-2 font-mono"
                        placeholder="Misal: 6100.01">
                    <p class="text-xs text-gray-500 mt-1">Kode akun perkiraan diskon di Accurate Online (Diisi otomatis berdasarkan kategori).</p>
                    @error('accurate_account_no')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-bold text-gray-700 mb-2">Dukungan Cabang (Opsional)</label>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($branches as $branch)
                            <label
                                class="inline-flex items-center cursor-pointer bg-white border border-gray-200 px-3 py-1.5 rounded-lg text-sm shadow-sm hover:bg-gray-50">
                                <input type="checkbox" wire:model="selected_branches" value="{{ $branch->id }}"
                                    class="rounded text-indigo-600 focus:ring-indigo-500 mr-2">
                                <span class="font-medium text-gray-700">{{ $branch->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-xs text-gray-500 mt-2">Kosongkan jika promo berlaku untuk semua cabang.</p>
                    @error('selected_branches')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-2 mt-4">
                    @php
                        $selectedPmStr = array_map('strval', $selected_payment_methods);
                    @endphp
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                        <label class="block text-sm font-bold text-gray-700">
                            Dukungan Metode Pembayaran (Opsional)
                        </label>
                        @if (count($selectedPmStr) > 0)
                            <div class="flex items-center gap-2">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                    {{ count($selectedPmStr) }} metode dipilih
                                </span>
                                <button type="button" wire:click="clearPaymentMethods"
                                    class="text-xs font-semibold text-red-600 hover:text-red-700 hover:underline">
                                    Reset Semua
                                </button>
                            </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach ($groupedPaymentMethods as $group)
                            @php
                                $groupSelectedCount = count(array_intersect($group['ids'], $selectedPmStr));
                                $groupAllSelected = count($group['ids']) > 0 && $groupSelectedCount === count($group['ids']);
                            @endphp
                            <div class="bg-gray-50/70 border border-gray-200 rounded-xl p-3.5">
                                <div class="flex items-center justify-between gap-2 mb-2.5 pb-2 border-b border-gray-200/80">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold {{ $group['is_cash'] ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800' }}">
                                            {{ $group['label'] }}
                                        </span>
                                        <span class="text-[11px] text-gray-500">
                                            {{ $groupSelectedCount }}/{{ count($group['ids']) }}
                                        </span>
                                    </div>
                                    <button type="button"
                                        wire:click="togglePaymentGroup({{ json_encode($group['ids']) }})"
                                        class="text-xs font-semibold {{ $groupAllSelected ? 'text-red-600 hover:text-red-700' : 'text-indigo-600 hover:text-indigo-700' }} hover:underline">
                                        {{ $groupAllSelected ? 'Batal Semua' : 'Pilih Semua' }}
                                    </button>
                                </div>

                                <div class="flex flex-wrap gap-2">
                                    @foreach ($group['items'] as $entry)
                                        @php
                                            $pm = $entry['model'];
                                            $isChecked = in_array((string) $pm->id, $selectedPmStr, true);
                                            $tooltipParts = array_filter([
                                                $pm->bank_name ? 'Bank: ' . $pm->bank_name : null,
                                                $pm->account_number ? 'Rek: ' . $pm->account_number : null,
                                                $pm->account_owner ? 'a.n ' . $pm->account_owner : null,
                                                $pm->accurate_bank_no ? 'GL: ' . $pm->accurate_bank_no : null,
                                            ]);
                                        @endphp
                                        <label title="{{ implode(' | ', $tooltipParts) }}"
                                            class="inline-flex items-center cursor-pointer border px-3 py-1.5 rounded-lg text-sm shadow-sm transition-colors {{ $isChecked ? 'bg-indigo-50 border-indigo-400 text-indigo-800' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50' }}">
                                            <input type="checkbox" wire:model.live="selected_payment_methods"
                                                value="{{ $pm->id }}"
                                                class="rounded text-indigo-600 focus:ring-indigo-500 mr-2">
                                            <span class="font-medium">{{ $pm->name }}</span>
                                            @if ($entry['has_duplicate_name'] && ($pm->account_number || $pm->accurate_bank_no))
                                                <span class="ml-1.5 text-[11px] font-mono text-gray-500">
                                                    ({{ $pm->account_number ?: $pm->accurate_bank_no }})
                                                </span>
                                            @endif
                                            @if (!$pm->is_active)
                                                <span
                                                    class="ml-1.5 px-1.5 py-0.5 text-[10px] font-bold rounded bg-gray-200 text-gray-600">
                                                    Nonaktif
                                                </span>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if (count($selectedPmStr) > 0)
                        <div class="mt-3 p-3.5 rounded-xl border border-indigo-200 bg-indigo-50/50">
                            <label class="relative inline-flex items-start cursor-pointer">
                                <input type="checkbox" wire:model.live="allow_split_payment" class="sr-only peer">
                                <div
                                    class="mt-0.5 w-11 h-6 shrink-0 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[4px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                                </div>
                                <div class="ml-3">
                                    <span class="text-sm font-bold text-gray-800">Berlaku untuk Split Payment</span>
                                    @if ($allow_split_payment)
                                        <p class="text-xs text-emerald-700 mt-0.5">
                                            Promo tetap berlaku saat pelanggan melakukan split payment bersama metode lain,
                                            selama minimal salah satu metode terpilih di atas digunakan (nominal &gt; 0).
                                        </p>
                                    @else
                                        <p class="text-xs text-amber-700 mt-0.5">
                                            Promo HANYA berlaku jika seluruh pembayaran menggunakan metode yang dipilih di
                                            atas (tidak boleh digabung/split dengan metode lain).
                                        </p>
                                    @endif
                                </div>
                            </label>
                        </div>
                    @endif

                    <p class="text-xs text-gray-500 mt-2">Kosongkan jika promo berlaku untuk semua metode pembayaran.
                        Jika dipilih, atur apakah promo wajib digunakan penuh (non-split) atau boleh digabung dengan
                        metode pembayaran lain (split payment).</p>
                    @error('selected_payment_methods')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>



        {{-- Section 3: Nominal Diskon --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Aturan Diskon
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Tipe Diskon <span
                            class="text-red-500">*</span></label>
                    <select wire:model.live="discount_type"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="fixed">Nominal Tetap (Rp)</option>
                        <option value="percentage">Persentase (%)</option>
                    </select>
                    @error('discount_type')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">
                        Nilai Diskon <span class="text-red-500">*</span>
                    </label>

                    @if ($discount_type === 'fixed')
                        {{-- INPUT DENGAN MASK RUPIAH --}}
                        <div class="relative" wire:key="discount-fixed-container" x-data="{
                            rawVal: @entangle('discount_value'),
                            get maskedVal() {
                                if (!this.rawVal) return '';
                                return this.rawVal.toString().replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                            },
                            set maskedVal(val) {
                                this.rawVal = val.replace(/\D/g, '');
                            }
                        }">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">Rp</span>
                            <input type="text" x-model="maskedVal"
                                @keydown="if (!/[0-9]|Backspace|Delete|Tab|Arrow/.test($event.key)) $event.preventDefault()"
                                class="w-full pl-11 pr-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="0">
                        </div>
                    @else
                        {{-- INPUT PERSENTASE BIASA --}}
                        <div class="relative" wire:key="discount-percentage-container">
                            <input type="number" wire:model="discount_value"
                                class="w-full pl-4 pr-10 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                min="0" max="100" placeholder="0">
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">%</span>
                        </div>
                    @endif

                    @error('discount_value')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                @if ($discount_type === 'percentage')
                    <div class="md:col-span-2">
                        <label class="block text-sm font-bold text-gray-700 mb-2">Maksimal Potongan (Opsional)</label>

                        {{-- INPUT MAKSIMAL POTONGAN JUGA DIBERI MASK RUPIAH --}}
                        <div class="relative max-w-md" wire:key="max-discount-container" x-data="{
                            rawMax: @entangle('max_discount'),
                            get maskedMax() {
                                if (!this.rawMax) return '';
                                return this.rawMax.toString().replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                            },
                            set maskedMax(val) {
                                this.rawMax = val.replace(/\D/g, '');
                            }
                        }">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">Rp</span>
                            <input type="text" x-model="maskedMax"
                                @keydown="if (!/[0-9]|Backspace|Delete|Tab|Arrow/.test($event.key)) $event.preventDefault()"
                                class="w-full pl-11 pr-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="Biarkan kosong jika tanpa batas">
                        </div>

                        @error('max_discount')
                            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
            </div>
        </div>



        {{-- Section 4: Periode Berlaku --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                Periode Promo
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 items-end">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Mulai Berlaku</label>
                    <input type="date" wire:model="start_date"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    @error('start_date')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Berakhir Pada</label>
                    <input type="date" wire:model="end_date"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    @error('end_date')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="flex items-center h-[42px]">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="sr-only peer">
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                        </div>
                        <span class="ml-3 text-sm font-bold text-gray-700">Promo Aktif</span>
                    </label>
                </div>

                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Kuota Penggunaan</label>
                    <input type="number" wire:model="quota"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        min="1" placeholder="Kosongkan jika tanpa batas">
                    @error('quota')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Biarkan tanggal kosong jika promo berlaku selamanya.</p>
        </div>



        {{-- Section 5: Syarat & Ketentuan --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Syarat & Ketentuan
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Minimal Transaksi</label>

                    <div class="relative" wire:key="min-transaction-container" x-data="{
                        rawMinTx: @entangle('min_transaction_amount'),
                        get maskedMinTx() {
                            if (!this.rawMinTx) return '';
                            return this.rawMinTx.toString().replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                        },
                        set maskedMinTx(val) {
                            this.rawMinTx = val.replace(/\D/g, '');
                        }
                    }">

                        {{-- Badge Rp di dalam input --}}
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">Rp</span>

                        <input type="text" x-model="maskedMinTx"
                            @keydown="if (!/[0-9]|Backspace|Delete|Tab|Arrow/.test($event.key)) $event.preventDefault()"
                            class="w-full pl-11 pr-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                            placeholder="Kosongkan jika tanpa minimal">

                    </div>

                    @error('min_transaction_amount')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Minimal Kuantitas Barang (Pcs)</label>
                    <input type="number" wire:model="min_qty"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        min="1" placeholder="Kosongkan jika tanpa minimal">
                    @error('min_qty')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Maksimal Kuantitas Barang (Pcs)</label>
                    <input type="number" wire:model="max_qty"
                        class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        min="1" placeholder="Kosongkan jika tanpa batas">
                    <p class="text-xs text-gray-500 mt-1">Maks. jumlah unit yang boleh mendapat diskon per nota.</p>
                    @error('max_qty')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div
                    class="flex flex-col gap-4 justify-center md:col-span-3 mt-2 bg-gray-50 p-4 rounded-xl border border-gray-200">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" wire:model="is_multiply" class="sr-only peer">
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                        </div>
                        <div class="ml-3">
                            <span class="text-sm font-bold text-gray-700">Berlaku Kelipatan</span>
                            <p class="text-xs text-gray-500 mt-1">Jika aktif, nilai diskon akan dikalikan sesuai jumlah
                                syarat minimum qty/transaksi yang terpenuhi di dalam satu nota.</p>
                        </div>
                    </label>

                    <label class="relative inline-flex items-center cursor-pointer mt-2">
                        <input type="checkbox" wire:model="is_combinable" class="sr-only peer">
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                        </div>
                        <div class="ml-3">
                            <span class="text-sm font-bold text-gray-700">Dapat Digabungkan</span>
                            <p class="text-xs text-gray-500 mt-1">Jika dinonaktifkan, promo ini tidak bisa digunakan
                                bersamaan dengan promo lain di transaksi yang sama.</p>
                        </div>
                    </label>
                </div>

                {{-- Toggle Bundling --}}
                <div class="md:col-span-3 mt-2">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" wire:model.live="is_bundle" class="sr-only peer">
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-amber-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500">
                        </div>
                        <span class="ml-3 text-sm font-bold text-gray-700">Promo Bundling</span>
                    </label>
                    <p class="text-xs text-gray-500 mt-1">Aktifkan jika promo ini juga memberikan diskon tambahan untuk
                        produk pendamping (Bundle) jika dibeli bersamaan dengan produk utama di atas.</p>
                </div>

                @if ($is_bundle)
                    <div class="md:col-span-3 mt-2 bg-amber-50 rounded-xl p-4 border border-amber-200">
                        <h4 class="font-bold text-amber-800 mb-4 border-b border-amber-200 pb-2">Aturan Diskon Produk
                            Pendamping (Bundle)</h4>

                        <!-- Global bundle discount fields have been removed in v3.0, moved to per-item below -->

                        <div class="mb-6">
                            <label class="block text-sm font-bold text-amber-900 mb-2">Maks. Qty Produk Pendamping yang
                                Dapat Diskon (Opsional)</label>
                            <input type="number" wire:model="bundle_max_qty"
                                class="max-w-xs border border-amber-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                                min="1" placeholder="Kosongkan = tanpa batas">
                            <p class="text-xs text-amber-700 mt-1">Misal: jika diisi 1, maka hanya 1 unit smartwatch
                                yang dapat diskon meskipun pelanggan beli 2.</p>
                            @error('bundle_max_qty')
                                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Global Bundle Discount Settings --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 p-4 bg-amber-50 border border-amber-200 rounded-xl">
                            <div class="col-span-1 md:col-span-2">
                                <h4 class="font-bold text-amber-900 mb-1">Konfigurasi Diskon Bundling</h4>
                                <p class="text-xs text-amber-700">Diskon ini akan berlaku sama untuk semua produk pendamping yang ada di daftar bawah.</p>
                            </div>

                            <div>
                                <label class="block text-sm font-bold text-amber-900 mb-2">Tipe Diskon</label>
                                <select wire:model.live="bundle_discount_type"
                                    class="w-full border border-amber-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white">
                                    <option value="fixed">Nominal (Rp)</option>
                                    <option value="percentage">Persen (%)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-bold text-amber-900 mb-2">Nilai Diskon</label>
                                @if ($bundle_discount_type === 'fixed')
                                    <div class="relative" wire:key="bundle-discount-fixed" x-data="{
                                        rawVal: @entangle('bundle_discount_value'),
                                        get maskedVal() {
                                            if (!this.rawVal) return '';
                                            return this.rawVal.toString().replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                                        },
                                        set maskedVal(val) {
                                            this.rawVal = val.replace(/\D/g, '');
                                        }
                                    }">
                                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">Rp</span>
                                        <input type="text" x-model="maskedVal"
                                            @keydown="if (!/[0-9]|Backspace|Delete|Tab|Arrow/.test($event.key)) $event.preventDefault()"
                                            class="w-full pl-11 pr-4 py-2 border border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                                            placeholder="0">
                                    </div>
                                @else
                                    <div class="relative" wire:key="bundle-discount-percentage">
                                        <input type="number" wire:model="bundle_discount_value"
                                            class="w-full pl-4 pr-10 py-2 border border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                                            min="0" max="100" placeholder="0">
                                        <span class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">%</span>
                                    </div>
                                @endif
                                @error('bundle_discount_value')
                                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            @if ($bundle_discount_type === 'percentage')
                                <div class="col-span-1 md:col-span-2">
                                    <label class="block text-sm font-bold text-amber-900 mb-2">Maks. Potongan (Opsional)</label>
                                    <div class="relative max-w-md" wire:key="bundle-max-discount-container" x-data="{
                                        rawMax: @entangle('bundle_max_discount'),
                                        get maskedMax() {
                                            if (!this.rawMax) return '';
                                            return this.rawMax.toString().replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                                        },
                                        set maskedMax(val) {
                                            this.rawMax = val.replace(/\D/g, '');
                                        }
                                    }">
                                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">Rp</span>
                                        <input type="text" x-model="maskedMax"
                                            @keydown="if (!/[0-9]|Backspace|Delete|Tab|Arrow/.test($event.key)) $event.preventDefault()"
                                            class="w-full pl-11 pr-4 py-2 border border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                                            placeholder="Tanpa batas">
                                    </div>
                                    @error('bundle_max_discount')
                                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif
                        </div>

                        {{-- Bundle Reward Products --}}
                        <div>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                <div>
                                    <label class="block text-sm font-bold text-amber-900">
                                        Produk Pendamping (Bundle)
                                    </label>
                                    <p class="text-xs text-amber-700 mt-0.5">Pilih produk yang akan mendapat potongan diskon
                                        tambahan di atas JIKA produk utama dibeli.</p>
                                </div>
                                @if (count($selected_bundle_skus) > 0)
                                    <button type="button" wire:click="resetBundleSkus"
                                        wire:confirm="Yakin ingin menghapus semua produk pendamping (bundle) yang dipilih?"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-red-600 bg-white border border-red-200 hover:bg-red-50 rounded-lg transition-colors self-start sm:self-center shrink-0">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                        Reset Semua ({{ count($selected_bundle_skus) }})
                                    </button>
                                @endif
                            </div>

                            <div class="relative max-w-md">
                                <input type="text" wire:model.live.debounce.300ms="search_bundle_sku"
                                    class="w-full border border-amber-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                                    placeholder="Ketik nama produk pendamping atau SKU...">

                                @if (count($bundle_sku_search_results) > 0)
                                    <div
                                        class="absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-60 overflow-y-auto">
                                        @foreach ($bundle_sku_search_results as $item)
                                            <div wire:click="addBundleSku('{{ $item['sku'] }}', '{{ $item['name'] }}')"
                                                class="px-4 py-2 hover:bg-amber-50 cursor-pointer border-b border-gray-100 last:border-0">
                                                <div class="font-bold text-sm text-gray-800">{{ $item['name'] }}</div>
                                                <div class="text-xs text-amber-600 font-mono">{{ $item['sku'] }}
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="mt-4 flex flex-col gap-3">
                                @foreach ($selected_bundle_skus as $index => $item)
                                    <div
                                        class="bg-white border border-amber-200 p-4 rounded-xl shadow-sm flex flex-col md:flex-row gap-4 items-start md:items-center">
                                        <div class="flex-1">
                                            <div class="font-bold text-gray-700">{{ $item['name'] }}</div>
                                            <div class="text-xs text-amber-600 font-mono">{{ $item['sku'] }}</div>
                                        </div>


                                        <button type="button" wire:click="removeBundleSku('{{ $item['sku'] }}')"
                                            class="mt-4 md:mt-0 text-red-500 hover:bg-red-50 p-2 rounded-lg transition-colors border border-transparent hover:border-red-200">
                                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                                                stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                @endforeach

                                @if (count($selected_bundle_skus) === 0)
                                    <div
                                        class="text-sm text-amber-500 italic p-4 bg-amber-50 rounded-xl border border-dashed border-amber-300 text-center">
                                        Belum ada produk pendamping yang dipilih. Silakan cari dan pilih dari kotak
                                        pencarian di atas.</div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                <div class="md:col-span-3 mt-4">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" wire:model.live="apply_to_all_items" class="sr-only peer">
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                        </div>
                        <span class="ml-3 text-sm font-bold text-gray-700">Berlaku untuk semua barang</span>
                    </label>
                </div>

                @if (!$apply_to_all_items)
                    <div class="md:col-span-3 mt-2 bg-gray-50 rounded-xl p-4 border border-gray-200">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                            <div>
                                <label class="block text-sm font-bold text-gray-700">
                                    Pilih Barang yang Berlaku (Pilih produk/SKU Utama)
                                </label>
                                <p class="text-xs text-gray-500 mt-0.5">Produk-produk ini yang akan menjadi trigger validasi
                                    promo dan mendapatkan diskon utama.</p>
                            </div>
                            @if (count($selected_skus) > 0)
                                <button type="button" wire:click="resetSkus"
                                    wire:confirm="Yakin ingin menghapus semua barang yang dipilih?"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-red-600 bg-white border border-red-200 hover:bg-red-50 rounded-lg transition-colors self-start sm:self-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                    Reset Semua ({{ count($selected_skus) }})
                                </button>
                            @endif
                        </div>

                        <div class="relative max-w-md">
                            <input type="text" wire:model.live.debounce.300ms="search_sku"
                                class="w-full border border-gray-300 rounded-xl px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="Ketik nama produk atau SKU...">

                            @if (count($sku_search_results) > 0)
                                <div
                                    class="absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-60 overflow-y-auto">
                                    @foreach ($sku_search_results as $item)
                                        <div wire:click="addSku('{{ $item['sku'] }}', '{{ $item['name'] }}')"
                                            class="px-4 py-2 hover:bg-indigo-50 cursor-pointer border-b border-gray-100 last:border-0">
                                            <div class="font-bold text-sm text-gray-800">{{ $item['name'] }}</div>
                                            <div class="text-xs text-indigo-600 font-mono">{{ $item['sku'] }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ($selected_skus as $index => $item)
                                <div
                                    class="inline-flex items-center gap-2 bg-white border border-gray-200 px-3 py-1.5 rounded-lg text-sm shadow-sm">
                                    <div>
                                        <span class="font-bold text-gray-700">{{ $item['name'] }}</span>
                                        <span
                                            class="text-xs text-gray-400 font-mono ml-1">({{ $item['sku'] }})</span>
                                    </div>
                                    <button type="button" wire:click="removeSku('{{ $item['sku'] }}')"
                                        class="text-red-500 hover:bg-red-50 p-1 rounded-md transition-colors">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24"
                                            stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                            @endforeach

                            @if (count($selected_skus) === 0)
                                <div class="text-sm text-gray-400 italic">Belum ada barang utama yang dipilih.</div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="pt-6 border-t border-gray-100 flex justify-end">
            <button type="submit"
                class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-8 rounded-xl shadow-lg shadow-indigo-200 transition-all flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
                Simpan Promo
            </button>
        </div>
    </form>
</div>
