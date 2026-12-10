# Analisis Arsitektur & Rekomendasi: Manajemen Harga Jual Per-IMEI (Unit Second) & Dual-Mode E-Commerce API

> [!IMPORTANT]
> Dokumen ini merupakan analisis teknis dan cetak biru (*blueprint*) arsitektur sebelum implementasi kode. Seluruh temuan merujuk langsung pada struktur database, portal **Zoffline** (operasional cabang/Sales/FL), portal **Admin**, integrasi **Accurate Online**, serta **API E-Commerce (Web & Mobile)** yang berjalan saat ini.

---

## 1. Ringkasan Eksekutif (Keputusan & Rekomendasi Utama)

| Aspek | Rekomendasi Arsitektur | Alasan Utama |
| :--- | :--- | :--- |
| **Menu Kontrol Harga untuk Sales / FL** | **YA — Buat Menu Baru Khusus di Portal Zoffline (`/zoffline/unit-pricing`) dengan Pendekatan Hybrid** | Menu SN eksisting (`/admin/accurate-sync-sn`) berada di portal Admin dan memaparkan **HPP grosir, vendor, serta tombol sync Accurate** yang sensitif. Pendekatan Hybrid menggabungkan *target harga jual* saat transaksi pembelian (`SellPhone`) + menu manajemen khusus Zoffline untuk kontrol stok & *re-pricing*. |
| **Skema API E-Commerce (Web & Mobile)** | **Dual-Mode Catalog API** | Menyediakan mode **Grouped per-SKU** (default UI sementara dengan label *"Mulai dari Rp..."*) **sekaligus** endpoint baru **Flat per-IMEI** (`GET /api/v1/catalog/second-units`) agar Web/App dapat langsung mengonsumsi unit per IMEI kapan pun UI siap. |
| **Sumber Harga Kebenaran (*Source of Truth*)** | **Kolom `sell_price` di `product_serial_numbers` + Fallback ke `product_accurates.base_price`** | 1 SKU di Accurate (misal *iPhone 15 128GB Second*) tetap tunggal di sisi akuntansi, namun tiap unit fisik IMEI memiliki harga jual independen yang otomatis tersinkron ke POS Offline, Checkout Online, dan Faktur Accurate. |

---

## 2. Analisis Kondisi Eksisting di Codebase (Mengapa Muncul Gap?)

### A. Pemisahan Portal & Hak Akses (`Zoffline` vs `Admin`)

Sistem saat ini memisahkan antarmuka operasional toko (**Zoffline**) dari antarmuka manajemen pusat (**Admin**):

