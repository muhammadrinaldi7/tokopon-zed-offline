# Plan Arsitektur & Engineering Blueprint: `tokopon-core` (Backend)

| Atribut | Nilai |
| :--- | :--- |
| **Versi** | **1.1** *(Opsi C: Full Inertia + React + `shadcn/ui` & Mobile Admin API)* |
| **Target Repository** | `tokopon-core` *(project terpisah dari `tokopon-zed-offline`)* |
| **Referensi Ekosistem** | [tokopon-supercommerce-architecture.md](tokopon-supercommerce-architecture.md) *(v1.1)* |
| **Stack Inti** | **PHP 8.4 · Laravel 12 · Octane (FrankenPHP) · Inertia.js v2 · React 19 + TypeScript · Tailwind CSS + `shadcn/ui` · PostgreSQL 16 + PostGIS · Redis 7 · Meilisearch · Cloudflare R2** |
| **Filosofi Desain** | *Modular Monolith + Vertical Slice Actions + 5 Dynamic Engines + Dual-Access (Web & Mobile Admin)* |

---

## Ringkasan Eksekutif (Baca 1 Menit)

Dokumen ini adalah panduan teknis baku untuk membangun repository backend **`tokopon-core`** dari nol agar **dinamis tanpa sering *redeploy***, **100% bebas di-custom tampilannya**, **mudah dibaca oleh developer baru**, dan **aman saat trafik maupun jumlah fitur membesar**.

- **Arsitektur:** **Modular Monolith 4-layer ringkas** (`Http` → `Actions` → `Domain` → `Infrastructure`) — bukan Microservices yang terlalu dini dan bukan Clean Architecture 12 layer yang berbelit.
- **Panel Bebas Custom (Opsi C):** Baik **`/admin` (Control Tower)** maupun **`/seller` (Web Seller Center)** memakai **1 stack UI seragam: Inertia.js v2 + React 19 + TypeScript + Tailwind CSS + `shadcn/ui`** — selaras dengan `syihabstore-web` & `tokopon-mobile` (React Native).
- **Siap Dikelola via Mobile (Superadmin/Admin):** Karena seluruh logika bisnis berada di `Actions/` & `Queries/` (UI-agnostic), panel web dan aplikasi mobile admin (`/api/v1/admin/*`) **memakai logika yang sama persis** tanpa duplikasi kode, ditambah dukungan **responsive PWA** untuk `/admin`.
- **Sistem Dinamis (Zero Redeploy):** 5 mesin dinamis (`JSONB` Attribute Schema, Policy & Fee Engine, Server-Driven UI, Feature Flags, dan Fraud/Moderation Pipeline) memungkinkan perubahan aturan bisnis, komisi, form iklan, serta tampilan beranda mobile langsung dari Control Tower.
- **Kualitas Kode Terjaga Otomatis:** `strict_types`, Backed Enums, thin controller (≤ 25 baris), single-purpose Action, DTO typed (`spatie/laravel-data` + auto TypeScript types), **Pest Arch Tests** untuk mencegah *spaghetti dependency*, serta gate CI (`Pint` → `PHPStan` → `Pest` → `tsc & build`).

---

## Daftar Isi

