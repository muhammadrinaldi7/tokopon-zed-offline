<div>
    @if ($isOpen)
        <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
            x-data="{
                scanning: false,
                detectedPrinters: [],
                scanError: '',
                async scanQzPrinters() {
                    this.scanning = true;
                    this.scanError = '';
                    try {
                        if (typeof window.qzListPrinters !== 'function') {
                            throw new Error('Fungsi QZ Tray tidak tersedia di halaman ini.');
                        }
                        const list = await window.qzListPrinters();
                        this.detectedPrinters = list || [];
                        if (this.detectedPrinters.length === 0) {
                            this.scanError = 'QZ Tray terhubung, tetapi tidak ada printer terdeteksi di OS ini.';
                        }
                    } catch (e) {
                        this.scanError = e?.message || 'Gagal terhubung ke QZ Tray. Pastikan QZ Tray berjalan.';
                    } finally {
                        this.scanning = false;
                    }
                }
            }"
            @keydown.escape.window="$wire.close()">

            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-3xl max-h-[92vh] overflow-hidden flex flex-col border border-neutral-100">
                {{-- Header --}}
                <div class="px-6 py-4 border-b border-neutral-100 flex items-center justify-between bg-neutral-50/70 shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-[#4E44DB]/10 text-[#4E44DB] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-neutral-800">Pengaturan Printer Struk</h3>
                            <p class="text-xs text-neutral-500">Profil printer tersimpan khusus untuk akun <strong>{{ auth()->user()->name ?? '-' }}</strong></p>
                        </div>
                    </div>
                    <button type="button" wire:click="close"
                        class="p-2 rounded-xl text-neutral-400 hover:text-neutral-700 hover:bg-neutral-100 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-6 overflow-y-auto space-y-6 flex-1">
                    {{-- 0. Metode / Jalur Cetak --}}
                    <div class="space-y-2.5">
                        <label class="text-xs font-black text-neutral-600 uppercase tracking-wider block">Metode / Jalur Cetak</label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            @foreach ($printMethods as $mKey => $mItem)
                                <button type="button" wire:click="$set('print_method', '{{ $mKey }}')"
                                    class="text-left p-3.5 rounded-2xl border-2 transition cursor-pointer {{ $print_method === $mKey ? 'border-[#4E44DB] bg-[#4E44DB]/5 shadow-xs' : 'border-neutral-200 hover:border-neutral-300 bg-white' }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-black {{ $print_method === $mKey ? 'text-[#4E44DB]' : 'text-neutral-800' }}">
                                            {{ $mItem['short'] }}
                                        </span>
                                        @if ($print_method === $mKey)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#4E44DB] text-white">Aktif</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-neutral-500 mt-1 leading-snug">{{ $mItem['description'] }}</p>
                                </button>
                            @endforeach
                        </div>
                        @error('print_method')
                            <p class="text-xs text-rose-500 font-bold">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 1. Nama Printer QZ Tray --}}
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <label class="text-xs font-black text-neutral-600 uppercase tracking-wider">Nama Printer di OS / QZ Tray</label>
                            <button type="button" @click="scanQzPrinters()" :disabled="scanning"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-[#4E44DB]/10 text-[#4E44DB] hover:bg-[#4E44DB]/20 transition cursor-pointer disabled:opacity-50">
                                <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': scanning }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span x-text="scanning ? 'Mendeteksi...' : 'Deteksi Printer (QZ Tray)'"></span>
                            </button>
                        </div>

                        @if ($print_method === 'rawbt')
                            <p class="text-[11px] font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-3 py-2">
                                Mode RawBT aktif: saat tombol Print ditekan, aplikasi akan langsung membuka RawBT Android (nama printer di bawah hanya dipakai jika suatu saat dicetak lewat QZ Tray PC).
                            </p>
                        @endif

                        <input type="text" wire:model="printer_name" placeholder="Contoh: PrinterKasir atau POS-80"
                            class="w-full px-4 py-2.5 rounded-xl border border-neutral-200 bg-neutral-50 focus:bg-white focus:border-[#4E44DB] focus:ring-2 focus:ring-[#4E44DB]/20 outline-none text-sm font-bold text-neutral-800">
                        @error('printer_name')
                            <p class="text-xs text-rose-500 font-bold">{{ $message }}</p>
                        @enderror

                        {{-- Detected QZ Printers Pills --}}
                        <template x-if="detectedPrinters.length > 0">
                            <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 space-y-2">
                                <p class="text-[11px] font-bold text-emerald-800">Printer terdeteksi di komputer ini (klik untuk pilih):</p>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="p in detectedPrinters" :key="p">
                                        <button type="button" @click="$wire.set('printer_name', p)"
                                            :class="$wire.printer_name === p ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-emerald-800 border-emerald-300 hover:bg-emerald-100'"
                                            class="px-2.5 py-1 rounded-lg text-xs font-bold border transition cursor-pointer"
                                            x-text="p">
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <template x-if="scanError">
                            <p class="text-xs font-semibold text-rose-600 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2" x-text="scanError"></p>
                        </template>
                    </div>

                    {{-- 2. Preset Kertas & Printer --}}
                    <div class="space-y-2.5">
                        <label class="text-xs font-black text-neutral-600 uppercase tracking-wider block">Pilih Preset Kertas & Printer</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach ($presets as $key => $item)
                                <button type="button" wire:click="selectPreset('{{ $key }}')"
                                    class="text-left p-3.5 rounded-2xl border-2 transition cursor-pointer {{ $preset === $key ? 'border-[#4E44DB] bg-[#4E44DB]/5 shadow-xs' : 'border-neutral-200 hover:border-neutral-300 bg-white' }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-black {{ $preset === $key ? 'text-[#4E44DB]' : 'text-neutral-800' }}">
                                            {{ $item['label'] }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $preset === $key ? 'bg-[#4E44DB] text-white' : 'bg-neutral-100 text-neutral-600' }}">
                                            {{ $item['paper'] }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-neutral-500 mt-1 leading-snug">{{ $item['description'] }}</p>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- 3. Fine-Tuning Parameter --}}
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 p-4 rounded-2xl bg-neutral-50 border border-neutral-200">
                        <div>
                            <label class="text-[11px] font-bold text-neutral-500 uppercase block mb-1">Font ESC/POS</label>
                            <select wire:model.live="font"
                                class="w-full px-3 py-2 rounded-xl border border-neutral-200 bg-white text-xs font-bold text-neutral-800 focus:border-[#4E44DB] outline-none">
                                <option value="A">Font A (Normal/Besar)</option>
                                <option value="B">Font B (Kecil/Rapat)</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-[11px] font-bold text-neutral-500 uppercase block mb-1">Lebar Kolom</label>
                            <input type="number" min="28" max="64" wire:model.live="columns"
                                class="w-full px-3 py-2 rounded-xl border border-neutral-200 bg-white text-xs font-bold text-neutral-800 focus:border-[#4E44DB] outline-none">
                            @error('columns') <span class="text-[10px] text-rose-500 font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="text-[11px] font-bold text-neutral-500 uppercase block mb-1">Feed Bawah (Baris)</label>
                            <input type="number" min="0" max="8" wire:model.live="feed_lines"
                                class="w-full px-3 py-2 rounded-xl border border-neutral-200 bg-white text-xs font-bold text-neutral-800 focus:border-[#4E44DB] outline-none">
                            @error('feed_lines') <span class="text-[10px] text-rose-500 font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div class="flex flex-col justify-center">
                            <label class="text-[11px] font-bold text-neutral-500 uppercase block mb-1">Potong Otomatis</label>
                            <label class="inline-flex items-center gap-2 cursor-pointer py-1.5">
                                <input type="checkbox" wire:model.live="auto_cut"
                                    class="w-4 h-4 rounded text-[#4E44DB] border-neutral-300 focus:ring-[#4E44DB] cursor-pointer">
                                <span class="text-xs font-bold text-neutral-700">Auto-Cut</span>
                            </label>
                        </div>
                    </div>

                    {{-- Android Auto 58mm Toggle --}}
                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-sky-200 bg-sky-50/70 cursor-pointer">
                        <input type="checkbox" wire:model.live="android_auto_58mm"
                            class="mt-0.5 w-4 h-4 rounded text-[#4E44DB] border-neutral-300 focus:ring-[#4E44DB] cursor-pointer">
                        <div>
                            <span class="text-xs font-bold text-sky-900 block">Otomatis format 58mm (32 kolom) jika cetak dari HP Android (RawBT)</span>
                            <span class="text-[11px] text-sky-700">Berguna jika 1 akun dipakai di PC kasir 80mm sekaligus di HP Android printer Bluetooth 58mm.</span>
                        </div>
                    </label>

                    {{-- 4. Mini Preview Lebar Karakter --}}
                    @php
                        $previewCols = max(28, min(64, (int) $columns));
                        $previewSep = str_repeat('-', $previewCols);
                        $sampleLeft = 'INFINIX SMART 20';
                        $sampleRight = 'Rp 2.399.000';
                        $spaceLen = max(1, $previewCols - strlen($sampleLeft) - strlen($sampleRight));
                        $sampleLine = $sampleLeft . str_repeat(' ', $spaceLen) . $sampleRight;
                    @endphp
                    <div class="space-y-1.5">
                        <span class="text-[11px] font-bold text-neutral-500 uppercase tracking-wider block">Simulasi Lebar Struk ({{ $previewCols }} Kolom · Font {{ $font }})</span>
                        <div class="bg-neutral-900 text-emerald-300 p-3.5 rounded-2xl overflow-x-auto font-mono text-[11px] leading-relaxed whitespace-pre"><div>{{ str_pad('SYIHAB STORE', $previewCols, ' ', STR_PAD_BOTH) }}</div><div>{{ $previewSep }}</div><div>{{ $sampleLine }}</div><div>{{ $previewSep }}</div></div>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="px-6 py-4 border-t border-neutral-100 bg-neutral-50 flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <button type="button" wire:click="testPrint"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold border border-neutral-300 bg-white text-neutral-700 hover:bg-neutral-100 transition cursor-pointer">
                        <svg class="w-4 h-4 text-[#4E44DB]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Test Print Penggaris
                    </button>

                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="close"
                            class="px-4 py-2.5 rounded-xl text-xs font-bold text-neutral-600 hover:bg-neutral-200/60 transition cursor-pointer">
                            Batal
                        </button>
                        <button type="button" wire:click="save"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#4E44DB] hover:bg-[#3c34af] shadow-sm transition cursor-pointer">
                            Simpan Pengaturan Akun
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