1. **Sales / Frontliner (`role: fl`)** beroperasi penuh di portal Zoffline (`/zoffline/...`) dengan permission seperti `view-pos`, `view-stock`, `sell-phone`, `trade-in`, `manage-orders`, dan `warranty-activation` ([PermissionSeeder.php](file:///C:/Users/USER/tokopon-zed-offline/database/seeders/PermissionSeeder.php#L142-L153), [routes/web.php](file:///C:/Users/USER/tokopon-zed-offline/routes/web.php#L43-L68)).
2. **Menu Manajemen Serial Number yang sudah ada** (`SerialNumberSync` di `/admin/accurate-sync-sn`) dilindungi oleh middleware `['auth', 'admin']` dan permission `manage-accurate-products` ([routes/web.php](file:///C:/Users/USER/tokopon-zed-offline/routes/web.php#L255-L278), [SerialNumberSync.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Accurate/SerialNumberSync.php#L20-L31)).

> [!WARNING]
> **Mengapa menu `/admin/accurate-sync-sn` TIDAK BOLEH langsung dibuka untuk Sales/FL?**
> 1. **Kebocoran Data Rahasia Margin:** Tabel di [SerialNumberSync.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Accurate/SerialNumberSync.php#L126-L211) menampilkan **HPP (harga modal beli)** dari pembelian grosir maupun buyback beserta daftar **Vendor** seluruh perusahaan.
> 2. **Risiko Gangguan Sinkronisasi Accurate:** Menu tersebut memiliki aksi *Mass Sync SN*, *Tarik Dokumen Receive Item*, dan edit manual HPP/Vendor/Tanggal Terima yang dapat mengacaukan pencocokan akuntansi jika disentuh staf operasional cabang.
> 3. **Ketiadaan Filter Cabang & Konteks Kondisi Unit:** Menu tersebut dirancang untuk audit data akuntansi (filter `missing_both`, `missing_hpp`), bukan alur kerja Sales/FL yang membutuhkan status QC, minus fisik, baterai (*Battery Health*), dan umur stok di cabangnya sendiri.

---

### B. Siklus Hidup Transaksi Pembelian (`SellPhone`) & Timing Terbentuknya Serial Number

Berdasarkan alur kode aktual di `SellPhone`, **Serial Number (`ProductSerialNumber`) TIDAK langsung terbentuk saat Sales/FL selesai menekan tombol Submit Pembelian**. Terdapat 4 tahap berurutan:

```mermaid
flowchart TD
    A["1. FL Submit Pembelian di /zoffline/sell-phone\n(SellPhone.php -> status: PENDING_APPROVAL)"] -->|"Row product_serial_numbers BELUM ADA"| B["2. Approval Pusat ACC\n(SellPhoneApprovalHandler.php -> status: PAYING)"]
    B -->|"Harga beli masih bisa direvisi Approver\nRow product_serial_numbers MASIH BELUM ADA"| C["3. Finance / Admin Transfer & Klik Bayar\n(Admin SellPhone Show -> markAsPaid -> status: COMPLETED)"]
    C -->|"Membuat Purchase Invoice + Purchase Payment di Accurate"| D["4. Webhook Accurate PURCHASE_INVOICE\n(PurchaseInvoiceHandler -> SerialNumberSyncService)"]
    D -->|"BARU TERBENTUK!\nRow product_serial_numbers dibuat (status: Available, hpp: appraised_value)"| E["5. Unit Siap Jual di POS Offline & E-Commerce"]
```

Detail mekanisme per tahap di codebase:
1. **Tahap 1 — Input FL ([SellPhone.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/SellPhone.php#L1053-L1627)):** Saat FL selesai menginput data customer, inspeksi QC (`DeviceInspection`), foto unit, dan nilai taksiran (`final_price`), record `sell_phones` disimpan dengan status `PENDING_APPROVAL` (dan dikirim ke sistem `ApprovalService`). Pada titik ini belum ada mutasi stok maupun row di `product_serial_numbers`.
2. **Tahap 2 — Approval Pusat ([SellPhoneApprovalHandler.php](file:///C:/Users/USER/tokopon-zed-offline/app/Approvals/Handlers/SellPhoneApprovalHandler.php#L12-L33)):** Saat disetujui, status berubah menjadi `PAYING`. Approver juga masih berwenang melakukan *price adjustment* (`adjusted_price`) atas harga beli sebelum pembayaran ditransfer.
3. **Tahap 3 — Pembayaran Finance ([Show.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/SellPhone/Show.php#L189-L355)):** Setelah admin mengunggah bukti transfer dan menekan `markAsPaid()`, sistem menembak API Accurate untuk membuat *Purchase Invoice (PI)* dan *Purchase Payment*, lalu mengubah status `SellPhone` menjadi `COMPLETED`.
4. **Tahap 4 — Terbentuknya Record SN ([PurchaseInvoiceHandler.php](file:///C:/Users/USER/tokopon-zed-offline/app/Webhooks/Accurate/PurchaseInvoiceHandler.php#L30-L45) & [SerialNumberSyncService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/SerialNumberSyncService.php#L319-L447)):** Webhook Accurate `PURCHASE_INVOICE` memanggil `SerialNumberSyncService::syncFromPurchaseInvoice()` untuk menyisipkan row baru di `product_serial_numbers` (`status = Available`, `hpp = unitPrice`).

---

### C. Sumber Stok Unit Second Lainnya & Kebutuhan *Re-Pricing*

Selain transaksi beli putus (`SellPhone`), stok unit Second di lapangan juga datang dan berubah dari jalur lain:

1. **Tukar Tambah (`TradeIn`):** Input di [TradeIn.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/TradeIn/TradeIn.php#L359-L384) dan diselesaikan di [Admin TradeIn Show.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/TradeIn/Show.php#L264-L424) yang juga menghasilkan `PurchaseInvoice` dan `ProductSerialNumber`.
2. **Inbound PO Grosir Vendor:** Scan IMEI & QC penerimaan barang di [Scan.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Inbound/Scan.php#L520-L650) yang membentuk dokumen *Receive Item* Accurate lalu disinkronkan via [ReceiveItemHandler.php](file:///C:/Users/USER/tokopon-zed-offline/app/Webhooks/Accurate/ReceiveItemHandler.php#L29-L35).
3. **Kebutuhan *Re-Pricing* Berkala:** Harga unit second sangat dinamis—misal turun harga setelah mengendap (*aging stock* > 30 hari), penyesuaian promo musiman, atau naik nilai jual setelah penggantian baterai/servis resmi.

---

## 3. Evaluasi 3 Opsi Desain & Rekomendasi (Opsi Hybrid)

### Perbandingan Opsi

| Kriteria Evaluasi | Opsi A: Input Harga Hanya di Form `SellPhone` | Opsi B: Buka `/admin/accurate-sync-sn` ke Sales/FL | Opsi C (Rekomendasi): **Hybrid (Input Target di `SellPhone` + Menu Baru Zoffline)** |
| :--- | :---: | :---: | :---: |
| Bisa set harga langsung setelah transaksi pembelian (`SellPhone`)? | Ya (terbatas) | Tidak (harus tunggu `COMPLETED` + cari manual) | **Ya** (bisa isi *Target Harga Jual* saat beli, otomatis terpasang saat SN terbentuk) |
| Meng-cover unit dari **Inbound PO Grosir & Trade-In**? | Tidak | Ya | **Ya** (semua unit `Available` tampil di antrian) |
| Mendukung **re-pricing** unit lama / *aging stock*? | Tidak | Ya, tapi sulit tanpa info QC | **Ya**, lengkap dengan filter umur stok & kondisi QC |
| **Keamanan Data** (proteksi HPP grosir, vendor, tombol sync Accurate)? | Aman | **Berisiko Bocor / Salah Klik** | **Aman** (isolasi tenant/cabang & guardrail margin di backend) |
| Kemudahan pakai oleh Sales/FL & Kasir di HP/tablet toko? | Terbatas | UI Admin kompleks | **Optimal** (UI Zoffline ringkas + dukung scan barcode IMEI) |

---

### Cara Kerja Detail Opsi C (Arsitektur Hybrid)

#### 1. Jalur Cepat Saat Transaksi Pembelian (`SellPhone` & `SellPhone\History`)
Agar Sales/FL tidak perlu menunggu proses ACC pusat & transfer finance selesai baru membuka menu lain:
- Tambahkan kolom opsional `target_sell_price` di tabel `sell_phones`.
- Di halaman [SellPhone.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/SellPhone.php) (atau melalui tombol cepat **"Set Harga Jual"** di daftar [SellPhone\History](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/History.php)), FL dapat mengisi **Rencana Harga Jual** unit yang baru dibeli kapan saja selama transaksi berjalan (`PENDING_APPROVAL` hingga `COMPLETED`).
- **Auto-Apply Saat SN Lahir:** Ketika `SerialNumberSyncService::processDocumentDetailItems()` ([SerialNumberSyncService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/SerialNumberSyncService.php#L396-L443)) membuat atau memperbarui `ProductSerialNumber` berdasarkan `imei`, sistem mengecek `SellPhone` berstatus aktif/selesai untuk IMEI tersebut. Jika `target_sell_price > 0` dan `sell_price` SN masih kosong, nilai tersebut **otomatis diisikan ke `product_serial_numbers.sell_price`** (tetap melewati validasi batas minimum terhadap `hpp` aktual setelah ACC).

#### 2. Menu Baru di Portal Zoffline: **"Kontrol Harga Unit (IMEI)"** (`/zoffline/unit-pricing`)
Ditempatkan sebagai card khusus di beranda Zoffline ([home.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/home.blade.php)) dan dijaga oleh permission baru `manage-second-unit-price` (di-assign ke role `fl`, `admin`, `superadmin`, atau role operasional toko terkait):

- **Isolasi Tenant & Cabang (Wajib Sesuai [AI_RULES.md](file:///C:/Users/USER/tokopon-zed-offline/AI_RULES.md)):**
  - Setiap query wajib memfilter `business_unit_id` aktif dari `Auth::user()->getActiveBusinessUnitId()`.
  - Untuk role cabang (FL/Kasir), data dibatasi hanya pada `warehouse_id` tempat user bertugas agar cabang A tidak sembarangan mengubah harga stok cabang B. Role BM / Operasional GSK pusat dapat memilih filter lintas gudang dalam BU Second.
- **3 Tab Kerja Harian:**
  1. **Belum Set Harga (`sell_price IS NULL`):** Antrian prioritas bagi unit dari *Purchase Invoice*, *Trade-In*, atau *Inbound PO* yang belum diberi harga per-IMEI.
  2. **Siap Jual (`sell_price > 0`):** Daftar unit yang sudah memiliki harga khusus, mendukung kotak **Scan Barcode IMEI** untuk langsung membuka modal ubah harga.
  3. **Aging Stock (`> 30 Hari`):** Menyoroti unit yang lama mengendap berdasarkan `receipt_date` agar tim Sales/BM mudah melakukan penyesuaian harga jual.
- **Informasi Kontekstual Lengkap per Baris IMEI:**
  Menampilkan Nama Produk & SKU, IMEI/SN, Lokasi Gudang, Umur Stok (hari), **Ringkasan QC** (`Battery Health`, `qc_verdict`, catatan minus dari `device_inspections` / `sell_phones`, plus tombol preview foto QC), serta **Harga Acuan SKU (`product_accurates.base_price`)** sebagai patokan standar toko.

#### 3. Guardrail Keamanan Margin & Audit Trail (Krusial untuk Role Sales/FL)
Memberikan akses kontrol harga ke Sales/FL harus diimbangi pengaman di backend:

> [!TIP]
> **Rekomendasi Guardrail Anti-Jual-Rugi (Floor Price Protection):**
> - **Jangan tampilkan angka HPP mentah kepada role FL** jika kebijakan manajemen merahasiakan modal beli antar-cabang/vendor; sebagai gantinya tampilkan **Harga Acuan SKU** dan status kelayakan margin.
> - **Validasi Backend Saat Simpan Harga:** Sistem membandingkan `sell_price` yang diinput dengan `hpp` (atau `appraised_value`) di server:
>   - Jika `sell_price < hpp` (jual rugi) atau di bawah batas *minimum margin* (misal Rp 0 atau X% configurable di pengaturan BU), sistem **menolak penyimpanan langsung untuk FL** (menampilkan pesan *"Harga di bawah batas minimum yang diizinkan, hubungi BM/Admin"*), atau memicu permintaan approval.
>   - Role **BM / Admin / Superadmin** diberi izin *override* (misal untuk cuci gudang *aging stock*) dengan kolom wajib isi **Alasan Penurunan Harga**.
> - **Audit Trail:** Menambahkan kolom `sell_price_updated_by`, `sell_price_updated_at`, serta `price_notes` di `product_serial_numbers` (atau tabel log histori harga terpisah) sehingga manajemen selalu dapat melacak siapa yang menetapkan atau mengubah harga tiap IMEI.

#### 4. Integrasi Langsung ke POS Offline (ZPOS)
Di [WithCart.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCart.php#L267-L270) dan [WithCart.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCart.php#L392-L414), saat kasir melakukan *scan* IMEI:
- Saat ini harga diambil dari `(int) $productAccurate->base_price`.
- Nantinya, jika ditemukan `ProductSerialNumber` dengan `sell_price > 0`, harga unit di keranjang otomatis menggunakan **`$localSnRecordGlobal->sell_price`** (dan pengecekan harga minimum pada `saveEditedPrice()` di [WithCart.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCart.php#L1077-L1097) juga mengikuti harga efektif IMEI tersebut).

---

## 4. Desain Arsitektur Dual-Mode API (Web & Mobile E-Commerce)

### Aturan Harga Efektif Unit (*Effective Unit Price*)
Agar transisi mulus dan tidak ada unit yang berharga Rp 0:
$$\text{effective\_price} = \begin{cases} \text{psn.sell\_price} & \text{jika } \text{psn.sell\_price} > 0 \\ \text{product\_accurates.base\_price} & \text{jika } \text{psn.sell\_price} \text{ kosong / } 0 \end{cases}$$

---

### Mode 1: Katalog Grouped per-SKU (Dipakai Tampilan UI Utama Sementara)

Mengoptimalkan endpoint eksisting `GET /api/v1/catalog/products` dan `GET /api/v1/mobile/products` ([ProductController.php](file:///C:/Users/USER/tokopon-zed-offline/app/Http/Controllers/Api/Mobile/ProductController.php#L64-L189)) agar tetap mengembalikan **1 Card = 1 SKU** namun mencerminkan variasi harga antar-IMEI yang tersedia (*Available* & belum ter-reserve):

- **Tambahan field pada setiap item Second di `GET /products` & `GET /products/{id}`:**
  - `price`: Harga terendah (`min_price`) dari IMEI yang ready.
  - `min_price` & `max_price`: Rentang harga dari seluruh unit IMEI aktif di gudang online.
  - `has_varied_price`: `true` jika `min_price < max_price`, `false` jika semua unit seragam atau stok hanya 1.
  - `price_label`: String siap pakai UI, misal `"Mulai dari Rp 11.200.000"` (jika `has_varied_price = true`) atau `"Rp 11.500.000"` (jika tunggal/sama).
- **Tambahan field pada `GET /products/{id}/units` (dan `available_units_preview` di `GET /products/{id}`):**
  Di [SecondUnitShowcaseService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/SecondUnitShowcaseService.php#L120-L143), tiap objek unit IMEI ditambah:
  - `price`: `(float) effective_price`
  - `formatted_price`: `"Rp 11.200.000"`
  - `sku_base_price`: `(float) base_price` (opsional sebagai referensi pembanding/coret jika lebih murah)
  - `price_notes`: Catatan alasan harga dari tim toko jika ada (misal *"BH 98%, Fullset Mulus"*).

Contoh payload `GET /api/v1/catalog/products` (Mode 1 — Grouped SKU):
```json
{
  "id": 452,
  "slug": "hp-2nd-iphone-15-128gb-black-452",
  "item_no": "HP2-IP15-128-BLK",
  "name": "HP 2ND IPHONE 15 - 128GB - BLACK",
  "condition": "second",
  "price": 11200000,
  "formatted_price": "Rp 11.200.000",
  "min_price": 11200000,
  "max_price": 12400000,
  "has_varied_price": true,
  "price_label": "Mulai dari Rp 11.200.000",
  "stock": 3,
  "is_second_unit": true
}
```

---

### Mode 2: Katalog Flat per-IMEI (Tersedia untuk Konsumsi Langsung Web / Mobile)

Menyediakan endpoint baru yang mengembalikan **1 Item = 1 Unit Fisik (IMEI)** secara *paginated* dengan filter & sorting lengkap:
- **Listing Katalog per-IMEI:**
  - `GET /api/v1/catalog/second-units`
  - `GET /api/v1/mobile/second-units`
- **Detail 1 Unit Fisik per-IMEI:**
  - `GET /api/v1/catalog/second-units/{unitId}`
  - `GET /api/v1/mobile/second-units/{unitId}`

**Parameter Query yang Didukung:**
- Lokasi & Toko: `business_unit_id`, `fulfillment_type` (`delivery|pickup|any`), `warehouse_id`, `city`
- Katalog & Pencarian: `search` (nama/SKU/4-digit IMEI), `category`, `brand`, `proyek`, `os`
- Harga & QC Spesifik IMEI: `min_price`, `max_price` (memfilter `COALESCE(NULLIF(psn.sell_price, 0), pa.base_price)`), `min_battery_health`, `has_qc_report`, `qc_status`
- Sorting: `latest`, `price_asc`, `price_desc`, `battery_desc`, `battery_asc`, `newest`

Contoh payload `GET /api/v1/catalog/second-units` (Mode 2 — Flat per-IMEI):
```json
{
  "unit_id": 8821,
  "unit_code": "UNIT-8821",
  "masked_imei": "****8841",
  "product_id": 452,
  "slug": "hp-2nd-iphone-15-128gb-black-452",
  "item_no": "HP2-IP15-128-BLK",
  "name": "HP 2ND IPHONE 15 - 128GB - BLACK",
  "brand": "APPLE",
  "category": "HANDPHONE",
  "proyek": "RESMI",
  "condition": "second",
  "price": 11200000,
  "formatted_price": "Rp 11.200.000",
  "warehouse": {
    "id": 4,
    "name": "GSK Second Banjarmasin",
    "city": "Banjarmasin",
    "allow_store_pickup": true,
    "allow_online_delivery": true
  },
  "qc": {
    "has_qc_report": true,
    "battery_health": "89%",
    "qc_verdict": "pass",
    "qc_summary": "20/22 OK",
    "noted_issues": ["Body ada dent halus di bezel"],
    "qc_photos": ["https://.../qc-photo-1.jpg"]
  },
  "image_url": "https://.../qc-photo-1.jpg"
}
```

---

### Checkout, Proteksi Harga & Kompatibilitas Accurate Online

1. **Validasi Wajib `unit_id` Saat Checkout Unit Bervariasi Harga:**
   Di [MobileOrderService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/MobileOrderService.php#L153-L191), ketika produk adalah Second dan memiliki variasi harga antar-IMEI (`has_varied_price`) atau `sell_price` per unit aktif, API checkout **mewajibkan `unit_id` dikirim** (dengan `qty = 1` per baris item) agar sistem mengunci IMEI tersebut secara atomik (`lockForUpdate` + `status = Reserved`) dan **tidak pernah keliru menagih harga unit lain**.
2. **Server-Authoritative Pricing (Anti Manipulasi Payload):**
   Pada [MobileOrderService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/MobileOrderService.php#L143), harga checkout **wajib dihitung ulang di server** menggunakan harga efektif milik `$selectedSnModel` (`unit_id`), bukan mempercayai harga dari request client dan bukan lagi selalu `$product->base_price`.
3. **Sinkronisasi ke Accurate Online Sudah Kompatibel 100%:**
   - Saat pembuatan Sales Order (SO): [SyncSalesOrderToAccurateJob.php](file:///C:/Users/USER/tokopon-zed-offline/app/Jobs/SyncSalesOrderToAccurateJob.php#L126-L131) mengirimkan `'unitPrice' => (float) $item->price_at_checkout`.
   - Saat pembuatan Sales Invoice (SI): [OrderAccurateSyncService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/OrderAccurateSyncService.php#L181-L190) mengirimkan `'unitPrice' => (float) $item->price_at_checkout` beserta `detailSerialNumber` IMEI terkait.
   - Artinya, **1 SKU di master item Accurate aman memiliki harga jual berbeda-beda per transaksi dan per IMEI**.

---

## 5. Rencana Implementasi Teknis (4 Fase)

1. **Fase 1 — Skema Database & Model:**
   - Migrasi tambah kolom `sell_price` (`decimal(15,2) nullable`), `price_notes`, `sell_price_updated_by`, `sell_price_updated_at` pada tabel `product_serial_numbers` (plus index untuk filter harga & status).
   - Migrasi tambah kolom `target_sell_price` (`decimal(15,2) nullable`) pada tabel `sell_phones`.
   - Tambah accessor `effective_sell_price` dan scope query di [ProductSerialNumber.php](file:///C:/Users/USER/tokopon-zed-offline/app/Models/ProductSerialNumber.php).
   - Tambah permission `manage-second-unit-price` di [PermissionSeeder.php](file:///C:/Users/USER/tokopon-zed-offline/database/seeders/PermissionSeeder.php).
2. **Fase 2 — Alur Pembelian & Menu Kontrol Harga Zoffline:**
   - Tambahkan input opsional `target_sell_price` pada [SellPhone.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/SellPhone.php) + tombol cepat *"Set Harga Jual"* di [History.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/History.php).
   - Perbarui `SerialNumberSyncService` agar otomatis menyalin `target_sell_price` ke `product_serial_numbers.sell_price` saat SN pertama kali terbentuk dari `SellPhone`.
   - Bangun komponen Livewire baru `Zoffline\Warehouse\SecondUnitPricing` di route `/zoffline/unit-pricing` beserta card di [home.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/home.blade.php) (terfilter `business_unit_id` & `warehouse_id` + validasi margin anti jual rugi).
3. **Fase 3 — POS Offline & Checkout Online:**
   - Update `WithCart` di ZPOS ([WithCart.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCart.php#L399)) agar scan IMEI memakai `effective_sell_price`.
   - Update `MobileOrderService::createCheckoutOrder()` ([MobileOrderService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/MobileOrderService.php#L143-L191)) agar checkout `unit_id` menggunakan harga spesifik IMEI dan memblokir checkout tanpa `unit_id` jika harga antar-IMEI berbeda.
   - Update tampilan/export di [LaporanUnitRentangHarga.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Reporting/LaporanUnitRentangHarga.php) & [LaporanUnitRentangHargaExport.php](file:///C:/Users/USER/tokopon-zed-offline/app/Exports/LaporanUnitRentangHargaExport.php) agar mode per-SN menampilkan harga jual aktual per IMEI.
4. **Fase 4 — Dual-Mode Catalog API & Pengujian:**
   - Update `SecondUnitShowcaseService` & `ProductController` (`index`, `show`, `filters`, `serialNumbers`) untuk Mode 1 (Grouped SKU berlabel *"Mulai dari Rp..."*) + unit `price`.
   - Tambah endpoint Mode 2 (`GET /api/v1/catalog/second-units`, `GET /api/v1/mobile/second-units`, dan detail per `unitId`).
   - Buat Feature Test untuk memastikan harga efektif per-IMEI, proteksi checkout, isolasi tenant/gudang, serta validasi anti-rugi bekerja akurat.

---

## 6. Keputusan Aturan Bisnis Final & Daftar Implementasi

Ketiga poin aturan bisnis telah dikonfirmasi dan diimplementasikan sebagai berikut:

1. **Visibilitas HPP bagi Sales/FL:**
   - Angka `HPP` (Modal Beli) dan estimasi margin **ditampilkan untuk sementara** di halaman `/zoffline/unit-pricing` ([second-unit-pricing.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/warehouse/second-unit-pricing.blade.php)) serta modal *Atur Harga Jual* di [history.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/sell-phone/history.blade.php).
   - Seluruh blok tampilan HPP dibungkus penanda komentar Blade eksplisit `{{-- [HPP VISIBILITY START] --}} ... {{-- [HPP VISIBILITY END] --}}` sehingga sewaktu-waktu sangat mudah di-comment jika kebijakan berubah.
2. **Aturan Harga Jual di Bawah HPP (`sell_price < hpp`):**
   - Simpan langsung pada `/zoffline/unit-pricing` dan *Atur Harga Jual* [History.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/History.php) maupun auto-apply saat sinkronisasi `SerialNumberSyncService` **ditolak keras** apabila `sell_price < hpp`.
   - Sebagai gantinya, `/zoffline/unit-pricing` menyediakan **jalur Approval (`UNIT_BELOW_HPP_PRICE`)** yang mewajibkan pengisian alasan; pengajuan masuk ke `ApprovalService` + [Approvals/Index.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Approvals/Index.php) + [ApprovalController.php](file:///C:/Users/USER/tokopon-zed-offline/app/Http/Controllers/ApprovalController.php), dan handler [UnitBelowHppPriceHandler.php](file:///C:/Users/USER/tokopon-zed-offline/app/Approvals/Handlers/UnitBelowHppPriceHandler.php) otomatis menerapkan `proposed_sell_price` ke `ProductSerialNumber.sell_price` setelah disetujui final.
3. **Unit Second yang Belum Di-set `sell_price`-nya (`NULL` / `<= 0`):**
   - **Ditahan sepenuhnya dari penayangan E-Commerce** (tidak muncul pada Mode 1 `/products` & `/units`, tidak muncul pada Mode 2 `/second-units` & `/second-units/{unitId}`, dan ditolak pada `POST /api/v1/mobile/orders/checkout`) sampai `sell_price > 0` ditetapkan.

### Daftar File Implementasi

| Area | File | Ringkasan Perubahan |
| :--- | :--- | :--- |
| Schema & Seeder | [2026_12_10_133000_add_per_imei_sell_price_columns.php](file:///C:/Users/USER/tokopon-zed-offline/database/migrations/2026_12_10_133000_add_per_imei_sell_price_columns.php), [PermissionSeeder.php](file:///C:/Users/USER/tokopon-zed-offline/database/seeders/PermissionSeeder.php) | Kolom `sell_price`, `price_notes`, `sell_price_updated_by`, `sell_price_updated_at` (+ index) di `product_serial_numbers`; `target_sell_price` di `sell_phones`; permission `manage-second-unit-price` |
| Model & Approval | [ProductSerialNumber.php](file:///C:/Users/USER/tokopon-zed-offline/app/Models/ProductSerialNumber.php), [SellPhone.php](file:///C:/Users/USER/tokopon-zed-offline/app/Models/SellPhone.php), [UnitBelowHppPriceHandler.php](file:///C:/Users/USER/tokopon-zed-offline/app/Approvals/Handlers/UnitBelowHppPriceHandler.php), [ApprovalService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/ApprovalService.php), [ApprovalController.php](file:///C:/Users/USER/tokopon-zed-offline/app/Http/Controllers/ApprovalController.php), [ApprovalRule/Index.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Settings/ApprovalRule/Index.php), [Approvals/Index.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Admin/Approvals/Index.php), [index.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/admin/approvals/index.blade.php) | Helper `hasCustomSellPrice()`, `effective_sell_price`, `scopePricedForOnline()`, serta tipe approval `UNIT_BELOW_HPP_PRICE` end-to-end |
| Alur Buyback & Sync | [SellPhone.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/SellPhone.php), [sell-phone.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/sell-phone/sell-phone.blade.php), [History.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/SellPhone/History.php), [history.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/sell-phone/history.blade.php), [SerialNumberSyncService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/SerialNumberSyncService.php) | Input & edit `target_sell_price` + auto-apply aman ke `sell_price` saat sync SN tanpa menimpa harga custom |
| Menu Zoffline | [SecondUnitPricing.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Warehouse/SecondUnitPricing.php), [second-unit-pricing.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/warehouse/second-unit-pricing.blade.php), [routes/web.php](file:///C:/Users/USER/tokopon-zed-offline/routes/web.php), [Home.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Home.php), [home.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/home.blade.php) | Menu `/zoffline/unit-pricing` terisolasi `business_unit_id` & `warehouse_id`, scan IMEI cepat, KPI unit ditahan/siap tayang/aging, penanda HPP opsional |
| POS, Report & Checkout | [WithCart.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Pos/Traits/WithCart.php), [LaporanUnitRentangHarga.php](file:///C:/Users/USER/tokopon-zed-offline/app/Livewire/Zoffline/Reporting/LaporanUnitRentangHarga.php), [laporan-unit-rentang-harga.blade.php](file:///C:/Users/USER/tokopon-zed-offline/resources/views/livewire/zoffline/reporting/laporan-unit-rentang-harga.blade.php), [LaporanUnitRentangHargaExport.php](file:///C:/Users/USER/tokopon-zed-offline/app/Exports/LaporanUnitRentangHargaExport.php), [MobileOrderService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/MobileOrderService.php) | POS & laporan pakai harga per-IMEI; `createCheckoutOrder()` wajib `sell_price > 0` & memaksa `unit_id` saat harga antar-IMEI berbeda |
| Dual-Mode API | [SecondUnitShowcaseService.php](file:///C:/Users/USER/tokopon-zed-offline/app/Services/SecondUnitShowcaseService.php), [ProductController.php](file:///C:/Users/USER/tokopon-zed-offline/app/Http/Controllers/Api/Mobile/ProductController.php), [routes/api.php](file:///C:/Users/USER/tokopon-zed-offline/routes/api.php) | Mode 1 grouped SKU (`min_price`, `max_price`, `has_varied_price`, `price_label`, `/units`) + Mode 2 flat per-IMEI (`/second-units`, `/second-units/{unitId}`) |
| Pengujian | [SecondUnitPerImeiPricingTest.php](file:///C:/Users/USER/tokopon-zed-offline/tests/Feature/SecondUnitPerImeiPricingTest.php) | Feature test 6 skenario utama (penahanan unpriced, Mode 1, Mode 2, checkout authoritatif, isolasi & approval Zoffline, auto-apply `SellPhone`) |
