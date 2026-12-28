# Blueprint Arsitektur & ERD: Tokopon Super-Commerce Ecosystem

| Atribut | Nilai |
| :--- | :--- |
| **Versi** | **1.1** *(sinkronisasi penuh dengan implementasi Sprint 1 & hasil hardening Bridge API)* |
| **Status** | Siap Eksekusi Sprint 2 — **Sprint 1 Selesai** (`tokopon-zed-offline` / branch `mobileapp-api`) |
| **Model Arsitektur** | *Decoupled Dual-Core Ecosystem* (`Tokopon Core` + `ZEDPOS 1P Bridge`) |
| **Pilar Bisnis** | **1P** Official Store (Syihab & GSK) · **3P** Multi-Vendor · **C2C** Classifieds (ala OLX) |

---

## Ringkasan Eksekutif (Baca 1 Menit)

Tokopon dirancang sebagai ekosistem super-commerce **terpisah dari ERP kasir/gudang (`tokopon-zed-offline`)** agar lonjakan trafik marketplace publik tidak pernah mengganggu operasional toko fisik, POS kasir, maupun sinkronisasi Accurate.

- **Tiga Pilar Produk dalam 1 Aplikasi:**
  1. **1P Official Store (Syihab & GSK):** Barang baru resmi & second lulus QC 22 titik; stok/order tetap dikelola `ZEDPOS` via Bridge API.
  2. **3P Multi-Vendor:** Mitra toko terverifikasi dengan multi-origin ongkir Biteship, escrow Xendit XenPlatform, dan Web Seller Center.
  3. **C2C Classifieds (ala OLX):** Iklan barang bekas 30 detik berbasis skema atribut dinamis `JSONB`, pencarian radius geo, chat P2P + tawar harga, dan **O2O Branch QC 22 Titik** di cabang fisik Syihab/GSK.
- **Prinsip Pembukuan Bersih:** Transaksi 3P & C2C **tidak pernah** masuk sebagai Sales Order/Invoice penuh di Accurate. `ZEDPOS` hanya menerima rekap harian **pendapatan platform** (komisi 3P, biaya layanan, paket sundul iklan, jasa QC O2O).
- **Status Saat Ini:** Seluruh fondasi **Sprint 1 (Bridge API 1P)** di repo `tokopon-zed-offline` sudah selesai, diperkuat dengan queue retry webhook, pessimistic stock locking, multi-qty SN reservation, paginasi SQL `in_stock_only`, dan deteksi konflik `409` pada rekap fee harian.

---

## Daftar Isi

