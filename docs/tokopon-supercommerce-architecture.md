# Blueprint Arsitektur & ERD: Tokopon Super-Commerce Ecosystem

**Versi:** 1.0  
**Status:** Draft Siap Review (Referensi Baku Sprint 1–4)  
**Model:** *Decoupled Dual-Core Ecosystem* (`Tokopon Core` + `ZEDPOS 1P Bridge`)  
**Cakupan:** 1P Official Store (Syihab & GSK), 3P Multi-Vendor, dan C2C Classifieds (ala OLX)

---

## 1. Arsitektur Ekosistem & Pemisahan Domain

### 1.1 Peta Repository (4 Repo Terpisah & Fokus)

| Repository | Stack Utama | Peran & Tanggung Jawab | Database / State |
| :--- | :--- | :--- | :--- |
| `tokopon-zed-offline` *(eksisting)* | Laravel + Livewire + MySQL (`zedpos`) | **ERP & Retail Core:** POS Kasir cabang, Gudang, Stock Opname, Inbound PO, QC teknisi 22 titik (`DeviceInspection`), Buyback/Trade-In cabang, Laporan Keuangan, dan Accurate Sync. Bertindak sebagai **Official Anchor Merchant #1 (`OFFICIAL_1P`)**. | MySQL 8 (`zedpos`) |
| `tokopon-core` *(baru)* | Laravel 12 + Octane (FrankenPHP) + Modular Monolith | **Marketplace Core API, Seller Center & Admin Control Tower:** Auth publik, e-KYC, Katalog dinamis `JSONB`, Listing 1P/3P/C2C, Multi-seller Split Checkout, Escrow Double-Entry Ledger, Chat P2P + Tawar Harga, Dispute, SDUI, Moderasi UGC, dan Bridge Connector ke `ZEDPOS`. | PostgreSQL 16 + PostGIS, Redis 7, Meilisearch |
| `tokopon-mobile` *(baru)* | React Native (Expo Managed + EAS Update) | **Unified Mobile App (Buyer + C2C Seller):** Belanja Official/Vendor, posting iklan bekas 30 detik, Chat P2P + Offer Card, lokasi terdekat, Janjian QC di cabang, dan Server-Driven UI Beranda. | SecureStore + Query Cache |
| `tokopon-web` *(baru)* | Next.js (App Router / SSR) | **Web Storefront & SEO Engine:** Halaman produk, listing bekas & toko vendor yang terindeks Google untuk akuisisi trafik organik gratis ke Mobile App. | SSR/ISR Cache |

### 1.2 Topologi Infrastruktur `Tokopon Core`

```text
 [tokopon-mobile (Expo)]    [tokopon-web (Next.js)]    [Seller Center & Control Tower]
            \                         |                             /
             +------------------------+----------------------------+
                                      | HTTPS / REST + WSS
                                      v
                 +-----------------------------------------+
                 |   tokopon-core (Laravel 12 + Octane)    |
                 |   FrankenPHP + Horizon Queue Workers    |
                 +----+---------------+---------------+----+
                      |               |               |
         +------------+       +-------+-------+       +--------------------+
         v                    v               v                            v
 +---------------+   +----------------+  +-------------+   +-----------------------------+
 | PostgreSQL 16 |   | Meilisearch    |  | Redis 7     |   | Cloudflare R2 (2 Buckets)   |
 | + PostGIS     |   | (Typo + _geo   |  | (Cache/Lock |   | - tokopon-public-media      |
 | (JSONB/Ledger)|   |  Search <15ms) |  |  /Queues)   |   | - tokopon-private-kyc       |
 +---------------+   +----------------+  +-------------+   +-----------------------------+
                      |
                      | Reverb / Go WS Gateway (opsional saat skala besar)
                      v
         +----------------------------------------+
         | Signed Async Bridge API (HMAC-SHA256)  |
         +----------------------------------------+
                      |
                      v
         +----------------------------------------+
         | tokopon-zed-offline (ZEDPOS + Accurate)|
         +----------------------------------------+
```

