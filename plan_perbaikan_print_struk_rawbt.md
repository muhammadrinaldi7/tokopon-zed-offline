# 🛠️ Plan Perbaikan: Pengaturan Print Struk & Pengalihan ke RawBT di `stagging`

**Tanggal Rencana:** 5 Desember 2026  
**Target Branch:** `stagging` (basis commit `62c06abb`)  
**Referensi Analisis:** [analisis_print_struk_rawbt.md](file:///C:/Users/USER/tokopon-zed-offline/analisis_print_struk_rawbt.md)

---

## Ringkasan Tujuan Perbaikan

Rencana kerja ini disusun untuk memperbaiki **4 akar masalah** yang menyebabkan tombol **Print Struk** di `stagging` gagal mengarah ke aplikasi **RawBT (`rawbt:base64,...`)** (maupun **QZ Tray** pada kondisi tertentu):

1. **Memperbaiki Lifecycle Listener Livewire v4 (`wire:navigate`):** Listener cetak tidak lagi bergantung pada event `livewire:initialized` saja, sehingga tetap langsung aktif setelah login dari `/login` maupun perpindahan halaman dari `/admin/*` via `wire:navigate`.
2. **Menambahkan Pilihan Eksplisit Metode Cetak (`print_method`: `auto` | `rawbt` | `qz`) + Memperkuat Deteksi Android:** Memberikan opsi jalur cetak di Pengaturan Printer sekaligus menambah fallback deteksi Android apabila mode *Situs Desktop* aktif di browser Chrome Android / Tablet.
3. **Menyatukan Script Cetak ke Partial Bersama & Memasang di `layouts/admin.blade.php`:** Agar tombol Print Struk di halaman Admin **Kelola Transaksi (`/admin/orders`)** dan modal terkait ikut berjalan di RawBT maupun QZ Tray.
4. **Mempertahankan 2 Tombol Cetak Modal Struk & Tidak Mengubah Workflow Deploy:** Sesuai arahan terbaru, kedua tombol di modal struk (`Print` & `Test QZ Silent`) tetap dipertahankan apa adanya dan file workflow CI/CD (`.github/workflows/*`) tidak disentuh.

> [!NOTE]
> **Tidak Ada Migrasi Database Baru:** Pengaturan `print_method` disimpan di dalam kolom JSON `users.printer_settings` yang sudah dibuat oleh migrasi [2026_12_05_150000_add_printer_settings_to_users_table.php](file:///C:/Users/USER/tokopon-zed-offline/database/migrations/2026_12_05_150000_add_printer_settings_to_users_table.php). Akun lama yang datanya masih `null` atau belum memiliki key `print_method` tetap kompatibel penuh lewat `EscposReceiptService::normalizeSettings()`.

---

## Arsitektur Alur Cetak Setelah Perbaikan

```mermaid
flowchart TD
    A["Halaman Mana Pun<br/>(layouts/z.blade.php atau layouts/admin.blade.php)"] -->|"Include partial terpusat"| B["partials/escpos-print-script.blade.php<br/>(Singleton guard + livewire:init + livewire:navigated)"]
    B --> C["User klik Print Struk<br/>(POS / Riwayat / Report / SellPhone / Admin Orders)"]
    C --> D["Backend: EscposReceiptService::resolveUserSettings()<br/>(Cek User-Agent, Sec-CH-UA-Platform, & print_method)"]
    D -->|"Dispatch print-receipt<br/>(base64Data, orderNumber, printerName, printMethod)"| E{"Evaluasi printMethod"}
    E -->|"printMethod === 'rawbt'"| F["Paksa buka rawbt:base64,...<br/>(Kebal mode Situs Desktop)"]
    E -->|"printMethod === 'qz'"| G["Paksa QZ Tray<br/>(ensureQzLoaded -> cetakDenganQZ)"]
    E -->|"printMethod === 'auto'"| H{"detectAndroidClient()<br/>(UA / userAgentData / Linux+Touch)"}
    H -->|"Ya (Android)"| F
    H -->|"Tidak (Desktop PC)"| G
```

---

## I. Daftar File yang Akan Dibuat & Diubah

| No | Status | File | Ringkasan Perubahan |
| :---: | :---: | :--- | :--- |
| 1 | **BARU** | `resources/views/partials/escpos-print-script.blade.php` | Partial JS terpusat: loader dinamis QZ Tray (`data-navigate-once` + fallback), singleton listener tahan `wire:navigate`, `detectAndroidClient()`, dan routing `printMethod` (`auto` \| `rawbt` \| `qz`). |
| 2 | **UBAH** | [z.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/z.blade.php#L226-L458) | Hapus script `qz-tray.min.js` & listener inline lama, ganti dengan `@include('partials.escpos-print-script')`. |
| 3 | **UBAH** | [admin.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/admin.blade.php#L46-L49) | Tambahkan `<livewire:zoffline.printer-settings-modal />` dan `@include('partials.escpos-print-script')` sebelum `</body>`. |
| 4 | **UBAH** | [EscposReceiptService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/EscposReceiptService.php#L67-L135) | Tambah `PRINT_METHODS` (`auto`, `rawbt`, `qz`), field `print_method` di `defaultSettings()` & `normalizeSettings()`, serta perkuat `resolveUserSettings()`. |
| 5 | **UBAH** | [PrinterSettingsModal.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/PrinterSettingsModal.php#L14-L165) | Tambah properti `$print_method = 'auto'`, validasi, simpan ke `printer_settings`, dan kirim `printMethod` pada `testPrint()`. |
| 6 | **UBAH** | [printer-settings-modal.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/printer-settings-modal.blade.php#L53-L171) | Tambah UI pilihan **Metode / Jalur Cetak** (`Otomatis`, `RawBT Android`, `QZ Tray PC`) dan info konteks bila mode `rawbt` dipilih. |
| 7 | **UBAH** | [user-management.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/pages/admin/user-management.blade.php#L56-L64) | Tambah `$editPrinterMethod = 'auto'` dan UI pilihan **Metode / Jalur Cetak** di Tab 5 (*Printer Struk*) agar seragam dengan `PrinterSettingsModal`. |
| 8 | **UBAH** | [WithCheckoutAndReceipt.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCheckoutAndReceipt.php#L1621-L1671) | Kirim `printMethod: $settings['print_method']` pada dispatch `print-receipt` dan `print-receipt-silent`. |
| 9 | **UBAH** | [RiwayatPenjualan.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Reporting/RiwayatPenjualan.php#L361-L397) | Kirim `printMethod: $settings['print_method']` pada dispatch `print-receipt` dan `print-receipt-silent`. |
| 10 | **UBAH** | [ManagementSalesReport.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Reporting/ManagementSalesReport.php#L877-L894) | Kirim `printMethod: $settings['print_method']` pada dispatch `print-receipt`. |
| 11 | **UBAH** | [History.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/History.php#L98-L119) | Kirim `printMethod: $settings['print_method']` pada dispatch `print-receipt`. |
| 12 | **UBAH** | [OrderManagement.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Orders/OrderManagement.php#L957-L993) | Kirim `printMethod: $settings['print_method']` pada dispatch `print-receipt`. |
| 13 | **DIABAIKAN** | [receipt-struk.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/receipt-struk.blade.php#L81-L103) & [riwayat-receipt.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/riwayat-receipt.blade.php#L34-L56) | **Tidak diubah** — 2 tombol cetak pada modal struk dibiarkan seperti saat ini sesuai keputusan user. |

---

## II. Rincian Teknis Tahapan Pengerjaan

### Tahap 1 — Backend: Tambah `print_method` & Perkuat Deteksi Android di `EscposReceiptService`

**File:** [EscposReceiptService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/EscposReceiptService.php#L62-L135)

1. Tambahkan konstanta `PRINT_METHODS` dan helper `printMethods()`:
   - `'auto'` → **Otomatis sesuai perangkat** (*Android ke RawBT, PC/Desktop ke QZ Tray*).
   - `'rawbt'` → **Selalu RawBT (Android / Bluetooth)** (*mengabaikan User-Agent browser, aman walau mode Situs Desktop aktif*).
   - `'qz'` → **Selalu QZ Tray (PC / Desktop)** (*mengirim perintah raw ESC/POS ke QZ Tray lokal*).
2. Tambahkan `'print_method' => 'auto'` di `defaultSettings()`.
3. Perbarui `normalizeSettings(?array $input, bool $isAndroid = false)`:
   - Validasi `$printMethod` harus termasuk dalam `['auto', 'rawbt', 'qz']`, jika tidak valid fallback ke `'auto'`.
   - Aturan `android_auto_58mm`: aktif jika `$androidAuto58mm` bernilai `true` **dan** (`$isAndroid === true` **atau** `$printMethod === 'rawbt'`), sehingga struk otomatis diformat 58mm / 32 kolom apabila user mengunci jalur ke RawBT.
   - Jika `$printMethod === 'qz'`, override Android 58mm tidak dipaksa kecuali user memang memilih preset `thermal_58`.
4. Perbarui `resolveUserSettings(?User $user = null)`:
   - Deteksi `$isAndroid` memeriksa `User-Agent` (`/Android/i`) **atau** header Client Hints `Sec-CH-UA-Platform` (`stripos($platform, 'Android') !== false`), karena sebagian browser Chromium mobile modern mengirim platform pada Client Hints saat `User-Agent` direduksi/diubah.

---

### Tahap 2 — UI & Komponen Pengaturan Printer (`PrinterSettingsModal` & `/admin/users`)

1. **Pada [PrinterSettingsModal.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/PrinterSettingsModal.php) & [printer-settings-modal.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/printer-settings-modal.blade.php):**
   - Tambahkan properti `public string $print_method = 'auto';`, load di `open()`, validasi `'print_method' => 'required|in:auto,rawbt,qz'`, dan simpan melalui `EscposReceiptService::normalizeSettings(...)`.
   - Tambahkan blok pilihan **Metode / Jalur Cetak** paling atas (3 kartu pilihan: *Otomatis*, *RawBT (Android / Bluetooth)*, *QZ Tray (PC / Desktop)*).
   - Saat `print_method === 'rawbt'`, tampilkan keterangan bahwa pencetakan akan langsung diarahkan ke aplikasi **RawBT** tanpa memerlukan QZ Tray atau nama printer Windows.
   - Pada `testPrint()`, ikut kirimkan `printMethod: $normalized['print_method']` pada event `print-receipt` (dan sesuaikan `$isAndroid` dengan `resolveUserSettings()` atau cek `$normalized['print_method'] === 'rawbt'`).

2. **Pada [user-management.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/pages/admin/user-management.blade.php):**
   - Tambahkan `public $editPrinterMethod = 'auto';` di baris ~57, isi dari `$ps['print_method']` di `editUser()` (baris ~202), validasi dan simpan di `savePrinterSettings()` (baris ~541–576), serta tambahkan 3 tombol/radio pilihan **Metode / Jalur Cetak** pada Tab 5 (*Printer Struk*, baris ~1168–1245).

---

### Tahap 3 — Kirim `printMethod` dari Semua Komponen Livewire Pencetak Struk

Tambahkan parameter `printMethod: $settings['print_method']` pada pemanggilan `$this->dispatch('print-receipt', ...)` di kelima komponen berikut (sedangkan `getEscposBase64QzSilent()` dibiarkan khusus untuk pengujian QZ Silent):

1. [WithCheckoutAndReceipt.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCheckoutAndReceipt.php#L1633-L1666) (`getEscposBase64()`)
2. [RiwayatPenjualan.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Reporting/RiwayatPenjualan.php#L373-L392) (`getEscposBase64()`)
3. [ManagementSalesReport.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Reporting/ManagementSalesReport.php#L889) (`getEscposBase64()`)
4. [History.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/History.php#L114) (`printReceipt()`)
5. [OrderManagement.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Orders/OrderManagement.php#L969-L988) (`getEscposBase64()`)

---

### Tahap 4 — Frontend: Partial Script Terpusat Tahan `wire:navigate` & Pasang di Kedua Layout

1. **Buat `resources/views/partials/escpos-print-script.blade.php`:**
   - Muat script QZ Tray dengan `data-navigate-once`:
     ```html
     <script src="https://cdn.jsdelivr.net/npm/qz-tray@2.2.4/qz-tray.min.js" data-navigate-once></script>
     ```
   - Sediakan fungsi `ensureQzTrayReady()` yang secara dinamis menyisipkan `<script src="https://cdn.jsdelivr.net/npm/qz-tray@2.2.4/qz-tray.min.js">` apabila user memulai sesi dari halaman `/login` (sehingga script di `<head>`/`<body>` layout `z` atau `admin` belum termuat saat initial load) dan memanggil `setupQzSecurity()`.
   - Sediakan fungsi `detectAndroidClient()`:
     ```javascript
     function detectAndroidClient() {
         const ua = navigator.userAgent || '';
         if (/Android/i.test(ua)) return true;
         if (navigator.userAgentData?.platform === 'Android') return true;
         // Fallback jika Chrome Android / Tablet mengaktifkan "Situs Desktop"
         const isLinuxDesktopUa = /Linux\s+(x86_64|aarch64|armv\w+)/i.test(ua) && !/CrOS/i.test(ua);
         if (isLinuxDesktopUa && (navigator.maxTouchPoints || 0) > 0) return true;
         return false;
     }
     ```
   - Daftarkan listener dengan **singleton guard** `window.__escposPrintListenerBound` di fungsi `registerEscposPrintListeners()` yang dipanggil **pada ketiga titik berikut**:
     - Langsung jika `typeof window.Livewire !== 'undefined'` (menangani kasus script baru masuk ke DOM via `wire:navigate` setelah `/login` atau perpindahan layout).
     - `document.addEventListener('livewire:init', registerEscposPrintListeners)` (menangani *hard reload* / load langsung).
     - `document.addEventListener('livewire:navigated', registerEscposPrintListeners)` (safety net setiap kali SPA selesai berpindah).
   - Logika handler `print-receipt`:
     - Parsing payload secara aman: `let payload = Array.isArray(event) ? (event[0] || {}) : (event?.detail || event || {});`
     - Tentukan target: `const shouldUseRawbt = printMethod === 'rawbt' || (printMethod !== 'qz' && detectAndroidClient());`
     - Jika `shouldUseRawbt === true` → arahkan ke ``window.location.href = `rawbt:base64,${base64Data}`;``
     - Jika `shouldUseRawbt === false` → panggil `cetakDenganQZ(base64Data, printerName);`
   - Logika handler `print-receipt-silent`: tetap menjalankan `cetakDenganQZ(base64Data, printerName)` khusus QZ Tray sesuai tombol uji yang ada.
2. **Update [z.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/z.blade.php#L226-L458):**
   - Gantikan script QZ Tray dan listener `print-receipt` / `print-receipt-silent` dengan `@include('partials.escpos-print-script')`.
3. **Update [admin.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/admin.blade.php#L46-L49):**
   - Tambahkan `<livewire:zoffline.printer-settings-modal />` dan `@include('partials.escpos-print-script')` agar halaman Admin (`/admin/orders`, dll.) mendukung cetak struk ke RawBT & QZ Tray sekaligus modal Pengaturan Printer.

---

### Tahap 5 — Tombol Modal Struk (Dibiarkan Tetap 2 Tombol)

**File:** [receipt-struk.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/receipt-struk.blade.php#L81-L103) & [riwayat-receipt.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/riwayat-receipt.blade.php#L34-L56)

- Sesuai keputusan user (*"button nya tetap biarkan 2 seperti yg ada saat ini"*), kedua tombol di header modal struk (**Print** biru dan **Test QZ Silent** ungu) **tidak diubah dan tetap dipertahankan**.

---

### Tahap 6 — Konfigurasi Deploy CI/CD (Tidak Diubah)

**File:** [.github/workflows/stagging.yml](file:///C:/Users/USER/tokopon-zed-offline/.github/workflows/stagging.yml#L39-L157) & [.github/workflows/testing.yml](file:///C:/Users/USER/tokopon-zed-offline/.github/workflows/testing.yml#L112-L122)

- Sesuai keputusan user (*"Untuk deploy jangan dirubah"*), seluruh file workflow di `.github/workflows/` **tidak disentuh**.

---

## III. Rencana Verifikasi Setelah Implementasi

Setelah seluruh perubahan diterapkan pada kode, verifikasi akan dilakukan pada skenario berikut:

1. **Syntax & Static Check PHP / Blade:**
   - Menjalankan `php -l` pada seluruh file PHP yang diubah dan `php artisan view:clear` / `php artisan optimize:clear` untuk memastikan tidak ada syntax error Blade.
2. **Unit / Feature Test (`php artisan test`):**
   - Menambahkan/menjalankan test untuk `EscposReceiptService::normalizeSettings()` dan `resolveUserSettings()` (menguji nilai `print_method`: `'auto'`, `'rawbt'`, `'qz'`, deteksi `User-Agent`, dan kompatibilitas data lama `null`).
3. **Verifikasi Alur Fungsional (Manual / Browser):**
   - **Kasus 1 (Login → POS via `wire:navigate`):** Login dari `/login`, masuk ke POS tanpa refresh F5, klik Print Struk → event `print-receipt` terpicu dan mengarah ke `rawbt:base64,...` di Android.
   - **Kasus 2 (`/admin/users` → POS via `wire:navigate`):** Edit pengaturan printer di `/admin/users`, klik menu Point of Sale di sidebar, klik Print Struk → listener langsung aktif tanpa hard-refresh.
   - **Kasus 3 (Chrome Android mode *Situs Desktop*):** Baik pada mode `auto` (fallback `Linux + touch`) maupun mode `rawbt`, klik Print Struk tetap mengarah ke `rawbt:base64,...` dan tidak jatuh ke `cetakDenganQZ()`.
   - **Kasus 4 (Halaman `/admin/orders`):** Buka struk dari Kelola Transaksi, klik Print Struk → mengarah ke RawBT (Android) / QZ Tray (Desktop).
   - **Kasus 5 (Test Print Penggaris di `PrinterSettingsModal`):** Mengikuti `print_method` yang dipilih di form modal sebelum maupun sesudah disimpan.
