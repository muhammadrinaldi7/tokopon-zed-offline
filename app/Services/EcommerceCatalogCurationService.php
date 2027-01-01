<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class EcommerceCatalogCurationService
{
    public const VARIANT_TYPES = [
        ProductAccurate::class,
        'App\\Models\\ProductAccurate',
        'ProductAccurate',
    ];

    public const DEMO_NAME_KEYWORDS = ['LDU', 'LIVE DEMO', 'DEMO UNIT', 'DUMMY', 'DISPLAY UNIT'];

    public const DEMO_CATEGORY_KEYWORDS = ['LDU', 'DEMO', 'DUMMY'];

    public function __construct(
        protected SettingService $settingService,
        protected EcommerceCatalogExclusionService $exclusionService
    ) {}

    /**
     * Ambil daftar ID Business Unit aktif & tampil di mobile/web.
     * Jika $requestedBuIds diberikan, hasilnya diiriskan dengan BU yang tampil.
     *
     * @param  array<int>|null  $requestedBuIds
     * @return array<int, int>
     */
    public function getVisibleBusinessUnitIds(?array $requestedBuIds = null): array
    {
        $query = BusinessUnit::where('is_active', true);

        if (Schema::hasTable('business_units') && Schema::hasColumn('business_units', 'is_visible_mobile')) {
            $query->where('is_visible_mobile', true);
        }

        $visibleIds = $query->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (!empty($requestedBuIds)) {
            $normalized = array_values(array_unique(array_filter(array_map('intval', $requestedBuIds), fn ($id) => $id > 0)));

            return array_values(array_intersect($visibleIds, $normalized));
        }

        return $visibleIds;
    }

    /**
     * Ambil daftar kategori aktif hasil kurasi CRM per Unit Bisnis.
     * Mengembalikan null jika belum pernah dikonfigurasi.
     *
     * @return array<int, string>|null
     */
    public function getActiveCategoriesForBu(int $buId): ?array
    {
        $saved = $this->settingService->get("ecommerce_active_categories_{$buId}");
        if ($saved === null) {
            $saved = $this->settingService->get("ecommerce_categories_{$buId}");
        }
        if (is_string($saved)) {
            $decoded = json_decode($saved, true);

            return is_array($decoded) ? $decoded : null;
        }

        return is_array($saved) ? $saved : null;
    }

    /**
     * Ambil daftar merek aktif hasil kurasi CRM per Unit Bisnis.
     * Mengembalikan null jika belum pernah dikonfigurasi.
     *
     * @return array<int, string>|null
     */
    public function getActiveBrandsForBu(int $buId): ?array
    {
        $saved = $this->settingService->get("ecommerce_active_brands_{$buId}");
        if ($saved === null) {
            $saved = $this->settingService->get("ecommerce_brands_{$buId}");
        }
        if (is_string($saved)) {
            $decoded = json_decode($saved, true);

            return is_array($decoded) ? $decoded : null;
        }

        return is_array($saved) ? $saved : null;
    }

    /**
     * Ambil mode penayangan unit second dari pengaturan CRM (per_imei | grouped_sku).
     */
    public function getSecondDisplayMode(): string
    {
        $raw = strtolower(trim((string) $this->settingService->get('ecommerce_second_display_mode', 'per_imei')));

        return in_array($raw, ['per_imei', 'grouped_sku'], true) ? $raw : 'per_imei';
    }

    /**
     * Kecualikan produk add-on agar tidak bocor ke katalog utama.
     */
    public function applyNonAddonFilter(Builder $query, string $table = 'product_accurates'): void
    {
        $query->where(function (Builder $q) use ($table) {
            $q->whereNull("{$table}.is_addon")
                ->orWhere("{$table}.is_addon", false)
                ->orWhere("{$table}.is_addon", 0);
        });
    }

    /**
     * Saring unit demo/LDU/dummy berdasarkan nama dan kategori produk.
     */
    public function applyDemoUnitGuard(Builder $query, string $table = 'product_accurates'): void
    {
        foreach (self::DEMO_NAME_KEYWORDS as $kw) {
            $query->whereRaw("UPPER(COALESCE({$table}.name, '')) NOT LIKE ?", ['%' . $kw . '%']);
        }
        foreach (self::DEMO_CATEGORY_KEYWORDS as $kw) {
            $query->whereRaw("UPPER(COALESCE({$table}.categoryName, '')) NOT LIKE ?", ['%' . $kw . '%']);
        }
    }

    public function isDemoProduct(ProductAccurate $product): bool
    {
        $nameUpper = strtoupper((string) ($product->name ?? ''));
        foreach (self::DEMO_NAME_KEYWORDS as $kw) {
            if (str_contains($nameUpper, $kw)) {
                return true;
            }
        }

        $catUpper = strtoupper((string) ($product->categoryName ?? ''));
        foreach (self::DEMO_CATEGORY_KEYWORDS as $kw) {
            if (str_contains($catUpper, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Terapkan kurasi kategori & merek aktif per Unit Bisnis sesuai pengaturan /crm/settings.
     *
     * @param  array<int, int>  $targetBuIds
     */
    public function applyBusinessUnitCurationFilters(
        Builder $query,
        array $targetBuIds,
        string $table = 'product_accurates'
    ): void {
        if (empty($targetBuIds)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $rootQ) use ($targetBuIds, $table) {
            foreach ($targetBuIds as $buId) {
                $buIdInt = (int) $buId;
                $cats = $this->getActiveCategoriesForBu($buIdInt);
                $brands = $this->getActiveBrandsForBu($buIdInt);

                $rootQ->orWhere(function (Builder $buQ) use ($buIdInt, $cats, $brands, $table) {
                    $buQ->where("{$table}.business_unit_id", $buIdInt);

                    if ($cats !== null) {
                        $this->applyCaseInsensitiveIn($buQ, "{$table}.categoryName", $cats);
                    } else {
                        $buQ->where(function (Builder $q) use ($table) {
                            $q->whereNull("{$table}.categoryName")
                                ->orWhere(function (Builder $sub) use ($table) {
                                    $sub->where("{$table}.categoryName", 'not like', '%LDU%')
                                        ->where("{$table}.categoryName", 'not like', '%DEMO%');
                                });
                        });
                    }

                    if ($brands !== null) {
                        $this->applyCaseInsensitiveIn($buQ, "{$table}.brandName", $brands);
                    }
                });
            }
        });
    }

    /**
     * Kondisi SQL untuk mendeteksi produk Second ber-SN (selaras dengan ProductController).
     */
    public function getSecondSerializedSqlCondition(string $paAlias = 'product_accurates'): string
    {
        return "({$paAlias}.has_sn = 1 AND (
            {$paAlias}.business_unit_id = 2
            OR UPPER(COALESCE({$paAlias}.name, '')) LIKE '%HP 2ND%'
            OR UPPER(COALESCE({$paAlias}.name, '')) LIKE '%SECOND%'
            OR UPPER(COALESCE({$paAlias}.categoryName, '')) LIKE '%SECOND%'
            OR EXISTS (
                SELECT 1 FROM business_units bu_sec
                WHERE bu_sec.id = {$paAlias}.business_unit_id
                  AND (
                      UPPER(COALESCE(bu_sec.mobile_category, '')) = 'SECOND'
                      OR UPPER(COALESCE(bu_sec.code, '')) = 'SECOND'
                      OR UPPER(COALESCE(bu_sec.name, '')) LIKE '%SECOND%'
                  )
            )
        ))";
    }

    /**
     * Filter SQL ATP > 0: (Total Stok Fisik di Gudang Online - Reservasi Online Aktif) > 0.
     *
     * @param  array<int, int>  $warehouseIds
     */
    public function applyAtpInStockFilter(
        Builder $query,
        array $warehouseIds,
        string $fulfillmentType = 'any',
        string $table = 'product_accurates'
    ): void {
        if (empty($warehouseIds)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $whPlaceholders = implode(',', array_fill(0, count($warehouseIds), '?'));
        $vtPlaceholders = implode(',', array_fill(0, count(self::VARIANT_TYPES), '?'));
        $nowStr = now()->toDateTimeString();

        $reservationWhClause = $fulfillmentType === 'delivery'
            ? "(osr.warehouse_id IS NULL OR osr.warehouse_id IN ({$whPlaceholders}))"
            : "osr.warehouse_id IN ({$whPlaceholders})";

        $sql = "(
            COALESCE((
                SELECT SUM(ws.stock)
                FROM warehouse_stocks ws
                WHERE ws.variant_id = {$table}.id
                  AND ws.variant_type IN ({$vtPlaceholders})
                  AND ws.warehouse_id IN ({$whPlaceholders})
                  AND ws.stock > 0
            ), 0)
            -
            COALESCE((
                SELECT SUM(osr.qty)
                FROM online_stock_reservations osr
                WHERE osr.product_accurate_id = {$table}.id
                  AND UPPER(osr.status) = 'ACTIVE'
                  AND (osr.expires_at IS NULL OR osr.expires_at > ?)
                  AND {$reservationWhClause}
            ), 0)
        ) > 0";

        $bindings = array_merge(
            self::VARIANT_TYPES,
            $warehouseIds,
            [$nowStr],
            $warehouseIds
        );

        $query->whereRaw($sql, $bindings);
    }

    /**
     * Filter SQL agar produk Second ber-SN hanya tampil jika memiliki >= 1 IMEI Available
     * dengan sell_price > 0 di gudang online dan tidak sedang terkunci reservasi aktif.
     *
     * @param  array<int, int>  $warehouseIds
     */
    public function applyPricedSecondSnFilter(
        Builder $query,
        array $warehouseIds,
        ?float $minPrice = null,
        ?float $maxPrice = null,
        string $table = 'product_accurates'
    ): void {
        if (empty($warehouseIds)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $whPlaceholders = implode(',', array_fill(0, count($warehouseIds), '?'));
        $nowStr = now()->toDateTimeString();

        $priceBoundsSql = '';
        $priceBindings = [];
        if ($minPrice !== null) {
            $priceBoundsSql .= ' AND psn_chk.sell_price >= ?';
            $priceBindings[] = $minPrice;
        }
        if ($maxPrice !== null) {
            $priceBoundsSql .= ' AND psn_chk.sell_price <= ?';
            $priceBindings[] = $maxPrice;
        }

        $sql = "EXISTS (
            SELECT 1
            FROM product_serial_numbers psn_chk
            WHERE psn_chk.status = 'Available'
              AND psn_chk.sell_price IS NOT NULL
              AND psn_chk.sell_price > 0
              AND psn_chk.warehouse_id IN ({$whPlaceholders})
              AND (
                  psn_chk.product_accurate_id = {$table}.id
                  OR (
                      psn_chk.product_accurate_id IS NULL
                      AND psn_chk.item_no = {$table}.item_no
                      AND (psn_chk.business_unit_id = {$table}.business_unit_id OR psn_chk.business_unit_id IS NULL)
                  )
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM online_stock_reservations osr_chk
                  WHERE osr_chk.product_serial_number_id = psn_chk.id
                    AND UPPER(osr_chk.status) = 'ACTIVE'
                    AND (osr_chk.expires_at IS NULL OR osr_chk.expires_at > ?)
              )
              {$priceBoundsSql}
        )";

        $bindings = array_merge($warehouseIds, [$nowStr], $priceBindings);
        $query->whereRaw($sql, $bindings);
    }

    /**
     * Terapkan kelayakan harga & stok di level SQL:
     * - Produk reguler wajib base_price > 0 (+ ATP > 0 bila $inStockOnly)
     * - Produk Second ber-SN wajib punya >= 1 IMEI Available dengan sell_price > 0 di gudang online
     *
     * @param  array<int, int>  $onlineWarehouseIds
     */
    public function applyPriceAndStockEligibilityFilter(
        Builder $query,
        array $onlineWarehouseIds,
        bool $inStockOnly = false,
        string $fulfillmentType = 'any',
        string $table = 'product_accurates'
    ): void {
        $secondSerSql = $this->getSecondSerializedSqlCondition($table);

        $query->where(function (Builder $root) use ($secondSerSql, $onlineWarehouseIds, $inStockOnly, $fulfillmentType, $table) {
            $root->where(function (Builder $reg) use ($secondSerSql, $onlineWarehouseIds, $inStockOnly, $fulfillmentType, $table) {
                $reg->whereRaw("NOT ({$secondSerSql})")
                    ->where("{$table}.base_price", '>', 0);

                if ($inStockOnly) {
                    $this->applyAtpInStockFilter($reg, $onlineWarehouseIds, $fulfillmentType, $table);
                }
            })->orWhere(function (Builder $sec) use ($secondSerSql, $onlineWarehouseIds, $table) {
                $sec->whereRaw($secondSerSql);
                $this->applyPricedSecondSnFilter($sec, $onlineWarehouseIds, null, null, $table);
            });
        });
    }

    /**
     * Terapkan filter IN case-insensitive pada kolom teks.
     *
     * @param  array<int, mixed>  $values
     */
    protected function applyCaseInsensitiveIn(Builder $query, string $column, array $values): void
    {
        $lowerValues = array_values(array_unique(array_filter(array_map(
            static fn ($v) => mb_strtolower(trim((string) $v)),
            $values
        ), static fn ($v) => $v !== '')));

        if (empty($lowerValues)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($lowerValues), '?'));
        $query->whereRaw("LOWER(TRIM(COALESCE({$column}, ''))) IN ({$placeholders})", $lowerValues);
    }
}