**Spesifikasi Awal VPS `tokopon-core`:**
- 1 VPS terpisah dari `zedpos`: minimal **4 vCPU / 8 GB RAM / 80 GB NVMe**.
- Dijalankan dengan Docker Compose (`app`, `horizon`, `scheduler`, `reverb`, `postgres-postgis`, `redis`, `meilisearch`).
- **Cloudflare R2:**
  - `tokopon-public-media`: foto produk, iklan C2C, banner (format WebP terkompresi via proxy/CDN).
  - `tokopon-private-kyc`: foto KTP, selfie KYC, NPWP/NIB, bukti video unboxing dispute (**wajib private**, akses hanya lewat *signed URL* sementara untuk Admin KYC/Mediator).

### 1.3 Struktur Folder Modular (`tokopon-core`)

Pendekatan **Modular Monolith** menjaga kecepatan *development* sekaligus batas domain tetap bersih sehingga mudah dipecah di masa depan jika skala melonjak:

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

## 2. Skema Database PostgreSQL 16 + PostGIS (DDL & ERD)

> **Konvensi Global:**
> - Primary Key memakai `UUID` (`gen_random_uuid()`) agar aman dari enumerasi ID publik/IDOR.
> - Nominal uang disimpan sebagai `BIGINT` (Rupiah utuh tanpa desimal *floating-point*).
> - Ekstensi wajib di awal migrasi: `pgcrypto` dan `postgis`.

```sql
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS postgis;
```

### 2.0 Diagram Relasi Domain (Ringkasan ERD)

```text
users 1---0..1 seller_profiles 1---* seller_kyc_verifications
                     |
                     +---1 seller_wallets 1---* ledger_entries *---1 ledger_transactions
                     +---* payout_requests
                     +---* listings *---1 categories 1---* category_attribute_schemas
                               |
                               +---* listing_variants
                               +---* listing_media
                               +---* listing_offers
                               +---0..1 o2o_branch_inspections
                               +---* chat_rooms 1---* chat_messages

checkout_sessions 1---* seller_orders 1---* seller_order_items
                              |
                              +---0..1 order_shipments
                              +---0..1 order_disputes
                              +---* stock_reservations
```

---

### 2.1 Domain Identity, Seller Tiers & Private KYC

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

### 2.2 Dynamic Category & `JSONB` Attribute Schema Engine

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

### 2.3 Unified Listings (1P Official, 3P Vendor & C2C OLX)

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

