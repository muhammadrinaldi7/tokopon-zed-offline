# 🔍 Analisis Teknis: Print Struk di `stagging` Tidak Mengarah ke RawBT (vs Branch `zedpos`)

**Tanggal Analisis:** 5 Desember 2026  
**Perbandingan Branch:** `origin/zedpos` (`6dce5481`) vs `origin/stagging` (`62c06abb`)  
**Cakupan:** Sistem Pengaturan Printer Per-User (`EscposReceiptService`, `PrinterSettingsModal`), Layout Livewire v4 (`z.blade.php` & `admin.blade.php`), Lifecycle SPA `wire:navigate`, dan Workflow CI/CD

---

## Ringkasan Eksekutif

Pada commit [`62c06abb`](https://github.com/muhammadrinaldi7/tokopon-zed-offline/commit/62c06abbcb68bdb0a3c8f5cee229e35c4884d390) di branch `origin/stagging` (*"feat: implement comprehensive order management, offline POS reporting, and receipt printing system"*), mekanisme cetak struk thermal diubah dari kode *inline* `DummyPrintConnector` di masing-masing komponen menjadi layanan terpusat `App\Services\EscposReceiptService` yang membaca profil `users.printer_settings`.

Setelah mengaudit seluruh diff antara `origin/zedpos` (`6dce5481`) dan `origin/stagging` (`62c06abb`) serta arsitektur Livewire `v4.2.4` yang digunakan, ditemukan **4 akar masalah utama** mengapa saat tombol **Print Struk** ditekan di `stagging` aplikasi **tidak mengarah ke RawBT (`rawbt:base64,...`)**:

1. **🔴 KRITIS — Listener `Livewire.on('print-receipt')` Terjebak Lifecycle `livewire:initialized` saat Navigasi SPA (`wire:navigate`):** Listener di [z.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/z.blade.php#L355-L410) **tidak pernah terdaftar** jika user masuk ke halaman POS/Riwayat melalui perpindahan `wire:navigate` (misalnya setelah login di `/login`, atau berpindah dari `/admin/users` ke POS setelah mengubah pengaturan printer).
2. **🔴 KRITIS — Pengaturan Printer Baru Tidak Menyimpan/Mengirim Metode Cetak (`RawBT` vs `QZ Tray`) & Deteksi Android Murni Bergantung pada `navigator.userAgent`:** Memilih preset `thermal_58` (*"Printer mini 58mm USB / Bluetooth Android (RawBT)"*) di `PrinterSettingsModal` maupun Tab Printer `/admin/users` hanya mengubah format kolom/font ESC/POS di backend, namun **tidak memaksa jalur RawBT di frontend**. Jika browser Android (atau Tablet) membuka domain staging dengan mode *Situs Desktop* (*Desktop site*), `navigator.userAgent` tidak lagi memuat kata `"Android"` sehingga JS salah melempar ke `cetakDenganQZ()` alih-alih `rawbt:base64,...`.
3. **🟠 TINGGI — Halaman Admin `Kelola Transaksi` (`/admin/orders`) Memakai `layouts.admin` Tanpa Listener Print:** Commit `62c06abb` memperbarui `OrderManagement::getEscposBase64()` untuk melempar event `print-receipt`, tetapi [admin.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/admin.blade.php) tidak memiliki script listener `print-receipt` sama sekali.
4. **🟡 MEDIUM — Tombol Ganda `Test QZ Silent` di Modal Struk & Overlap Target Deploy CI/CD:** Tombol perisai ungu (`getEscposBase64QzSilent` -> `print-receipt-silent`) berada tepat di samping tombol Print biru (`getEscposBase64` -> `print-receipt`) dan langsung memanggil `cetakDenganQZ()` tanpa pengecekan RawBT. Selain itu, workflow `.github/workflows/stagging.yml` (untuk branch `zedpos`) juga ikut men-deploy ke folder `core-laravel` yang dipakai `.github/workflows/testing.yml` (branch `stagging`).

> [!NOTE]
> **Status Working Tree Lokal Saat Analisis:** Branch `stagging` di workspace lokal ini masih berada pada commit `64823d3a` (tertinggal **6 commit** di belakang `origin/stagging` `62c06abb`, belum di-`git pull`). File baru seperti `EscposReceiptService.php` dan `PrinterSettingsModal.php` sudah berada di `origin/stagging` (`62c06abb`) tetapi belum ditarik ke working tree lokal.

---

## I. Diagram Alur Kegagalan Menuju RawBT

```mermaid
flowchart TD
    A["User buka web & login di /login<br/>(auth/login.blade.php - tanpa layout z.blade.php)"] -->|"Login.php: redirect('/', navigate: true)"| B["Halaman Home & POS via wire:navigate<br/>(Livewire SPA, tanpa full page reload)"]
    C["Admin ubah setting printer di /admin/users<br/>(layouts/admin.blade.php)"] -->|"Sidebar POS memakai wire:navigate"| B
    B --> D{"Apakah livewire:initialized<br/>pernah jalan di layouts/z.blade.php?"}
    D -->|"TIDAK (sudah terlewat di /login atau /admin)"| E["Listener Livewire.on('print-receipt')<br/>TIDAK TERDAFTAR<br/>Tombol Print diam tanpa aksi"]
    D -->|"YA (jika user hard-refresh F5 / load langsung)"| F["Klik tombol Print Struk<br/>(getEscposBase64 / printReceipt)"]
    F --> G{"Tombol mana yang diklik?"}
    G -->|"Tombol Ungu (Test QZ Silent)"| H["Event print-receipt-silent<br/>Langsung panggil cetakDenganQZ()<br/>Tidak pernah ke RawBT"]
    G -->|"Tombol Biru (Print Struk)"| I{"Cek halaman aktif"}
    I -->|"/admin/orders (layouts/admin.blade.php)"| J["Tidak ada script listener di admin.blade.php<br/>Gagal total tanpa aksi"]
    I -->|"Halaman POS / Riwayat / SellPhone (layouts/z.blade.php)"| K{"Cek /Android/i.test(navigator.userAgent)<br/>(Tidak cek preset thermal_58 / print_method)"}
    K -->|"False (Desktop / Tablet / Chrome Situs Desktop aktif)"| L["Masuk jalur Desktop: cetakDenganQZ()<br/>Alert / error QZ Tray"]
    K -->|"True (UA mengandung Android)"| M["Berhasil: window.location.href = 'rawbt:base64,...'"]
```

---

## II. Detail Akar Masalah (Root Causes)

### 1. 🔴 KRITIS — Listener `Livewire.on('print-receipt')` Mati Saat Masuk Melalui `wire:navigate` (Lifecycle Livewire v4)

| Item | Detail |
| :--- | :--- |
| **File Terkait** | [z.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/z.blade.php#L355-L410), [Login.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Auth/Login.php#L42-L44), [login.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/auth/login.blade.php#L19-L24), [admin-sidebar.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/admin-sidebar.blade.php#L116) |
| **Severity** | 🔴 **CRITICAL** |

**Penjelasan:**  
Di `resources/views/layouts/z.blade.php` (baris 355), seluruh listener cetak (`print-receipt` dan `print-receipt-silent`) didaftarkan di dalam callback `livewire:initialized`:

```javascript
document.addEventListener('livewire:initialized', () => {
    Livewire.on('print-receipt', (event) => {
        // ...
        const isAndroid = /Android/i.test(navigator.userAgent);
        if (isAndroid) {
            const rawbtUri = `rawbt:base64,${base64Data}`;
            window.location.href = rawbtUri;
        } else {
            cetakDenganQZ(base64Data, printerName);
        }
    });
});
```

Proyek ini menggunakan **Livewire `v4.2.4`** (`composer.lock`) dengan navigasi SPA `wire:navigate` aktif di hampir semua perpindahan halaman:
1. **Alur setelah Login:** Halaman `/login` memakai [login.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/auth/login.blade.php#L19-L24) (tidak me-load `layouts/z.blade.php`). Ketika halaman `/login` dimuat pertama kali, Livewire menembakkan event `livewire:initialized` di `/login`. Begitu user berhasil login, [Login.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Auth/Login.php#L43) memanggil:
   ```php
   $this->redirect('/', navigate: true);
   ```
   Kemudian dari beranda (`Home.php`), user klik card **Z-POS** (`$this->redirectRoute('zoffline.pos', navigate: true)`), **Riwayat Penjualan** (`navigate: true`), atau **Riwayat Pembelian** (`navigate: true`).
2. **Alur setelah setting printer di Admin:** Saat admin/kasir membuka `/admin/users` (layout `layouts/admin.blade.php`) untuk mengatur profil printer di Tab 5 lalu pindah ke POS melalui link sidebar `<a href="{{ route('zoffline.pos') }}" wire:navigate>` ([admin-sidebar.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/admin-sidebar.blade.php#L116)), perpindahan layout juga dilakukan via SPA `wire:navigate`.

> [!IMPORTANT]
> Pada Livewire v3/v4, event `livewire:initialized` **hanya dipancarkan sekali saat inisialisasi awal tab browser**, dan **tidak pernah dipancarkan lagi saat pergantian halaman via `wire:navigate`**. Akibatnya, script di `layouts/z.blade.php` memang dieksekusi oleh navigator SPA saat pindah ke halaman baru, **tetapi blok `document.addEventListener('livewire:initialized', ...)` di dalamnya tidak pernah berjalan**, sehingga `Livewire.on('print-receipt')` **tidak pernah terdaftar**.

**Mengapa di branch `zedpos` terasa normal, sedangkan di `stagging` gagal?**
- Di domain `zedpos` yang sudah dipakai rutin, kasir umumnya sudah login sebelumnya dan langsung membuka halaman POS/Riwayat dari bookmark atau *reload* URL langsung (bukan transisi `wire:navigate` dari `/login` atau `/admin/users`), sehingga `livewire:initialized` sempat berjalan di `z.blade.php`.
- Di `stagging`, alur pengujian fitur pengaturan printer baru mendorong penguji untuk login baru di `/login` atau berpindah dari halaman `/admin/users` ke `/zoffline/pos` menggunakan navigasi menu (`wire:navigate`), yang langsung memicu bug lifecycle ini: tombol cetak berputar *loading* lalu diam tanpa membuka RawBT maupun memunculkan error apa pun di layar.

---

### 2. 🔴 KRITIS — Pengaturan Printer Baru Tidak Mengirim `print_method` ke Frontend & Deteksi RawBT Hanya Mengandalkan String `User-Agent`

| Item | Detail |
| :--- | :--- |
| **File Terkait** | `app/Services/EscposReceiptService.php` (`62c06abb`), `app/Livewire/Zoffline/PrinterSettingsModal.php` (`62c06abb`), [WithCheckoutAndReceipt.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCheckoutAndReceipt.php), [z.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/z.blade.php#L361-L390) |
| **Severity** | 🔴 **CRITICAL** |

**Penjelasan:**  
Pada commit `62c06abb`, `EscposReceiptService` menyediakan preset **`thermal_58`** yang secara eksplisit diberi keterangan untuk RawBT:

```php
// app/Services/EscposReceiptService.php (commit 62c06abb)
'thermal_58' => [
    'label' => 'Thermal 58mm / Bluetooth (32 Kolom)',
    'paper' => '58mm',
    'font' => 'A',
    'columns' => 32,
    'auto_cut' => false,
    'feed_lines' => 4,
    'description' => 'Printer mini 58mm USB / Bluetooth Android (RawBT)',
],
```

Namun jika ditelusuri alurnya dari database sampai JavaScript browser:
1. **Tidak ada field metode cetak (`print_method`: `auto` / `rawbt` / `qz`)** di `EscposReceiptService::defaultSettings()` maupun di `PrinterSettingsModal.php`. Profil yang tersimpan di kolom JSON `users.printer_settings` hanya berisi `printer_name`, `preset`, `font`, `columns`, `auto_cut`, `feed_lines`, dan `android_auto_58mm`.
2. **Backend hanya mengirim `printerName`, tidak mengirim target driver/metode cetak:**
   ```php
   // WithCheckoutAndReceipt.php / RiwayatPenjualan.php / ManagementSalesReport.php / OrderManagement.php / History.php (62c06abb)
   $settings = EscposReceiptService::resolveUserSettings(Auth::user());
   $base64 = app(EscposReceiptService::class)->buildOrderReceiptBase64($this->completedOrder, $settings);

   $this->dispatch(
       'print-receipt',
       base64Data: $base64,
       orderNumber: $orderNumber,
       printerName: $settings['printer_name']
   );
   ```
   Pemilihan preset **`thermal_58`** (*RawBT*) di menu **Pengaturan Printer** sama sekali **tidak dibaca** oleh handler `Livewire.on('print-receipt')` di `layouts/z.blade.php`. Satu-satunya penentu RawBT vs QZ Tray di JavaScript masih:
   ```javascript
   const isAndroid = /Android/i.test(navigator.userAgent);
   ```
3. **Dampak saat mengakses domain `stagging`:**
   - **Setelan "Situs Desktop" (*Desktop site*) per-domain di Chrome Android / Tablet:** Chrome menyimpan opsi *Situs Desktop* per-domain (dan di Tablet Android Chrome >= 119 mengaktifkannya secara *default*). Saat *Situs Desktop* aktif pada domain `stagging`, `navigator.userAgent` berubah menjadi `Mozilla/5.0 (X11; Linux x86_64)...` tanpa kata `"Android"`. Akibatnya:
     - Di backend, `EscposReceiptService::resolveUserSettings()` (`preg_match('/Android/i', request()->header('User-Agent'))`) gagal mengaktifkan mode Android 58mm.
     - Di frontend, `isAndroid` bernilai `false`, sehingga browser Android langsung dialihkan ke `cetakDenganQZ(base64Data, printerName)` (yang memunculkan alert *"Pastikan aplikasi QZ Tray sudah berjalan di komputer ini!"* atau gagal koneksi WebSocket), **meskipun user sudah memilih preset `Thermal 58mm / Bluetooth Android (RawBT)`**.
   - Sebaliknya, pada browser Android yang membuka domain `zedpos` tanpa *Situs Desktop*, `navigator.userAgent` tetap memuat `"Android"` sehingga langsung memicu `rawbt:base64,...`.

> [!WARNING]
> **Kesalahpahaman UX pada Fitur Baru:** User/kasir yang mengaktifkan preset **Thermal 58mm / Bluetooth Android (RawBT)** di Pengaturan Printer wajar mengira tombol Print akan langsung mengarah ke RawBT di semua kondisi. Kenyataannya, preset tersebut di `62c06abb` hanya mengatur jumlah kolom (`32`) dan mematikan auto-cut pada payload ESC/POS, bukan memilih tujuan RawBT vs QZ Tray.

---

### 3. 🟠 TINGGI — Tombol Print Struk di Halaman Admin (`/admin/orders`) Tidak Memiliki Handler `print-receipt`

| Item | Detail |
| :--- | :--- |
| **File Terkait** | [OrderManagement.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Orders/OrderManagement.php#L30), [OrderManagement.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Orders/OrderManagement.php#L957-L993) (`62c06abb`), [riwayat-receipt.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/riwayat-receipt.blade.php#L10-L56), [admin.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/admin.blade.php) |
| **Severity** | 🟠 **HIGH** |

**Penjelasan:**  
Pada commit `62c06abb`, komponen `App\Livewire\Admin\Orders\OrderManagement` ikut di-refactor agar `getEscposBase64()` menggunakan `EscposReceiptService` dan men-dispatch `print-receipt` (dipanggil dari modal `@include('livewire.zoffline.pos.modal.riwayat-receipt')`).

Namun, `OrderManagement` menggunakan layout `#[Layout('layouts.admin')]`. Jika diperiksa seluruh isi [admin.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/layouts/admin.blade.php), layout admin tersebut:
- **Tidak memuat** library `qz-tray.min.js`.
- **Tidak memuat** `Livewire.on('print-receipt', ...)` maupun `Livewire.on('print-receipt-silent', ...)`.
- **Tidak memuat** `<livewire:zoffline.printer-settings-modal />`.

Akibatnya, jika admin/kasir menekan tombol Print Struk dari halaman **Kelola Transaksi** (`/admin/orders`) di perangkat Android maupun Desktop, event `print-receipt` dilempar ke ruang kosong dan tidak pernah mengarah ke RawBT maupun QZ Tray. *(Catatan: kondisi ini juga sudah ada sebelumnya pada `zedpos`, namun di `62c06abb` fitur cetak `OrderManagement` diperbarui tanpa memindahkan script listener ke layout admin.)*

---

### 4. 🟡 MEDIUM — Tombol Ganda `Test QZ Silent` di Modal Struk & Overlap Target Deploy CI/CD

#### A. Tombol Ganda di Modal Struk ([receipt-struk.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/receipt-struk.blade.php#L56-L103) & [riwayat-receipt.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/riwayat-receipt.blade.php#L10-L56))
Pada header modal struk, terdapat dua tombol cetak yang posisinya bersebelahan:
1. **Tombol Ikon Printer Biru** (`wire:click="getEscposBase64"`) → memicu event `print-receipt` (Android → RawBT, Desktop → QZ Tray).
2. **Tombol Ikon Perisai Ungu** (`wire:click="getEscposBase64QzSilent"`, tooltip *"Test QZ Silent"*) → memicu event `print-receipt-silent`, yang di `layouts/z.blade.php` baris 393–409 **langsung memanggil `cetakDenganQZ()` tanpa mengecek Android/RawBT sama sekali**.

Jika di HP Android pengguna tidak sengaja menekan ikon ungu di sebelah kanan ikon printer biru, browser di HP pasti langsung mencoba menghubungi WebSocket QZ Tray lokal dan gagal, bukan membuka RawBT.

#### B. Overlap Target Deploy GitHub Actions
Pemeriksaan terhadap file workflow CI/CD menunjukkan dua workflow menunjuk direktori server yang sama:
- [.github/workflows/testing.yml](file:///C:/Users/USER/tokopon-zed-offline/.github/workflows/testing.yml#L1-L156): Trigger `push` ke branch **`stagging`**, men-deploy ke `/home/${{ secrets.SSH_USERNAME }}/htdocs/core-laravel/`.
- [.github/workflows/stagging.yml](file:///C:/Users/USER/tokopon-zed-offline/.github/workflows/stagging.yml#L1-L246): Trigger `push` ke branch **`zedpos`**, memiliki 2 job deploy yaitu `deploy_vps` (ke `zedpos.syihabstore.id`) dan `deploy` (ke `/home/${{ secrets.SSH_USERNAME }}/htdocs/core-laravel/`).

Jika terjadi `push` ke `zedpos` setelah `stagging`, workflow `stagging.yml` dapat menimpa kode di server `core-laravel` dengan kode branch `zedpos` (dan sebaliknya).

---

## III. Tabel Perbandingan: `origin/zedpos` (`6dce5481`) vs `origin/stagging` (`62c06abb`)

| Aspek | Branch `origin/zedpos` (`6dce5481`) | Branch `origin/stagging` (`62c06abb`) | Dampak ke RawBT |
| :--- | :--- | :--- | :--- |
| **Generator ESC/POS** | Inline `DummyPrintConnector` di tiap komponen Livewire (`40` kolom hardcoded) | Terpusat di `App\Services\EscposReceiptService` berbasis `users.printer_settings` | Sama-sama menghasilkan `base64`, bukan penyebab kegagalan RawBT kecuali saat `android_auto_58mm` tidak terpicu karena UA |
| **Payload `print-receipt`** | `base64Data`, `orderNumber` | `base64Data`, `orderNumber`, `printerName` | Belum ada `printMethod` (`auto` / `rawbt` / `qz`), preset `thermal_58` tidak mengarahkan ke RawBT |
| **Deteksi RawBT di JS** | `/Android/i.test(navigator.userAgent)` | `/Android/i.test(navigator.userAgent)` | Gagal ke RawBT jika browser Android memakai mode *Situs Desktop* atau tablet modern pada domain `stagging` |
| **Event Hook Listener JS** | `document.addEventListener('livewire:initialized', ...)` di `layouts/z.blade.php` | `document.addEventListener('livewire:initialized', ...)` di `layouts/z.blade.php` | **Putus total** ketika user masuk ke POS/Riwayat via `wire:navigate` dari `/login` atau `/admin/users` |
| **Modal Setting Printer** | Belum ada | Ada (`PrinterSettingsModal` di sidebar + Tab 5 di `/admin/users`) | Perpindahan dari `/admin/users` (layout `admin`) ke POS (layout `z`) via `wire:navigate` membuat listener print tidak aktif |
| **Halaman `/admin/orders`** | Tidak punya listener print di `layouts/admin.blade.php` | Tidak punya listener print di `layouts/admin.blade.php` | Tombol Print Struk di `/admin/orders` tidak berfungsi di Android maupun Desktop |
| **Menu `pos.blade.php` (`print-rawbt`)** | Listener `$wire.on('print-rawbt')` (legacy, tidak dipanggil trait aktif) | Listener `$wire.on('print-rawbt')` (legacy, tidak dipanggil trait aktif) | Tidak dipakai oleh tombol di `receipt-struk.blade.php` yang memanggil `getEscposBase64` |

---

## IV. Rekomendasi Perbaikan (Action Plan)

Berikut langkah perbaikan yang disarankan agar tombol **Print Struk** di `stagging` konsisten mengarah ke **RawBT** baik setelah login (`wire:navigate`), setelah mengubah pengaturan printer di `/admin/users`, pada mode *Situs Desktop* Android, maupun dari `/admin/orders`:

### 1. Buat Listener Global Tahan `wire:navigate` & Pasang di `layouts/z.blade.php` dan `layouts/admin.blade.php`
Ekstrak script QZ Tray + RawBT ke partial terpisah (misalnya `resources/views/partials/escpos-print-script.blade.php`) dan `@include` pada kedua layout (`z.blade.php` dan `admin.blade.php`). Gunakan fungsi registrasi ber-guard yang langsung berjalan jika `window.Livewire` sudah terinisialisasi **dan** tetap terpasang ke `livewire:init` untuk load awal:

```javascript
function registerEscposPrintListeners() {
    if (window.__escposPrintListenerBound || typeof window.Livewire === 'undefined') {
        return;
    }
    window.__escposPrintListenerBound = true;

    Livewire.on('print-receipt', (event) => {
        let payload = Array.isArray(event) ? (event[0] || {}) : (event?.detail || event || {});
        let base64Data = payload?.base64Data || payload?.base64;
        let printerName = payload?.printerName || 'PrinterKasir';
        let printMethod = payload?.printMethod || 'auto'; // 'auto' | 'rawbt' | 'qz'

        if (!base64Data) {
            alert('Data struk gagal dibuat.');
            return;
        }

        const isAndroid = /Android/i.test(navigator.userAgent)
            || navigator.userAgentData?.platform === 'Android';

        const shouldUseRawbt = printMethod === 'rawbt' || (printMethod === 'auto' && isAndroid);

        if (shouldUseRawbt) {
            window.location.href = `rawbt:base64,${base64Data}`;
        } else {
            cetakDenganQZ(base64Data, printerName);
        }
    });
}

if (typeof window.Livewire !== 'undefined') {
    registerEscposPrintListeners();
}
document.addEventListener('livewire:init', registerEscposPrintListeners);
document.addEventListener('livewire:navigated', registerEscposPrintListeners);
```

> [!TIP]
> Guard `window.__escposPrintListenerBound` memastikan listener tidak terdaftar berulang kali saat `livewire:navigated` terpanggil berkali-kali, sekaligus menjamin listener langsung aktif meski script baru masuk ke DOM setelah `wire:navigate` dari `/login` atau `/admin/*`.

### 2. Tambahkan Field Eksplisit `print_method` (`auto` | `rawbt` | `qz`) pada Profil Printer User
- Pada `EscposReceiptService::defaultSettings()` & `normalizeSettings()`: tambahkan `'print_method' => 'auto'` (nilai valid: `'auto'`, `'rawbt'`, `'qz'`).
- Di `PrinterSettingsModal.php` & `user-management.blade.php`:
  - Sediakan pilihan **Metode / Jalur Cetak**:
    - `auto`: Otomatis (Android → RawBT, Desktop → QZ Tray)
    - `rawbt`: Selalu RawBT (Android / Bluetooth — kebal terhadap mode *Situs Desktop* browser)
    - `qz`: Selalu QZ Tray (PC / Laptop Kasir)
  - Saat user memilih preset `thermal_58`, pertahankan atau sarankan `print_method` sesuai kebutuhan perangkat agar pengguna Bluetooth Android bisa mengunci tujuan ke `rawbt` tanpa terpengaruh *User-Agent* browser.
- Pada semua method `getEscposBase64()`, `printReceipt()`, dan `testPrint()` di 5 komponen Livewire + `PrinterSettingsModal`, ikut kirimkan `printMethod: $settings['print_method']` di `$this->dispatch('print-receipt', ...)`.
- Pada `EscposReceiptService::resolveUserSettings()`, deteksi Android di backend dapat tetap memeriksa header `User-Agent`, **atau** memaksa 58mm jika `$settings['print_method'] === 'rawbt'` (saat `android_auto_58mm` aktif).

### 3. Amankan Tombol `Test QZ Silent` di Android / Mode RawBT
Di handler `print-receipt-silent` maupun UI [receipt-struk.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/receipt-struk.blade.php#L82) & [riwayat-receipt.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/pos/modal/riwayat-receipt.blade.php#L35):
- Sembunyikan atau beri peringatan jika diklik di Android / profil `rawbt`, atau pastikan tombol utama tetap satu yang jelas berlabel **Print** agar kasir di HP tidak salah menekan tombol perisai ungu.

### 4. Sinkronisasi Repository Lokal & Rapikan CI/CD Workflow
1. Sinkronkan branch lokal agar sesuai dengan `origin/stagging` (`62c06abb`) sebelum melakukan perbaikan:
   ```bash
   git pull origin stagging
   ```
2. Pastikan job `deploy` di [.github/workflows/stagging.yml](file:///C:/Users/USER/tokopon-zed-offline/.github/workflows/stagging.yml#L39-L157) (branch `zedpos`) tidak menimpa target `/home/${{ secrets.SSH_USERNAME }}/htdocs/core-laravel/` milik [.github/workflows/testing.yml](file:///C:/Users/USER/tokopon-zed-offline/.github/workflows/testing.yml#L112-L122) (branch `stagging`).
