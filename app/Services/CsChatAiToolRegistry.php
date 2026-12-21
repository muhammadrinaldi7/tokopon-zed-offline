<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\EcommerceCoupon;
use App\Models\EcommerceFaq;
use App\Models\EcommerceFlashSale;
use App\Models\ProductAccurate;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class CsChatAiToolRegistry
{
    private const DEMO_NAME_KEYWORDS = ['LDU', 'LIVE DEMO', 'DEMO UNIT', 'DUMMY', 'DISPLAY UNIT'];

    private const DEMO_CATEGORY_KEYWORDS = ['LDU', 'DEMO', 'DUMMY'];
    public function __construct(
        private readonly OnlineStockService $onlineStockService,
        private readonly SecondUnitShowcaseService $secondUnitService,
        private readonly EcommerceCatalogExclusionService $exclusionService,
        private readonly PaylaterSimulationService $paylaterService,
        private readonly SettingService $settingService,
    ) {
    }

    /**
     * Definisi fungsi OpenAI-compatible (read-only & 100% aman untuk pelanggan publik).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getToolDefinitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'search_catalog_products',
                    'description' => 'Cari produk baru atau second yang tersedia di katalog online beserta harga dan cabang yang ready.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Kata kunci produk, contoh: iphone 15 128, samsung s24, ipad air',
                            ],
                            'condition' => [
                                'type' => 'string',
                                'enum' => ['new', 'second'],
                                'description' => 'Filter kondisi produk baru atau second (opsional).',
                            ],
                            'business_unit' => [
                                'type' => 'string',
                                'description' => 'Filter unit bisnis: syihab (baru) atau second/gsk (opsional).',
                            ],
                            'city' => [
                                'type' => 'string',
                                'description' => 'Filter kota cabang, contoh: Banjarmasin, Banjarbaru (opsional).',
                            ],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_second_unit_options',
                    'description' => 'Ambil daftar pilihan unit second siap jual per unit (Battery Health, QC, harga, cabang, IMEI disensor).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Nama model HP second, contoh: iphone 13, iphone 15 pro',
                            ],
                            'city' => [
                                'type' => 'string',
                                'description' => 'Filter kota cabang (opsional).',
                            ],
                            'max_price' => [
                                'type' => 'number',
                                'description' => 'Batas harga maksimal dalam Rupiah (opsional).',
                            ],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'search_store_faqs',
                    'description' => 'Cari jawaban resmi FAQ toko terkait garansi, iBox vs Inter, tukar tambah, cicilan, dan pengiriman.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Pertanyaan atau topik FAQ.',
                            ],
                            'category' => [
                                'type' => 'string',
                                'description' => 'Kategori FAQ opsional: harga_promo, cicilan, tukar_tambah, second_imei, garansi_kendala, umum.',
                            ],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_store_branches_and_hours',
                    'description' => 'Ambil daftar cabang toko online, alamat, kontak, jam buka per cabang, dan status operasional CS saat ini.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'city' => [
                                'type' => 'string',
                                'description' => 'Filter kota cabang (opsional).',
                            ],
                            'business_unit' => [
                                'type' => 'string',
                                'description' => 'Filter syihab atau second/gsk (opsional).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_active_promos_and_vouchers',
                    'description' => 'Ambil daftar Flash Sale dan kode kupon/voucher aktif saat ini.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => new \stdClass(),
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'simulate_paylater_installment',
                    'description' => 'Hitung simulasi cicilan PayLater (Kredivo, Akulaku, Indodana) untuk nominal harga tertentu.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'amount' => [
                                'type' => 'number',
                                'description' => 'Harga barang dalam Rupiah (wajib > 0).',
                            ],
                            'channel' => [
                                'type' => 'string',
                                'description' => 'Provider opsional: kredivo, akulaku, indodana.',
                            ],
                        ],
                        'required' => ['amount'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'estimate_tradein_buyback',
                    'description' => 'Cek estimasi harga terima beli (buyback / tukar tambah) maksimal HP lama dari database.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'device_query' => [
                                'type' => 'string',
                                'description' => 'Tipe HP lama pelanggan, contoh: iphone 12 128',
                            ],
                        ],
                        'required' => ['device_query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'escalate_to_human_cs',
                    'description' => 'Panggil fungsi ini jika pelanggan meminta admin manusia, mengirim bukti transfer, komplain garansi spesifik, atau negosiasi harga khusus.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'reason' => [
                                'type' => 'string',
                                'description' => 'Alasan eskalasi ke CS manusia.',
                            ],
                        ],
                        'required' => ['reason'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Eksekusi 1 tool pelanggan dan kembalikan JSON string terverifikasi server.
     */
    public function executeTool(
        string $name,
        array $args,
        Conversation $conv,
        bool $hideStockQty,
        bool &$didEscalate
    ): string {
        $result = match ($name) {
            'search_catalog_products' => $this->searchCatalogProducts($args, $conv, $hideStockQty),
            'get_second_unit_options' => $this->getSecondUnitOptions($args, $conv),
            'search_store_faqs' => $this->searchStoreFaqs($args, $conv),
            'get_store_branches_and_hours' => $this->getStoreBranchesAndHours($args),
            'get_active_promos_and_vouchers' => $this->getActivePromosAndVouchers($conv, $hideStockQty),
            'simulate_paylater_installment' => $this->simulatePaylater($args),
            'estimate_tradein_buyback' => $this->estimateTradeInBuyback($args),
            'escalate_to_human_cs' => $this->escalateToHuman($args, $didEscalate),
            default => ['error' => "Tool '{$name}' tidak dikenali."],
        };

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * Fallback konteks server-side jika provider upstream menolak parameter `tools` (HTTP 400/422).
     */
    public function buildFallbackContext(string $customerText, Conversation $conv, bool $hideStockQty): string
    {
        $dummy = false;
        $sections = [
            'FAQ TOKO' => $this->searchStoreFaqs(['query' => $customerText], $conv),
            'PRODUK TERKAIT' => $this->searchCatalogProducts(['query' => $customerText], $conv, $hideStockQty),
            'CABANG & JAM OPERASIONAL' => $this->getStoreBranchesAndHours([]),
            'PROMO & VOUCHER AKTIF' => $this->getActivePromosAndVouchers($conv, $hideStockQty),
        ];

        $text = "DATA SERVER TERVERIFIKASI (MODE FALLBACK TANPA TOOL CALL):\n";
        foreach ($sections as $label => $data) {
            $text .= "\n[{$label}]\n" . (json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') . "\n";
        }

        return $text;
    }

    /**
     * @return array<string, mixed>
     */
    private function searchCatalogProducts(array $args, Conversation $conv, bool $hideStockQty): array
    {
        $rawQuery = trim((string) ($args['query'] ?? ''));
        $condition = strtolower(trim((string) ($args['condition'] ?? '')));
        $city = trim((string) ($args['city'] ?? ''));
        $buIds = $this->resolveBuIds($args['business_unit'] ?? null);

        $deliveryWarehouses = $this->onlineStockService->getOnlineWarehouses(
            !empty($buIds) ? $buIds : null,
            'delivery',
            $city !== '' ? [$city] : null
        );
        $pickupWarehouses = $this->onlineStockService->getOnlineWarehouses(
            !empty($buIds) ? $buIds : null,
            'pickup',
            $city !== '' ? [$city] : null
        );

        $deliveryWhIds = $deliveryWarehouses->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pickupWhIds = $pickupWarehouses->pluck('id')->map(fn ($id) => (int) $id)->all();
        $allWhMap = $deliveryWarehouses->concat($pickupWarehouses)->keyBy('id');

        if (empty($deliveryWhIds) && empty($pickupWhIds)) {
            return [
                'found' => 0,
                'products' => [],
                'note' => 'Belum ada cabang online yang cocok dengan filter lokasi tersebut.',
            ];
        }

        $query = ProductAccurate::query()
            ->with('businessUnit:id,code,name,mobile_display_name,mobile_category')
            ->where(function ($q) {
                $q->whereNull('product_accurates.is_addon')
                    ->orWhere('product_accurates.is_addon', false)
                    ->orWhere('product_accurates.is_addon', 0);
            });

        if (!empty($buIds)) {
            $query->whereIn('product_accurates.business_unit_id', $buIds);
        } else {
            $query->whereHas('businessUnit', fn ($buQ) => $buQ->where('is_active', true)->where('is_visible_mobile', true));
        }

        $this->applyCurationFilters($query, $buIds);
        $this->exclusionService->applyToProductQuery($query, 'product_accurates');
        $this->applyDemoUnitGuard($query, 'product_accurates');

        if ($condition === 'second') {
            $query->where(function ($q) {
                $q->where('product_accurates.business_unit_id', 2)
                    ->orWhereRaw("UPPER(COALESCE(product_accurates.name, '')) LIKE '%HP 2ND%'")
                    ->orWhereRaw("UPPER(COALESCE(product_accurates.categoryName, '')) LIKE '%SECOND%'");
            });
        } elseif ($condition === 'new') {
            $query->where(function ($q) {
                $q->where('product_accurates.business_unit_id', '!=', 2)
                    ->whereRaw("UPPER(COALESCE(product_accurates.categoryName, '')) NOT LIKE '%SECOND%'");
            });
        }

        $tokens = $this->tokenizeSearch($rawQuery);
        foreach ($tokens as $token) {
            $like = '%' . mb_strtolower($token) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw("LOWER(COALESCE(product_accurates.name, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(product_accurates.brandName, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(product_accurates.categoryName, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(product_accurates.proyek, '')) LIKE ?", [$like]);
            });
        }

        $candidates = $query->orderByDesc('id')->limit(80)->get();
        if ($candidates->isEmpty()) {
            return [
                'found' => 0,
                'products' => [],
                'note' => 'Produk tidak ditemukan atau sedang kosong di katalog online.',
            ];
        }

        $secondIds = [];
        $normalIds = [];
        foreach ($candidates as $p) {
            if ($this->secondUnitService->isSecondProduct($p) && (bool) $p->has_sn) {
                $secondIds[] = (int) $p->id;
            } else {
                $normalIds[] = (int) $p->id;
            }
        }

        $atpMap = $this->onlineStockService->getBatchAvailableStock($normalIds, $deliveryWhIds, $pickupWhIds);
        $secondMap = $this->secondUnitService->getBatchPricedSecondMetrics($secondIds, $deliveryWhIds, $pickupWhIds);

        $wantsBaseModel = preg_match('/\b(biasa|reguler|regular|standar|standard|polos)\b/i', $rawQuery) === 1;
        $hasExactBaseMatch = false;
        $groups = [];

        foreach ($candidates as $p) {
            $isSecond = $this->secondUnitService->isSecondProduct($p);
            $isSecondSer = $isSecond && (bool) $p->has_sn;
            $metrics = $isSecondSer ? ($secondMap[$p->id] ?? null) : ($atpMap[$p->id] ?? null);

            if (!$metrics) {
                continue;
            }

            $deliveryStock = (int) ($metrics['delivery_stock'] ?? 0);
            $pickupStock = (int) ($metrics['pickup_stock_total'] ?? 0);
            if ($deliveryStock <= 0 && $pickupStock <= 0) {
                continue;
            }

            $basePrice = $isSecondSer ? (float) ($metrics['min_price'] ?? 0) : (float) $p->base_price;
            if ($basePrice <= 0) {
                continue;
            }

            $branchNames = [];
            $branchCities = [];
            $skuBranchQtyMap = [];
            foreach (($metrics['per_warehouse'] ?? []) as $whId => $qty) {
                $qtyInt = (int) $qty;
                if ($qtyInt <= 0) {
                    continue;
                }
                $wh = $allWhMap->get((int) $whId);
                if (!$wh) {
                    continue;
                }
                $branchNames[] = $wh->name;
                if (!empty($wh->city)) {
                    $branchCities[] = $wh->city;
                }
                if (!$hideStockQty) {
                    $skuBranchQtyMap[(int) $whId] = [
                        'branch_name' => $wh->name,
                        'city' => $wh->city,
                        'qty' => $qtyInt,
                    ];
                }
            }

            $minPrice = $isSecondSer ? (float) ($metrics['min_price'] ?? $basePrice) : $basePrice;
            $maxPrice = $isSecondSer ? max($minPrice, (float) ($metrics['max_price'] ?? $minPrice)) : $basePrice;
            $hasVariedPrice = $isSecondSer && (bool) ($metrics['has_varied_price'] ?? false);

            $parsed = ProductAccurate::parseTradeInAttributes($p->name, $p->proyek, $p->business_unit_id);
            $groupKey = ($isSecond ? 'second|' : 'new|') . $parsed['group_key'];
            $baseDisplayName = trim((string) ($parsed['short_name'] !== '' ? $parsed['short_name'] : $p->name));
            if ($isSecond && !preg_match('/^(HP\s+2ND|HP\s+SECOND|SECOND)/i', $baseDisplayName)) {
                $baseDisplayName = 'Second ' . $baseDisplayName;
            }
            $modelText = trim((string) ($parsed['model'] !== '' ? $parsed['model'] : $baseDisplayName));
            $color = trim((string) ($parsed['color'] ?? ''));

            if (!isset($groups[$groupKey])) {
                $isSubVariant = preg_match('/\b(ultra|plus|fe|pro|max|mini|air|lite|fold|flip|note)\b|\+/i', $modelText) === 1;
                if (!$isSubVariant) {
                    $hasExactBaseMatch = true;
                }

                $groups[$groupKey] = [
                    'id' => $p->id,
                    'name' => $baseDisplayName,
                    'brand' => $p->brandName,
                    'category' => $p->categoryName,
                    'condition' => $isSecond ? 'second' : 'new',
                    'proyek' => $p->proyek,
                    'colors' => [],
                    'price_label' => '',
                    'availability' => 'Tersedia (Ready)',
                    'available_branches' => [],
                    'available_cities' => [],
                    'supports_pickup' => false,
                    'supports_delivery' => false,
                    '_min_price' => $minPrice,
                    '_max_price' => $maxPrice,
                    '_has_varied_price' => $hasVariedPrice,
                    '_delivery_stock' => 0,
                    '_pickup_stock' => 0,
                    '_branch_qty_map' => [],
                    '_is_sub_variant' => $isSubVariant,
                ];
            }

            if ($color !== '') {
                $groups[$groupKey]['colors'][] = $color;
            }
            $groups[$groupKey]['available_branches'] = array_merge($groups[$groupKey]['available_branches'], $branchNames);
            $groups[$groupKey]['available_cities'] = array_merge($groups[$groupKey]['available_cities'], $branchCities);
            $groups[$groupKey]['supports_pickup'] = $groups[$groupKey]['supports_pickup'] || ($pickupStock > 0);
            $groups[$groupKey]['supports_delivery'] = $groups[$groupKey]['supports_delivery'] || ($deliveryStock > 0);
            $groups[$groupKey]['_min_price'] = min($groups[$groupKey]['_min_price'], $minPrice);
            $groups[$groupKey]['_max_price'] = max($groups[$groupKey]['_max_price'], $maxPrice);
            $groups[$groupKey]['_has_varied_price'] = $groups[$groupKey]['_has_varied_price'] || $hasVariedPrice;
            $groups[$groupKey]['_delivery_stock'] += $deliveryStock;
            $groups[$groupKey]['_pickup_stock'] += $pickupStock;

            if (!$hideStockQty) {
                foreach ($skuBranchQtyMap as $whId => $detail) {
                    if (!isset($groups[$groupKey]['_branch_qty_map'][$whId])) {
                        $groups[$groupKey]['_branch_qty_map'][$whId] = $detail;
                    } else {
                        $groups[$groupKey]['_branch_qty_map'][$whId]['qty'] += $detail['qty'];
                    }
                }
            }
        }

        $scoredGroups = [];
        foreach ($groups as $group) {
            $group['colors'] = array_values(array_unique($group['colors']));
            $group['available_branches'] = array_values(array_unique($group['available_branches']));
            $group['available_cities'] = array_values(array_unique($group['available_cities']));

            $hasVaried = $group['_has_varied_price'] || ($group['_min_price'] !== $group['_max_price']);
            $group['price_label'] = $hasVaried
                ? 'Mulai dari Rp ' . number_format($group['_min_price'], 0, ',', '.')
                : 'Rp ' . number_format($group['_min_price'], 0, ',', '.');

            if (!$hideStockQty) {
                $group['available_count'] = max($group['_delivery_stock'], $group['_pickup_stock']);
                $group['branch_details'] = array_values($group['_branch_qty_map']);
            }

            $score = 0;
            if ($wantsBaseModel && !$group['_is_sub_variant']) {
                $score += 100;
            }
            $nameLower = mb_strtolower($group['name']);
            foreach ($tokens as $token) {
                if (str_contains($nameLower, mb_strtolower($token))) {
                    $score += 10;
                }
            }
            $score += min(count($group['available_branches']), 5);

            $group['_score'] = $score;
            $scoredGroups[] = $group;
        }

        usort($scoredGroups, static function (array $a, array $b): int {
            if ($a['_score'] !== $b['_score']) {
                return $b['_score'] <=> $a['_score'];
            }

            return $a['_min_price'] <=> $b['_min_price'];
        });

        $results = [];
        foreach (array_slice($scoredGroups, 0, 6) as $group) {
            unset(
                $group['_min_price'],
                $group['_max_price'],
                $group['_has_varied_price'],
                $group['_delivery_stock'],
                $group['_pickup_stock'],
                $group['_branch_qty_map'],
                $group['_is_sub_variant'],
                $group['_score']
            );
            $results[] = $group;
        }

        $payload = [
            'found' => count($results),
            'products' => $results,
            'hide_stock_quantity_policy' => $hideStockQty,
        ];

        if ($wantsBaseModel && !$hasExactBaseMatch && !empty($results)) {
            $payload['note'] = 'Varian biasa/reguler yang dicari tidak tersedia di stok ready saat ini. Daftar produk di bawah adalah varian seri terdekat yang ready.';
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function getSecondUnitOptions(array $args, Conversation $conv): array
    {
        $rawQuery = trim((string) ($args['query'] ?? ''));
        $city = mb_strtolower(trim((string) ($args['city'] ?? '')));
        $maxPrice = isset($args['max_price']) && is_numeric($args['max_price']) ? (float) $args['max_price'] : null;

        $query = ProductAccurate::query()
            ->with('businessUnit:id,code,name,mobile_category')
            ->where('has_sn', true)
            ->where(function ($q) {
                $q->where('business_unit_id', 2)
                    ->orWhereRaw("UPPER(COALESCE(name, '')) LIKE '%HP 2ND%'")
                    ->orWhereRaw("UPPER(COALESCE(categoryName, '')) LIKE '%SECOND%'");
            });

        $this->applyCurationFilters($query, []);
        $this->exclusionService->applyToProductQuery($query, 'product_accurates');
        $this->applyDemoUnitGuard($query, 'product_accurates');

        foreach ($this->tokenizeSearch($rawQuery) as $token) {
            $like = '%' . mb_strtolower($token) . '%';
            $query->whereRaw("LOWER(COALESCE(product_accurates.name, '')) LIKE ?", [$like]);
        }

        $products = $query->orderByDesc('id')->limit(6)->get();
        $options = [];

        foreach ($products as $product) {
            $units = $this->secondUnitService->getAvailableUnitsForProduct($product);
            foreach ($units as $unit) {
                if ($city !== '' && mb_strtolower((string) ($unit['city'] ?? '')) !== $city) {
                    continue;
                }
                if ($maxPrice !== null && (float) ($unit['price'] ?? 0) > $maxPrice) {
                    continue;
                }

                $options[] = [
                    'unit_code' => $unit['unit_code'] ?? null,
                    'product_name' => $product->name,
                    'masked_imei' => $unit['masked_imei'] ?? null,
                    'formatted_price' => $unit['formatted_price'] ?? null,
                    'branch_name' => $unit['warehouse_name'] ?? null,
                    'city' => $unit['city'] ?? null,
                    'battery_health' => $unit['battery_health'] ?? null,
                    'qc_status' => $unit['qc_status'] ?? null,
                ];

                if (count($options) >= 8) {
                    break 2;
                }
            }
        }

        return [
            'found' => count($options),
            'units' => $options,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchStoreFaqs(array $args, Conversation $conv): array
    {
        if (!Schema::hasTable('ecommerce_faqs')) {
            return ['faqs' => []];
        }

        $rawQuery = trim((string) ($args['query'] ?? ''));
        $category = trim((string) ($args['category'] ?? ''));

        $query = EcommerceFaq::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($category !== '') {
            $query->where('category', $category);
        }

        $tokens = $this->tokenizeSearch($rawQuery);
        if (!empty($tokens)) {
            $query->where(function ($sub) use ($tokens) {
                foreach ($tokens as $token) {
                    $like = '%' . mb_strtolower($token) . '%';
                    $sub->orWhereRaw("LOWER(COALESCE(question, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(answer, '')) LIKE ?", [$like]);
                }
            });
        }

        $rows = $query->limit(6)->get(['category', 'question', 'answer']);

        return [
            'faqs' => $rows->map(fn (EcommerceFaq $faq) => [
                'category' => $faq->category,
                'question' => $faq->question,
                'answer' => $faq->answer,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getStoreBranchesAndHours(array $args): array
    {
        $city = trim((string) ($args['city'] ?? ''));
        $buIds = $this->resolveBuIds($args['business_unit'] ?? null);

        $warehouses = $this->onlineStockService->getOnlineWarehouses(
            !empty($buIds) ? $buIds : null,
            'any',
            $city !== '' ? [$city] : null
        );

        $op = CrmAnalyticsService::getOperationalHoursStatus();

        return [
            'cs_operational_hours' => [
                'is_online_now' => $op['is_online'],
                'hours_label' => $op['hours_label'],
                'status_text' => $op['status_text'],
            ],
            'branches' => $warehouses->map(fn (Warehouse $wh) => [
                'name' => $wh->name,
                'city' => $wh->city,
                'address' => $wh->address,
                'phone' => $wh->phone,
                'operating_hours' => $wh->operating_hours,
                'supports_pickup' => (bool) $wh->allow_store_pickup,
                'supports_delivery' => (bool) $wh->allow_online_delivery,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getActivePromosAndVouchers(Conversation $conv, bool $hideStockQty): array
    {
        $flashItems = [];
        if (Schema::hasTable('ecommerce_flash_sales') && Schema::hasTable('ecommerce_flash_sale_items')) {
            $now = now();
            $sale = EcommerceFlashSale::query()
                ->where('is_active', true)
                ->where('start_time', '<=', $now)
                ->where('end_time', '>=', $now)
                ->with('items.productAccurate')
                ->latest('start_time')
                ->first();

            if ($sale) {
                foreach ($sale->items->where('is_active', true) as $item) {
                    $prod = $item->productAccurate;
                    if (!$prod || $this->exclusionService->isProductExcluded($prod) || $this->isDemoProduct($prod)) {
                        continue;
                    }
                    $avail = max(0, (int) $item->quota_stock - (int) $item->sold_stock);
                    if ($avail <= 0) {
                        continue;
                    }
                    $entry = [
                        'title' => $sale->title,
                        'product_name' => $prod->name,
                        'flash_sale_price' => 'Rp ' . number_format((float) $item->flash_sale_price, 0, ',', '.'),
                        'ends_at' => $sale->end_time?->format('d M Y H:i'),
                        'availability' => 'Promo Aktif',
                    ];
                    if (!$hideStockQty) {
                        $entry['remaining_quota'] = $avail;
                    }
                    $flashItems[] = $entry;
                    if (count($flashItems) >= 8) {
                        break;
                    }
                }
            }
        }

        $coupons = [];
        if (Schema::hasTable('ecommerce_coupons')) {
            $coupons = EcommerceCoupon::query()
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('end_date')->orWhere('end_date', '>=', now());
                })
                ->latest('id')
                ->limit(8)
                ->get(['code', 'title', 'type', 'discount_value', 'min_purchase_amount', 'end_date'])
                ->map(fn (EcommerceCoupon $c) => [
                    'code' => $c->code,
                    'title' => $c->title,
                    'type' => $c->type,
                    'discount_value' => (float) $c->discount_value,
                    'min_purchase_amount' => (float) $c->min_purchase_amount,
                    'valid_until' => $c->end_date?->format('d M Y'),
                ])->values()->all();
        }

        return [
            'flash_sales' => $flashItems,
            'vouchers' => $coupons,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function simulatePaylater(array $args): array
    {
        $amount = (float) ($args['amount'] ?? 0);
        if ($amount <= 0) {
            return ['error' => 'Nominal harga harus lebih besar dari 0 untuk simulasi cicilan.'];
        }

        $rawChannel = trim((string) ($args['channel'] ?? ''));
        $channels = PaylaterSimulationService::SUPPORTED_CHANNELS;
        if ($rawChannel !== '' && $this->paylaterService->isValidChannel($rawChannel)) {
            $channels = [$this->paylaterService->normalizeChannelCode($rawChannel)];
        }

        $sim = $this->paylaterService->simulateMultiple($channels, $amount);

        return [
            'amount' => $amount,
            'formatted_amount' => $this->paylaterService->formatRupiah($amount),
            'simulations' => $sim,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function estimateTradeInBuyback(array $args): array
    {
        $rawQuery = trim((string) ($args['device_query'] ?? ''));
        if ($rawQuery === '') {
            return ['devices' => []];
        }

        $query = ProductAccurate::query()
            ->where('buy_price', '>', 0);

        foreach ($this->tokenizeSearch($rawQuery) as $token) {
            $like = '%' . mb_strtolower($token) . '%';
            $query->whereRaw("LOWER(COALESCE(name, '')) LIKE ?", [$like]);
        }

        $rows = $query->orderByDesc('buy_price')
            ->limit(6)
            ->get(['name', 'brandName', 'buy_price']);

        return [
            'devices' => $rows->map(fn (ProductAccurate $p) => [
                'name' => $p->name,
                'brand' => $p->brandName,
                'max_buyback_estimate' => (int) $p->buy_price,
                'formatted_estimate' => 'Rp ' . number_format((int) $p->buy_price, 0, ',', '.'),
            ])->values()->all(),
            'disclaimer' => 'Ini hanya estimasi harga terima maksimal; nilai akhir mengikuti hasil pengecekan fisik (QC) di cabang.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function escalateToHuman(array $args, bool &$didEscalate): array
    {
        $didEscalate = true;

        return [
            'escalated' => true,
            'reason' => trim((string) ($args['reason'] ?? 'Pelanggan membutuhkan bantuan langsung CS manusia.')),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function resolveBuIds(mixed $raw): array
    {
        if ($raw === null || trim((string) $raw) === '' || !Schema::hasTable('business_units')) {
            return [];
        }

        $lower = strtolower(trim((string) $raw));
        if (in_array($lower, ['1', 'syihab', 'baru', 'syb'], true)) {
            $id = BusinessUnit::whereRaw('LOWER(code) = ?', ['syihab'])->value('id');
            return $id ? [(int) $id] : [1];
        }
        if (in_array($lower, ['2', 'gsk', 'second', 'bekas'], true)) {
            $id = BusinessUnit::whereRaw('LOWER(code) = ?', ['second'])->value('id');
            return $id ? [(int) $id] : [2];
        }

        return is_numeric($lower) ? [(int) $lower] : [];
    }

    private function applyDemoUnitGuard(Builder $query, string $table = 'product_accurates'): void
    {
        foreach (self::DEMO_NAME_KEYWORDS as $kw) {
            $query->whereRaw("UPPER(COALESCE({$table}.name, '')) NOT LIKE ?", ['%' . $kw . '%']);
        }
        foreach (self::DEMO_CATEGORY_KEYWORDS as $kw) {
            $query->whereRaw("UPPER(COALESCE({$table}.categoryName, '')) NOT LIKE ?", ['%' . $kw . '%']);
        }
    }

    private function isDemoProduct(ProductAccurate $product): bool
    {
        $nameUpper = strtoupper((string) ($product->name ?? ''));
        foreach (self::DEMO_NAME_KEYWORDS as $kw) {
            if (str_contains($nameUpper, $kw)) {
                return true;
            }
        }

        $categoryUpper = strtoupper((string) ($product->categoryName ?? ''));
        foreach (self::DEMO_CATEGORY_KEYWORDS as $kw) {
            if (str_contains($categoryUpper, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>|null
     */
    private function getActiveCategoriesForBu(int $buId): ?array
    {
        if (!Schema::hasTable('settings')) {
            return null;
        }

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
     * @return array<int, string>|null
     */
    private function getActiveBrandsForBu(int $buId): ?array
    {
        if (!Schema::hasTable('settings')) {
            return null;
        }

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
     * @param  array<int, mixed>  $values
     */
    private function applyCaseInsensitiveIn(Builder $query, string $column, array $values): void
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn ($v) => mb_strtolower(trim((string) $v)), $values),
            static fn (string $v) => $v !== ''
        )));

        if (empty($normalized)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($normalized), '?'));
        $query->whereRaw("LOWER(TRIM(COALESCE({$column}, ''))) IN ({$placeholders})", $normalized);
    }

    /**
     * @param  array<int, int>  $businessUnitIds
     */
    private function applyCurationFilters(Builder $query, array $businessUnitIds): void
    {
        if (!Schema::hasTable('business_units')) {
            return;
        }

        $targetBus = !empty($businessUnitIds)
            ? BusinessUnit::whereIn('id', $businessUnitIds)->get()
            : BusinessUnit::where('is_active', true)->where('is_visible_mobile', true)->get();

        if ($targetBus->isEmpty()) {
            return;
        }

        $query->where(function ($rootQ) use ($targetBus) {
            foreach ($targetBus as $bu) {
                $cats = $this->getActiveCategoriesForBu((int) $bu->id);
                $brands = $this->getActiveBrandsForBu((int) $bu->id);

                $rootQ->orWhere(function ($buQ) use ($bu, $cats, $brands) {
                    $buQ->where('product_accurates.business_unit_id', $bu->id);

                    if ($cats !== null) {
                        $this->applyCaseInsensitiveIn($buQ, 'product_accurates.categoryName', $cats);
                    }
                    if ($brands !== null) {
                        $this->applyCaseInsensitiveIn($buQ, 'product_accurates.brandName', $brands);
                    }
                });
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function tokenizeSearch(string $text): array
    {
        $stopWords = [
            'apakah', 'ready', 'kak', 'min', 'ada', 'yg', 'yang', 'di', 'ke', 'berapa',
            'harga', 'stok', 'stock', 'unit', 'cabang', 'mana', 'bisa', 'mau', 'tanya',
            'halo', 'hai', 'gan', 'lah', 'dong', 'aja', 'saja', 'sih', 'nih', 'deh',
            'ya', 'yaa', 'yah', 'kah', 'nya', 'tuh', 'mah', 'coba', 'tolong', 'info',
            'infonya', 'biasa', 'reguler', 'regular', 'standar', 'standard', 'polos',
        ];
        $clean = preg_replace('/[^a-zA-Z0-9\s]/', ' ', mb_strtolower($text)) ?? '';
        $parts = array_values(array_filter(preg_split('/\s+/', trim($clean)) ?: []));

        $filtered = [];
        foreach ($parts as $p) {
            if (strlen($p) >= 2 && !in_array($p, $stopWords, true)) {
                $filtered[] = $p;
            }
        }

        return array_slice($filtered, 0, 5);
    }
}
