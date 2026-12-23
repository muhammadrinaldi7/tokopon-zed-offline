<?php

namespace App\Services;

use App\Models\Warehouse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StoreAboutProfileService
{
    public const KEY_PROFILE = 'storefront_about_profile';
    public const KEY_SOCIALS = 'storefront_social_links';
    public const KEY_PAYMENTS = 'storefront_payment_showcase';
    public const KEY_HIGHLIGHTS_CONTACT = 'storefront_about_highlights_contact';

    public const SOCIAL_PLATFORMS = [
        ['key' => 'instagram', 'label' => 'Instagram'],
        ['key' => 'tiktok', 'label' => 'TikTok'],
        ['key' => 'facebook', 'label' => 'Facebook'],
        ['key' => 'youtube', 'label' => 'YouTube'],
        ['key' => 'whatsapp', 'label' => 'WhatsApp Channel / CS'],
        ['key' => 'shopee', 'label' => 'Shopee'],
        ['key' => 'tokopedia', 'label' => 'Tokopedia'],
        ['key' => 'threads', 'label' => 'Threads'],
        ['key' => 'x', 'label' => 'X (Twitter)'],
        ['key' => 'website', 'label' => 'Website'],
    ];

    public const PAYMENT_CATEGORIES = [
        'bank_transfer' => 'Transfer Bank',
        'qris_ewallet' => 'QRIS & E-Wallet',
        'installment' => 'Cicilan & Paylater',
        'in_store' => 'Pembayaran di Toko',
    ];

    public const HIGHLIGHT_ICONS = [
        ['key' => 'shield', 'label' => 'Perisai (Garansi)'],
        ['key' => 'award', 'label' => 'Penghargaan (Original)'],
        ['key' => 'repeat', 'label' => 'Tukar Tambah'],
        ['key' => 'store', 'label' => 'Toko Fisik'],
        ['key' => 'truck', 'label' => 'Pengiriman'],
        ['key' => 'sparkles', 'label' => 'Unggulan'],
        ['key' => 'check-circle', 'label' => 'Terverifikasi / QC'],
        ['key' => 'headphones', 'label' => 'Layanan CS'],
    ];

    public function __construct(
        protected SettingService $settingService
    ) {}

    public function getDefaultProfile(): array
    {
        return [
            'brand_name' => 'Syihab & GSK Store',
            'tagline' => 'Pusat Gadget Baru & Second Bergaransi di Kalimantan Selatan',
            'headline' => 'Belanja Gadget Aman, Transparan, dan Bergaransi Resmi',
            'founded_year' => '2018',
            'story' => 'Syihab Store dan GSK Store hadir melayani kebutuhan smartphone, tablet, dan aksesoris original dengan standar layanan transparan. Untuk unit baru kami menjamin garansi resmi, sedangkan untuk unit second setiap perangkat melewati pengecekan QC menyeluruh dan dilengkapi laporan kondisi yang jujur.',
            'vision' => 'Menjadi destinasi retail gadget paling terpercaya di Kalimantan Selatan dengan pengalaman belanja online dan offline yang terintegrasi.',
            'mission' => 'Menyediakan produk original berkualitas, harga kompetitif, proses tukar tambah yang mudah, serta layanan purna jual yang responsif.',
            'hero_image_url' => null,
            'stats' => [
                ['label' => 'Unit Terjual', 'value' => '10.000+'],
                ['label' => 'Pelanggan Puas', 'value' => '9.500+'],
                ['label' => 'Rating Google', 'value' => '4.9/5'],
                ['label' => 'QC Transparan', 'value' => '100%'],
            ],
        ];
    }

    public function getDefaultSocials(): array
    {
        return [
            [
                'id' => 'soc-instagram',
                'platform' => 'instagram',
                'label' => 'Instagram',
                'handle' => '@syihabstore.id',
                'url' => 'https://instagram.com/syihabstore.id',
                'description' => 'Update stok terbaru, promo kilat & info cabang.',
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'id' => 'soc-tiktok',
                'platform' => 'tiktok',
                'label' => 'TikTok',
                'handle' => '@syihabstore.id',
                'url' => 'https://tiktok.com/@syihabstore.id',
                'description' => 'Video review singkat, unboxing & tips gadget.',
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'id' => 'soc-whatsapp',
                'platform' => 'whatsapp',
                'label' => 'WhatsApp CS',
                'handle' => '0811-5600-6464',
                'url' => 'https://wa.me/6281156006464',
                'description' => 'Konsultasi stok, harga & tukar tambah cepat.',
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];
    }

    public function getDefaultPaymentShowcase(): array
    {
        return [
            [
                'id' => 'pay-bca',
                'category' => 'bank_transfer',
                'name' => 'Transfer Bank BCA',
                'description' => 'Verifikasi cepat selama jam operasional toko.',
                'logo_url' => null,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'id' => 'pay-mandiri',
                'category' => 'bank_transfer',
                'name' => 'Transfer Bank Mandiri',
                'description' => 'Mendukung transfer m-banking & antar bank.',
                'logo_url' => null,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'id' => 'pay-qris',
                'category' => 'qris_ewallet',
                'name' => 'QRIS',
                'description' => 'Bayar praktis dari seluruh m-banking & e-wallet.',
                'logo_url' => null,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'id' => 'pay-kredivo',
                'category' => 'installment',
                'name' => 'Kredivo / Paylater',
                'description' => 'Cicilan fleksibel tersedia di toko & online.',
                'logo_url' => null,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'id' => 'pay-instore',
                'category' => 'in_store',
                'name' => 'Tunai & Debit EDC',
                'description' => 'Tersedia di seluruh cabang Syihab & GSK Store.',
                'logo_url' => null,
                'is_active' => true,
                'sort_order' => 5,
            ],
        ];
    }

    public function getDefaultHighlightsAndContact(): array
    {
        return [
            'highlights' => [
                [
                    'id' => 'hl-original',
                    'icon' => 'shield',
                    'title' => '100% Original & Bergaransi',
                    'description' => 'Produk baru bergaransi resmi dan unit second dilindungi garansi toko.',
                    'is_active' => true,
                    'sort_order' => 1,
                ],
                [
                    'id' => 'hl-qc',
                    'icon' => 'check-circle',
                    'title' => 'QC Transparan HP Second',
                    'description' => 'Setiap unit second diperiksa menyeluruh lengkap dengan foto fisik asli & kondisi baterai.',
                    'is_active' => true,
                    'sort_order' => 2,
                ],
                [
                    'id' => 'hl-tradein',
                    'icon' => 'repeat',
                    'title' => 'Tukar Tambah Instan',
                    'description' => 'Estimasi harga transparan dan proses upgrade cepat langsung di cabang.',
                    'is_active' => true,
                    'sort_order' => 3,
                ],
                [
                    'id' => 'hl-pickup',
                    'icon' => 'store',
                    'title' => 'Bisa Ambil di Toko',
                    'description' => 'Pesan online dan ambil langsung di cabang terdekat tanpa antre.',
                    'is_active' => true,
                    'sort_order' => 4,
                ],
            ],
            'contact' => [
                'whatsapp' => '6281156006464',
                'phone' => '0811-5600-6464',
                'email' => 'cs@syihabstore.id',
                'operating_hours' => 'Setiap Hari: 09.00 - 22.00 WITA',
                'head_office_address' => 'Jl. Ahmad Yani KM 35, Loktabat Utara, Kec. Banjarbaru Utara, Kota Banjarbaru, Kalimantan Selatan',
                'maps_url' => 'https://maps.app.goo.gl/iLoX664nqKY3JDgv8',
            ],
        ];
    }

    public function getFullConfig(): array
    {
        $rawProfile = $this->readJson(self::KEY_PROFILE);
        $rawSocials = $this->readJson(self::KEY_SOCIALS);
        $rawPayments = $this->readJson(self::KEY_PAYMENTS);
        $rawHlContact = $this->readJson(self::KEY_HIGHLIGHTS_CONTACT);

        $defaultsHlContact = $this->getDefaultHighlightsAndContact();

        $profile = is_array($rawProfile)
            ? array_merge($this->getDefaultProfile(), $rawProfile)
            : $this->getDefaultProfile();

        $socials = is_array($rawSocials) ? $rawSocials : $this->getDefaultSocials();
        $payments = is_array($rawPayments) ? $rawPayments : $this->getDefaultPaymentShowcase();

        $highlights = (is_array($rawHlContact) && isset($rawHlContact['highlights']) && is_array($rawHlContact['highlights']))
            ? $rawHlContact['highlights']
            : $defaultsHlContact['highlights'];

        $contact = (is_array($rawHlContact) && isset($rawHlContact['contact']) && is_array($rawHlContact['contact']))
            ? array_merge($defaultsHlContact['contact'], $rawHlContact['contact'])
            : $defaultsHlContact['contact'];

        $hasCustomData = $rawProfile !== null
            || $rawSocials !== null
            || $rawPayments !== null
            || $rawHlContact !== null;

        return [
            'profile' => $profile,
            'socials' => $this->sortItems($socials),
            'payment_showcase' => $this->sortItems($payments),
            'highlights' => $this->sortItems($highlights),
            'contact' => $contact,
            'has_custom_data' => $hasCustomData,
        ];
    }

    public function getPublicPayload(): array
    {
        $full = $this->getFullConfig();

        $activeSocials = array_values(array_filter($full['socials'], fn($s) => !empty($s['is_active'])));
        $activePayments = array_values(array_filter($full['payment_showcase'], fn($p) => !empty($p['is_active'])));
        $activeHighlights = array_values(array_filter($full['highlights'], fn($h) => !empty($h['is_active'])));

        $groupedPayments = [];
        foreach (self::PAYMENT_CATEGORIES as $catKey => $catLabel) {
            $items = array_values(array_filter(
                $activePayments,
                fn($p) => ($p['category'] ?? '') === $catKey
            ));
            if (!empty($items)) {
                $groupedPayments[] = [
                    'category' => $catKey,
                    'label' => $catLabel,
                    'items' => $items,
                ];
            }
        }

        $activeStoresCount = 0;
        if (Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'is_online_store')) {
            $activeStoresCount = Warehouse::query()->where('is_online_store', true)->count();
        }

        return [
            'profile' => $full['profile'],
            'socials' => $activeSocials,
            'payment_showcase' => $activePayments,
            'payment_showcase_grouped' => $groupedPayments,
            'highlights' => $activeHighlights,
            'contact' => $full['contact'],
            'active_stores_count' => $activeStoresCount,
        ];
    }

    public function saveProfile(array $data): array
    {
        $current = $this->getFullConfig()['profile'];

        $stats = [];
        if (isset($data['stats']) && is_array($data['stats'])) {
            foreach ($data['stats'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = trim((string) ($row['label'] ?? ''));
                $value = trim((string) ($row['value'] ?? ''));
                if ($label !== '' && $value !== '') {
                    $stats[] = ['label' => $label, 'value' => $value];
                }
            }
        } else {
            $stats = $current['stats'] ?? [];
        }

        $payload = [
            'brand_name' => trim((string) ($data['brand_name'] ?? $current['brand_name'])),
            'tagline' => trim((string) ($data['tagline'] ?? '')),
            'headline' => trim((string) ($data['headline'] ?? '')),
            'founded_year' => trim((string) ($data['founded_year'] ?? '')),
            'story' => trim((string) ($data['story'] ?? '')),
            'vision' => trim((string) ($data['vision'] ?? '')),
            'mission' => trim((string) ($data['mission'] ?? '')),
            'hero_image_url' => array_key_exists('hero_image_url', $data) ? ($data['hero_image_url'] ?: null) : ($current['hero_image_url'] ?? null),
            'stats' => $stats,
        ];

        $this->settingService->set(self::KEY_PROFILE, json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $payload;
    }

    public function saveSocials(array $items): array
    {
        $normalized = [];
        foreach (array_values($items) as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            $url = trim((string) ($item['url'] ?? ''));
            if ($label === '' || $url === '') {
                continue;
            }
            $normalized[] = [
                'id' => !empty($item['id']) ? (string) $item['id'] : ('soc-' . Str::lower(Str::random(8))),
                'platform' => trim((string) ($item['platform'] ?? 'website')),
                'label' => $label,
                'handle' => trim((string) ($item['handle'] ?? '')),
                'url' => $url,
                'description' => trim((string) ($item['description'] ?? '')),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'sort_order' => $idx + 1,
            ];
        }

        $this->settingService->set(self::KEY_SOCIALS, json_encode($normalized, JSON_UNESCAPED_UNICODE));

        return $normalized;
    }

    public function savePaymentShowcase(array $items): array
    {
        $normalized = [];
        foreach (array_values($items) as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $cat = (string) ($item['category'] ?? 'bank_transfer');
            if (!array_key_exists($cat, self::PAYMENT_CATEGORIES)) {
                $cat = 'bank_transfer';
            }
            $normalized[] = [
                'id' => !empty($item['id']) ? (string) $item['id'] : ('pay-' . Str::lower(Str::random(8))),
                'category' => $cat,
                'name' => $name,
                'description' => trim((string) ($item['description'] ?? '')),
                'logo_url' => !empty($item['logo_url']) ? trim((string) $item['logo_url']) : null,
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'sort_order' => $idx + 1,
            ];
        }

        $this->settingService->set(self::KEY_PAYMENTS, json_encode($normalized, JSON_UNESCAPED_UNICODE));

        return $normalized;
    }

    public function saveHighlightsAndContact(array $highlights, array $contact): array
    {
        $normalizedHighlights = [];
        foreach (array_values($highlights) as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $normalizedHighlights[] = [
                'id' => !empty($item['id']) ? (string) $item['id'] : ('hl-' . Str::lower(Str::random(8))),
                'icon' => trim((string) ($item['icon'] ?? 'shield')),
                'title' => $title,
                'description' => trim((string) ($item['description'] ?? '')),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'sort_order' => $idx + 1,
            ];
        }

        $normalizedContact = [
            'whatsapp' => trim((string) ($contact['whatsapp'] ?? '')),
            'phone' => trim((string) ($contact['phone'] ?? '')),
            'email' => trim((string) ($contact['email'] ?? '')),
            'operating_hours' => trim((string) ($contact['operating_hours'] ?? '')),
            'head_office_address' => trim((string) ($contact['head_office_address'] ?? '')),
            'maps_url' => trim((string) ($contact['maps_url'] ?? '')),
        ];

        $payload = [
            'highlights' => $normalizedHighlights,
            'contact' => $normalizedContact,
        ];

        $this->settingService->set(self::KEY_HIGHLIGHTS_CONTACT, json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $payload;
    }

    public function seedDefaults(): array
    {
        $this->settingService->set(self::KEY_PROFILE, json_encode($this->getDefaultProfile(), JSON_UNESCAPED_UNICODE));
        $this->settingService->set(self::KEY_SOCIALS, json_encode($this->getDefaultSocials(), JSON_UNESCAPED_UNICODE));
        $this->settingService->set(self::KEY_PAYMENTS, json_encode($this->getDefaultPaymentShowcase(), JSON_UNESCAPED_UNICODE));
        $this->settingService->set(self::KEY_HIGHLIGHTS_CONTACT, json_encode($this->getDefaultHighlightsAndContact(), JSON_UNESCAPED_UNICODE));

        return $this->getFullConfig();
    }

    protected function readJson(string $key): ?array
    {
        $raw = $this->settingService->get($key, null);
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    protected function sortItems(array $items): array
    {
        usort($items, function ($a, $b) {
            return ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0));
        });
        return array_values($items);
    }
}
