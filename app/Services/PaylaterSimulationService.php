<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PaylaterSimulationService
{
    public const CHANNEL_KREDIVO = 'ID_KREDIVO';
    public const CHANNEL_AKULAKU = 'ID_AKULAKU';
    public const CHANNEL_INDODANA = 'ID_INDODANA';

    public const SUPPORTED_CHANNELS = [
        self::CHANNEL_KREDIVO,
        self::CHANNEL_AKULAKU,
        self::CHANNEL_INDODANA,
    ];

    public const CACHE_TTL_SECONDS = 86400;
    public const SIMULATION_CUSTOMER_REF = 'tokopon-paylater-sim-customer';
    private const CUSTOMER_CACHE_KEY = 'xendit_paylater_simulation_customer_id';
    private const CUSTOMER_SETTING_KEY = 'xendit_paylater_simulation_customer_id';

    private bool $customerResolutionFailed = false;

    public function __construct(
        private readonly SettingService $settingService,
    ) {
    }

    /**
     * Daftar metadata channel PayLater yang didukung.
     */
    public function getSupportedChannels(): array
    {
        return [
            [
                'channel_code' => self::CHANNEL_KREDIVO,
                'name' => 'Kredivo',
                'min_amount' => 10000,
                'max_amount' => 50000000,
                'tenures' => [1, 3, 6, 12, 24],
                'description' => 'Cicilan fleksibel 30 hari (0%) hingga 24 bulan',
            ],
            [
                'channel_code' => self::CHANNEL_AKULAKU,
                'name' => 'Akulaku',
                'min_amount' => 10000,
                'max_amount' => 15000000,
                'tenures' => [1, 3, 6, 9, 12],
                'description' => 'Cicilan Akulaku PayLater 1 hingga 12 bulan',
            ],
            [
                'channel_code' => self::CHANNEL_INDODANA,
                'name' => 'Indodana',
                'min_amount' => 10000,
                'max_amount' => 30000000,
                'tenures' => [1, 3, 6, 12],
                'description' => 'Cicilan Indodana PayLater 1 hingga 12 bulan',
            ],
        ];
    }

    /**
     * Ambil metadata untuk satu channel code (yang sudah dinormalisasi).
     */
    public function getChannelMeta(string $channelCode): array
    {
        $normalized = $this->normalizeChannelCode($channelCode);

        foreach ($this->getSupportedChannels() as $channel) {
            if ($channel['channel_code'] === $normalized) {
                return $channel;
            }
        }

        throw new InvalidArgumentException("Channel PayLater tidak didukung: {$channelCode}");
    }

    /**
     * Normalisasi alias atau kode channel menjadi kode resmi Xendit PayLater.
     */
    public function normalizeChannelCode(string $channelCode): string
    {
        $code = strtoupper(trim($channelCode));

        return match ($code) {
            'KREDIVO' => self::CHANNEL_KREDIVO,
            'AKULAKU' => self::CHANNEL_AKULAKU,
            'INDODANA' => self::CHANNEL_INDODANA,
            default => $code,
        };
    }

    /**
     * Periksa apakah kode channel valid.
     */
    public function isValidChannel(string $channelCode): bool
    {
        return in_array($this->normalizeChannelCode($channelCode), self::SUPPORTED_CHANNELS, true);
    }

    /**
     * Format angka nominal ke format Rupiah.
     */
    public function formatRupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }

    /**
     * Simulasikan cicilan untuk satu channel PayLater.
     */
    public function simulateChannel(string $channelCode, float $amount, string $itemName = 'Smartphone Syihab Store'): array
    {
        $channel = $this->normalizeChannelCode($channelCode);

        if (!in_array($channel, self::SUPPORTED_CHANNELS, true)) {
            throw new InvalidArgumentException("Channel PayLater tidak didukung: {$channelCode}");
        }

        $meta = $this->getChannelMeta($channel);
        $cacheKey = 'paylater_sim_' . $channel . '_' . round($amount);

        $result = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($channel, $amount, $itemName) {
            $xenditResult = $this->fetchFromXenditPaylater($channel, $amount, $itemName);
            if ($xenditResult !== null) {
                return $xenditResult;
            }

            if ($channel === self::CHANNEL_KREDIVO) {
                $kredivoResult = $this->fetchFromDirectKredivo($amount, $itemName);
                if ($kredivoResult !== null) {
                    return $kredivoResult;
                }
            }

            return [
                'source' => 'fallback_formula',
                'is_estimated' => true,
                'plan_id' => null,
                'payments' => $this->calculateFallbackPayments($channel, $amount),
            ];
        });

        return [
            'channel_code' => $channel,
            'provider_name' => $meta['name'],
            'source' => $result['source'] ?? 'fallback_formula',
            'is_estimated' => (bool) ($result['is_estimated'] ?? true),
            'plan_id' => $result['plan_id'] ?? null,
            'payments' => $result['payments'] ?? [],
        ];
    }

    /**
     * Simulasikan beberapa channel PayLater sekaligus (terindeks berdasarkan channel_code).
     */
    public function simulateMultiple(array $channelCodes, float $amount, string $itemName = 'Smartphone Syihab Store'): array
    {
        $results = [];

        foreach ($channelCodes as $code) {
            $normalized = $this->normalizeChannelCode((string) $code);
            $results[$normalized] = $this->simulateChannel($normalized, $amount, $itemName);
        }

        return $results;
    }

    /**
     * Panggil API Xendit PayLater Plans (POST /paylater/plans).
     */
    protected function fetchFromXenditPaylater(string $channelCode, float $amount, string $itemName): ?array
    {
        $secretKey = $this->settingService->get('xendit_secret_key') ?: config('services.xendit.secret_key');
        if (empty($secretKey)) {
            return null;
        }

        $baseUrl = rtrim((string) config('services.xendit.base_url', 'https://api.xendit.co'), '/');
        $customerId = $this->resolveXenditCustomerId((string) $secretKey, $baseUrl);

        if (empty($customerId)) {
            return null;
        }

        try {
            $payload = [
                'customer_id' => $customerId,
                'channel_code' => $channelCode,
                'currency' => 'IDR',
                'amount' => $amount,
                'order_items' => [
                    [
                        'type' => 'PHYSICAL_PRODUCT',
                        'reference_id' => 'syihab-prod-' . round($amount),
                        'name' => $itemName,
                        'net_unit_amount' => $amount,
                        'quantity' => 1,
                        'url' => 'https://mobile-api.zedgroup.tech',
                        'category' => 'Electronics',
                    ],
                ],
            ];

            $response = Http::timeout(2.5)
                ->withBasicAuth((string) $secretKey, '')
                ->acceptJson()
                ->asJson()
                ->post($baseUrl . '/paylater/plans', $payload);

            if ($response->successful()) {
                $body = $response->json();
                if (!empty($body['options']) && is_array($body['options'])) {
                    return [
                        'source' => 'xendit_paylater_api',
                        'is_estimated' => false,
                        'plan_id' => $body['id'] ?? null,
                        'payments' => $this->normalizeXenditOptions($body['options'], $amount),
                    ];
                }
            } else {
                Log::warning("Xendit PayLater Plans Non-200 ({$channelCode}): " . $response->status());
            }
        } catch (\Throwable $e) {
            Log::notice("Xendit PayLater Plans Error / Timeout ({$channelCode}): " . $e->getMessage());
        }

        return null;
    }

    /**
     * Resolusi customer_id Xendit untuk endpoint /paylater/plans dengan cache & persistensi.
     */
    protected function resolveXenditCustomerId(string $secretKey, string $baseUrl): ?string
    {
        $configuredId = config('services.xendit.paylater_customer_id');
        if (!empty($configuredId)) {
            return (string) $configuredId;
        }

        $storedId = $this->settingService->get(self::CUSTOMER_SETTING_KEY);
        if (!empty($storedId)) {
            return (string) $storedId;
        }

        $cachedId = Cache::get(self::CUSTOMER_CACHE_KEY);
        if (!empty($cachedId)) {
            return (string) $cachedId;
        }

        if ($this->customerResolutionFailed) {
            return null;
        }

        $customerId = null;

        try {
            $createResponse = Http::timeout(2.5)
                ->withBasicAuth($secretKey, '')
                ->withHeaders(['API-VERSION' => '2020-10-31'])
                ->acceptJson()
                ->asJson()
                ->post($baseUrl . '/customers', [
                    'reference_id' => self::SIMULATION_CUSTOMER_REF,
                    'type' => 'INDIVIDUAL',
                    'individual_detail' => [
                        'given_names' => 'Simulasi',
                        'surname' => 'Customer',
                    ],
                    'email' => 'simulasi@syihabstore.com',
                    'mobile_number' => '+6281234567890',
                ]);

            if ($createResponse->successful()) {
                $customerId = $createResponse->json('id');
            } elseif ($createResponse->status() === 409) {
                $lookupResponse = Http::timeout(2.5)
                    ->withBasicAuth($secretKey, '')
                    ->withHeaders(['API-VERSION' => '2020-10-31'])
                    ->acceptJson()
                    ->get($baseUrl . '/customers', [
                        'reference_id' => self::SIMULATION_CUSTOMER_REF,
                    ]);

                if ($lookupResponse->successful()) {
                    $customerId = $lookupResponse->json('data.0.id');
                } else {
                    Log::warning('Xendit Customer Lookup Non-200: ' . $lookupResponse->status());
                }
            } else {
                Log::warning('Xendit Customer Create Non-200: ' . $createResponse->status());
            }
        } catch (\Throwable $e) {
            Log::notice('Xendit Customer Resolution Error: ' . $e->getMessage());
        }

        if (!empty($customerId)) {
            $customerId = (string) $customerId;
            $this->settingService->set(self::CUSTOMER_SETTING_KEY, $customerId, 'string');
            Cache::put(self::CUSTOMER_CACHE_KEY, $customerId, self::CACHE_TTL_SECONDS);

            return $customerId;
        }

        $this->customerResolutionFailed = true;

        return null;
    }

    /**
     * Panggil API langsung Kredivo v2/payments sebagai fallback kedua khusus ID_KREDIVO.
     */
    protected function fetchFromDirectKredivo(float $amount, string $itemName): ?array
    {
        $serverKey = config('services.kredivo.server_key');
        $baseUrl = config('services.kredivo.base_url', 'https://sandbox.kredivo.com/kredivo/v2/payments');

        if (empty($serverKey) || empty($baseUrl)) {
            return null;
        }

        try {
            $payload = [
                'server_key' => $serverKey,
                'amount' => $amount,
                'items' => [
                    [
                        'id' => 'syihab-prod-' . round($amount),
                        'name' => $itemName,
                        'price' => $amount,
                        'url' => 'https://mobile-api.zedgroup.tech',
                        'type' => 'Smartphone',
                        'quantity' => 1,
                    ],
                ],
            ];

            $response = Http::timeout(2.5)
                ->acceptJson()
                ->asJson()
                ->post((string) $baseUrl, $payload);

            if ($response->successful()) {
                $body = $response->json();
                if (!empty($body['payments']) && is_array($body['payments'])) {
                    return [
                        'source' => 'kredivo_api',
                        'is_estimated' => false,
                        'plan_id' => null,
                        'payments' => $this->normalizeKredivoPayments($body['payments'], $amount),
                    ];
                }
            } else {
                Log::warning('Kredivo API Non-200: ' . $response->status());
            }
        } catch (\Throwable $e) {
            Log::notice('Kredivo API Error / Timeout: ' . $e->getMessage() . '. Menggunakan fallback kalkulasi Kredivo.');
        }

        return null;
    }

    /**
     * Normalisasi opsi cicilan dari respons Xendit PayLater Plans.
     */
    protected function normalizeXenditOptions(array $options, float $amount): array
    {
        $normalized = [];

        foreach ($options as $opt) {
            $tenure = max(1, (int) ($opt['total_recurrence'] ?? $opt['interval_count'] ?? 1));
            $interval = strtoupper((string) ($opt['interval'] ?? 'MONTH'));
            $isOneMonthOr30Days = ($tenure === 1 || $interval === 'DAY');
            $name = $isOneMonthOr30Days ? '30_days' : "{$tenure}_months";

            $rawRate = (float) ($opt['interest_rate'] ?? 0);
            $interestRate = ($rawRate > 0 && $rawRate < 1)
                ? round($rawRate * 100, 2)
                : round($rawRate, 2);

            $downpayment = (int) round((float) ($opt['downpayment_amount'] ?? 0));
            $monthly = (int) round((float) ($opt['installment_amount'] ?? ($amount / $tenure)));
            $totalPayment = (int) round((float) ($opt['total_amount'] ?? ($downpayment + ($monthly * $tenure))));
            $adminFee = (int) round((float) ($opt['admin_fee'] ?? 0));
            $isZeroPercent = ($interestRate == 0.0);
            $label = $this->getTenureLabel($tenure, $name, $isZeroPercent);
            $description = !empty($opt['description']) ? (string) $opt['description'] : $label;

            $normalized[] = [
                'name' => $name,
                'label' => $label,
                'description' => $description,
                'tenure' => $tenure,
                'amount' => $amount,
                'downpayment_amount' => $downpayment,
                'formatted_downpayment' => $this->formatRupiah($downpayment),
                'monthly_installment' => $monthly,
                'formatted_monthly' => $this->formatRupiah($monthly),
                'interest_rate' => $interestRate,
                'admin_fee' => $adminFee,
                'total_payment' => $totalPayment,
                'formatted_total' => $this->formatRupiah($totalPayment),
                'is_zero_percent' => $isZeroPercent,
            ];
        }

        return $normalized;
    }

    /**
     * Normalisasi respons dari endpoint langsung Kredivo v2/payments.
     */
    protected function normalizeKredivoPayments(array $rawPayments, float $amount): array
    {
        $normalized = [];

        foreach ($rawPayments as $item) {
            $tenure = max(1, (int) ($item['tenure'] ?? 1));
            $monthlyInstallment = (int) ($item['monthly_installment'] ?? $item['amount'] ?? round($amount / $tenure));
            $name = (string) ($item['name'] ?? ($tenure === 1 ? '30_days' : "{$tenure}_months"));

            $isZeroPercent = ($tenure === 1 || str_contains($name, '30_days'));
            $interestRate = $isZeroPercent ? 0 : 2.6;
            $adminFee = (int) ($item['admin_fee'] ?? round($amount * ($isZeroPercent ? 0.01 : 0.02)));
            $totalPayment = $monthlyInstallment * $tenure;
            $label = $this->getTenureLabel($tenure, $name, $isZeroPercent);

            $normalized[] = [
                'name' => $name,
                'label' => $label,
                'description' => $label,
                'tenure' => $tenure,
                'amount' => $amount,
                'downpayment_amount' => 0,
                'formatted_downpayment' => $this->formatRupiah(0),
                'monthly_installment' => $monthlyInstallment,
                'formatted_monthly' => $this->formatRupiah($monthlyInstallment),
                'interest_rate' => $interestRate,
                'admin_fee' => $adminFee,
                'total_payment' => $totalPayment,
                'formatted_total' => $this->formatRupiah($totalPayment),
                'is_zero_percent' => $isZeroPercent,
            ];
        }

        return $normalized;
    }

    /**
     * Hitung simulasi fallback berdasarkan formula masing-masing provider.
     */
    protected function calculateFallbackPayments(string $channelCode, float $amount): array
    {
        $schemes = match ($channelCode) {
            self::CHANNEL_AKULAKU => [
                [
                    'name' => '30_days',
                    'label' => 'Bayar dalam 30 Hari (Bunga 0%)',
                    'tenure' => 1,
                    'interest_rate' => 0,
                    'admin_percent' => 0.01,
                    'is_zero_percent' => true,
                ],
                [
                    'name' => '3_months',
                    'label' => 'Cicilan 3 Bulan',
                    'tenure' => 3,
                    'interest_rate' => 2.5,
                    'admin_percent' => 0.01,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '6_months',
                    'label' => 'Cicilan 6 Bulan',
                    'tenure' => 6,
                    'interest_rate' => 2.5,
                    'admin_percent' => 0.015,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '9_months',
                    'label' => 'Cicilan 9 Bulan',
                    'tenure' => 9,
                    'interest_rate' => 2.5,
                    'admin_percent' => 0.02,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '12_months',
                    'label' => 'Cicilan 12 Bulan (Paling Populer)',
                    'tenure' => 12,
                    'interest_rate' => 2.5,
                    'admin_percent' => 0.02,
                    'is_zero_percent' => false,
                ],
            ],
            self::CHANNEL_INDODANA => [
                [
                    'name' => '30_days',
                    'label' => 'Bayar dalam 30 Hari (Bunga 0%)',
                    'tenure' => 1,
                    'interest_rate' => 0,
                    'admin_percent' => 0.01,
                    'is_zero_percent' => true,
                ],
                [
                    'name' => '3_months',
                    'label' => 'Cicilan 3 Bulan',
                    'tenure' => 3,
                    'interest_rate' => 3.0,
                    'admin_percent' => 0.01,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '6_months',
                    'label' => 'Cicilan 6 Bulan',
                    'tenure' => 6,
                    'interest_rate' => 3.0,
                    'admin_percent' => 0.015,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '12_months',
                    'label' => 'Cicilan 12 Bulan (Paling Populer)',
                    'tenure' => 12,
                    'interest_rate' => 3.0,
                    'admin_percent' => 0.02,
                    'is_zero_percent' => false,
                ],
            ],
            default => [
                [
                    'name' => '30_days',
                    'label' => 'Bayar dalam 30 Hari (Bunga 0%)',
                    'tenure' => 1,
                    'interest_rate' => 0,
                    'admin_percent' => 0.01,
                    'is_zero_percent' => true,
                ],
                [
                    'name' => '3_months',
                    'label' => 'Cicilan 3 Bulan',
                    'tenure' => 3,
                    'interest_rate' => 2.6,
                    'admin_percent' => 0.015,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '6_months',
                    'label' => 'Cicilan 6 Bulan',
                    'tenure' => 6,
                    'interest_rate' => 2.6,
                    'admin_percent' => 0.02,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '12_months',
                    'label' => 'Cicilan 12 Bulan (Paling Populer)',
                    'tenure' => 12,
                    'interest_rate' => 2.6,
                    'admin_percent' => 0.025,
                    'is_zero_percent' => false,
                ],
                [
                    'name' => '24_months',
                    'label' => 'Cicilan 24 Bulan (Angsuran Termurah)',
                    'tenure' => 24,
                    'interest_rate' => 2.6,
                    'admin_percent' => 0.03,
                    'is_zero_percent' => false,
                ],
            ],
        };

        $payments = [];
        foreach ($schemes as $scheme) {
            $adminFee = (int) round($amount * $scheme['admin_percent']);
            $totalInterest = (int) round($amount * ($scheme['interest_rate'] / 100) * $scheme['tenure']);
            $totalLoan = (int) ($amount + $totalInterest + $adminFee);
            $monthly = (int) round($totalLoan / $scheme['tenure']);

            $payments[] = [
                'name' => $scheme['name'],
                'label' => $scheme['label'],
                'description' => $scheme['label'],
                'tenure' => $scheme['tenure'],
                'amount' => $amount,
                'downpayment_amount' => 0,
                'formatted_downpayment' => $this->formatRupiah(0),
                'monthly_installment' => $monthly,
                'formatted_monthly' => $this->formatRupiah($monthly),
                'interest_rate' => $scheme['interest_rate'],
                'admin_fee' => $adminFee,
                'total_payment' => $totalLoan,
                'formatted_total' => $this->formatRupiah($totalLoan),
                'is_zero_percent' => $scheme['is_zero_percent'],
            ];
        }

        return $payments;
    }

    protected function getTenureLabel(int $tenure, string $name, bool $isZeroPercent = false): string
    {
        if ($tenure === 1 || str_contains($name, '30_days')) {
            return $isZeroPercent
                ? 'Bayar dalam 30 Hari (Bunga 0%)'
                : 'Bayar dalam 30 Hari';
        }
        if ($tenure === 12) {
            return 'Cicilan 12 Bulan (Paling Populer)';
        }
        if ($tenure === 24) {
            return 'Cicilan 24 Bulan (Angsuran Termurah)';
        }

        return "Cicilan {$tenure} Bulan";
    }
}
