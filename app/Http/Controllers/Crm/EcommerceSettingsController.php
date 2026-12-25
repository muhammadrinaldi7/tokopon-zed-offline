<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\Employe;
use App\Models\ProductAccurate;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SettingService;
use App\Support\CatalogMerchandisingHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class EcommerceSettingsController extends Controller
{
    /**
     * Tampilan utama Pengaturan Toko & E-Commerce Mobile (Inertia React)
     */
    public function index(Request $request, SettingService $settingService): Response
    {
        try {
            $selectedBuId = $request->input('bu');
            if (!$selectedBuId) {
                try {
                    $userBuId = Auth::user()?->getActiveBusinessUnitId() ?? Auth::user()?->business_unit_id;
                } catch (\Throwable $e) {
                    $userBuId = null;
                }

                try {
                    $firstBu = Schema::hasTable('business_units')
                        ? (BusinessUnit::where('is_active', true)->first() ?: BusinessUnit::first())
                        : null;
                    $selectedBuId = $userBuId ?: $firstBu?->id;
                } catch (\Throwable $e) {
                    $selectedBuId = $userBuId;
                }
            }

            // 1. Pengaturan Global
            try {
                $opDaysRaw = $settingService->get('crm_operational_days', [1, 2, 3, 4, 5, 6, 7]);
                if (is_string($opDaysRaw)) {
                    $decodedDays = json_decode($opDaysRaw, true);
                    $opDays = is_array($decodedDays) ? array_values(array_map('intval', $decodedDays)) : [1, 2, 3, 4, 5, 6, 7];
                } elseif (is_array($opDaysRaw)) {
                    $opDays = array_values(array_map('intval', $opDaysRaw));
                } else {
                    $opDays = [1, 2, 3, 4, 5, 6, 7];
                }

                $rawSecondMode = (string) $settingService->get('ecommerce_second_display_mode', 'per_imei');
                $secondDisplayMode = in_array($rawSecondMode, ['per_imei', 'grouped_sku'], true) ? $rawSecondMode : 'per_imei';

                $globalSettings = [
                    'dynamic_shipping' => filter_var($settingService->get('ecommerce_dynamic_shipping', false), FILTER_VALIDATE_BOOLEAN),
                    'instant_payment' => filter_var($settingService->get('ecommerce_instant_payment', false), FILTER_VALIDATE_BOOLEAN),
                    'ecommerce_second_display_mode' => $secondDisplayMode,
                    'minimum_stock_threshold' => (int) $settingService->get('minimum_stock_threshold', 5),
                    'cs_phone' => (string) $settingService->get('ecommerce_cs_phone', '081298765432'),
                    'crm_auto_reopen_after_won' => filter_var($settingService->get('crm_auto_reopen_after_won', true), FILTER_VALIDATE_BOOLEAN),
                    'crm_repeat_lead_cooldown_minutes' => (int) $settingService->get('crm_repeat_lead_cooldown_minutes', 120),
                    'crm_auto_unassign_on_reopen' => filter_var($settingService->get('crm_auto_unassign_on_reopen', true), FILTER_VALIDATE_BOOLEAN),
                    'crm_operational_hours_enabled' => filter_var($settingService->get('crm_operational_hours_enabled', false), FILTER_VALIDATE_BOOLEAN),
                    'crm_operational_open_time' => (string) $settingService->get('crm_operational_open_time', '09:00'),
                    'crm_operational_close_time' => (string) $settingService->get('crm_operational_close_time', '21:00'),
                    'crm_operational_timezone' => (string) $settingService->get('crm_operational_timezone', 'Asia/Makassar'),
                    'crm_operational_days' => $opDays,
                    'crm_away_autoreply_enabled' => filter_var($settingService->get('crm_away_autoreply_enabled', true), FILTER_VALIDATE_BOOLEAN),
                    'crm_away_autoreply_message' => (string) $settingService->get(
                        'crm_away_autoreply_message',
                        'Terima kasih sudah menghubungi kami! Saat ini tim CS sedang di luar jam operasional (09:00 - 21:00 WITA). Pesan Anda sudah kami terima dan akan kami balas prioritas saat toko buka kembali.'
                    ),
                    'ecommerce_chat_autogreeting_enabled' => filter_var($settingService->get('ecommerce_chat_autogreeting_enabled', true), FILTER_VALIDATE_BOOLEAN),
                    'ecommerce_chat_autogreeting_message' => (static function () use ($settingService): string {
                        $defaultGreeting = "Halo! Selamat datang di Syihab Store 👋\nTim Customer Service kami telah menerima sesi obrolan Anda dan siap membantu. Silakan sampaikan pertanyaan Anda ya kak!";
                        $raw = (string) $settingService->get('ecommerce_chat_autogreeting_message', $defaultGreeting);
                        $raw = (string) preg_replace('/\bTokopon(?:\s+(?:Gadget|Store))?\b/iu', 'Syihab Store', $raw);
                        $raw = (string) preg_replace('/\bSyihab\s*(?:&|\/|dan)\s*GSK(?:\s+(?:Store|Second))?\b/iu', 'Syihab Store', $raw);
                        return str_replace('Selamat Syihab Store', 'Selamat datang di Syihab Store', $raw);
                    })(),
                    'crm_daily_digest_enabled' => filter_var($settingService->get('crm_daily_digest_enabled', false), FILTER_VALIDATE_BOOLEAN),
                    'crm_daily_digest_time' => (string) $settingService->get('crm_daily_digest_time', '21:00'),
                    'crm_daily_digest_telegram_bot_token' => (string) $settingService->get('crm_daily_digest_telegram_bot_token', ''),
                    'crm_daily_digest_telegram_chat_id' => (string) $settingService->get('crm_daily_digest_telegram_chat_id', ''),
                    'crm_daily_digest_webhook_url' => (string) $settingService->get('crm_daily_digest_webhook_url', ''),
                    'crm_daily_digest_last_sent_date' => (string) $settingService->get('crm_daily_digest_last_sent_date', ''),
                    ...(static function (): array {
                        $waCfg = app(\App\Services\CrmWaFollowUpService::class)->getConfig();
                        $mediaCfg = app(\App\Services\ChatMediaConfigService::class)->getConfig();
                        return [
                            'crm_wa_followup_mode' => $waCfg['mode'],
                            'crm_mekari_inbox_url' => $waCfg['mekari_inbox_url'],
                            'crm_mekari_followup_template_id' => $waCfg['followup_template_id'],
                            'crm_mekari_channel_integration_id' => $waCfg['channel_integration_id'],
                            'crm_mekari_webhook_token' => $waCfg['webhook_token'],
                            'crm_mekari_webhook_url' => $waCfg['webhook_url'],
                            'qontak_has_credentials' => (bool) $waCfg['has_qontak_credentials'],
                            'qontak_default_channel_id' => $waCfg['default_channel_id'],
                            'crm_chat_video_enabled' => (bool) $mediaCfg['video_enabled'],
                            'crm_chat_video_max_mb' => (int) $mediaCfg['video_max_mb'],
                            'crm_chat_image_max_mb' => (int) $mediaCfg['image_max_mb'],
                            'server_php_upload_max_mb' => $mediaCfg['server_php_max_mb'],
                        ];
                    })(),
                ];

                $referralSettings = [
                    'referral_is_active' => filter_var($settingService->get('referral_is_active', true), FILTER_VALIDATE_BOOLEAN),
                    'referral_commission_type' => strtoupper((string) $settingService->get('referral_commission_type', 'PERCENTAGE')),
                    'referral_commission_rate' => (float) $settingService->get('referral_commission_rate', 1.0),
                    'referral_reward_scope' => strtoupper((string) $settingService->get('referral_reward_scope', 'FIRST_ORDER_ONLY')),
                    'referral_max_commission_cap' => (float) $settingService->get('referral_max_commission_cap', 100000),
                    'referral_hold_days' => (int) $settingService->get('referral_hold_days', 7),
                    'referral_min_withdrawal' => (float) $settingService->get('referral_min_withdrawal', 50000),
                ];

                $normalizeProyek = function ($raw) {
                    if (is_string($raw)) {
                        $decoded = json_decode($raw, true);
                        $raw = is_array($decoded) ? $decoded : explode(',', $raw);
                    }
                    if (!is_array($raw)) {
                        return [];
                    }
                    return array_values(array_unique(array_filter(
                        array_map(fn($p) => strtoupper(trim((string) $p)), $raw),
                        fn($p) => $p !== ''
                    )));
                };

                $savedOldBuIds = $settingService->get('tradein_old_business_unit_ids', [2]);
                if (is_string($savedOldBuIds)) {
                    $decodedBu = json_decode($savedOldBuIds, true);
                    $savedOldBuIds = is_array($decodedBu) ? $decodedBu : explode(',', $savedOldBuIds);
                }
                $oldBuIds = is_array($savedOldBuIds)
                    ? array_values(array_unique(array_filter(array_map('intval', $savedOldBuIds), fn($id) => $id > 0)))
                    : [2];
                if (empty($oldBuIds)) {
                    $oldBuIds = [2];
                }

                $tradeInSettings = [
                    'tradein_old_business_unit_ids' => $oldBuIds,
                    'tradein_old_price_source' => (string) $settingService->get('tradein_old_price_source', 'buy_fallback'),
                    'tradein_old_allowed_proyeks' => $normalizeProyek($settingService->get('tradein_old_allowed_proyeks', [])),
                    'tradein_target_new_allowed_proyeks' => $normalizeProyek($settingService->get('tradein_target_new_allowed_proyeks', [])),
                    'tradein_target_second_allowed_proyeks' => $normalizeProyek($settingService->get('tradein_target_second_allowed_proyeks', [])),
                    'tradein_old_allowed_brands' => $normalizeProyek($settingService->get('tradein_old_allowed_brands', [])),
                    'tradein_target_second_allowed_brands' => $normalizeProyek($settingService->get('tradein_target_second_allowed_brands', ['APPLE'])),
                    'tradein_target_new_allowed_brands' => $normalizeProyek($settingService->get('tradein_target_new_allowed_brands', [])),
                    'tradein_group_old_devices' => filter_var($settingService->get('tradein_group_old_devices', true), FILTER_VALIDATE_BOOLEAN),
                    'tradein_group_target_devices' => filter_var($settingService->get('tradein_group_target_devices', true), FILTER_VALIDATE_BOOLEAN),
                    'tradein_second_price_source' => (string) $settingService->get('tradein_second_price_source', 'custom_fallback'),
                    'tradein_second_accurate_markup_percent' => (float) $settingService->get('tradein_second_accurate_markup_percent', 0),
                    'tradein_second_accurate_rounding' => (int) $settingService->get('tradein_second_accurate_rounding', 0),
                    'tradein_old_price_strategy' => (string) $settingService->get('tradein_old_price_strategy', 'min'),
                    'tradein_target_price_strategy' => (string) $settingService->get('tradein_target_price_strategy', 'min'),
                    'tradein_exclude_accessories' => filter_var($settingService->get('tradein_exclude_accessories', true), FILTER_VALIDATE_BOOLEAN),
                ];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Settings: Failed to load global/referral/tradein settings: ' . $e->getMessage());
                $globalSettings = [
                    'dynamic_shipping' => false,
                    'instant_payment' => false,
                    'ecommerce_second_display_mode' => 'per_imei',
                    'cs_phone' => '081298765432',
                ];
                $referralSettings = [
                    'referral_is_active' => true,
                    'referral_commission_type' => 'PERCENTAGE',
                    'referral_commission_rate' => 1.0,
                    'referral_reward_scope' => 'FIRST_ORDER_ONLY',
                    'referral_max_commission_cap' => 100000,
                    'referral_hold_days' => 7,
                    'referral_min_withdrawal' => 50000,
                ];
                $tradeInSettings = [
                    'tradein_old_business_unit_ids' => [2],
                    'tradein_old_price_source' => 'buy_fallback',
                    'tradein_old_allowed_proyeks' => [],
                    'tradein_target_new_allowed_proyeks' => [],
                    'tradein_target_second_allowed_proyeks' => [],
                    'tradein_old_allowed_brands' => [],
                    'tradein_target_second_allowed_brands' => ['APPLE'],
                    'tradein_target_new_allowed_brands' => [],
                    'tradein_group_old_devices' => true,
                    'tradein_group_target_devices' => true,
                    'tradein_second_price_source' => 'custom_fallback',
                    'tradein_second_accurate_markup_percent' => 0,
                    'tradein_second_accurate_rounding' => 0,
                    'tradein_old_price_strategy' => 'min',
                    'tradein_target_price_strategy' => 'min',
                    'tradein_exclude_accessories' => true,
                ];
            }

            // Sanitizer closure untuk memastikan tidak ada malformed UTF-8 yang merusak json_encode
            $cleanUtf8 = function ($val) {
                if ($val === null) return '';
                return mb_convert_encoding((string) $val, 'UTF-8', 'UTF-8');
            };

            // 2. Data Gudang & Master Cabang BU
            $hasOnlineStoreCol = Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'is_online_store');
            $hasMultiWhCols = Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'allow_online_delivery');
            $hasStorefrontCols = Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'maps_url');
            $hasBuCol = Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'business_unit_id');

            $whCols = ['id', 'name'];
            if ($hasOnlineStoreCol) {
                $whCols[] = 'is_online_store';
            }
            if ($hasMultiWhCols) {
                $whCols = array_merge($whCols, [
                    'allow_online_delivery',
                    'allow_store_pickup',
                    'fulfillment_priority',
                    'city',
                    'address',
                    'phone',
                    'latitude',
                    'longitude',
                    'operating_hours',
                ]);
            }
            if ($hasStorefrontCols) {
                $whCols = array_merge($whCols, [
                    'slug',
                    'display_name',
                    'whatsapp',
                    'maps_url',
                    'embed_map_url',
                ]);
            }

            $warehouses = collect();
            $onlineWarehouseId = null;
            try {
                if (Schema::hasTable('warehouses')) {
                    $whQuery = Warehouse::query();
                    if ($selectedBuId && $hasBuCol) {
                        $whQuery->where(function ($q) use ($selectedBuId) {
                            $q->where('business_unit_id', $selectedBuId)->orWhereNull('business_unit_id');
                        });
                    }
                    if ($hasMultiWhCols) {
                        $whQuery->orderBy('fulfillment_priority')->orderBy('name');
                    } else {
                        $whQuery->orderBy('name');
                    }
                    $whRecords = $whQuery->limit(100)->get($whCols);
                    $warehouses = $whRecords->map(function ($wh) use ($hasOnlineStoreCol, $hasMultiWhCols, $hasStorefrontCols, $cleanUtf8) {
                        return [
                            'id' => (int) $wh->id,
                            'name' => $cleanUtf8($wh->name ?? ('Gudang #' . $wh->id)),
                            'slug' => $hasStorefrontCols ? $cleanUtf8($wh->slug ?? '') : '',
                            'display_name' => $hasStorefrontCols ? $cleanUtf8($wh->display_name ?? '') : '',
                            'is_online_store' => $hasOnlineStoreCol ? (bool) ($wh->is_online_store ?? false) : false,
                            'allow_online_delivery' => $hasMultiWhCols ? (bool) ($wh->allow_online_delivery ?? false) : ($hasOnlineStoreCol ? (bool) ($wh->is_online_store ?? false) : false),
                            'allow_store_pickup' => $hasMultiWhCols ? (bool) ($wh->allow_store_pickup ?? false) : false,
                            'fulfillment_priority' => $hasMultiWhCols ? (int) ($wh->fulfillment_priority ?? 100) : 100,
                            'city' => $hasMultiWhCols ? $cleanUtf8($wh->city ?? '') : '',
                            'address' => $hasMultiWhCols ? $cleanUtf8($wh->address ?? '') : '',
                            'phone' => $hasMultiWhCols ? $cleanUtf8($wh->phone ?? '') : '',
                            'whatsapp' => $hasStorefrontCols ? $cleanUtf8($wh->whatsapp ?? '') : '',
                            'latitude' => ($hasMultiWhCols && $wh->latitude !== null) ? (string) $wh->latitude : '',
                            'longitude' => ($hasMultiWhCols && $wh->longitude !== null) ? (string) $wh->longitude : '',
                            'operating_hours' => $hasMultiWhCols ? $cleanUtf8($wh->operating_hours ?? '') : '',
                            'maps_url' => $hasStorefrontCols ? $cleanUtf8($wh->maps_url ?? '') : '',
                            'embed_map_url' => $hasStorefrontCols ? $cleanUtf8($wh->embed_map_url ?? '') : '',
                        ];
                    });

                    if ($hasOnlineStoreCol) {
                        $onlineWarehouseId = $whRecords->firstWhere('is_online_store', true)?->id;
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Settings: Failed to load warehouses: ' . $e->getMessage());
            }

            try {
                $defaultBranchName = $cleanUtf8($settingService->get(
                    "ecommerce_branch_{$selectedBuId}",
                    $settingService->get('ecommerce_default_branch_name', 'Banjarbaru')
                ));
                $defaultSalesId = $selectedBuId ? $settingService->get("ecommerce_sales_{$selectedBuId}", $settingService->get('ecommerce_default_sales_id')) : null;
                $defaultHandledById = $selectedBuId ? $settingService->get("ecommerce_handled_by_{$selectedBuId}", $settingService->get('ecommerce_default_handled_by_id')) : null;
            } catch (\Throwable $e) {
                $defaultBranchName = 'Banjarbaru';
                $defaultSalesId = null;
                $defaultHandledById = null;
            }

            // 3. Kategori & Merek Produk BU
            $allCategories = collect();
            $activeCategories = [];
            $allBrands = collect();
            $activeBrands = [];

            if ($selectedBuId && Schema::hasTable('product_accurates')) {
                try {
                    $catCol = Schema::hasColumn('product_accurates', 'categoryName') ? 'categoryName' : null;
                    if ($catCol) {
                        $catQuery = ProductAccurate::whereNotNull($catCol)->where($catCol, '!=', '');
                        if (Schema::hasColumn('product_accurates', 'business_unit_id')) {
                            $catQuery->where('business_unit_id', $selectedBuId);
                        }
                        $allCategories = $catQuery->selectRaw("{$catCol}, count(*) as count")
                            ->groupBy($catCol)
                            ->orderBy($catCol)
                            ->get()
                            ->map(function ($row) use ($catCol, $cleanUtf8) {
                                return [
                                    'name' => $cleanUtf8($row->{$catCol}),
                                    'count' => (int) $row->count,
                                ];
                            });
                    }

                    $activeCatsRaw = $settingService->get("ecommerce_active_categories_{$selectedBuId}");
                    if ($activeCatsRaw === null) {
                        $activeCatsRaw = $settingService->get("ecommerce_categories_{$selectedBuId}");
                    }
                    if (is_string($activeCatsRaw)) {
                        $decoded = json_decode($activeCatsRaw, true);
                        $activeCategories = is_array($decoded) ? $decoded : [];
                    } elseif (is_array($activeCatsRaw)) {
                        $activeCategories = $activeCatsRaw;
                    } else {
                        $activeCategories = $allCategories->pluck('name')->filter(function ($cat) {
                            $upper = strtoupper((string) $cat);
                            return !str_contains($upper, 'LDU') && !str_contains($upper, 'DEMO');
                        })->values()->all();
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Settings: Failed to load categories: ' . $e->getMessage());
                }

                try {
                    $brandCol = Schema::hasColumn('product_accurates', 'brandName') ? 'brandName' : null;
                    if ($brandCol) {
                        $brandQuery = ProductAccurate::whereNotNull($brandCol)->where($brandCol, '!=', '');
                        if (Schema::hasColumn('product_accurates', 'business_unit_id')) {
                            $brandQuery->where('business_unit_id', $selectedBuId);
                        }
                        $allBrands = $brandQuery->selectRaw("{$brandCol}, count(*) as count")
                            ->groupBy($brandCol)
                            ->orderBy($brandCol)
                            ->get()
                            ->map(function ($row) use ($brandCol, $cleanUtf8) {
                                return [
                                    'name' => $cleanUtf8($row->{$brandCol}),
                                    'count' => (int) $row->count,
                                ];
                            });
                    }

                    $activeBrandsRaw = $settingService->get("ecommerce_active_brands_{$selectedBuId}");
                    if ($activeBrandsRaw === null) {
                        $activeBrandsRaw = $settingService->get("ecommerce_brands_{$selectedBuId}");
                    }
                    if (is_string($activeBrandsRaw)) {
                        $decoded = json_decode($activeBrandsRaw, true);
                        $activeBrands = is_array($decoded) ? $decoded : [];
                    } elseif (is_array($activeBrandsRaw)) {
                        $activeBrands = $activeBrandsRaw;
                    } else {
                        $activeBrands = $allBrands->pluck('name')->toArray();
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Settings: Failed to load brands: ' . $e->getMessage());
                }
            }

            // Pastikan array selalu indexed dan bersih dari non-string / malformed UTF-8
            $activeCategories = array_values(array_map(
                $cleanUtf8,
                array_filter((array) $activeCategories, fn($v) => is_string($v) && $v !== '')
            ));
            $activeBrands = array_values(array_map(
                $cleanUtf8,
                array_filter((array) $activeBrands, fn($v) => is_string($v) && $v !== '')
            ));

            // 4. Karyawan untuk Sales Default (Batas aman 100 staf)
            $employees = collect();
            try {
                if (Schema::hasTable('employes')) {
                    $empQuery = Employe::query();
                    if ($selectedBuId && Schema::hasColumn('employes', 'business_unit_id')) {
                        $empQuery->where(function ($q) use ($selectedBuId) {
                            $q->where('business_unit_id', $selectedBuId)->orWhereNull('business_unit_id');
                        });
                    }
                    $employees = $empQuery->limit(100)->get(['id', 'name'])->map(function ($emp) use ($cleanUtf8) {
                        return [
                            'id' => (int) $emp->id,
                            'name' => $cleanUtf8($emp->name ?? ('Karyawan #' . $emp->id)),
                        ];
                    });
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Settings: Failed to load employes: ' . $e->getMessage());
            }

            // 5. User Kasir Default (Hanya staf / admin, batas 100 agar hemat RAM)
            $users = collect();
            try {
                if (Schema::hasTable('users')) {
                    $userQuery = User::query();
                    if (method_exists(User::class, 'role')) {
                        try {
                            $userQuery->role(['superadmin', 'admin', 'kasir', 'cashier', 'cs', 'staff', 'finance']);
                        } catch (\Throwable $re) {
                            // Fallback jika role belum di-seed
                        }
                    }
                    $foundUsers = $userQuery->limit(100)->get(['id', 'name']);
                    if ($foundUsers->isEmpty()) {
                        $foundUsers = User::limit(50)->get(['id', 'name']);
                    }
                    $users = $foundUsers->map(function ($u) use ($cleanUtf8) {
                        return [
                            'id' => (int) $u->id,
                            'name' => $cleanUtf8($u->name ?? ('User #' . $u->id)),
                        ];
                    });
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Settings: Failed to load users: ' . $e->getMessage());
            }

            // 6. Daftar Proyek unik untuk Filter Proyek API Trade-In
            $availableProyeks = ['INTER', 'NON-PROYEK', 'RESMI'];
            try {
                if (Schema::hasTable('product_accurates') && Schema::hasColumn('product_accurates', 'proyek')) {
                    $dbProyeks = ProductAccurate::query()
                        ->selectRaw("DISTINCT UPPER(TRIM(COALESCE(proyek, ''))) as norm_proyek")
                        ->pluck('norm_proyek')
                        ->map(fn($p) => ($p === '' || $p === 'NON-PROYEK') ? 'NON-PROYEK' : $cleanUtf8($p))
                        ->reject(fn($p) => $p === 'ACCESSORIES')
                        ->unique()
                        ->values()
                        ->all();
                    $availableProyeks = collect(array_merge(['RESMI', 'INTER', 'NON-PROYEK'], $dbProyeks))
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Settings: Failed to load proyeks: ' . $e->getMessage());
            }

            // 6.1 Daftar Brand unik kategori Smartphone/HP untuk Filter Brand API Trade-In
            $availableTradeInBrands = [['name' => 'APPLE', 'count' => 0]];
            try {
                if (Schema::hasTable('product_accurates') && Schema::hasColumn('product_accurates', 'brandName')) {
                    $brandRows = ProductAccurate::query()
                        ->whereNotNull('brandName')
                        ->where('brandName', '!=', '')
                        ->where(function ($q) {
                            $q->where('categoryName', 'like', '%Handphone%')
                                ->orWhere('categoryName', 'like', '%HP SECOND%')
                                ->orWhere('categoryName', 'like', '%HP NEW%')
                                ->orWhere('name', 'like', '%HP 2ND%');
                        })
                        ->where(function ($q) {
                            $q->whereNull('proyek')
                                ->orWhereRaw("UPPER(TRIM(proyek)) != 'ACCESSORIES'");
                        })
                        ->where(function ($q) {
                            $q->whereNull('is_addon')->orWhere('is_addon', false);
                        })
                        ->selectRaw("UPPER(TRIM(brandName)) as norm_brand, COUNT(*) as total_count")
                        ->groupByRaw("UPPER(TRIM(brandName))")
                        ->orderByDesc('total_count')
                        ->get();

                    $brandMap = [];
                    foreach ($brandRows as $row) {
                        $b = strtoupper(trim($cleanUtf8($row->norm_brand)));
                        if ($b !== '' && !in_array($b, ['COSTUM', 'OTHERS', 'OTHERS ACC', 'OEM'], true)) {
                            $brandMap[$b] = (int) $row->total_count;
                        }
                    }
                    $mustBrands = array_merge(
                        ['APPLE'],
                        $tradeInSettings['tradein_old_allowed_brands'] ?? [],
                        $tradeInSettings['tradein_target_second_allowed_brands'] ?? [],
                        $tradeInSettings['tradein_target_new_allowed_brands'] ?? []
                    );
                    foreach ($mustBrands as $mb) {
                        $b = strtoupper(trim((string) $mb));
                        if ($b !== '' && !isset($brandMap[$b])) {
                            $brandMap[$b] = 0;
                        }
                    }
                    ksort($brandMap);
                    $availableTradeInBrands = collect($brandMap)
                        ->map(fn($cnt, $name) => ['name' => $name, 'count' => $cnt])
                        ->values()
                        ->all();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Settings: Failed to load trade-in brands: ' . $e->getMessage());
            }

            return Inertia::render('Settings/Index', [
                'globalSettings' => $globalSettings,
                'referralSettings' => $referralSettings,
                'tradeInSettings' => $tradeInSettings,
                'aiCsSettings' => app(\App\Services\CsChatAiService::class)->getConfig(),
                'availableProyeks' => $availableProyeks,
                'availableTradeInBrands' => $availableTradeInBrands,
                'selectedBuId' => $selectedBuId ? (int) $selectedBuId : null,
                'buSettings' => [
                    'online_warehouse_id' => $onlineWarehouseId ? (int) $onlineWarehouseId : null,
                    'default_branch_name' => $defaultBranchName,
                    'default_sales_id' => $defaultSalesId ? (int) $defaultSalesId : null,
                    'default_handled_by_id' => $defaultHandledById ? (int) $defaultHandledById : null,
                    'all_categories' => $allCategories->values()->all(),
                    'active_categories' => $activeCategories,
                    'all_brands' => $allBrands->values()->all(),
                    'active_brands' => $activeBrands,
                    'brand_priority' => CatalogMerchandisingHelper::normalizeBrandList(array_merge(
                        CatalogMerchandisingHelper::getBrandPriorityForBu($selectedBuId ? (int) $selectedBuId : null, $settingService),
                        $activeBrands
                    )),
                ],
                'warehouses' => $warehouses->values()->all(),
                'employees' => $employees->values()->all(),
                'users' => $users->values()->all(),
            ]);
        } catch (\Throwable $fatalError) {
            \Illuminate\Support\Facades\Log::error('Settings: Fatal error in index(): ' . $fatalError->getMessage() . "\n" . $fatalError->getTraceAsString());
            return Inertia::render('Settings/Index', [
                'globalSettings' => [
                    'dynamic_shipping' => false,
                    'instant_payment' => false,
                    'ecommerce_second_display_mode' => 'per_imei',
                    'minimum_stock_threshold' => 5,
                    'cs_phone' => '081298765432',
                ],
                'referralSettings' => [
                    'referral_is_active' => true,
                    'referral_commission_type' => 'PERCENTAGE',
                    'referral_commission_rate' => 1.0,
                    'referral_reward_scope' => 'FIRST_ORDER_ONLY',
                    'referral_max_commission_cap' => 100000,
                    'referral_hold_days' => 7,
                    'referral_min_withdrawal' => 50000,
                ],
                'tradeInSettings' => [
                    'tradein_old_business_unit_ids' => [2],
                    'tradein_old_price_source' => 'buy_fallback',
                    'tradein_old_allowed_proyeks' => [],
                    'tradein_target_new_allowed_proyeks' => [],
                    'tradein_target_second_allowed_proyeks' => [],
                    'tradein_old_allowed_brands' => [],
                    'tradein_target_second_allowed_brands' => ['APPLE'],
                    'tradein_target_new_allowed_brands' => [],
                    'tradein_group_old_devices' => true,
                    'tradein_group_target_devices' => true,
                    'tradein_second_price_source' => 'custom_fallback',
                    'tradein_second_accurate_markup_percent' => 0,
                    'tradein_second_accurate_rounding' => 0,
                    'tradein_old_price_strategy' => 'min',
                    'tradein_target_price_strategy' => 'min',
                    'tradein_exclude_accessories' => true,
                ],
                'availableProyeks' => ['INTER', 'NON-PROYEK', 'RESMI'],
                'aiCsSettings' => app(\App\Services\CsChatAiService::class)->getConfig(),
                'availableTradeInBrands' => [['name' => 'APPLE', 'count' => 0]],
                'selectedBuId' => null,
                'buSettings' => [
                    'online_warehouse_id' => null,
                    'default_branch_name' => 'Banjarbaru',
                    'default_sales_id' => null,
                    'default_handled_by_id' => null,
                    'all_categories' => [],
                    'active_categories' => [],
                    'all_brands' => [],
                    'active_brands' => [],
                    'brand_priority' => CatalogMerchandisingHelper::DEFAULT_BRAND_PRIORITY,
                ],
                'warehouses' => [],
                'employees' => [],
                'users' => [],
            ]);
        }
    }

    /**
     * Simpan pengaturan fitur global
     */
    public function saveGlobalSettings(Request $request, SettingService $settingService): RedirectResponse
    {
        $validated = $request->validate([
            'cs_phone' => 'required|string|max:20',
            'dynamic_shipping' => 'boolean',
            'instant_payment' => 'boolean',
            'ecommerce_second_display_mode' => 'nullable|in:per_imei,grouped_sku',
            'minimum_stock_threshold' => 'nullable|integer|min:0',
            'crm_auto_reopen_after_won' => 'nullable|boolean',
            'crm_repeat_lead_cooldown_minutes' => 'nullable|integer|min:0|max:10080',
            'crm_auto_unassign_on_reopen' => 'nullable|boolean',
            'crm_operational_hours_enabled' => 'nullable|boolean',
            'crm_operational_open_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'crm_operational_close_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'crm_operational_timezone' => 'nullable|in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura',
            'crm_operational_days' => 'nullable|array',
            'crm_operational_days.*' => 'integer|min:1|max:7',
            'crm_away_autoreply_enabled' => 'nullable|boolean',
            'crm_away_autoreply_message' => 'nullable|string|max:1000',
            'ecommerce_chat_autogreeting_enabled' => 'nullable|boolean',
            'ecommerce_chat_autogreeting_message' => 'nullable|string|max:1000',
            'crm_daily_digest_enabled' => 'nullable|boolean',
            'crm_daily_digest_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'crm_daily_digest_telegram_bot_token' => 'nullable|string|max:255',
            'crm_daily_digest_telegram_chat_id' => 'nullable|string|max:100',
            'crm_daily_digest_webhook_url' => 'nullable|url|max:500',
            'crm_wa_followup_mode' => 'nullable|in:mekari_web,mekari_api,wa_web',
            'crm_mekari_inbox_url' => 'nullable|url|max:500',
            'crm_mekari_followup_template_id' => 'nullable|string|max:150',
            'crm_mekari_channel_integration_id' => 'nullable|string|max:150',
            'crm_mekari_webhook_token' => 'nullable|string|max:120',
            'crm_chat_video_enabled' => 'nullable|boolean',
            'crm_chat_video_max_mb' => 'nullable|integer|min:1|max:100',
            'crm_chat_image_max_mb' => 'nullable|integer|min:1|max:25',
        ]);

        $settingService->set('ecommerce_cs_phone', $validated['cs_phone']);
        $settingService->set('ecommerce_dynamic_shipping', !empty($validated['dynamic_shipping']) ? '1' : '0');
        $settingService->set('ecommerce_instant_payment', !empty($validated['instant_payment']) ? '1' : '0');
        if (!empty($validated['ecommerce_second_display_mode'])) {
            $settingService->set('ecommerce_second_display_mode', $validated['ecommerce_second_display_mode'], 'string');
        }
        if (array_key_exists('minimum_stock_threshold', $validated) && $validated['minimum_stock_threshold'] !== null) {
            $settingService->set('minimum_stock_threshold', (int) $validated['minimum_stock_threshold'], 'integer');
        }
        if (array_key_exists('crm_auto_reopen_after_won', $validated)) {
            $settingService->set('crm_auto_reopen_after_won', $validated['crm_auto_reopen_after_won'] ? '1' : '0', 'boolean', 'crm');
        }
        if (array_key_exists('crm_repeat_lead_cooldown_minutes', $validated) && $validated['crm_repeat_lead_cooldown_minutes'] !== null) {
            $settingService->set('crm_repeat_lead_cooldown_minutes', (int) $validated['crm_repeat_lead_cooldown_minutes'], 'integer', 'crm');
        }
        if (array_key_exists('crm_auto_unassign_on_reopen', $validated)) {
            $settingService->set('crm_auto_unassign_on_reopen', $validated['crm_auto_unassign_on_reopen'] ? '1' : '0', 'boolean', 'crm');
        }
        if (array_key_exists('crm_operational_hours_enabled', $validated)) {
            $settingService->set('crm_operational_hours_enabled', $validated['crm_operational_hours_enabled'] ? '1' : '0', 'boolean', 'crm');
        }
        if (!empty($validated['crm_operational_open_time'])) {
            $settingService->set('crm_operational_open_time', $validated['crm_operational_open_time'], 'string', 'crm');
        }
        if (!empty($validated['crm_operational_close_time'])) {
            $settingService->set('crm_operational_close_time', $validated['crm_operational_close_time'], 'string', 'crm');
        }
        if (!empty($validated['crm_operational_timezone'])) {
            $settingService->set('crm_operational_timezone', $validated['crm_operational_timezone'], 'string', 'crm');
        }
        if (array_key_exists('crm_operational_days', $validated) && is_array($validated['crm_operational_days'])) {
            $days = array_values(array_unique(array_map('intval', $validated['crm_operational_days'])));
            sort($days);
            $settingService->set('crm_operational_days', json_encode($days), 'json', 'crm');
        }
        if (array_key_exists('crm_away_autoreply_enabled', $validated)) {
            $settingService->set('crm_away_autoreply_enabled', $validated['crm_away_autoreply_enabled'] ? '1' : '0', 'boolean', 'crm');
        }
        if (array_key_exists('crm_away_autoreply_message', $validated) && $validated['crm_away_autoreply_message'] !== null) {
            $settingService->set('crm_away_autoreply_message', trim((string) $validated['crm_away_autoreply_message']), 'string', 'crm');
        }
        if (array_key_exists('ecommerce_chat_autogreeting_enabled', $validated)) {
            $settingService->set('ecommerce_chat_autogreeting_enabled', $validated['ecommerce_chat_autogreeting_enabled'] ? '1' : '0', 'boolean', 'ecommerce');
        }
        if (array_key_exists('ecommerce_chat_autogreeting_message', $validated) && $validated['ecommerce_chat_autogreeting_message'] !== null) {
            $settingService->set('ecommerce_chat_autogreeting_message', trim((string) $validated['ecommerce_chat_autogreeting_message']), 'string', 'ecommerce');
        }
        if (array_key_exists('crm_daily_digest_enabled', $validated)) {
            $settingService->set('crm_daily_digest_enabled', $validated['crm_daily_digest_enabled'] ? '1' : '0', 'boolean', 'crm');
        }
        if (!empty($validated['crm_daily_digest_time'])) {
            $settingService->set('crm_daily_digest_time', $validated['crm_daily_digest_time'], 'string', 'crm');
        }
        if (array_key_exists('crm_daily_digest_telegram_bot_token', $validated)) {
            $settingService->set('crm_daily_digest_telegram_bot_token', trim((string) ($validated['crm_daily_digest_telegram_bot_token'] ?? '')), 'string', 'crm');
        }
        if (array_key_exists('crm_daily_digest_telegram_chat_id', $validated)) {
            $settingService->set('crm_daily_digest_telegram_chat_id', trim((string) ($validated['crm_daily_digest_telegram_chat_id'] ?? '')), 'string', 'crm');
        }
        if (array_key_exists('crm_daily_digest_webhook_url', $validated)) {
            $settingService->set('crm_daily_digest_webhook_url', trim((string) ($validated['crm_daily_digest_webhook_url'] ?? '')), 'string', 'crm');
        }
        if (!empty($validated['crm_wa_followup_mode'])) {
            $settingService->set('crm_wa_followup_mode', $validated['crm_wa_followup_mode'], 'string', 'crm');
        }
        if (array_key_exists('crm_mekari_inbox_url', $validated)) {
            $inboxUrl = trim((string) ($validated['crm_mekari_inbox_url'] ?? ''));
            $settingService->set(
                'crm_mekari_inbox_url',
                $inboxUrl !== '' ? rtrim($inboxUrl, '/') : \App\Services\CrmWaFollowUpService::DEFAULT_MEKARI_INBOX_URL,
                'string',
                'crm'
            );
        }
        if (array_key_exists('crm_mekari_followup_template_id', $validated)) {
            $settingService->set('crm_mekari_followup_template_id', trim((string) ($validated['crm_mekari_followup_template_id'] ?? '')), 'string', 'crm');
        }
        if (array_key_exists('crm_mekari_channel_integration_id', $validated)) {
            $settingService->set('crm_mekari_channel_integration_id', trim((string) ($validated['crm_mekari_channel_integration_id'] ?? '')), 'string', 'crm');
        }
        if (array_key_exists('crm_mekari_webhook_token', $validated)) {
            $settingService->set('crm_mekari_webhook_token', trim((string) ($validated['crm_mekari_webhook_token'] ?? '')), 'string', 'crm');
        }
        if (array_key_exists('crm_chat_video_enabled', $validated)) {
            $settingService->set('crm_chat_video_enabled', $validated['crm_chat_video_enabled'] ? '1' : '0', 'boolean', 'crm');
        }
        if (array_key_exists('crm_chat_video_max_mb', $validated) && $validated['crm_chat_video_max_mb'] !== null) {
            $settingService->set('crm_chat_video_max_mb', (int) $validated['crm_chat_video_max_mb'], 'integer', 'crm');
        }
        if (array_key_exists('crm_chat_image_max_mb', $validated) && $validated['crm_chat_image_max_mb'] !== null) {
            $settingService->set('crm_chat_image_max_mb', (int) $validated['crm_chat_image_max_mb'], 'integer', 'crm');
        }

        return redirect()->back()->with('success', 'Pengaturan global E-Commerce, Jam Operasional, Rekap Harian & Smart Cooldown CRM berhasil disimpan.');
    }

    /**
     * Kirim tes Rekap Harian CRM langsung ke Telegram Bot / Webhook n8n yang terkonfigurasi.
     */
    public function testDailyDigest(Request $request, SettingService $settingService): JsonResponse
    {
        // Simpan sementara nilai yang dikirim dari form jika user menguji sebelum klik Simpan
        if ($request->has('crm_daily_digest_telegram_bot_token')) {
            $settingService->set('crm_daily_digest_telegram_bot_token', trim((string) $request->input('crm_daily_digest_telegram_bot_token', '')), 'string', 'crm');
        }
        if ($request->has('crm_daily_digest_telegram_chat_id')) {
            $settingService->set('crm_daily_digest_telegram_chat_id', trim((string) $request->input('crm_daily_digest_telegram_chat_id', '')), 'string', 'crm');
        }
        if ($request->has('crm_daily_digest_webhook_url')) {
            $settingService->set('crm_daily_digest_webhook_url', trim((string) $request->input('crm_daily_digest_webhook_url', '')), 'string', 'crm');
        }

        $analyticsService = app(\App\Services\CrmAnalyticsService::class);
        $result = $analyticsService->sendDailyDigest(null, true, $settingService);

        if (!$result['has_target']) {
            return response()->json([
                'success' => false,
                'message' => 'Isi minimal Telegram Bot Token + Chat ID, atau Webhook URL n8n/WA terlebih dahulu.',
                'preview' => $result['payload']['formatted_text'],
            ], 422);
        }

        return response()->json([
            'success' => $result['success'],
            'sent_channels' => $result['sent_channels'],
            'errors' => $result['errors'],
            'message' => $result['success']
                ? 'Tes Rekap Harian berhasil dikirim ke: ' . implode(', ', $result['sent_channels'])
                : 'Pengiriman selesai dengan kendala: ' . implode(' | ', $result['errors']),
            'preview' => $result['payload']['formatted_text'],
        ], $result['success'] ? 200 : 502);
    }

    /**
     * Simpan pengaturan per Unit Bisnis
     */
    public function saveBusinessUnitSettings(Request $request, SettingService $settingService): RedirectResponse
    {
        if (is_array($request->input('online_warehouses'))) {
            $normalizedWarehouses = array_map(function ($row) {
                if (!is_array($row)) {
                    return $row;
                }
                if (array_key_exists('embed_map_url', $row)) {
                    $row['embed_map_url'] = Warehouse::normalizeEmbedMapUrl(
                        $row['embed_map_url'] !== null ? (string) $row['embed_map_url'] : null
                    );
                }
                return $row;
            }, $request->input('online_warehouses'));

            $request->merge(['online_warehouses' => $normalizedWarehouses]);
        }

        $validated = $request->validate([
            'business_unit_id' => 'required|exists:business_units,id',
            'online_warehouse_id' => 'nullable|exists:warehouses,id',
            'online_warehouses' => 'nullable|array',
            'online_warehouses.*.id' => 'required_with:online_warehouses|integer|exists:warehouses,id',
            'online_warehouses.*.allow_online_delivery' => 'boolean',
            'online_warehouses.*.allow_store_pickup' => 'boolean',
            'online_warehouses.*.fulfillment_priority' => 'nullable|integer|min:1|max:999',
            'online_warehouses.*.slug' => 'nullable|string|max:80',
            'online_warehouses.*.display_name' => 'nullable|string|max:150',
            'online_warehouses.*.city' => 'nullable|string|max:100',
            'online_warehouses.*.address' => 'nullable|string|max:500',
            'online_warehouses.*.phone' => 'nullable|string|max:30',
            'online_warehouses.*.whatsapp' => 'nullable|string|max:30',
            'online_warehouses.*.latitude' => 'nullable|numeric|between:-90,90',
            'online_warehouses.*.longitude' => 'nullable|numeric|between:-180,180',
            'online_warehouses.*.operating_hours' => 'nullable|string|max:100',
            'online_warehouses.*.maps_url' => 'nullable|url|max:500',
            'online_warehouses.*.embed_map_url' => 'nullable|url|max:2000',
            'default_branch_name' => 'nullable|string|max:100',
            'default_sales_id' => 'nullable|exists:employes,id',
            'default_handled_by_id' => 'nullable|exists:users,id',
            'active_categories' => 'array',
            'active_brands' => 'array',
            'brand_priority' => 'nullable|array',
            'brand_priority.*' => 'nullable|string|max:100',
        ]);

        $buId = $validated['business_unit_id'];

        // Atur multi-warehouse online store (Delivery & Pick Up)
        if (!empty($validated['online_warehouses']) && Schema::hasColumn('warehouses', 'allow_online_delivery')) {
            $hasStorefrontCols = Schema::hasColumn('warehouses', 'maps_url');

            foreach ($validated['online_warehouses'] as $whCfg) {
                $allowDelivery = !empty($whCfg['allow_online_delivery']);
                $allowPickup = !empty($whCfg['allow_store_pickup']);

                $updateData = [
                    'is_online_store' => $allowDelivery || $allowPickup,
                    'allow_online_delivery' => $allowDelivery,
                    'allow_store_pickup' => $allowPickup,
                    'fulfillment_priority' => max(1, (int) ($whCfg['fulfillment_priority'] ?? 100)),
                    'city' => isset($whCfg['city']) ? (trim((string) $whCfg['city']) ?: null) : null,
                    'address' => isset($whCfg['address']) ? (trim((string) $whCfg['address']) ?: null) : null,
                    'phone' => isset($whCfg['phone']) ? (trim((string) $whCfg['phone']) ?: null) : null,
                    'latitude' => isset($whCfg['latitude']) && is_numeric($whCfg['latitude']) ? (float) $whCfg['latitude'] : null,
                    'longitude' => isset($whCfg['longitude']) && is_numeric($whCfg['longitude']) ? (float) $whCfg['longitude'] : null,
                    'operating_hours' => isset($whCfg['operating_hours']) ? (trim((string) $whCfg['operating_hours']) ?: null) : null,
                ];

                if ($hasStorefrontCols) {
                    $rawSlug = isset($whCfg['slug']) ? trim((string) $whCfg['slug']) : '';
                    $updateData['slug'] = $rawSlug !== '' ? Str::slug($rawSlug) : null;
                    $updateData['display_name'] = isset($whCfg['display_name']) ? (trim((string) $whCfg['display_name']) ?: null) : null;
                    $updateData['whatsapp'] = isset($whCfg['whatsapp']) ? (trim((string) $whCfg['whatsapp']) ?: null) : null;
                    $updateData['maps_url'] = isset($whCfg['maps_url']) ? (trim((string) $whCfg['maps_url']) ?: null) : null;
                    $updateData['embed_map_url'] = isset($whCfg['embed_map_url'])
                        ? Warehouse::normalizeEmbedMapUrl((string) $whCfg['embed_map_url'])
                        : null;
                }

                Warehouse::where('id', (int) $whCfg['id'])
                    ->where(function ($q) use ($buId) {
                        $q->where('business_unit_id', $buId)->orWhereNull('business_unit_id');
                    })
                    ->update($updateData);
            }
        } elseif (Schema::hasColumn('warehouses', 'is_online_store') && !empty($validated['online_warehouse_id'])) {
            // Backward compatibility untuk payload legacy single warehouse
            Warehouse::where('business_unit_id', $buId)->update([
                'is_online_store' => false,
                'allow_online_delivery' => false,
                'allow_store_pickup' => false,
            ]);
            Warehouse::where('id', $validated['online_warehouse_id'])->update([
                'is_online_store' => true,
                'allow_online_delivery' => true,
                'allow_store_pickup' => true,
            ]);
        }

        $activeCategories = array_values(array_unique(array_filter(array_map('strval', $validated['active_categories'] ?? []))));
        $activeBrands = array_values(array_unique(array_filter(array_map('strval', $validated['active_brands'] ?? []))));

        $settingService->set("ecommerce_branch_{$buId}", $validated['default_branch_name'] ?? 'Banjarbaru');
        $settingService->set("ecommerce_sales_{$buId}", $validated['default_sales_id'] ?? null);
        $settingService->set("ecommerce_handled_by_{$buId}", $validated['default_handled_by_id'] ?? null);
        // Key utama yang dibaca ProductController API
        $settingService->set("ecommerce_active_categories_{$buId}", $activeCategories, 'json');
        $settingService->set("ecommerce_active_brands_{$buId}", $activeBrands, 'json');
        // Key legacy tetap disinkronkan agar kompatibel ke belakang
        $settingService->set("ecommerce_categories_{$buId}", $activeCategories, 'json');
        $settingService->set("ecommerce_brands_{$buId}", $activeBrands, 'json');

        if (array_key_exists('brand_priority', $validated) && !empty($validated['brand_priority'])) {
            CatalogMerchandisingHelper::saveBrandPriorityForBu((int) $buId, $validated['brand_priority'], $settingService);
        }

        return redirect()->back()->with('success', 'Pengaturan unit bisnis toko berhasil disimpan.');
    }

    /**
     * Simpan pengaturan Program Referral & Komisi dari halaman Pengaturan App
     */
    public function saveReferralSettings(Request $request, SettingService $settingService): RedirectResponse
    {
        $validated = $request->validate([
            'referral_is_active' => 'boolean',
            'referral_commission_type' => 'required|in:PERCENTAGE,FIXED',
            'referral_commission_rate' => 'required|numeric|min:0.01',
            'referral_reward_scope' => 'required|in:FIRST_ORDER_ONLY,ALL_ORDERS',
            'referral_max_commission_cap' => 'required|numeric|min:0',
            'referral_hold_days' => 'required|integer|min:0|max:90',
            'referral_min_withdrawal' => 'required|numeric|min:10000',
        ]);

        $settingService->set('referral_is_active', $validated['referral_is_active'] ? '1' : '0');
        $settingService->set('referral_commission_type', $validated['referral_commission_type']);
        $settingService->set('referral_commission_rate', (string) $validated['referral_commission_rate']);
        $settingService->set('referral_reward_scope', $validated['referral_reward_scope']);
        $settingService->set('referral_max_commission_cap', (string) $validated['referral_max_commission_cap']);
        $settingService->set('referral_hold_days', (string) $validated['referral_hold_days']);
        $settingService->set('referral_min_withdrawal', (string) $validated['referral_min_withdrawal']);

        return redirect()->back()->with('success', 'Pengaturan program referral & komisi berhasil disimpan.');
    }

    /**
     * Simpan pengaturan dinamis API Trade-In & Up Harga Jual Accurate dari halaman Pengaturan CRM
     */
    public function saveTradeInSettings(Request $request, SettingService $settingService): RedirectResponse
    {
        $validated = $request->validate([
            'tradein_old_business_unit_ids' => 'required|array|min:1',
            'tradein_old_business_unit_ids.*' => 'integer|exists:business_units,id',
            'tradein_old_price_source' => 'required|in:buy_fallback,buy_only',
            'tradein_old_allowed_proyeks' => 'nullable|array',
            'tradein_old_allowed_proyeks.*' => 'string|max:50',
            'tradein_target_new_allowed_proyeks' => 'nullable|array',
            'tradein_target_new_allowed_proyeks.*' => 'string|max:50',
            'tradein_target_second_allowed_proyeks' => 'nullable|array',
            'tradein_target_second_allowed_proyeks.*' => 'string|max:50',
            'tradein_old_allowed_brands' => 'nullable|array',
            'tradein_old_allowed_brands.*' => 'string|max:80',
            'tradein_target_second_allowed_brands' => 'nullable|array',
            'tradein_target_second_allowed_brands.*' => 'string|max:80',
            'tradein_target_new_allowed_brands' => 'nullable|array',
            'tradein_target_new_allowed_brands.*' => 'string|max:80',
            'tradein_group_old_devices' => 'boolean',
            'tradein_group_target_devices' => 'boolean',
            'tradein_second_price_source' => 'required|in:custom_fallback,custom_only,accurate_only',
            'tradein_second_accurate_markup_percent' => 'required|numeric|min:0|max:200',
            'tradein_second_accurate_rounding' => 'required|integer|in:0,1000,10000,50000,100000',
            'tradein_old_price_strategy' => 'required|in:min,max',
            'tradein_target_price_strategy' => 'required|in:min,max',
            'tradein_exclude_accessories' => 'boolean',
        ], [
            'tradein_old_business_unit_ids.required' => 'Pilih minimal 1 Business Unit sebagai acuan daftar HP Lama.',
            'tradein_old_business_unit_ids.min' => 'Pilih minimal 1 Business Unit sebagai acuan daftar HP Lama.',
        ]);

        $normalizeList = fn(array $list) => array_values(array_unique(array_filter(
            array_map(fn($p) => strtoupper(trim((string) $p)), $list),
            fn($p) => $p !== ''
        )));

        $oldBuIds = array_values(array_unique(array_filter(
            array_map('intval', $validated['tradein_old_business_unit_ids']),
            fn($id) => $id > 0
        )));

        $settingService->set('tradein_old_business_unit_ids', $oldBuIds, 'json');
        $settingService->set('tradein_old_price_source', $validated['tradein_old_price_source'], 'string');
        $settingService->set('tradein_old_allowed_proyeks', $normalizeList($validated['tradein_old_allowed_proyeks'] ?? []), 'json');
        $settingService->set('tradein_target_new_allowed_proyeks', $normalizeList($validated['tradein_target_new_allowed_proyeks'] ?? []), 'json');
        $settingService->set('tradein_target_second_allowed_proyeks', $normalizeList($validated['tradein_target_second_allowed_proyeks'] ?? []), 'json');
        $settingService->set('tradein_old_allowed_brands', $normalizeList($validated['tradein_old_allowed_brands'] ?? []), 'json');
        $settingService->set('tradein_target_second_allowed_brands', $normalizeList($validated['tradein_target_second_allowed_brands'] ?? []), 'json');
        $settingService->set('tradein_target_new_allowed_brands', $normalizeList($validated['tradein_target_new_allowed_brands'] ?? []), 'json');
        $settingService->set('tradein_group_old_devices', !empty($validated['tradein_group_old_devices']), 'boolean');
        $settingService->set('tradein_group_target_devices', !empty($validated['tradein_group_target_devices']), 'boolean');
        $settingService->set('tradein_second_price_source', $validated['tradein_second_price_source'], 'string');
        $settingService->set('tradein_second_accurate_markup_percent', (float) $validated['tradein_second_accurate_markup_percent'], 'float');
        $settingService->set('tradein_second_accurate_rounding', (int) $validated['tradein_second_accurate_rounding'], 'integer');
        $settingService->set('tradein_old_price_strategy', $validated['tradein_old_price_strategy'], 'string');
        $settingService->set('tradein_target_price_strategy', $validated['tradein_target_price_strategy'], 'string');
        $settingService->set('tradein_exclude_accessories', !empty($validated['tradein_exclude_accessories']), 'boolean');

        return redirect()->back()->with('success', 'Pengaturan API Trade-In & Up Harga Accurate berhasil disimpan.');
    }

    /**
     * Simpan konfigurasi AI CS Assistant (Opsi C: Hybrid Auto-Reply + Copilot + Sembunyikan Jumlah Stok).
     */
    public function saveAiCsSettings(Request $request, \App\Services\CsChatAiService $aiService): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'boolean',
            'mode' => 'required|in:copilot_only,after_hours_only,unassigned_auto',
            'model' => 'nullable|string|max:120',
            'hide_stock_quantity' => 'boolean',
            'max_consecutive_replies' => 'required|integer|min:1|max:20',
            'debounce_seconds' => 'required|integer|min:0|max:15',
            'bot_name' => 'required|string|max:80',
            'custom_instructions' => 'nullable|string|max:2000',
        ]);

        $aiService->saveConfig($validated);

        return redirect()->back()->with('success', 'Pengaturan AI CS Assistant berhasil disimpan.');
    }
}