> **Aturan Keras Finance:** Saldo di `seller_wallets` **tidak pernah diubah manual** tanpa pasangan debit/kredit di `ledger_entries` dalam satu transaksi DB (`SELECT ... FOR UPDATE`).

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
    reference_type      VARCHAR(40) NOT NULL, -- CHECKOUT_SESSION | SELLER_ORDER | PAYOUT | AD_BOOST
    reference_id        UUID NOT NULL,
    tx_type             VARCHAR(40) NOT NULL,
                        -- ESCROW_HOLD | RELEASE_WITH_FEE | REFUND_BUYER | PAYOUT_LOCK | PAYOUT_SETTLED
    description         TEXT,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE ledger_entries (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    ledger_tx_id        UUID NOT NULL REFERENCES ledger_transactions(id) ON DELETE RESTRICT,
    account_type        VARCHAR(40) NOT NULL,
                        -- SYSTEM_PG_CLEARING | SELLER_ESCROW | SELLER_AVAILABLE
                        -- | SELLER_PENDING_PAYOUT | PLATFORM_REVENUE_FEE | SYSTEM_REFUND_CLEARING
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

#### Contoh Jurnal Double-Entry (Transaksi HP Vendor 3P Harga Rp 5.000.000, Komisi 2% = Rp 100.000)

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
    branch_code         VARCHAR(32) NOT NULL, -- referensi Branch di ZEDPOS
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

### 2.7 Dynamic Policy Engine, SDUI, Moderation & Monetization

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

### 4.1 Autentikasi & Keamanan Wajib
Setiap request antar-server (`ZEDPOS` ↔ `Tokopon Core`) wajib menyertakan:
- `X-Tokopon-Key-Id`: identitas secret (memudahkan rotasi key tanpa downtime).
- `X-Tokopon-Timestamp`: Unix epoch detik (tolak jika selisih `> 300` detik — anti *replay attack*).
- `X-Tokopon-Idempotency-Key`: UUID unik per mutasi order/jurnal (mencegah duplikasi order & saldo).
- `X-Tokopon-Signature`: `hex(hmac_sha256(secret, timestamp + "." + UPPER(method) + "." + path_with_query + "." + raw_body))`.

### 4.2 Daftar Endpoint Kontrak

| Arah | Method & Path | Sumber di `ZEDPOS` | Tujuan |
| :--- | :--- | :--- | :--- |
| `Tokopon → ZEDPOS` | `GET /api/v1/bridge/catalog/products?updated_since=...` | `ProductAccurate` + ATP Online | Sync katalog barang baru 1P, harga, foto WebP, dan stok ATP |
| `Tokopon → ZEDPOS` | `GET /api/v1/bridge/catalog/second-units?updated_since=...` | `ProductSerialNumber` + `DeviceInspection` | Sync unit second per-IMEI + Digital Device Passport 22 titik |
| `Tokopon → ZEDPOS` | `GET /api/v1/bridge/buyback/reference-models` | `BuybackDevice` + `BuybackTier` | Sync rentang harga wajar C2C & tombol *"Jual Instan"* |
| `Tokopon → ZEDPOS` | `POST /api/v1/bridge/orders/1p` | `MobileOrderService` | Push pesanan `OFFICIAL_1P` yang **sudah lunas** untuk fulfillment gudang & Accurate SO |
| `Tokopon → ZEDPOS` | `POST /api/v1/bridge/finance/daily-fee-summary` | Endpoint Accurate Jurnal Baru | Catat ringkasan harian **pendapatan komisi 3P, biaya layanan & paket sundul iklan** (bukan omzet pokok seller) |
| `ZEDPOS → Tokopon` | `POST /webhooks/zedpos/inventory` | Observer stok / harga | Push delta stok/harga real-time & update status resi pengiriman 1P |
| `ZEDPOS → Tokopon` | `POST /webhooks/zedpos/inspection-completed` | `DeviceInspection` | Push hasil cek QC cabang untuk mengaktifkan badge `qc_verified` pada listing C2C O2O |

**Contoh Payload `POST /api/v1/bridge/orders/1p`:**
```json
{
  "idempotency_key": "tp-order-9b2d3c44",
  "seller_order_id": "9b2d3c44-84b7-4e11-a210-1a2b3c4d5e6f",
  "order_number": "TP-1P-20261226-0001",
  "business_unit_ref": "BU-1",
  "fulfillment_type": "DELIVERY",
  "customer": { "name": "Ahmad", "phone": "0812xxxx", "email": "ahmad@example.com" },
  "shipping_address": { "address": "Jl. A. Yani Km 33", "city": "Banjarbaru", "postal_code": "70714" },
  "paid_at": "2026-12-26T09:15:00+08:00",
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
  "grand_total": 12034000
}
```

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
- [ ] **Pemisahan Akuntansi ERP:** Pesanan 3P/C2C **tidak pernah** dikirim sebagai Sales Order/Invoice penuh ke Accurate — hanya rekap pendapatan komisi, biaya layanan, dan pembelian paket *boost* iklan.

---

## 7. Urutan Eksekusi Sprint 1–4 (Transisi ke Opsi 2 & Opsi 3)

| Sprint | Target | Output Konkret |
| :--- | :--- | :--- |
| **Sprint 1** *(Opsi 2 — Repo `tokopon-zed-offline`)* | Bangun `BridgeApi` 1P | Endpoint `/api/v1/bridge/*` ber-HMAC untuk katalog, unit second + QC Passport, referensi `BuybackDevice`, dan penerima order 1P lunas. |
| **Sprint 2** *(Opsi 3 — Repo `tokopon-core`)* | Bootstrap Ekosistem Baru | `docker-compose.yml` (Postgres PostGIS + Redis + Meilisearch), migrasi seluruh DDL Bagian 2, Auth OTP/Google/Apple, dan SDUI + Policy Engine. |
| **Sprint 3** *(App v1: 1P + C2C OLX)* | Akuisisi Trafik & Supply | Tarik katalog 1P Syihab/GSK lewat Bridge, fitur posting iklan C2C dinamis `JSONB`, Meilisearch Geo, Chat P2P + Offer Card, O2O Janjian QC Cabang, & Moderasi UGC. |
| **Sprint 4** *(3P Vendor + Escrow + Monetisasi)* | Skala Marketplace Penuh | Web Seller Center, Multi-Seller Split Checkout, Biteship multi-asal, Xendit Split/Escrow + Immutable Ledger, 3-Way Dispute, dan Paket Sundul Iklan. |