1. [Arsitektur Sistem (`Modular Monolith + Action/DTO`)](#1-arsitektur-sistem-modular-monolith--actiondto)
   - [1.1 Alur Layer & Aturan Komunikasi Antar-Modul](#11-alur-layer--aturan-komunikasi-antar-modul)
   - [1.2 Diagram Alur Request `tokopon-core`](#12-diagram-alur-request-tokopon-core)
   - [1.3 Peta Struktur Direktori Lengkap](#13-peta-struktur-direktori-lengkap)
2. [5 Mesin Dinamis (*Zero Redeploy*)](#2-5-mesin-dinamis-zero-redeploy)
3. [Utilitas Inti (`app/Core/`) Wajib Sejak Hari Pertama](#3-utilitas-inti-appcore-wajib-sejak-hari-pertama)
4. [Daftar Library & Package Pilihan (Anti-Bloat)](#4-daftar-library--package-pilihan-anti-bloat)
5. [Standar Kode Readable & Maintainable (Engineering Playbook)](#5-standar-kode-readable--maintainable-engineering-playbook)
   - [5.1 7 Aturan Emas Keterbacaan Kode](#51-7-aturan-emas-keterbacaan-kode)
   - [5.2 Contoh Kode Baku (Vertical Slice Listing)](#52-contoh-kode-baku-vertical-slice-listing)
   - [5.3 Pest Arch Test (Penjaga Batas Modul Otomatis)](#53-pest-arch-test-penjaga-batas-modul-otomatis)
6. [Dukungan Mobile Management untuk Superadmin & Admin](#6-dukungan-mobile-management-untuk-superadmin--admin)
7. [Infrastruktur Lokal, Queue Topology & CI/CD](#7-infrastruktur-lokal-queue-topology--cicd)
8. [Rencana Eksekusi Bootstrap Sprint 2 (14 Hari)](#8-rencana-eksekusi-bootstrap-sprint-2-14-hari)

---

## 1. Arsitektur Sistem (`Modular Monolith + Action/DTO`)

### 1.1 Alur Layer & Aturan Komunikasi Antar-Modul

Setiap modul di `app/Modules/<NamaModul>/` memiliki **4 layer ringkas** dengan tanggung jawab yang jelas:

| Layer | Folder | Tanggung Jawab | Boleh Memanggil |
| :--- | :--- | :--- | :--- |
| **1. Presentation** | `Http/` | Controller tipis (**≤ 25 baris**), `Data` DTO validasi, API Resource output | `Actions/`, `Queries/` |
| **2. Application** | `Actions/` & `Queries/` | **1 kelas = 1 use-case bisnis** (`CreateListingAction`, `SettleEscrowAction`). Read-only query kompleks ditaruh di `Queries/` | `Domain/`, `Contracts/` modul lain, `Infrastructure/` |
| **3. Domain** | `Domain/` | Eloquent Model, PHP 8.4 **Backed Enum**, Value Object (`Money`), Policy, Domain Event | Hanya internal modul & `app/Core/` |
| **4. Infrastructure** | `Infrastructure/` | Adapter eksternal (`ZedposBridgeClient`, `XenditClient`, `BiteshipClient`, Meilisearch, R2) | SDK / Laravel `Http` Facade / Queue |

> [!IMPORTANT]
> **Aturan Keras Anti-Spaghetti:** Modul **A dilarang mengimpor Eloquent Model internal milik Modul B secara langsung**. Komunikasi lintas-modul wajib melalui salah satu dari dua jalur resmi:
> 1. **Contract Interface + Read DTO** di `app/Modules/<Module>/Contracts/` (sinkron, *read* atau validasi).
> 2. **Domain Events (`->afterCommit()`)** yang didengarkan oleh Listener modul lain (asinkron via Redis Queue).
>
> Aturan ini ditegakkan otomatis oleh **Pest Arch Test** di CI — kode yang melanggar langsung ditolak saat Pull Request.

### 1.2 Diagram Alur Request `tokopon-core`

```mermaid
flowchart TB
    subgraph Clients["Klien"]
        M["tokopon-mobile\n(Buyer, C2C & Admin Mode)"]
        SC["Web Panel /admin & /seller\n(Inertia + React + shadcn/ui)"]
        WH["Webhooks\n(Xendit / Biteship / ZEDPOS)"]
    end

    subgraph Edge["HTTP Middleware Pipeline (app/Core)"]
        MW["RequestId → Throttle → Auth / 2FA / HMAC → IdempotencyGuard"]
    end

    subgraph Module["Vertical Slice dalam 1 Modul (app/Modules/*)"]
        CT_API["Http/Controllers/Api\n(REST JSON · Mobile & /api/v1/admin/*)"]
        CT_WEB["Http/Controllers/Web\n(Inertia · /admin & /seller)"]
        AC["Actions/*Action.php & Queries/*Query.php\n(1 sumber logika · DB::transaction)"]
        DM["Domain/\n(Models, Enums, Value Objects, Events)"]
        IF["Contracts/ modul lain\n(Interface + Read DTO)"]
    end

    subgraph Infra["Infrastructure & Async"]
        EXT["Adapters\n(ZedposBridge / Xendit / Biteship / R2)"]
        HZ["Horizon Queue\n(Listeners, Indexer, Webhooks)"]
        DB[("PostgreSQL 16 + PostGIS\nRedis 7 · Meilisearch")]
    end

    M & WH --> MW --> CT_API --> AC
    SC --> MW --> CT_WEB --> AC
    AC --> DM
    AC --> IF
    AC --> EXT
    DM -->|"afterCommit() Events"| HZ
    DM & EXT --> DB
    HZ --> DB & EXT
```

### 1.3 Peta Struktur Direktori Lengkap

```text
tokopon-core/
├── app/
│   ├── Core/                               # Shared Kernel (bebas dari logika bisnis modul spesifik)
│   │   ├── Exceptions/                     # DomainException hierarchy + ErrorCode enum
│   │   ├── Http/
│   │   │   ├── Middleware/                 # RequestIdMiddleware, IdempotencyGuard, ForceJsonResponse
│   │   │   └── Responses/                  # ApiResponse (envelope JSON seragam)
│   │   ├── Support/                        # PiiCrypto, DistributedLock, AuditLogger, MediaPipeline
│   │   └── ValueObjects/                   # Money (IDR int), GeoPoint, PhoneNumber
│   │
│   ├── Modules/                            # 11 Modul Domain (Modular Monolith)
│   │   ├── Identity/                       # Auth (OTP WA, Google, Apple, Admin 2FA), Users, KYC
│   │   ├── Catalog/                        # Categories, JSONB Attribute Schema, Reference Devices
│   │   ├── Listing/                        # Unified Listings (1P/3P/C2C), Variants, Media, IMEI Hash, Boost
│   │   ├── Search/                         # Meilisearch Indexer, Geo-Radius Query, Facets
│   │   ├── Checkout/                       # Multi-Seller Cart, CheckoutSession, Split SellerOrders
│   │   ├── Logistics/                      # Biteship Adapter, Multi-Origin Rates, Resi & SLA Auto-Cancel
│   │   ├── Finance/                        # Xendit XenPlatform, Wallets, Double-Entry Ledger, Payouts
│   │   ├── Messaging/                      # Chat Rooms (OFFICIAL_CS / P2P / DISPUTE), Offer Cards
│   │   ├── TrustAndSafety/                 # O2O Branch QC, 3-Way Disputes, Fraud Pipeline, UGC Reports
│   │   ├── Config/                         # PolicyResolver, SduiComposer, SystemSettings, Feature Flags
│   │   └── BridgeZedpos/                   # ZedposBridgeClient, VerifyZedposWebhook, 1P Sync Jobs
│   │       ├── Actions/
│   │       ├── Contracts/                  # Public interface + Read DTO untuk modul lain
│   │       ├── Domain/                     # Models, Enums, Events, Policies
│   │       ├── Http/
│   │       │   ├── Controllers/Api/        # REST JSON (Mobile Buyer, C2C & Admin Mobile API)
│   │       │   ├── Controllers/Web/        # Inertia controllers (/admin & /seller)
│   │       │   ├── Data/                   # Spatie Data DTOs (auto-export TypeScript)
│   │       │   └── Resources/              # API JSON Resources
│   │       ├── Infrastructure/             # External API clients / listeners
│   │       └── Queries/                    # Complex read-only queries (Filter/Search/Report)
│   │
│   └── Providers/                          # Register module bindings, observers, policies
│
├── resources/
│   └── js/                                 # Opsi C: Unified React 19 Panel (/admin & /seller)
│       ├── components/
│       │   ├── ui/                         # shadcn/ui primitives (milik sendiri, 100% bebas custom)
│       │   └── shared/                     # DataTable (TanStack), Charts (Recharts), DynamicJsonbForm
│       ├── layouts/
│       │   ├── AdminLayout.tsx             # Responsive sidebar/bottom-nav (PWA mobile-ready)
│       │   └── SellerLayout.tsx            # Layout Seller Center bebas custom sesuai brand
│       ├── pages/
│       │   ├── Admin/                      # Dashboard Direksi, KYC, Dispute, Policy, SDUI, Sessions
│       │   └── Seller/                     # Produk 3P, Order, Wallet, Promosi, Performa Toko
│       └── types/                          # Auto-generated TS types dari PHP DTO & Enums
│
├── bootstrap/
├── config/                                 # tokopon.php, zedpos_bridge.php, xendit.php, biteship.php
├── database/
│   ├── migrations/                         # DDL PostgreSQL 16 + PostGIS + JSONB indexes
│   └── seeders/                            # Kategori awal, Policy default, SDUI v1, Roles/Permissions
├── docker/                                 # Dockerfile (FrankenPHP), Caddyfile, php.ini, supervisor
├── routes/
│   ├── api/v1/                             # Terpecah rapi per domain
│   │   ├── auth.php
│   │   ├── admin.php                       # API khusus Admin / Superadmin Mobile Management
│   │   ├── catalog.php
│   │   ├── listings.php
│   │   ├── checkout.php
│   │   ├── chat.php
│   │   ├── config.php                      # SDUI, policies publik, feature flags
│   │   └── webhooks.php                    # Xendit, Biteship, ZEDPOS
│   └── web/
│       ├── admin.php                       # Inertia routes /admin (Control Tower & PWA)
│       └── seller.php                      # Inertia routes /seller (Web Seller Center)
├── tests/
│   ├── Arch/                               # Pest Arch Tests (batas modul, strict_types, naming)
│   ├── Feature/                            # Endpoint & alur bisnis per modul (API & Inertia)
│   └── Unit/                               # Money, PiiCrypto, PolicyResolver, RiskScoringRule
├── docker-compose.yml                      # Dev & referensi mem_limit production
├── phpstan.neon                            # Larastan Level 6 (target naik ke Level 8)
└── pint.json                               # Standar format kode tim otomatis
```

---

## 2. 5 Mesin Dinamis (*Zero Redeploy*)

Alih-alih menaruh angka komisi, daftar field iklan HP, aturan blokir, atau susunan menu beranda secara *hardcode* di backend maupun mobile app, seluruhnya digerakkan oleh **5 mesin dinamis** yang di-cache di Redis:

```mermaid
flowchart LR
    A["Admin Control Tower\n(/admin React + Mobile Admin API)"] -->|"Simpan perubahan"| PG[("PostgreSQL 16\n(Source of Truth)")]
    PG -->|"Observer auto-invalidate\ncache tag"| RD[("Redis 7 Cache")]
    RD --> E1["1. JSONB Attribute Schema"]
    RD --> E2["2. Policy & Fee Resolver"]
    RD --> E3["3. SDUI Composer"]
    RD --> E4["4. Pennant Feature Flags"]
    RD --> E5["5. Risk Scoring Pipeline"]
    E1 & E2 & E3 & E4 & E5 --> API["API Response & Validasi Runtime\n(Tanpa Deploy Ulang)"]
```

| # | Mesin Dinamis | Lokasi Modul | Cara Kerja & Manfaat Nyata |
| :---: | :--- | :--- | :--- |
| **1** | **Dynamic Category & `JSONB` Attribute Schema Engine** | `Catalog/` | Tabel `category_attribute_schemas` mendefinisikan form dinamis per kategori (`battery_health`, `imei_status`, `ram_gb`, dll.). `DynamicAttributeValidator` **otomatis menyusun aturan validasi Laravel** dari schema DB, dan field `is_filterable = true` otomatis diindeks ke Meilisearch. Tambah kategori baru (mis. Laptop/Tablet/Kamera) **tanpa migrasi DB & tanpa rilis mobile app**. |
| **2** | **Dynamic Marketplace Policy & Fee Engine (`PolicyResolver`)** | `Config/` | Resolusi aturan bisnis secara hierarkis dengan fallback: **`(seller_tier, category_id)` → `(seller_tier, parent_category)` → `(seller_tier, global)`**. Mengatur komisi %, cap komisi Rp, buyer service fee, durasi escrow hold (jam), kuota iklan aktif, metode bayar (otomatis blokir CC/PayLater untuk tier C2C), dan kewajiban foto `*#06#`. |
| **3** | **Server-Driven UI Engine (`SduiComposer`)** | `Config/` | Menyusun blok beranda mobile (`HERO_CAROUSEL`, `QUICK_MENU_GRID`, `NEARBY_CLASSIFIEDS`, `QC_SECOND_SHOWCASE`) per `screen_key`, `city_code`, serta jadwal `starts_at`/`ends_at` (TTL cache Redis 5 menit). Tim marketing bisa ubah promo & urutan section langsung dari `/admin`. |
| **4** | **Dynamic Feature Flags (`Laravel Pennant`)** | `Config/` | Rollout fitur bertahap per **kota**, **seller tier**, atau **persentase user**. Contoh: aktifkan pembayaran escrow C2C di Banjarmasin & Banjarbaru dulu sebelum membuka ke seluruh Kalimantan. |
| **5** | **Dynamic Moderation & Fraud Risk Pipeline** | `TrustAndSafety/` | Memakai **Laravel `Pipeline`** berisi kumpulan rule class independen: `PriceAnomalyRule`, `ProhibitedKeywordRule`, `DuplicateDeviceFingerprintRule`, `NewAccountHighValueRule`, dan `ChatScamPatternRule`. Skor total dibandingkan ke ambang batas di tabel `system_settings` (`auto_approve`, `pending_review`, `auto_reject`). Tambah aturan anti-scam baru cukup tambah 1 class rule. |

---

## 3. Utilitas Inti (`app/Core/`) Wajib Sejak Hari Pertama

Semua utilitas lintas-modul dibangun sekali di `app/Core/` sebelum fitur bisnis mulai ditulis agar perilaku seluruh endpoint konsisten:

| Utilitas | File Utama | Fungsi & Standar Implementasi |
| :--- | :--- | :--- |
| **Envelope Response & Trace ID** | `ApiResponse.php`, `RequestIdMiddleware.php` | Format JSON seragam di semua endpoint: `{ "success": bool, "data": ..., "meta": ..., "error": { "code", "message", "details", "trace_id" } }`. Menyisipkan header `X-Request-Id` ke seluruh log & Sentry agar debugging error mudah dilacak dari HP user ke backend. |
| **Idempotency Guard** | `IdempotencyGuard.php` + tabel `idempotency_keys` | Middleware atomic berbasis **Redis lock + simpan snapshot response** untuk endpoint sensitif (`checkout`, `payout`, `ledger`, dan seluruh webhook masuk). Jika mobile app/Xendit mengirim *retry* request ganda, server membalas hasil yang sama tanpa menduplikasi transaksi. |
| **Money Value Object** | `Money.php` (`final readonly class`) | Menyimpan nominal **Rupiah utuh (`int`)** tanpa *floating-point*. Helper bawaan: `fromIdr()`, `add()`, `subtract()`, `percentageWithCap()`, `equals()`, `isNegative()`, dan `formatIdr()` (`Rp 5.000.000`). |
| **PII & IMEI Crypto** | `PiiCrypto.php` | `hashImei()` & `hashNik()` (`SHA-256` dengan pepper terpisah di `.env`), `last4()`, serta enkripsi nomor rekening bank at-rest (`Crypt::encryptString`). **Selaras penuh** dengan `TokoponBridgeSigner::hashImei()` di `tokopon-zed-offline`. |
| **ZEDPOS Bridge Client & Verifier** | `ZedposBridgeClient.php`, `VerifyZedposWebhook.php` | Pasangan presisi dari `TokoponBridgeSigner` di `tokopon-zed-offline`: canonical payload `timestamp.METHOD.path_with_query.raw_body`, rotasi key `primary`/`secondary`, retry exponential backoff, dan circuit breaker ringan berbasis Redis bila ZEDPOS sedang maintenance. |
| **Distributed Lock** | `DistributedLock.php` | Wrapper `Cache::lock($key, $ttl)->block($wait, $callback)` dengan penamaan key terstandar (`lock:stock:{listingId}`, `lock:wallet:{sellerId}`) untuk mencegah *race condition*. |
| **Media Pipeline & Private URL** | `MediaPipeline.php`, `PrivateSignedUrlService.php` | Konversi otomatis ke **WebP**, resize thumbnail/detail, **strip metadata EXIF/GPS otomatis** (melindungi privasi rumah penjual C2C!) sebelum upload ke `tokopon-public-media`. Untuk `tokopon-private-kyc`, akses hanya lewat *presigned URL* berumur **5–15 menit**. |
| **Domain Exception Hierarchy** | `DomainException.php` + turunan | Kelas terstruktur (`BusinessRuleException`, `InsufficientStockException`, `PolicyViolationException`, `LedgerImbalanceException`) yang langsung diterjemahkan exception handler Laravel menjadi HTTP status & `error.code` konsisten. |
| **Audit Logger** | `AuditLogger.php` | Wrapper `spatie/laravel-activitylog` untuk mencatat *who, what, before, after, IP, trace_id* pada aksi sensitif (approval KYC, resolusi dispute, ubah komisi policy, payout, suspend user). |

---

## 4. Daftar Library & Package Pilihan (Anti-Bloat)

> [!TIP]
> **Prinsip Pemilihan Package:** Hanya pasang library yang terawat baik, resmi/populer di ekosistem Laravel 12, dan benar-benar menghemat waktu. Untuk integrasi eksternal (**Xendit, Biteship, ZEDPOS**), gunakan **Thin HTTP Adapter** di atas Laravel `Http` Facade agar mudah diuji dengan `Http::fake()`, kontrol penuh atas timeout/retry, dan bebas risiko SDK pihak ketiga yang usang.

| Kategori | Package | Fungsi Utama | Alasan Dipilih |
| :--- | :--- | :--- | :--- |
| **Runtime & Async** | `laravel/octane` (FrankenPHP) | Server aplikasi performa tinggi (*worker mode*) | Latensi API rendah & pemakaian RAM lebih efisien dibanding PHP-FPM |
| | `laravel/horizon` | Dashboard & supervisor antrian Redis | Pemisahan prioritas queue (`critical`, `webhooks`, `search`, `media`) |
| | `laravel/reverb` | WebSocket server real-time (native Laravel) | Mendukung Chat P2P + Offer Card tanpa biaya SaaS awal |
| | `laravel/pennant` | Feature flags dinamis | Rollout per kota/tier/user langsung dari kode & DB |
| **Auth & RBAC** | `laravel/sanctum` | Token auth API `tokopon-mobile` & web | Ringan, stabil, mendukung *device-scoped token* & revoke mudah |
| | `laravel/socialite` | Login Google & Apple Sign-In | Standar wajib untuk kemudahan login & kepatuhan App Store |
| | `spatie/laravel-permission` | RBAC Admin Control Tower | Role granular (`superadmin`, `kyc_reviewer`, `mediator`, `finance`) |
| **DTO & API Docs** | `spatie/laravel-data` | Typed DTO + request validation + response shape | Menghilangkan array asosiatif liar (`$data['...']`) — jauh lebih mudah dibaca & dicek PHPStan |
| | `dedoc/scramble` | Auto-generate **OpenAPI 3.1 / Swagger** | Langsung membaca route, FormRequest/DTO & Resource tanpa anotasi komentar manual — sangat membantu tim `tokopon-mobile` |
| **Search & Geo** | `laravel/scout` + `meilisearch/meilisearch-php` | Pencarian typo-tolerant & radius `_geo` `< 15ms` | Sinkronisasi *async* via queue dengan filter atribut `JSONB` |
| | `clickbar/laravel-magellan` | Dukungan native **PostGIS** di Eloquent | Cast kolom `GEOGRAPHY(Point, 4326)` & query jarak/radius bersih tanpa raw SQL rumit |
| **Storage & Media** | `league/flysystem-aws-s3-v3` | Adapter **Cloudflare R2** (S3-compatible) | Dua disk terpisah: `r2_public` & `r2_private` (gratis biaya egress!) |
| | `intervention/image` | Resize, konversi WebP & hapus EXIF/GPS | Standar de-facto pengolahan gambar PHP (driver `gd`/`imagick`) |
| **Panel Web & Bridge Frontend *(PHP)*** | `inertiajs/inertia-laravel` | Penghubung Laravel ↔ React tanpa API boilerplate | Pengalaman SPA mulus dengan tetap memakai session/CSRF, middleware & routing Laravel |
| | `tightenco/ziggy` | Named route Laravel langsung di TypeScript/React | Hindari URL hardcode saat navigasi panel `/admin` & `/seller` |
| | `spatie/laravel-typescript-transformer` | Auto-generate TypeScript interface dari DTO & Enum PHP | Kontrak backend ↔ frontend selalu sinkron & lolos `tsc --noEmit` |
| **UI Panel `/admin` & `/seller` *(Frontend)*** | `react` 19 + `typescript` + `@inertiajs/react` | Stack UI tunggal 100% bebas custom | Selaras dengan keahlian tim (`syihabstore-web` & CRM React) |
| | `tailwindcss` v4 + **`shadcn/ui`** | Sistem desain & komponen UI (berbasis Radix UI) | Kode komponen dimiliki penuh di repo — mudah disesuaikan 100% dengan arahan Direksi |
| | `@tanstack/react-table` | Data table canggih (sort, filter, pagination, bulk action) | Menggantikan keterbatasan tabel admin kaku dengan performa tinggi |
| | `recharts` | Grafik KPI & analitik eksekutif | Ringan, responsif & mudah dikustomisasi warna brand Tokopon |
| | `react-hook-form` + `zod` + `lucide-react` | Form dinamis sinkron skema `JSONB` & ikon konsisten | Memudahkan pembangunan *Dynamic Attribute Form* & validasi cepat di browser |
| **Observability** | `spatie/laravel-activitylog` | Audit trail aksi penting & perubahan policy | Wajib untuk keamanan operasional finance, KYC & dispute |
| | `laravel/pulse` | Monitoring performa query, queue & request | Ringan, langsung terintegrasi dengan PostgreSQL/Redis |
| | `sentry/sentry-laravel` | Pelacakan error & exception real-time | Alert otomatis lengkap dengan `trace_id` & konteks user |
| **Integrasi Eksternal** | *Native `Http` Facade* | `XenditClient`, `BiteshipClient`, `ZedposBridgeClient` | Kontrol penuh timeout, HMAC, idempotency, backoff & `Http::fake()` |
| **Quality & Testing *(dev)*** | `pestphp/pest` + `pestphp/pest-plugin-laravel` | Feature, Unit & **Architecture Tests** | Sintaks ringkas + proteksi batas modul otomatis |
| | `larastan/larastan` | Static analysis (Level 6 → target Level 8) | Tangkap bug null/type mismatch sebelum masuk staging |
| | `laravel/pint` | Auto-formatter standar PSR-12 / Laravel | Gaya kode 100% seragam di seluruh tim |

---

## 5. Standar Kode Readable & Maintainable (Engineering Playbook)

### 5.1 7 Aturan Emas Keterbacaan Kode

1. **`declare(strict_types=1);` & PHP 8.4 Backed Enums di setiap file:** Dilarang menulis string ajaib seperti `'ACTIVE'` atau `'OFFICIAL_1P'` di logika bisnis — selalu pakai Enum (`ListingStatus::ACTIVE`, `SourceChannel::OFFICIAL_1P`).
2. **Thin Controller (≤ 25 baris) + Single-Purpose Action:** Controller hanya menerima DTO, memanggil **1 Action (`execute()`)**, dan mengembalikan `ApiResponse`.
3. **Early Return / Guard Clauses:** Hindari `if` bersarang dalam — maksimal **2 level indentasi**. Validasi kegagalan di atas, jalur sukses lurus di bawah.
4. **Transaksi DB Hanya di Action:** Bungkus mutasi multi-tabel dengan `DB::transaction()` di dalam Action; seluruh Event/Webhook/Indexer **wajib `afterCommit()`** agar worker tidak membaca data yang belum di-commit.
5. **Invarian Ledger Keras:** Di `LedgerService::post()`, selalu verifikasi `SUM(DEBIT) === SUM(CREDIT)` menggunakan `Money` sebelum commit; bila tidak seimbang, lempar `LedgerImbalanceException` (rollback penuh).
6. **Penamaan File Konsisten (Mudah Dicari):** Akhiran wajib sesuai peran: `*Action`, `*Query`, `*Data` (DTO), `*Resource`, `*Policy`, `*Client`, `*Job`, `*Event`, `*Listener`, `*Rule`.
7. **Automated CI Quality Gate:** PR hanya boleh di-merge jika 3 perintah lulus 100%: `pint --test` → `phpstan analyse` → `pest --parallel` (termasuk `tests/Arch/`).

### 5.2 Contoh Kode Baku (Vertical Slice Listing)

**1) Typed DTO (`app/Modules/Listing/Http/Data/CreateListingData.php`):**
```php
<?php

declare(strict_types=1);

namespace App\Modules\Listing\Http\Data;

use App\Modules\Listing\Domain\Enums\ListingCondition;
use App\Modules\Listing\Domain\Enums\ListingMode;
use Spatie\LaravelData\Data;

final class CreateListingData extends Data
{
    public function __construct(
        public string $categoryId,
        public ListingMode $listingMode,
        public ListingCondition $condition,
        public string $title,
        public string $description,
        public int $priceIdr,
        public bool $isNegotiable,
        public string $cityCode,
        public array $attributes = [],
        public ?string $rawImei = null,
    ) {}
}
```

**2) Action Bisnis (`app/Modules/Listing/Actions/CreateListingAction.php`):**
```php
<?php

declare(strict_types=1);

namespace App\Modules\Listing\Actions;

use App\Core\Support\PiiCrypto;
use App\Core\ValueObjects\Money;
use App\Modules\Catalog\Contracts\CatalogSchemaContract;
use App\Modules\Config\Contracts\PolicyResolverContract;
use App\Modules\Listing\Domain\Enums\ModerationStatus;
use App\Modules\Listing\Domain\Events\ListingCreated;
use App\Modules\Listing\Domain\Models\Listing;
use App\Modules\Listing\Http\Data\CreateListingData;
use App\Modules\TrustAndSafety\Contracts\RiskScorerContract;
use Illuminate\Support\Facades\DB;

final readonly class CreateListingAction
{
    public function __construct(
        private CatalogSchemaContract $catalogSchema,
        private PolicyResolverContract $policyResolver,
        private RiskScorerContract $riskScorer,
    ) {}

    public function execute(string $sellerProfileId, string $sellerTier, CreateListingData $dto): Listing
    {
        $price = Money::fromIdr($dto->priceIdr);
        $policy = $this->policyResolver->resolve($sellerTier, $dto->categoryId);

        // 1. Validasi dinamis sesuai JSONB schema & kebijakan tier
        $this->policyResolver->assertCanCreateListing($sellerProfileId, $policy, $dto->listingMode);
        $schemaVersion = $this->catalogSchema->validateAttributes($dto->categoryId, $dto->attributes, $dto->listingMode);

        // 2. Hitung skor risiko moderasi (Pipeline independen)
        $riskResult = $this->riskScorer->evaluateListing($sellerProfileId, $dto, $price);
        $status = $riskResult->recommendedStatus ?? ModerationStatus::PENDING_REVIEW;

        return DB::transaction(function () use ($sellerProfileId, $dto, $price, $schemaVersion, $riskResult, $status): Listing {
            $listing = Listing::create([
                'seller_profile_id' => $sellerProfileId,
                'category_id' => $dto->categoryId,
                'listing_mode' => $dto->listingMode,
                'condition' => $dto->condition,
                'title' => $dto->title,
                'description' => $dto->description,
                'price' => $price->amount,
                'is_negotiable' => $dto->isNegotiable,
                'city_code' => $dto->cityCode,
                'schema_version' => $schemaVersion,
                'attributes' => $dto->attributes,
                'imei_hash' => PiiCrypto::hashImei($dto->rawImei),
                'imei_last4' => PiiCrypto::last4($dto->rawImei),
                'risk_score' => $riskResult->score,
                'moderation_status' => $status,
            ]);

            ListingCreated::dispatch($listing->id); // listener wajib ShouldDispatchAfterCommit / afterCommit

            return $listing;
        });
    }
}
```

**3) Thin Controller (`app/Modules/Listing/Http/Controllers/ListingController.php`):**
```php
<?php

declare(strict_types=1);

namespace App\Modules\Listing\Http\Controllers;

use App\Core\Http\Responses\ApiResponse;
use App\Modules\Listing\Actions\CreateListingAction;
use App\Modules\Listing\Http\Data\CreateListingData;
use App\Modules\Listing\Http\Resources\ListingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListingController
{
    public function store(
        Request $request,
        CreateListingData $data,
        CreateListingAction $action
    ): JsonResponse {
        $seller = $request->user()->sellerProfile;
        $listing = $action->execute($seller->id, $seller->seller_tier->value, $data);

        return ApiResponse::created(new ListingResource($listing));
    }
}
```

### 5.3 Pest Arch Test (Penjaga Batas Modul Otomatis)

`tests/Arch/ModuleBoundariesTest.php`:
```php
<?php

declare(strict_types=1);

arch('all source files use strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('core shared kernel never depends on business modules')
    ->expect('App\Core')
    ->not->toUse('App\Modules');

arch('controllers only delegate to actions or queries, never direct models')
    ->expect([
        'App\Modules\*\Http\Controllers\Api',
        'App\Modules\*\Http\Controllers\Web',
    ])
    ->not->toUse('App\Modules\*\Domain\Models');

arch('finance module exposes contracts only, internal models stay private')
    ->expect('App\Modules')
    ->ignoring('App\Modules\Finance')
    ->not->toUse('App\Modules\Finance\Domain\Models');
```

*(Tambahkan satu rule serupa untuk setiap modul inti seperti `Identity`, `Listing`, `Checkout`, dan `BridgeZedpos` agar batas arsitektur tetap bersih meski developer bertambah.)*

---

## 6. Dukungan Mobile Management untuk Superadmin & Admin

Karena seluruh logika bisnis di `tokopon-core` hidup di **`Actions/` & `Queries/`**, **Superadmin dan Admin bisa langsung mengelola Tokopon dari HP** tanpa perlu membangun backend kedua (cukup **1 Action, 2 pintu**: Web Inertia `/admin/*` & Mobile REST `/api/v1/admin/*`).

### 6.1 Pembagian 2 Jalur Akses Mobile Admin

| Jalur | Stack / Route | Fitur yang Cocok | Keunggulan |
| :--- | :--- | :--- | :--- |
| **1. Mobile App Admin Mode** *(Aksi Cepat + Notifikasi)* | `tokopon-mobile` (role-aware) atau Companion App via **`/api/v1/admin/*`** | • Dashboard KPI harian Direksi<br>• **Approval / Reject KYC** (preview KTP via signed URL 5 menit)<br>• **Moderasi iklan UGC & laporan scam**<br>• Alert & mediasi **Dispute 3 arah**<br>• **Approval Payout** di atas threshold<br>• Toggle **Feature Flag / Maintenance Mode** | Dapat **Push Notification** real-time (FCM/APNs) saat ada KYC baru, dispute masuk, atau anomali transaksi |
| **2. Responsive Web / PWA** *(Pengaturan Kompleks)* | **`/admin`** (Inertia + React + `shadcn/ui`, *Add to Home Screen*) | • **Dynamic Attribute Schema Builder** (`JSONB`)<br>• Matriks **Marketplace Policy & Komisi**<br>• Editor visual **SDUI Beranda**<br>• Export laporan besar & audit log lengkap | Tidak perlu duplikasi UI kompleks ke React Native; tetap nyaman dibuka di tablet / HP saat darurat |

### 6.2 Standar Keamanan Wajib Login Admin di Mobile

Karena endpoint `/api/v1/admin/*` memiliki hak akses tinggi, pengamanan berikut wajib aktif sebelum digunakan di produksi:

- **Token Sanctum Scope Ketat & Masa Aktif Pendek:** Gunakan ability eksplisit (`admin:kyc`, `admin:finance`, `admin:moderation`, `admin:*`), kedaluwarsa **8–24 jam** + *idle timeout* (berbeda dari token buyer biasa).
- **Wajib 2FA pada Perangkat Baru:** Saat login admin dari perangkat baru, wajib verifikasi **OTP WhatsApp atau TOTP Authenticator** (Google Authenticator).
- **Biometric Lock di Aplikasi Mobile:** Wajib konfirmasi **FaceID / Fingerprint** sebelum aksi berisiko tinggi (*Approve Payout*, *Suspend Akun*, *Ubah Komisi Policy*, *Toggle Maintenance*).
- **Device Registry & Remote Revoke:** Seluruh perangkat admin aktif tercatat di tabel `admin_sessions` — Superadmin dapat langsung **mencabut akses jarak jauh (*revoke*)** dari `/admin/sessions` bila HP admin hilang.
- **Audit Trail Kanal Eksplisit (`AuditLogger`):** Setiap mutasi dari mobile otomatis menyimpan `actor_id`, `role`, `channel = 'mobile_admin'`, `device_name`, `ip`, `trace_id`, serta snapshot data *before/after*.

---

## 7. Infrastruktur Lokal, Queue Topology & CI/CD

### 7.1 Topologi Antrian Redis (Laravel Horizon)

| Nama Queue | Prioritas | Isi Job Utama | Retries / Backoff |
| :--- | :---: | :--- | :--- |
| `critical` | Tertinggi | Ledger escrow, payment settlement Xendit, payout lock/callback | `5x` · `[5, 15, 30, 60, 120]s` |
| `webhooks` | Tinggi | Outbound/inbound retry webhook ZEDPOS & Biteship | `5x` · `[10, 30, 60, 180, 300]s` |
| `search` | Menengah | Sinkronisasi dokumen ke Meilisearch `listings_index` | `3x` · `[5, 15, 60]s` |
| `media` | Menengah | Kompresi WebP, hapus EXIF/GPS, upload ke Cloudflare R2 | `3x` · `[10, 30, 90]s` |
| `default` | Normal | Notifikasi push/email/WA OTP non-urgent, cron cleanup | `3x` · `[15, 60, 180]s` |

### 7.2 Docker Compose (`dev` vs `production`)

- **Services:** `app` (FrankenPHP), `horizon`, `scheduler`, `reverb`, `postgres-postgis` (`postgis/postgis:16-3.4`), `redis` (`redis:7-alpine`), `meilisearch` (`getmeili/meilisearch:v1.12`).
- **Production `mem_limit`:** Mengikuti tabel budget RAM **4 vCPU / 8 GB RAM** pada [tokopon-supercommerce-architecture.md](tokopon-supercommerce-architecture.md#12-topologi-infrastruktur-tokopon-core--budget-ram) (`postgres: 2GB`, `meilisearch: 1.5GB`, `app: 1.25GB`, `horizon: 768MB`, `redis: 512MB`, `reverb: 384MB`, `scheduler: 256MB`).
- **Redis wajib:** `maxmemory-policy noeviction` agar job antrian Horizon tidak pernah terhapus diam-diam saat RAM penuh.

### 7.3 Pipeline CI GitHub Actions (`.github/workflows/ci.yml`)

Setiap Push / Pull Request menjalankan 5 tahap otomatis menggunakan service container `postgis/postgis:16-3.4` dan `redis:7`:
1. `composer validate --strict`
2. `./vendor/bin/pint --test` *(format kode PHP)*
3. `./vendor/bin/phpstan analyse --memory-limit=1G` *(static typing PHP)*
4. `./vendor/bin/pest --parallel` *(Architecture + Unit + Feature Tests)*
5. `npm ci && npx tsc --noEmit && npm run build` *(type-check & build panel React `/admin` & `/seller`)*

---

## 8. Rencana Eksekusi Bootstrap Sprint 2 (14 Hari)

| Tahap | Hari | Deliverable Konkret |
| :--- | :---: | :--- |
| **Tahap 1 — Fondasi** | Hari 1–3 | Inisiasi repo `tokopon-core` (Laravel 12 + PHP 8.4), `docker-compose.yml`, GitHub Actions CI (`pint`, `phpstan`, `pest`, `tsc & build`), seluruh utilitas `app/Core/*`, dan `tests/Arch/ModuleBoundariesTest.php`. |
| **Tahap 2 — DB, Identity & React Panel Skeleton** | Hari 4–6 | Migrasi seluruh DDL PostgreSQL 16 + PostGIS + seed role Spatie, Module `Identity` (Auth OTP WA, Google/Apple Sign-In, **Admin Sanctum + 2FA**, Device Registry), dan skeleton **Inertia v2 + React 19 + TypeScript + `shadcn/ui` + `AdminLayout` mobile-responsive/PWA**. |
| **Tahap 3 — Bridge 1P Live** | Hari 7–10 | Module `BridgeZedpos`: `ZedposBridgeClient`, `VerifyZedposWebhook`, serta Artisan sync commands (`tokopon:sync-1p-products`, `second-units`, `buyback-models`). Uji integrasi HMAC langsung ke `tokopon-zed-offline`. |
| **Tahap 4 — Dynamic Engines, Admin API & Docs** | Hari 11–14 | Module `Config` (`PolicyResolver`, `SduiComposer`, Pennant flags) + `Catalog` (`DynamicAttributeValidator` JSONB) + endpoint awal **`/api/v1/admin/dashboard`**, **`/api/v1/admin/policies`**, **`/api/v1/admin/flags`** + publikasi **OpenAPI Docs via Scramble** (`/docs/api`) siap dikonsumsi `tokopon-mobile` (Buyer/C2C & Admin Mode) di Sprint 3. |
| **Track Paralel Non-Teknis** | Mulai Hari 1 | Pengajuan **KYB Xendit XenPlatform** *(lead time 2–6 minggu)* & registrasi API key **Biteship** serta pembuatan 2 bucket **Cloudflare R2** (`public-media` & `private-kyc`). |