1. [Arsitektur Ekosistem & Infrastruktur](#1-arsitektur-ekosistem--infrastruktur)
   - [1.1 Peta Repository & Strategi Bertahap](#11-peta-repository--strategi-bertahap)
   - [1.2 Topologi Infrastruktur `Tokopon Core` & Budget RAM](#12-topologi-infrastruktur-tokopon-core--budget-ram)
   - [1.3 Struktur Modular Monolith (`tokopon-core`)](#13-struktur-modular-monolith-tokopon-core)
2. [Skema Database PostgreSQL 16 + PostGIS](#2-skema-database-postgresql-16--postgis)
   - [2.0 Diagram Relasi Domain (ERD)](#20-diagram-relasi-domain-erd)
   - [2.1 Identity, Seller Tiers & Private KYC](#21-identity-seller-tiers--private-kyc)
   - [2.2 Dynamic Category & `JSONB` Attribute Schema](#22-dynamic-category--jsonb-attribute-schema)
   - [2.3 Unified Listings (1P, 3P & C2C)](#23-unified-listings-1p-3p--c2c)
   - [2.4 Multi-Seller Cart, Split Checkout & Logistics](#24-multi-seller-cart-split-checkout--logistics)
   - [2.5 Immutable Double-Entry Escrow & Wallet Ledger](#25-immutable-double-entry-escrow--wallet-ledger)
   - [2.6 P2P Chat, Make Offer, O2O Branch QC & Dispute](#26-p2p-chat-make-offer-o2o-branch-qc--dispute)
   - [2.7 Dynamic Policy Engine, SDUI, Moderation & UGC](#27-dynamic-policy-engine-sdui-moderation--ugc)
3. [Contoh Payload JSON Standar](#3-contoh-payload-json-standar)
4. [Kontrak Integrasi `ZEDPOS` ↔ `Tokopon Core` (Bridge API)](#4-kontrak-integrasi-zedpos--tokopon-core-bridge-api)
   - [4.1 Autentikasi HMAC-SHA256, Header & Kode Error](#41-autentikasi-hmac-sha256-header--kode-error)
   - [4.2 Daftar Lengkap Endpoint & Webhook](#42-daftar-lengkap-endpoint--webhook)
   - [4.3 Sequence Diagram Alur Order 1P & O2O Branch QC](#43-sequence-diagram-alur-order-1p--o2o-branch-qc)
   - [4.4 Contoh Payload `POST /api/v1/bridge/orders/1p`](#44-contoh-payload-post-apiv1bridgeorders1p)
   - [4.5 Checklist Konfigurasi `.env` Bridge](#45-checklist-konfigurasi-env-bridge)
5. [Desain Index Meilisearch (`listings_index`)](#5-desain-index-meilisearch-listings_index)
6. [Checklist Keamanan, Anti-Fraud & Kepatuhan Regulasi](#6-checklist-keamanan-anti-fraud--kepatuhan-regulasi)
7. [Roadmap Sprint 1–4 & Strategi Eksekusi](#7-roadmap-sprint-14--strategi-eksekusi)
8. [Catatan Perubahan (Changelog)](#8-catatan-perubahan-changelog)

---

## 1. Arsitektur Ekosistem & Infrastruktur

### 1.1 Peta Repository & Strategi Bertahap

| Repository | Stack Utama | Peran & Tanggung Jawab | Database / State | Fase |
| :--- | :--- | :--- | :--- | :---: |
| `tokopon-zed-offline` *(eksisting)* | Laravel + Livewire + MySQL (`zedpos`) | **ERP & Retail Core:** POS Kasir cabang, Gudang, Stock Opname, Inbound PO, QC teknisi 22 titik (`DeviceInspection`), Buyback/Trade-In, Laporan Keuangan, & Accurate Sync. Berperan sebagai **Official Anchor Merchant #1 (`OFFICIAL_1P`)**. | MySQL 8 (`zedpos`) | ✅ Sprint 1 |
| `tokopon-core` *(baru)* | Laravel 12 + Octane (FrankenPHP) + Modular Monolith | **Marketplace Core API, Seller Center & Admin Control Tower:** Auth publik, e-KYC, Katalog dinamis `JSONB`, Listing 1P/3P/C2C, Multi-seller Split Checkout, Escrow Double-Entry Ledger, Chat P2P + Offer Card, Dispute, SDUI, Moderasi UGC, dan Bridge Connector ke `ZEDPOS`. | PostgreSQL 16 + PostGIS, Redis 7, Meilisearch | 🔜 Fase 1 (Sprint 2) |
| `tokopon-mobile` *(baru)* | React Native (Expo Managed + EAS Update) | **Unified Mobile App (Buyer + C2C Seller):** Belanja Official/Vendor, posting iklan bekas 30 detik, Chat P2P + Offer Card, lokasi terdekat, Janjian QC di cabang, dan Server-Driven UI Beranda. | SecureStore + Query Cache | 🔜 Fase 1 (Sprint 3) |
| `tokopon-web` *(baru)* | Next.js (App Router / SSR) | **Web Storefront & SEO Engine:** Halaman produk, listing bekas & toko vendor yang terindeks Google untuk akuisisi trafik organik gratis ke Mobile App. | SSR/ISR Cache | ⏳ Fase 2 (pasca MVP) |

> [!TIP]
> **Fokus Efisiensi Fase 1:** Selama Sprint 2–3, fokuskan tim pada **`tokopon-core` + `tokopon-mobile`** terlebih dahulu sambil tetap mempertahankan **`syihabstore-web`** eksisting untuk storefront 1P. Pembangunan repo baru `tokopon-web` (Next.js) baru dimulai pada Fase 2 setelah model 1P + C2C + 3P tervalidasi.

### 1.2 Topologi Infrastruktur `Tokopon Core` & Budget RAM

```mermaid
flowchart TB
    subgraph Clients["Klien Publik & Operasional"]
        M["tokopon-mobile (Expo)"]
        W["tokopon-web (Next.js · Fase 2)"]
        SC["Seller Center & Control Tower"]
    end

    subgraph Core["VPS tokopon-core (Docker Compose)"]
        API["tokopon-core · Laravel 12 + Octane (FrankenPHP)"]
        HZ["Horizon Queue Workers + Scheduler"]
        WS["Laravel Reverb (WebSocket)"]
        PG[("PostgreSQL 16 + PostGIS\n(JSONB / Double-Entry Ledger)")]
        MS[("Meilisearch\n(Typo + _geo <15ms)")]
        RD[("Redis 7\n(Cache / Lock / Queues)")]
    end

    subgraph Storage["Cloudflare R2 (2 Bucket Terpisah)"]
        R2P["tokopon-public-media\n(WebP Produk, Iklan, Banner)"]
        R2K["tokopon-private-kyc\n(KTP, Selfie, NPWP, Video Unboxing)"]
    end

    subgraph External["Integrasi Pihak Ketiga"]
        XN["Xendit XenPlatform\n(Split Payment & Disbursement)"]
        BS["Biteship\n(Multi-Origin Ongkir & Resi)"]
    end

    subgraph ERP["Infrastruktur Eksisting (Terpisah)"]
        ZP["tokopon-zed-offline (ZEDPOS)\n1P Bridge API (HMAC-SHA256)"]
        AC["Accurate ERP Online"]
    end

    M & W & SC -->|"HTTPS REST"| API
    M & W & SC -->|"WSS"| WS
    API --> PG & MS & RD
    API --> R2P & R2K
    API --> XN & BS
    HZ --> PG & MS & RD
    WS --> RD
    API <-->|"Signed REST + Async Webhook (HMAC-SHA256)"| ZP
    ZP <--> AC
```

#### Budget Memori Docker Compose Awal (1 VPS · 4 vCPU / 8 GB RAM / 80 GB NVMe)

Karena 7 layanan berbagi 1 mesin pada tahap staging/MVP awal, **`mem_limit` wajib dipasang sejak hari pertama** agar tidak terjadi OOM (*Out of Memory*) kill:

| Layanan Kontainer | `mem_limit` | Catatan Konfigurasi |
| :--- | :---: | :--- |
| `postgres-postgis` | `2048 MB` | `shared_buffers=512MB`, `work_mem=8MB`, `max_connections=80` |
| `meilisearch` | `1536 MB` | Set `--max-indexing-memory 512Mb`; aktifkan snapshot berkala ke R2 |
| `app` (FrankenPHP/Octane) | `1280 MB` | Mulai 4–6 worker Octane; pantau memory leak tiap deploy |
| `horizon` (Queue Workers) | `768 MB` | Pisahkan queue `critical` (webhook/ledger) vs `default` (media/index) |
| `redis` | `512 MB` | `maxmemory 384mb`, `maxmemory-policy noeviction` (wajib aman untuk queue!) |
| `reverb` (WebSocket) | `384 MB` | Opsional migrasi ke Go WS Gateway saat concurrent conn > 5.000 |
| `scheduler` | `256 MB` | Menjalankan release reservasi expired, auto-complete H+2, rekap fee harian |
| **Total Limit / Cadangan OS** | **`6.784 MB` / `~1.4 GB`** | Cadangan cukup untuk kernel Linux, Nginx/Caddy, & monitoring |

> [!WARNING]
> **Pemicu Wajib Pisah Server (sebelum Sprint 4 / Traffic Scale):** Pindahkan `postgres-postgis` dan/atau `meilisearch` ke server/managed service terpisah jika salah satu tercapai: **RAM rata-rata > 75% selama 3 hari**, **CPU sustained > 70%**, atau jumlah listing aktif melewati **50.000 SKU/iklan**.

**Pemisahan Bucket Cloudflare R2:**
- `tokopon-public-media`: foto produk, iklan C2C, banner (format WebP terkompresi via CDN).
- `tokopon-private-kyc`: foto KTP, selfie KYC, NPWP/NIB, foto layar `*#06#`, dan bukti video unboxing dispute (**wajib private**, akses hanya lewat *signed URL* sementara khusus Admin KYC/Mediator).

### 1.3 Struktur Modular Monolith (`tokopon-core`)

Pendekatan **Modular Monolith** menjaga kecepatan *development* sekaligus menjaga batas domain tetap bersih agar mudah dipecah jika skala melonjak:

```text
app/Modules/
├── Identity/         # Auth (OTP WA, Google, Apple), Users, SellerProfile, KYC
├── Catalog/          # Categories, Dynamic Attribute Schemas (JSONB), Reference Devices
├── Listing/          # Unified Listings (1P/3P/C2C), Variants, Media, IMEI Hash, Boost
├── Search/           # Meilisearch Indexer, Geo-Radius Query, Typo-Tolerant Facets
├── Checkout/         # Multi-Seller Cart, Checkout Sessions, Split Seller Orders, Stock Locks
├── Logistics/        # Biteship Adapter, Multi-Origin Rates, Tracking Webhooks, SLA Auto-Cancel
├── Finance/          # Xendit XenPlatform, Seller Wallets, Immutable Double-Entry Ledger, Payouts
├── Messaging/        # Chat Rooms (OFFICIAL_CS / MARKETPLACE_P2P / DISPUTE), Offer Cards
├── TrustAndSafety/   # O2O Branch QC Inspections, 3-Way Disputes, Fraud Scoring, UGC Reports/Blocks
├── Config/           # Server-Driven UI (SDUI), Marketplace Policies, Feature Flags
└── BridgeZedpos/     # HMAC Client/Webhook untuk Sync 1P Catalog, QC, Buyback, Order & Fee Summary
```

---

## 2. Skema Database PostgreSQL 16 + PostGIS

> **Konvensi Global:**
> - Primary Key memakai `UUID` (`gen_random_uuid()`) agar aman dari enumerasi ID publik/IDOR.
> - Nominal uang disimpan sebagai `BIGINT` (Rupiah utuh tanpa desimal *floating-point*).
> - Ekstensi wajib di awal migrasi: `pgcrypto` dan `postgis`.

```sql
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS postgis;
```

### 2.0 Diagram Relasi Domain (ERD)

```mermaid
erDiagram
    users ||--o| seller_profiles : "has profile"
    seller_profiles ||--o{ seller_kyc_verifications : "submits"
    seller_profiles ||--|| seller_wallets : "owns"
    seller_wallets ||--o{ ledger_entries : "records"
    ledger_transactions ||--o{ ledger_entries : "groups"
    seller_profiles ||--o{ payout_requests : "requests"

    categories ||--o{ category_attribute_schemas : "defines"
    categories ||--o{ listings : "classifies"
    seller_profiles ||--o{ listings : "publishes"
    listings ||--o{ listing_variants : "has"
    listings ||--o{ listing_media : "displays"
    listings ||--o{ listing_offers : "receives"
    listings ||--o| o2o_branch_inspections : "verified by"
    listings ||--o{ chat_rooms : "discussed in"
    chat_rooms ||--o{ chat_messages : "contains"

    checkout_sessions ||--o{ seller_orders : "splits into"
    seller_orders ||--o{ seller_order_items : "contains"
    seller_orders ||--o| order_shipments : "ships via"
    seller_orders ||--o| order_disputes : "disputed by"
    seller_orders ||--o{ stock_reservations : "locks"
```

---

### 2.1 Identity, Seller Tiers & Private KYC

```sql
CREATE TABLE users (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name                VARCHAR(120) NOT NULL,
    email               VARCHAR(160) UNIQUE,
    phone               VARCHAR(32) UNIQUE,
    phone_verified_at   TIMESTAMPTZ,
    email_verified_at   TIMESTAMPTZ,
    password_hash       VARCHAR(255),
    auth_provider       VARCHAR(24) NOT NULL DEFAULT 'whatsapp', -- whatsapp | google | apple | password
    provider_subject    VARCHAR(191),
    avatar_url          TEXT,
    device_fingerprint  VARCHAR(128),
    status              VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',   -- ACTIVE | SUSPENDED | BANNED
    eula_ugc_accepted_at TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE seller_profiles (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id                 UUID UNIQUE REFERENCES users(id) ON DELETE RESTRICT,
    seller_tier             VARCHAR(28) NOT NULL DEFAULT 'INDIVIDUAL_C2C',
                            -- OFFICIAL_1P | VERIFIED_MERCHANT_3P | INDIVIDUAL_C2C | INDIVIDUAL_C2C_KYC
    external_source         VARCHAR(32),         -- contoh: 'ZEDPOS' untuk Syihab/GSK
    external_ref_id         VARCHAR(64),         -- contoh: 'BU-1', 'BU-2'
    shop_name               VARCHAR(120) NOT NULL,
    slug                    VARCHAR(140) NOT NULL UNIQUE,
    bio                     TEXT,
    logo_url                TEXT,
    city_code               VARCHAR(32) NOT NULL,
    city_name               VARCHAR(100) NOT NULL,
    district_name           VARCHAR(100),
    origin_postal_code      VARCHAR(10),
    location                GEOGRAPHY(Point, 4326),
    kyc_status              VARCHAR(20) NOT NULL DEFAULT 'UNVERIFIED',
                            -- UNVERIFIED | PENDING | VERIFIED | REJECTED | SUSPENDED
    rating_avg              NUMERIC(3, 2) NOT NULL DEFAULT 0.00,
    completed_orders_count  INTEGER NOT NULL DEFAULT 0,
    response_rate_pct       NUMERIC(5, 2) NOT NULL DEFAULT 100.00,
    is_featured             BOOLEAN NOT NULL DEFAULT FALSE,
    status                  VARCHAR(20) NOT NULL DEFAULT 'ACTIVE', -- ACTIVE | HOLIDAY | SUSPENDED
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (external_source, external_ref_id)
);

CREATE INDEX idx_seller_profiles_location ON seller_profiles USING GIST (location);
CREATE INDEX idx_seller_profiles_tier_status ON seller_profiles (seller_tier, status);

CREATE TABLE seller_kyc_verifications (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_profile_id       UUID NOT NULL REFERENCES seller_profiles(id) ON DELETE CASCADE,
    kyc_level               VARCHAR(24) NOT NULL, -- C2C_KTP | MERCHANT_BUSINESS
    legal_full_name         VARCHAR(150) NOT NULL,
    nik_hash                CHAR(64) NOT NULL,    -- SHA-256(NIK + app pepper), cegah 1 KTP banyak akun
    nik_last4               CHAR(4) NOT NULL,
    ktp_object_key          TEXT NOT NULL,        -- path di bucket PRIVATE tokopon-private-kyc
    selfie_object_key       TEXT NOT NULL,
    business_doc_object_key TEXT,                 -- NIB/NPWP khusus VERIFIED_MERCHANT_3P
    bank_code               VARCHAR(32),
    bank_account_number_enc TEXT,                 -- encrypted at rest
    bank_account_holder     VARCHAR(150),
    name_match_score        NUMERIC(5, 2),
    status                  VARCHAR(20) NOT NULL DEFAULT 'PENDING', -- PENDING | APPROVED | REJECTED
    rejection_reason        TEXT,
    reviewed_by_user_id     UUID REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at             TIMESTAMPTZ,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX uq_active_kyc_nik_hash
    ON seller_kyc_verifications (nik_hash)
    WHERE status = 'APPROVED';
```

---

### 2.2 Dynamic Category & `JSONB` Attribute Schema

```sql
CREATE TABLE categories (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    parent_id       UUID REFERENCES categories(id) ON DELETE SET NULL,
    slug            VARCHAR(100) NOT NULL UNIQUE,
    name            VARCHAR(100) NOT NULL,
    icon_url        TEXT,
    sort_order      INTEGER NOT NULL DEFAULT 0,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    requires_imei   BOOLEAN NOT NULL DEFAULT FALSE,
    allow_c2c       BOOLEAN NOT NULL DEFAULT TRUE,
    allow_3p        BOOLEAN NOT NULL DEFAULT TRUE,
    allow_1p        BOOLEAN NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Skema form dinamis per kategori (dibaca langsung oleh Mobile App & Validator Backend)
CREATE TABLE category_attribute_schemas (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    category_id         UUID NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
    schema_version      INTEGER NOT NULL DEFAULT 1,
    attribute_key       VARCHAR(64) NOT NULL,      -- contoh: 'battery_health', 'imei_status', 'completeness'
    label               VARCHAR(100) NOT NULL,
    input_type          VARCHAR(24) NOT NULL,      -- select | multi_select | number | text | boolean | range
    unit                VARCHAR(16),               -- contoh: '%', 'GB', 'inci'
    options_json        JSONB NOT NULL DEFAULT '[]'::jsonb,
    validation_rules    JSONB NOT NULL DEFAULT '{}'::jsonb,
    is_required         BOOLEAN NOT NULL DEFAULT FALSE,
    is_filterable       BOOLEAN NOT NULL DEFAULT FALSE,
    is_searchable       BOOLEAN NOT NULL DEFAULT FALSE,
    applies_to_modes    JSONB NOT NULL DEFAULT '["FIXED_PRICE_ESCROW","CLASSIFIED_NEGO","HYBRID"]'::jsonb,
    sort_order          INTEGER NOT NULL DEFAULT 0,
    is_active           BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (category_id, attribute_key, schema_version)
);

CREATE INDEX idx_cat_attr_category ON category_attribute_schemas (category_id, is_active, sort_order);

-- Referensi model & harga pasar (disinkron dari BuybackDevice ZEDPOS)
CREATE TABLE reference_device_models (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    external_source         VARCHAR(32) NOT NULL DEFAULT 'ZEDPOS',
    external_ref_id         VARCHAR(64) NOT NULL,
    category_id             UUID REFERENCES categories(id) ON DELETE SET NULL,
    brand                   VARCHAR(64) NOT NULL,
    model_name              VARCHAR(160) NOT NULL,
    ram_gb                  SMALLINT,
    storage_gb              SMALLINT,
    default_specs           JSONB NOT NULL DEFAULT '{}'::jsonb,
    market_price_min        BIGINT, -- batas bawah harga wajar C2C
    market_price_max        BIGINT, -- batas atas harga wajar C2C
    instant_buyback_price   BIGINT, -- penawaran "Jual Instan ke Syihab"
    is_active               BOOLEAN NOT NULL DEFAULT TRUE,
    synced_at               TIMESTAMPTZ,
    UNIQUE (external_source, external_ref_id)
);

CREATE INDEX idx_ref_device_brand_model ON reference_device_models (brand, model_name);
```

---

### 2.3 Unified Listings (1P, 3P & C2C)

```sql
CREATE TABLE listings (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_profile_id       UUID NOT NULL REFERENCES seller_profiles(id) ON DELETE RESTRICT,
    category_id             UUID NOT NULL REFERENCES categories(id) ON DELETE RESTRICT,
    reference_model_id      UUID REFERENCES reference_device_models(id) ON DELETE SET NULL,
    source_channel          VARCHAR(20) NOT NULL, -- OFFICIAL_1P | MARKETPLACE_3P | CLASSIFIED_C2C
    listing_mode            VARCHAR(24) NOT NULL, -- FIXED_PRICE_ESCROW | CLASSIFIED_NEGO | HYBRID
    external_source         VARCHAR(32),          -- 'ZEDPOS' untuk 1P
    external_ref_id         VARCHAR(64),          -- product_accurate_id / serial_number_id
    slug                    VARCHAR(191) NOT NULL UNIQUE,
    title                   VARCHAR(180) NOT NULL,
    description             TEXT NOT NULL,
    condition               VARCHAR(20) NOT NULL, -- NEW | LIKE_NEW | GOOD | MINUS
    price                   BIGINT NOT NULL CHECK (price >= 0),
    compare_at_price        BIGINT,
    is_negotiable           BOOLEAN NOT NULL DEFAULT FALSE,
    weight_grams            INTEGER NOT NULL DEFAULT 500 CHECK (weight_grams > 0),
    stock_qty               INTEGER NOT NULL DEFAULT 1 CHECK (stock_qty >= 0),

    -- Perlindungan IMEI (tidak pernah diekspos utuh ke publik)
    imei_hash               CHAR(64),             -- SHA-256(normalized_imei + pepper)
    imei_last4              CHAR(4),
    is_serialized           BOOLEAN NOT NULL DEFAULT FALSE,

    -- Atribut dinamis sesuai category_attribute_schemas
    schema_version          INTEGER NOT NULL DEFAULT 1,
    attributes              JSONB NOT NULL DEFAULT '{}'::jsonb,

    -- Sertifikat QC 22 Titik (jika unit 1P second atau C2C lulus QC cabang)
    qc_verified             BOOLEAN NOT NULL DEFAULT FALSE,
    qc_score_passed         SMALLINT,
    qc_score_total          SMALLINT,
    qc_passport_snapshot    JSONB,                -- snapshot ringkas hasil DeviceInspection

    -- Lokasi iklan (penting untuk filter terdekat ala OLX)
    city_code               VARCHAR(32) NOT NULL,
    city_name               VARCHAR(100) NOT NULL,
    district_name           VARCHAR(100),
    location                GEOGRAPHY(Point, 4326),

    -- Moderasi, Risiko & Monetisasi
    risk_score              SMALLINT NOT NULL DEFAULT 0,
    moderation_status       VARCHAR(24) NOT NULL DEFAULT 'PENDING_REVIEW',
                            -- DRAFT | PENDING_REVIEW | ACTIVE | REJECTED | SOLD | EXPIRED | ARCHIVED
    moderation_reason       TEXT,
    boosted_until           TIMESTAMPTZ,
    expires_at              TIMESTAMPTZ,
    view_count              INTEGER NOT NULL DEFAULT 0,
    favorite_count          INTEGER NOT NULL DEFAULT 0,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (external_source, external_ref_id)
);

CREATE INDEX idx_listings_attributes_gin ON listings USING GIN (attributes);
CREATE INDEX idx_listings_location_gist ON listings USING GIST (location);
CREATE INDEX idx_listings_feed ON listings (moderation_status, source_channel, boosted_until DESC, created_at DESC);
CREATE INDEX idx_listings_seller ON listings (seller_profile_id, moderation_status);

-- Anti-duplicate spam: 1 IMEI aktif tidak boleh tayang di 2 iklan berbeda secara bersamaan
CREATE UNIQUE INDEX uq_active_listing_imei_hash
    ON listings (imei_hash)
    WHERE imei_hash IS NOT NULL AND moderation_status IN ('ACTIVE', 'PENDING_REVIEW');

CREATE TABLE listing_variants (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    listing_id          UUID NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
    external_ref_id     VARCHAR(64),
    sku                 VARCHAR(80),
    label               VARCHAR(120) NOT NULL, -- contoh: "8/256 GB - Titanium Black"
    variant_attributes  JSONB NOT NULL DEFAULT '{}'::jsonb,
    price               BIGINT NOT NULL CHECK (price >= 0),
    stock_qty           INTEGER NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
    weight_grams        INTEGER,
    is_active           BOOLEAN NOT NULL DEFAULT TRUE,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE listing_media (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    listing_id      UUID NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
    object_key      TEXT NOT NULL,     -- path WebP di tokopon-public-media
    url             TEXT NOT NULL,
    media_type      VARCHAR(16) NOT NULL DEFAULT 'IMAGE', -- IMAGE | VIDEO
    purpose         VARCHAR(24) NOT NULL DEFAULT 'GALLERY', -- COVER | GALLERY | IMEI_SCREEN_PRIVATE
    sort_order      INTEGER NOT NULL DEFAULT 0,
    is_public       BOOLEAN NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

---

### 2.4 Multi-Seller Cart, Split Checkout & Logistics

```sql
-- 1 pembayaran gabungan untuk pembeli (1 nomor VA / QRIS Xendit)
CREATE TABLE checkout_sessions (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    session_number          VARCHAR(40) NOT NULL UNIQUE,
    buyer_user_id           UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    payment_provider        VARCHAR(32) NOT NULL DEFAULT 'XENDIT',
    external_payment_id     VARCHAR(120),
    payment_method          VARCHAR(40),
    items_total             BIGINT NOT NULL,
    shipping_total          BIGINT NOT NULL,
    platform_service_fee    BIGINT NOT NULL DEFAULT 0,
    discount_total          BIGINT NOT NULL DEFAULT 0,
    grand_total             BIGINT NOT NULL,
    payment_status          VARCHAR(24) NOT NULL DEFAULT 'PENDING',
                            -- PENDING | PAID | EXPIRED | FAILED | PARTIAL_REFUNDED | REFUNDED
    shipping_address_snap   JSONB NOT NULL,
    paid_at                 TIMESTAMPTZ,
    expires_at              TIMESTAMPTZ NOT NULL,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Order dipecah per seller (1 seller = 1 order, 1 kurir, 1 SLA, 1 dispute lifecycle)
CREATE TABLE seller_orders (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    checkout_session_id     UUID NOT NULL REFERENCES checkout_sessions(id) ON DELETE RESTRICT,
    order_number            VARCHAR(40) NOT NULL UNIQUE,
    buyer_user_id           UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    seller_profile_id       UUID NOT NULL REFERENCES seller_profiles(id) ON DELETE RESTRICT,
    source_channel          VARCHAR(20) NOT NULL, -- OFFICIAL_1P | MARKETPLACE_3P | CLASSIFIED_C2C
    fulfillment_type        VARCHAR(24) NOT NULL DEFAULT 'DELIVERY', -- DELIVERY | PICKUP_BRANCH | O2O_QC_BRANCH
    pickup_branch_code      VARCHAR(32),
    subtotal                BIGINT NOT NULL,
    shipping_cost           BIGINT NOT NULL DEFAULT 0,
    insurance_fee           BIGINT NOT NULL DEFAULT 0,
    seller_discount         BIGINT NOT NULL DEFAULT 0,
    platform_commission_fee BIGINT NOT NULL DEFAULT 0,
    net_seller_payout       BIGINT NOT NULL,
    order_status            VARCHAR(28) NOT NULL DEFAULT 'AWAITING_PAYMENT',
                            -- AWAITING_PAYMENT | PAID | PACKING | SHIPPED | DELIVERED
                            -- | IN_DISPUTE | COMPLETED | CANCELLED | REFUNDED
    auto_complete_at        TIMESTAMPTZ, -- H+2 setelah DELIVERED jika tidak ada dispute
    external_erp_ref        VARCHAR(80), -- SO number dari ZEDPOS (khusus OFFICIAL_1P)
    erp_sync_status         VARCHAR(20) NOT NULL DEFAULT 'NOT_APPLICABLE',
                            -- NOT_APPLICABLE | PENDING | SYNCED | FAILED
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_seller_orders_buyer ON seller_orders (buyer_user_id, created_at DESC);
CREATE INDEX idx_seller_orders_seller ON seller_orders (seller_profile_id, order_status);
CREATE INDEX idx_seller_orders_autocomplete ON seller_orders (order_status, auto_complete_at)
    WHERE order_status = 'DELIVERED';

CREATE TABLE seller_order_items (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_order_id     UUID NOT NULL REFERENCES seller_orders(id) ON DELETE CASCADE,
    listing_id          UUID NOT NULL REFERENCES listings(id) ON DELETE RESTRICT,
    listing_variant_id  UUID REFERENCES listing_variants(id) ON DELETE SET NULL,
    offer_id            UUID, -- terisi jika harga hasil negosiasi Make Offer
    title_snapshot      VARCHAR(180) NOT NULL,
    sku_snapshot        VARCHAR(80),
    unit_price          BIGINT NOT NULL,
    qty                 INTEGER NOT NULL CHECK (qty > 0),
    line_total          BIGINT NOT NULL,
    weight_grams        INTEGER NOT NULL DEFAULT 500,
    imei_hash_snapshot  CHAR(64),
    pre_ship_imei_photo TEXT -- object_key private untuk bukti anti-fraud sebelum kirim
);

CREATE TABLE stock_reservations (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_order_id     UUID NOT NULL REFERENCES seller_orders(id) ON DELETE CASCADE,
    listing_id          UUID NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
    listing_variant_id  UUID REFERENCES listing_variants(id) ON DELETE CASCADE,
    qty                 INTEGER NOT NULL CHECK (qty > 0),
    status              VARCHAR(16) NOT NULL DEFAULT 'ACTIVE', -- ACTIVE | COMMITTED | RELEASED
    expires_at          TIMESTAMPTZ NOT NULL,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_stock_res_active ON stock_reservations (listing_id, status, expires_at);

CREATE TABLE order_shipments (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_order_id     UUID NOT NULL UNIQUE REFERENCES seller_orders(id) ON DELETE CASCADE,
    provider            VARCHAR(24) NOT NULL DEFAULT 'BITESHIP',
    external_order_id   VARCHAR(100),
    courier_company     VARCHAR(40),
    courier_service     VARCHAR(40),
    tracking_number     VARCHAR(80),
    shipping_status     VARCHAR(28) NOT NULL DEFAULT 'PENDING',
    label_url           TEXT,
    raw_tracking_events JSONB NOT NULL DEFAULT '[]'::jsonb,
    shipped_at          TIMESTAMPTZ,
    delivered_at        TIMESTAMPTZ,
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

---

### 2.5 Immutable Double-Entry Escrow & Wallet Ledger

> **Aturan Keras Finance:**
> 1. Saldo di `seller_wallets` **tidak pernah diubah manual** tanpa pasangan debit/kredit di `ledger_entries` dalam satu transaksi DB (`SELECT ... FOR UPDATE`).
> 2. **Invarian Wajib:** Untuk setiap `ledger_tx_id`, **`SUM(DEBIT) == SUM(CREDIT)`** (wajib divalidasi di service layer dan diaudit via cron rekonsiliasi harian).

```sql
CREATE TABLE seller_wallets (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_profile_id       UUID NOT NULL UNIQUE REFERENCES seller_profiles(id) ON DELETE RESTRICT,
    escrow_locked_balance   BIGINT NOT NULL DEFAULT 0 CHECK (escrow_locked_balance >= 0),
    available_balance       BIGINT NOT NULL DEFAULT 0 CHECK (available_balance >= 0),
    pending_payout_balance  BIGINT NOT NULL DEFAULT 0 CHECK (pending_payout_balance >= 0),
    currency                CHAR(3) NOT NULL DEFAULT 'IDR',
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE ledger_transactions (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    idempotency_key     VARCHAR(120) NOT NULL UNIQUE,
    reference_type      VARCHAR(40) NOT NULL, -- CHECKOUT_SESSION | SELLER_ORDER | PAYOUT | AD_BOOST | DISPUTE
    reference_id        UUID NOT NULL,
    tx_type             VARCHAR(40) NOT NULL,
                        -- ESCROW_HOLD | PG_FEE_RECORD | RELEASE_WITH_FEE | PARTIAL_REFUND
                        -- | REFUND_BUYER | PAYOUT_LOCK | PAYOUT_SETTLED
    description         TEXT,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE ledger_entries (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    ledger_tx_id        UUID NOT NULL REFERENCES ledger_transactions(id) ON DELETE RESTRICT,
    account_type        VARCHAR(40) NOT NULL,
                        -- SYSTEM_PG_CLEARING | SELLER_ESCROW | SELLER_AVAILABLE
                        -- | SELLER_PENDING_PAYOUT | PLATFORM_REVENUE_FEE
                        -- | PLATFORM_PG_EXPENSE | PLATFORM_BANK_FEE_EXPENSE | SYSTEM_REFUND_CLEARING
    seller_profile_id   UUID REFERENCES seller_profiles(id) ON DELETE RESTRICT,
    direction           VARCHAR(6) NOT NULL CHECK (direction IN ('DEBIT', 'CREDIT')),
    amount              BIGINT NOT NULL CHECK (amount > 0),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_ledger_entries_seller ON ledger_entries (seller_profile_id, created_at DESC);

CREATE TABLE payout_requests (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_profile_id       UUID NOT NULL REFERENCES seller_profiles(id) ON DELETE RESTRICT,
    amount                  BIGINT NOT NULL CHECK (amount > 0),
    transfer_fee            BIGINT NOT NULL DEFAULT 0,
    net_amount              BIGINT NOT NULL CHECK (net_amount > 0),
    bank_code               VARCHAR(32) NOT NULL,
    bank_account_number_enc TEXT NOT NULL,
    bank_account_holder     VARCHAR(150) NOT NULL,
    provider_disbursement_id VARCHAR(120),
    status                  VARCHAR(20) NOT NULL DEFAULT 'PENDING',
                            -- PENDING | PROCESSING | SUCCEEDED | FAILED | REJECTED
    failure_reason          TEXT,
    processed_at            TIMESTAMPTZ,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

#### Skenario A — Transaksi 3P Normal (Harga Rp 5.000.000 · Komisi 2% = Rp 100.000)

| Kejadian | Account | Direction | Nominal |
| :--- | :--- | :---: | ---: |
| 1. Pembeli bayar lunas (Xendit webhook) | `SYSTEM_PG_CLEARING` | DEBIT | Rp 5.000.000 |
| | `SELLER_ESCROW` | CREDIT | Rp 5.000.000 |
| 2. Pesanan diterima / otomatis H+2 | `SELLER_ESCROW` | DEBIT | Rp 5.000.000 |
| | `PLATFORM_REVENUE_FEE` | CREDIT | Rp 100.000 |
| | `SELLER_AVAILABLE` | CREDIT | Rp 4.900.000 |
| 3. Seller tarik saldo (Payout Xendit) | `SELLER_AVAILABLE` | DEBIT | Rp 4.900.000 |
| | `SELLER_PENDING_PAYOUT` | CREDIT | Rp 4.900.000 |
| 4. Webhook disbursement sukses | `SELLER_PENDING_PAYOUT` | DEBIT | Rp 4.900.000 |
| | `SYSTEM_PG_CLEARING` | CREDIT | Rp 4.900.000 |

#### Skenario B — Biaya Payment Gateway (MDR Xendit) & Transfer Bank

Contoh: MDR VA Xendit Rp 4.440 (termasuk PPN) & biaya transfer disbursement Rp 2.500 (ditanggung platform):

| Kejadian | Account | Direction | Nominal |
| :--- | :--- | :---: | ---: |
| 1. Potongan MDR dari Xendit settlement | `PLATFORM_PG_EXPENSE` | DEBIT | Rp 4.440 |
| | `SYSTEM_PG_CLEARING` | CREDIT | Rp 4.440 |
| 2. Potongan biaya disbursement bank | `PLATFORM_BANK_FEE_EXPENSE` | DEBIT | Rp 2.500 |
| | `SYSTEM_PG_CLEARING` | CREDIT | Rp 2.500 |

*(Jika biaya transfer dibebankan ke seller via `payout_requests.transfer_fee`, pisahkan debit `SELLER_AVAILABLE` untuk `net_amount` + `transfer_fee`, dan kredit `PLATFORM_REVENUE_FEE` / `SYSTEM_PG_CLEARING` sebesar `transfer_fee`.)*

#### Skenario C — Mediasi Dispute: Partial Refund

Contoh: Order 3P Rp 5.000.000 diputuskan mediator: **Refund ke pembeli Rp 1.500.000**, sisanya **Rp 3.500.000 diteruskan ke seller** dengan komisi proporsional 2% (Rp 70.000):

| Kejadian | Account | Direction | Nominal |
| :--- | :--- | :---: | ---: |
| Resolusi `PARTIAL_REFUND` | `SELLER_ESCROW` | DEBIT | Rp 5.000.000 |
| | `SYSTEM_REFUND_CLEARING` | CREDIT | Rp 1.500.000 |
| | `PLATFORM_REVENUE_FEE` | CREDIT | Rp 70.000 |
| | `SELLER_AVAILABLE` | CREDIT | Rp 3.430.000 |

*(Catatan: Ongkos kirim yang sudah hangus karena kurir telah mengantar tetap dicatat terpisah bila tidak termasuk objek refund.)*

---

### 2.6 P2P Chat, Make Offer, O2O Branch QC & 3-Way Dispute

```sql
CREATE TABLE chat_rooms (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    room_type           VARCHAR(24) NOT NULL, -- OFFICIAL_CS | MARKETPLACE_P2P | DISPUTE_ROOM
    buyer_user_id       UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    seller_profile_id   UUID REFERENCES seller_profiles(id) ON DELETE RESTRICT,
    listing_id          UUID REFERENCES listings(id) ON DELETE SET NULL,
    seller_order_id     UUID REFERENCES seller_orders(id) ON DELETE SET NULL,
    mediator_user_id    UUID REFERENCES users(id) ON DELETE SET NULL, -- terisi untuk DISPUTE_ROOM
    last_message_at     TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_chat_rooms_buyer ON chat_rooms (buyer_user_id, last_message_at DESC);
CREATE INDEX idx_chat_rooms_seller ON chat_rooms (seller_profile_id, last_message_at DESC);

CREATE TABLE chat_messages (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    chat_room_id    UUID NOT NULL REFERENCES chat_rooms(id) ON DELETE CASCADE,
    sender_user_id  UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    message_type    VARCHAR(20) NOT NULL DEFAULT 'TEXT',
                    -- TEXT | IMAGE | OFFER_CARD | SYSTEM_EVENT | BRANCH_QC_INVITE
    body            TEXT,
    payload_json    JSONB NOT NULL DEFAULT '{}'::jsonb,
    is_flagged      BOOLEAN NOT NULL DEFAULT FALSE, -- deteksi link/no HP scam otomatis
    read_at         TIMESTAMPTZ,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_chat_messages_room ON chat_messages (chat_room_id, created_at DESC);

CREATE TABLE listing_offers (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    chat_room_id        UUID NOT NULL REFERENCES chat_rooms(id) ON DELETE CASCADE,
    listing_id          UUID NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
    buyer_user_id       UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    offered_price       BIGINT NOT NULL CHECK (offered_price > 0),
    counter_price       BIGINT,
    status              VARCHAR(20) NOT NULL DEFAULT 'PENDING',
                        -- PENDING | COUNTERED | ACCEPTED | REJECTED | EXPIRED | USED_IN_ORDER
    expires_at          TIMESTAMPTZ NOT NULL,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE o2o_branch_inspections (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    booking_code        VARCHAR(24) NOT NULL UNIQUE,
    listing_id          UUID NOT NULL REFERENCES listings(id) ON DELETE RESTRICT,
    seller_order_id     UUID REFERENCES seller_orders(id) ON DELETE SET NULL,
    branch_code         VARCHAR(32) NOT NULL, -- referensi Branch/Warehouse di ZEDPOS (contoh: WH-12)
    scheduled_at        TIMESTAMPTZ NOT NULL,
    service_fee         BIGINT NOT NULL DEFAULT 50000,
    fee_status          VARCHAR(16) NOT NULL DEFAULT 'UNPAID', -- UNPAID | PAID
    zedpos_inspection_id VARCHAR(64),
    passed_count        SMALLINT,
    total_items         SMALLINT,
    verdict             VARCHAR(20) NOT NULL DEFAULT 'SCHEDULED',
                        -- SCHEDULED | CHECKED_IN | PASSED | PASSED_WITH_NOTES | FAILED | CANCELLED
    report_snapshot     JSONB,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE order_disputes (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_order_id         UUID NOT NULL UNIQUE REFERENCES seller_orders(id) ON DELETE RESTRICT,
    chat_room_id            UUID REFERENCES chat_rooms(id) ON DELETE SET NULL,
    opened_by_user_id       UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    reason_code             VARCHAR(40) NOT NULL, -- ITEM_MISMATCH | IMEI_BLOCKED | DAMAGED | NOT_RECEIVED
    description             TEXT NOT NULL,
    unboxing_video_key      TEXT, -- wajib untuk klaim barang rusak/tidak sesuai (bucket private)
    evidence_object_keys    JSONB NOT NULL DEFAULT '[]'::jsonb,
    status                  VARCHAR(24) NOT NULL DEFAULT 'OPEN',
                            -- OPEN | UNDER_REVIEW | RESOLVED_REFUND | RESOLVED_RELEASE | PARTIAL_REFUND
    resolution_notes        TEXT,
    refund_amount           BIGINT NOT NULL DEFAULT 0,
    resolved_by_user_id     UUID REFERENCES users(id) ON DELETE SET NULL,
    resolved_at             TIMESTAMPTZ,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

---

### 2.7 Dynamic Policy Engine, SDUI, Moderation & UGC

```sql
-- Aturan bisnis dinamis per kategori & tier seller (tanpa hardcode di aplikasi)
CREATE TABLE marketplace_policies (
    id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    seller_tier             VARCHAR(28) NOT NULL, -- OFFICIAL_1P | VERIFIED_MERCHANT_3P | INDIVIDUAL_C2C | INDIVIDUAL_C2C_KYC
    category_id             UUID REFERENCES categories(id) ON DELETE CASCADE, -- NULL = global default
    commission_pct          NUMERIC(5, 2) NOT NULL DEFAULT 0.00,
    commission_cap_amount   BIGINT,                -- contoh: maks Rp 150.000 untuk kategori HP
    buyer_service_fee       BIGINT NOT NULL DEFAULT 0,
    escrow_hold_hours       INTEGER NOT NULL DEFAULT 48,
    max_active_listings     INTEGER,               -- NULL = unlimited
    allowed_payment_methods JSONB NOT NULL DEFAULT '["VA","QRIS"]'::jsonb,
    allowed_listing_modes   JSONB NOT NULL DEFAULT '["CLASSIFIED_NEGO"]'::jsonb,
    require_pre_ship_imei   BOOLEAN NOT NULL DEFAULT FALSE,
    is_active               BOOLEAN NOT NULL DEFAULT TRUE,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Server-Driven UI Beranda Mobile App
CREATE TABLE sdui_layouts (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    screen_key      VARCHAR(40) NOT NULL, -- 'home', 'marketplace', 'classifieds'
    city_code       VARCHAR(32),          -- NULL = nasional/default
    version         INTEGER NOT NULL DEFAULT 1,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    published_at    TIMESTAMPTZ,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE sdui_blocks (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    layout_id       UUID NOT NULL REFERENCES sdui_layouts(id) ON DELETE CASCADE,
    block_type      VARCHAR(40) NOT NULL,
                    -- HERO_CAROUSEL | QUICK_MENU_GRID | FLASH_SALE | NEARBY_CLASSIFIEDS
                    -- | VERIFIED_VENDORS | QC_SECOND_SHOWCASE | BANNER_PROMO
    title           VARCHAR(120),
    config_json     JSONB NOT NULL DEFAULT '{}'::jsonb,
    sort_order      INTEGER NOT NULL DEFAULT 0,
    starts_at       TIMESTAMPTZ,
    ends_at         TIMESTAMPTZ,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE
);

-- Kepatuhan wajib UGC Apple App Store & Google Play Store
CREATE TABLE ugc_reports (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    reporter_user_id    UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    target_type         VARCHAR(24) NOT NULL, -- LISTING | SELLER | CHAT_MESSAGE
    target_id           UUID NOT NULL,
    reason_code         VARCHAR(40) NOT NULL, -- SCAM | DUPLICATE | ILLEGAL | COUNTERFEIT | HARASSMENT
    notes               TEXT,
    status              VARCHAR(20) NOT NULL DEFAULT 'OPEN', -- OPEN | ACTIONED | DISMISSED
    reviewed_by_user_id UUID REFERENCES users(id) ON DELETE SET NULL,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE user_blocks (
    blocker_user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    blocked_user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (blocker_user_id, blocked_user_id)
);
```

---

## 3. Contoh Payload JSON Standar

### 3.1 Schema Atribut Dinamis (`category_attribute_schemas`) & Nilai (`listings.attributes`)

**Response `GET /api/v1/categories/smartphone/schema`:**
```json
{
  "category": { "slug": "smartphone", "name": "Smartphone", "requires_imei": true },
  "schema_version": 2,
  "fields": [
    {
      "key": "ram_gb",
      "label": "RAM",
      "input_type": "select",
      "unit": "GB",
      "options": [4, 6, 8, 12, 16],
      "is_required": true,
      "is_filterable": true
    },
    {
      "key": "storage_gb",
      "label": "Memori Internal",
      "input_type": "select",
      "unit": "GB",
      "options": [64, 128, 256, 512, 1024],
      "is_required": true,
      "is_filterable": true
    },
    {
      "key": "battery_health",
      "label": "Battery Health",
      "input_type": "number",
      "unit": "%",
      "validation_rules": { "min": 50, "max": 100 },
      "is_required": false,
      "is_filterable": true
    },
    {
      "key": "imei_status",
      "label": "Status Sinyal IMEI",
      "input_type": "select",
      "options": [
        { "value": "RESMI_ID", "label": "Resmi Indonesia (iBox/SEIN/dll)" },
        { "value": "BEACUKAI", "label": "Terdaftar Bea Cukai" },
        { "value": "WIFI_ONLY", "label": "WiFi Only / Sinyal Off" }
      ],
      "is_required": true,
      "is_filterable": true
    },
    {
      "key": "completeness",
      "label": "Kelengkapan",
      "input_type": "multi_select",
      "options": ["BOX", "CHARGER_ORI", "CABLE", "NOTA_BELI"],
      "is_required": true,
      "is_filterable": false
    }
  ]
}
```

**Tersimpan di `listings.attributes` (JSONB):**
```json
{
  "ram_gb": 8,
  "storage_gb": 256,
  "battery_health": 92,
  "imei_status": "RESMI_ID",
  "completeness": ["BOX", "CABLE", "NOTA_BELI"],
  "warranty_active_until": "2027-04-12"
}
```

### 3.2 Server-Driven UI (`GET /api/v1/sdui/home?city=BJM`)

```json
{
  "screen": "home",
  "layout_version": 7,
  "ttl_seconds": 300,
  "blocks": [
    {
      "id": "blk-01",
      "type": "HERO_CAROUSEL",
      "config": { "endpoint": "/api/v1/banners?placement=HOME_HERO", "auto_play_ms": 4000 }
    },
    {
      "id": "blk-02",
      "type": "QUICK_MENU_GRID",
      "config": {
        "items": [
          { "label": "Official Baru", "route": "Catalog", "params": { "channel": "OFFICIAL_1P", "condition": "NEW" } },
          { "label": "Second Lulus QC", "route": "Catalog", "params": { "qc_verified": true } },
          { "label": "Iklan Sekitarmu", "route": "Classifieds", "params": { "sort": "nearest" } },
          { "label": "Mitra Toko", "route": "Vendors", "params": { "tier": "VERIFIED_MERCHANT_3P" } },
          { "label": "Tukar Tambah", "route": "InstantBuyback", "params": {} }
        ]
      }
    },
    {
      "id": "blk-03",
      "type": "NEARBY_CLASSIFIEDS",
      "title": "Iklan HP Terdekat di Banjarmasin",
      "config": { "radius_km": 15, "limit": 10, "endpoint": "/api/v1/search/listings?channel=CLASSIFIED_C2C" }
    },
    {
      "id": "blk-04",
      "type": "QC_SECOND_SHOWCASE",
      "title": "Dijamin Lulus QC 22 Titik",
      "config": { "endpoint": "/api/v1/search/listings?qc_verified=true&limit=10" }
    }
  ]
}
```

---

## 4. Kontrak Integrasi `ZEDPOS` ↔ `Tokopon Core` (Bridge API)

### 4.1 Autentikasi HMAC-SHA256, Header & Kode Error

Setiap request antar-server (`ZEDPOS` ↔ `Tokopon Core`) wajib menyertakan:
- `X-Tokopon-Key-Id`: identitas secret (mendukung rotasi `primary` + `secondary` tanpa downtime).
- `X-Tokopon-Timestamp`: Unix epoch detik (ditolak jika selisih `> 300` detik — anti *replay attack*).
- `X-Tokopon-Idempotency-Key`: UUID unik per mutasi (`POST/PUT/PATCH/DELETE`, maks 120 karakter).
- `X-Tokopon-Signature`:
  ```text
  hex(hmac_sha256(secret, timestamp + "." + UPPER(method) + "." + path_with_query + "." + raw_body))
  ```

| HTTP Status | Kode Error | Arti |
| :---: | :--- | :--- |
| `401` | `BRIDGE_TIMESTAMP_EXPIRED` / `BRIDGE_UNKNOWN_KEY_ID` / `BRIDGE_SIGNATURE_MISSING` / `BRIDGE_INVALID_SIGNATURE` | Autentikasi HMAC gagal / replay ditolak |
| `404` | `BRIDGE_ORDER_NOT_FOUND` | Pesanan 1P bridge tidak ditemukan |
| `409` | `BRIDGE_FEE_SUMMARY_DATE_CONFLICT` | Tanggal rekap fee sudah tercatat dengan `idempotency_key` berbeda (mencegah *silent ignore* saat revisi) |
| `422` | `BRIDGE_IDEMPOTENCY_REQUIRED` / `BRIDGE_AMOUNT_MISMATCH` / `BRIDGE_PICKUP_WAREHOUSE_INVALID` / `BRIDGE_DELIVERY_WAREHOUSE_MISSING` / `BRIDGE_ORDER_REJECTED` | Validasi bisnis/stok/aritmetika gagal |
| `503` | `BRIDGE_DISABLED` / `BRIDGE_UNCONFIGURED` | Bridge dimatikan atau secret belum dikonfigurasi (*fail-closed*) |

### 4.2 Daftar Lengkap Endpoint & Webhook

**Inbound (`Tokopon Core` → `ZEDPOS` · Throttle `240/menit` · Middleware `tokopon.bridge`):**

| Method & Path | Sumber di `ZEDPOS` | Tujuan | Status |
| :--- | :--- | :--- | :---: |
| `GET /api/v1/bridge/health` | `BusinessUnit` + `OnlineStockService` | Healthcheck & daftar Business Unit aktif | ✅ Sprint 1 |
| `GET /api/v1/bridge/branches` | `BusinessUnit` + `Warehouse` | Daftar cabang/gudang online untuk Pick-Up & O2O QC | ✅ Sprint 1 |
| `GET /api/v1/bridge/catalog/products?updated_since=...&in_stock_only=...` | `ProductAccurate` + ATP Online | Sync katalog barang baru 1P, harga, foto, & stok ATP (filter SQL `in_stock_only` akurat) | ✅ Sprint 1 |
| `GET /api/v1/bridge/catalog/second-units?updated_since=...` | `ProductSerialNumber` + `DeviceInspection` | Sync unit second per-IMEI + Digital Device Passport 22 titik (`imei_hash` + `imei_last4` saja) | ✅ Sprint 1 |
| `GET /api/v1/bridge/buyback/reference-models` | `ProductAccurate` + `BuybackDevice` + `BuybackTier` | Sync rentang harga wajar C2C & tombol *"Jual Instan"* | ✅ Sprint 1 |
| `POST /api/v1/bridge/orders/1p` | `MarketplaceBridgeOrderController` | Push pesanan `OFFICIAL_1P` **lunas** secara idempotent, lock stok/SN atomik (termasuk multi-qty second), masuk antrian `MOBILE_APP`, auto-SO Accurate | ✅ Sprint 1 |
| `GET /api/v1/bridge/orders/1p/{identifier}` | `TokoponBridgeOrderLink` | Cek status fulfillment, nomor SO Accurate, resi, & SN (`serial_numbers` hanya terbuka saat `COMPLETED`) | ✅ Sprint 1 |
| `POST /api/v1/bridge/finance/daily-fee-summary` | `tokopon_bridge_fee_summaries` | Rekap harian pendapatan komisi 3P, biaya layanan, ad boost, & jasa QC O2O (**terpisah** dari tabel `orders`; `409` jika tanggal bentrok beda key) | ✅ Sprint 1 |
| `POST /api/v1/bridge/inspections/bookings` | Antrian `DeviceInspection` cabang | Terima booking janjian **O2O Branch QC** dari Tokopon Core agar langsung masuk daftar kerja teknisi cabang | 🔜 Sprint 3 |

**Outbound Webhook (`ZEDPOS` → `Tokopon Core` · Async Queue `SendTokoponBridgeWebhookJob`, `5x retry` backoff `[10,30,60,180,300]` dtk):**

| Target Path di `Tokopon Core` | Pemicu di `ZEDPOS` | Payload Utama | Status |
| :--- | :--- | :--- | :---: |
| `POST /webhooks/zedpos/inventory` (`inventory.delta`) | `WarehouseStockObserver` (`saved`/`deleted` `ProductAccurate`) | Delta stok per gudang (`external_product_id`, `branch_code`, `stock`, `deleted`) | ✅ Sprint 1 |
| `POST /webhooks/zedpos/inventory` (`order.1p.fulfilled`) | `MobileOrderService::fulfillOrder()` | Status order, resi pengiriman, `accurate_so_number`, `imei_hashes`, `serial_numbers` (hanya saat `COMPLETED`) | ✅ Sprint 1 |
| `POST /webhooks/zedpos/inspection-completed` (`inspection.completed`) | `DeviceInspectionObserver` (`saved` dengan IMEI terisi) | `zedpos_inspection_id`, `imei_hash`, `imei_last4`, skor lulus/gagal, catatan inspektor | ✅ Sprint 1 |

### 4.3 Sequence Diagram Alur Order 1P & O2O Branch QC

```mermaid
sequenceDiagram
    actor Buyer as Pembeli (tokopon-mobile)
    participant Core as tokopon-core
    participant Q as Horizon Queue
    participant ZP as ZEDPOS (Bridge API)
    participant Tech as Admin Gudang / Teknisi
    participant AC as Accurate ERP

    Note over Buyer,AC: Alur 1 — Pesanan 1P Lunas & Fulfillment Async
    Buyer->>Core: Checkout & Bayar Lunas (Xendit)
    Core->>ZP: POST /api/v1/bridge/orders/1p (HMAC + Idempotency-Key)
    ZP->>ZP: Lock stok / SN atomik + simpan TokoponBridgeOrderLink
    ZP-->>AC: SyncSalesOrderToAccurateJob (Sales Order)
    ZP-->>Core: 201 Created (zedpos_order_number, masked IMEI)
    Tech->>ZP: Proses Fulfill + Input Resi & SN Aktual
    ZP-->>AC: SyncOrderToAccurateJob (SI + SR)
    ZP->>Q: Dispatch SendTokoponBridgeWebhookJob (5x backoff)
    Q->>Core: POST /webhooks/zedpos/inventory (order.1p.fulfilled)

    Note over Buyer,AC: Alur 2 — O2O Branch QC 22 Titik (Sprint 3)
    Buyer->>Core: Booking Janjian QC di Cabang
    Core->>ZP: POST /api/v1/bridge/inspections/bookings
    Tech->>ZP: Input Hasil DeviceInspection 22 Titik
    ZP->>Q: Dispatch SendTokoponBridgeWebhookJob
    Q->>Core: POST /webhooks/zedpos/inspection-completed
    Core->>Core: Aktifkan badge qc_verified pada listing C2C
```

### 4.4 Contoh Payload `POST /api/v1/bridge/orders/1p`

```json
{
  "idempotency_key": "tp-order-9b2d3c44",
  "seller_order_id": "9b2d3c44-84b7-4e11-a210-1a2b3c4d5e6f",
  "order_number": "TP-1P-20261228-0001",
  "business_unit_ref": "BU-1",
  "fulfillment_type": "DELIVERY",
  "pickup_warehouse_id": null,
  "pickup_branch_code": null,
  "customer": {
    "name": "Ahmad",
    "phone": "0812xxxx",
    "email": "ahmad@example.com"
  },
  "shipping_address": {
    "address": "Jl. A. Yani Km 33",
    "city": "Banjarbaru",
    "postal_code": "70714"
  },
  "paid_at": "2026-12-28T09:15:00+08:00",
  "payment_ref": "xnd_inv_123456",
  "items": [
    {
      "external_product_id": "1042",
      "external_unit_id": null,
      "qty": 1,
      "unit_price": 11999000,
      "discount": 0
    }
  ],
  "shipping_cost": 35000,
  "seller_discount": 0,
  "grand_total": 12034000,
  "notes": "Packing kayu tambahan"
}
```

> **Catatan `POST /api/v1/bridge/finance/daily-fee-summary`:** Gunakan `idempotency_key` yang sama saat *retry* jaringan (balasan `200 idempotent_replay: true`). Jika mengirim revisi untuk tanggal yang sama dengan `idempotency_key` berbeda, server akan menolak dengan **`409 BRIDGE_FEE_SUMMARY_DATE_CONFLICT`** agar tidak terjadi *silent ignore*.

### 4.5 Checklist Konfigurasi `.env` Bridge

Di server `tokopon-zed-offline`:
```env
TOKOPON_BRIDGE_ENABLED=true
TOKOPON_BRIDGE_KEY_ID=zedpos-primary
TOKOPON_BRIDGE_SECRET=isi-random-64-hex
TOKOPON_BRIDGE_SECONDARY_KEY_ID=
TOKOPON_BRIDGE_SECONDARY_SECRET=
TOKOPON_BRIDGE_IMEI_PEPPER=isi-random-pepper-berbeda-dari-secret
TOKOPON_BRIDGE_TIMESTAMP_TOLERANCE=300
TOKOPON_CORE_WEBHOOK_URL=https://api.tokopon.id
TOKOPON_BRIDGE_WEBHOOK_TIMEOUT=15
```

> Pastikan **queue worker** di `tokopon-zed-offline` aktif agar `SendTokoponBridgeWebhookJob`, `SyncSalesOrderToAccurateJob`, dan `SyncOrderToAccurateJob` langsung diproses.

---

## 5. Desain Index Meilisearch (`listings_index`)

Sinkronisasi ke Meilisearch dijalankan secara *async* via Redis Queue setiap kali listing diaktifkan, diubah harga/stok, di-*boost*, terjual, atau kedaluwarsa.

```json
{
  "primaryKey": "id",
  "searchableAttributes": [
    "title",
    "brand",
    "model_name",
    "category_name",
    "city_name",
    "district_name",
    "description"
  ],
  "filterableAttributes": [
    "source_channel",
    "listing_mode",
    "category_slug",
    "condition",
    "qc_verified",
    "is_negotiable",
    "price",
    "city_code",
    "seller_tier",
    "seller_profile_id",
    "attributes.ram_gb",
    "attributes.storage_gb",
    "attributes.battery_health",
    "attributes.imei_status",
    "_geo"
  ],
  "sortableAttributes": [
    "boost_rank",
    "created_at_ts",
    "price",
    "view_count",
    "_geo"
  ],
  "rankingRules": [
    "words",
    "typo",
    "proximity",
    "attribute",
    "sort",
    "exactness"
  ]
}
```

> **Catatan Geo-Search ala OLX:** Simpan field `_geo: { "lat": -3.442, "lng": 114.832 }` pada dokumen Meilisearch untuk pencarian radius instan (`_geoRadius(-3.442, 114.832, 15000)` = radius 15 km).

---

## 6. Checklist Keamanan, Anti-Fraud & Kepatuhan Regulasi

- [ ] **Kepatuhan Dana Titipan (BI / PJP):** Gunakan **Xendit XenPlatform (Split Payments)** & Disbursement resmi untuk dana 3P/C2C; jangan mengendapkan dana publik dalam jumlah besar di rekening giro operasional biasa.
- [ ] **Apple App Store & Google Play Store UGC:**
  - Wajib persetujuan EULA/Terms UGC (`users.eula_ugc_accepted_at`) sebelum posting iklan pertama.
  - Tombol **Laporkan Iklan** & **Blokir Pengguna** aktif di setiap halaman listing/chat (konten user yang diblokir langsung disembunyikan).
  - Antrian moderasi aktif + filter otomatis kata kunci penipuan/terlarang.
- [ ] **Anti-Fraud Gadget & Gestun:**
  - Simpan hanya `imei_hash` + `imei_last4` di layer publik; foto layar `*#06#` selalu masuk `tokopon-private-kyc`.
  - Nonaktifkan metode bayar Kartu Kredit & Paylater untuk tier `INDIVIDUAL_C2C` / `INDIVIDUAL_C2C_KYC`.
  - Deteksi kesamaan `device_fingerprint`, IP, dan `nik_hash` antara buyer dan seller.
  - Wajibkan **video unboxing tanpa jeda** untuk membuka `order_disputes` kerusakan/ketidaksesuaian barang.
- [ ] **Pemisahan Akuntansi ERP:** Pesanan 3P/C2C **tidak pernah** dikirim sebagai Sales Order/Invoice penuh ke Accurate — hanya rekap pendapatan komisi, biaya layanan, jasa QC O2O, dan pembelian paket *boost* iklan.

---

## 7. Roadmap Sprint 1–4 & Strategi Eksekusi

| Sprint | Status | Target | Output Konkret |
| :--- | :---: | :--- | :--- |
| **Sprint 1** *(`tokopon-zed-offline`)* | ✅ **Selesai** | `BridgeApi` 1P & Hardening | 8 endpoint `/api/v1/bridge/*` ber-HMAC, rotasi key, masking IMEI, lock stok/SN atomik (termasuk multi-qty second), paginasi SQL `in_stock_only`, `SendTokoponBridgeWebhookJob` (5x backoff), trigger observer stok & QC, dan rekap fee harian (`409` conflict guard). |
| **Sprint 2** *(`tokopon-core`)* | 🔜 **Berikutnya** | Bootstrap Ekosistem Baru + Legal Track | `docker-compose.yml` dengan `mem_limit` (Postgres PostGIS + Redis + Meilisearch), migrasi seluruh DDL Bagian 2, Auth OTP/Google/Apple, SDUI + Policy Engine. **Paralel:** mulai pengajuan **KYB Xendit XenPlatform** (lead time 2–6 minggu) sejak minggu pertama! |
| **Sprint 3** *(App v1: 1P + C2C OLX)* | ⏳ Terencana | Akuisisi Trafik & Supply | Fokus `tokopon-core` + `tokopon-mobile` (storefront web tetap pakai `syihabstore-web`). Tarik katalog 1P via Bridge, posting iklan C2C dinamis `JSONB`, Meilisearch Geo, Chat P2P + Offer Card, endpoint `POST /api/v1/bridge/inspections/bookings` untuk O2O Branch QC, & Moderasi UGC. |
| **Sprint 4** *(3P Vendor + Escrow + Monetisasi)* | ⏳ Terencana | Skala Marketplace Penuh | Web Seller Center, Multi-Seller Split Checkout, Biteship multi-asal, Xendit Split/Escrow + Immutable Double-Entry Ledger (termasuk MDR & Partial Refund), 3-Way Dispute, Paket Sundul Iklan, dan evaluasi pisah server DB/Meilisearch. |

---

## 8. Catatan Perubahan (Changelog)

- **v1.1 (2026-12-28):**
  - Menambahkan **Ringkasan Eksekutif**, **Daftar Isi**, diagram **Mermaid** (`flowchart`, `erDiagram`, `sequenceDiagram`), tabel **Budget RAM Docker Compose**, dan **Checklist `.env` Bridge**.
  - Menyelaraskan Bagian 4 dengan implementasi aktual Sprint 1 (`GET /health`, `GET /branches`, `GET /orders/1p/{identifier}`, `pickup_warehouse_id`/`pickup_branch_code`/`seller_discount`, `409 BRIDGE_FEE_SUMMARY_DATE_CONFLICT`, dan pengiriman webhook async `SendTokoponBridgeWebhookJob`).
  - Menambahkan kontrak rencana **`POST /api/v1/bridge/inspections/bookings`** untuk booking antrian O2O Branch QC (Sprint 3).
  - Melengkapi Bagian 2.5 dengan contoh jurnal **MDR Payment Gateway / Biaya Transfer Bank** serta **Partial Refund Dispute**, dan menambahkan invarian `SUM(DEBIT) == SUM(CREDIT)`.
  - Memperbarui Roadmap Sprint 1–4 dengan status **Sprint 1 Selesai**, paralel track **KYB Xendit XenPlatform (2–6 minggu)**, dan strategi fokus repo Fase 1.
- **v1.0:** Draft awal arsitektur dan ERD *Tokopon Super-Commerce Ecosystem*.
