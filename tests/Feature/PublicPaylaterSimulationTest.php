<?php

namespace Tests\Feature;

use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicPaylaterSimulationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('services.xendit.secret_key', null);
        config()->set('services.xendit.paylater_customer_id', null);
    }

    public function test_can_list_supported_paylater_channels(): void
    {
        $response = $this->getJson('/api/v1/public/paylater/channels');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(3, 'channels');

        $codes = collect($response->json('channels'))->pluck('channel_code')->all();
        $this->assertEquals(['ID_KREDIVO', 'ID_AKULAKU', 'ID_INDODANA'], $codes);
    }

    public function test_simulate_rejects_invalid_amount_and_invalid_channel(): void
    {
        $this->getJson('/api/v1/public/paylater/simulate?amount=0')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->getJson('/api/v1/public/paylater/simulate')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->getJson('/api/v1/public/paylater/simulate?amount=1000000&channel=ID_UNKNOWN')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->getJson('/api/v1/public/kredivo/simulate?amount=1000000&channel=ID_UNKNOWN')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_simulate_all_channels_via_xendit_paylater_api_and_caches_customer_id(): void
    {
        $settingService = app(SettingService::class);
        $settingService->set('xendit_secret_key', 'xnd_development_test_key', 'encrypted');

        Http::fake([
            'https://api.xendit.co/customers' => Http::response([
                'id' => 'cust-xendit-001',
                'reference_id' => 'tokopon-paylater-sim-customer',
            ], 201),
            'https://api.xendit.co/paylater/plans' => function (HttpRequest $request) {
                $channel = $request->data()['channel_code'] ?? 'ID_KREDIVO';

                return Http::response([
                    'id' => 'plp_' . strtolower($channel),
                    'customer_id' => $request->data()['customer_id'],
                    'channel_code' => $channel,
                    'currency' => 'IDR',
                    'amount' => $request->data()['amount'],
                    'options' => [
                        [
                            'downpayment_amount' => 100000,
                            'installment_amount' => 1550000,
                            'interest_rate' => 0.025,
                            'total_amount' => 9400000,
                            'interval' => 'MONTH',
                            'interval_count' => 1,
                            'total_recurrence' => 6,
                            'description' => "{$channel} Cicilan 6 Bulan",
                        ],
                    ],
                ], 200);
            },
            '*' => Http::response(['message' => 'Unexpected request'], 500),
        ]);

        $response = $this->getJson('/api/v1/public/paylater/simulate?amount=9000000');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('amount', 9000000)
            ->assertJsonPath('formatted_amount', 'Rp 9.000.000')
            ->assertJsonCount(3, 'providers');

        foreach (['ID_KREDIVO', 'ID_AKULAKU', 'ID_INDODANA'] as $code) {
            $response->assertJsonPath("channels.{$code}.channel_code", $code)
                ->assertJsonPath("channels.{$code}.source", 'xendit_paylater_api')
                ->assertJsonPath("channels.{$code}.is_estimated", false)
                ->assertJsonPath("channels.{$code}.payments.0.tenure", 6)
                ->assertJsonPath("channels.{$code}.payments.0.interest_rate", 2.5)
                ->assertJsonPath("channels.{$code}.payments.0.downpayment_amount", 100000)
                ->assertJsonPath("channels.{$code}.payments.0.formatted_downpayment", 'Rp 100.000')
                ->assertJsonPath("channels.{$code}.payments.0.description", "{$code} Cicilan 6 Bulan");
        }

        // /customers hanya dipanggil sekali lalu tersimpan di SettingService
        Http::assertSentCount(4); // 1 POST /customers + 3 POST /paylater/plans
        $this->assertEquals('cust-xendit-001', $settingService->get('xendit_paylater_simulation_customer_id'));
    }

    public function test_resolves_existing_xendit_customer_when_create_returns_409(): void
    {
        $settingService = app(SettingService::class);
        $settingService->set('xendit_secret_key', 'xnd_development_test_key', 'encrypted');

        Http::fake([
            'https://api.xendit.co/customers' => function (HttpRequest $request) {
                if ($request->method() === 'POST') {
                    return Http::response(['error_code' => 'DUPLICATE_ERROR'], 409);
                }

                return Http::response([
                    'data' => [
                        ['id' => 'cust-existing-409'],
                    ],
                ], 200);
            },
            'https://api.xendit.co/customers?*' => Http::response([
                'data' => [
                    ['id' => 'cust-existing-409'],
                ],
            ], 200),
            'https://api.xendit.co/paylater/plans' => Http::response([
                'id' => 'plp_existing_cust',
                'options' => [
                    [
                        'downpayment_amount' => 0,
                        'installment_amount' => 1000000,
                        'interest_rate' => 0,
                        'total_amount' => 3000000,
                        'interval' => 'MONTH',
                        'interval_count' => 1,
                        'total_recurrence' => 3,
                        'description' => 'Cicilan 3 Bulan 0%',
                    ],
                ],
            ], 200),
            '*' => Http::response(['message' => 'Unexpected request'], 500),
        ]);

        $response = $this->getJson('/api/v1/public/paylater/simulate?amount=3000000&channel_code=ID_AKULAKU');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('channel_code', 'ID_AKULAKU')
            ->assertJsonPath('source', 'xendit_paylater_api')
            ->assertJsonPath('payments.0.is_zero_percent', true);

        $this->assertEquals('cust-existing-409', $settingService->get('xendit_paylater_simulation_customer_id'));
    }

    public function test_simulate_single_channel_returns_flat_and_grouped_structure(): void
    {
        Http::fake([
            '*' => Http::response(['error' => 'offline'], 500),
        ]);

        $resAkulaku = $this->getJson('/api/v1/public/paylater/simulate?amount=5000000&channel=ID_AKULAKU');
        $resAkulaku->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('channel_code', 'ID_AKULAKU')
            ->assertJsonPath('provider_name', 'Akulaku')
            ->assertJsonPath('source', 'fallback_formula')
            ->assertJsonPath('is_estimated', true)
            ->assertJsonPath('channels.ID_AKULAKU.channel_code', 'ID_AKULAKU');

        $this->assertNotEmpty($resAkulaku->json('payments'));

        $resIndodana = $this->getJson('/api/v1/public/paylater/simulate?amount=5000000&channel_code=ID_INDODANA');
        $resIndodana->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('channel_code', 'ID_INDODANA')
            ->assertJsonPath('provider_name', 'Indodana')
            ->assertJsonPath('channels.ID_INDODANA.channel_code', 'ID_INDODANA');
    }

    public function test_fallback_formulas_when_xendit_and_kredivo_apis_fail(): void
    {
        $settingService = app(SettingService::class);
        $settingService->set('xendit_secret_key', 'xnd_development_test_key', 'encrypted');

        Http::fake([
            '*' => Http::response(['error' => 'Service unavailable'], 500),
        ]);

        $response = $this->getJson('/api/v1/public/paylater/simulate?amount=6000000');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $kredivoPayments = $response->json('channels.ID_KREDIVO.payments');
        $akulakuPayments = $response->json('channels.ID_AKULAKU.payments');
        $indodanaPayments = $response->json('channels.ID_INDODANA.payments');

        $this->assertEquals('fallback_formula', $response->json('channels.ID_KREDIVO.source'));
        $this->assertTrue($response->json('channels.ID_KREDIVO.is_estimated'));
        $this->assertCount(5, $kredivoPayments);
        $this->assertContains(24, collect($kredivoPayments)->pluck('tenure')->all());

        $this->assertEquals('fallback_formula', $response->json('channels.ID_AKULAKU.source'));
        $this->assertTrue($response->json('channels.ID_AKULAKU.is_estimated'));
        $this->assertCount(5, $akulakuPayments);
        $this->assertContains(9, collect($akulakuPayments)->pluck('tenure')->all());

        $this->assertEquals('fallback_formula', $response->json('channels.ID_INDODANA.source'));
        $this->assertTrue($response->json('channels.ID_INDODANA.is_estimated'));
        $this->assertCount(4, $indodanaPayments);
        $this->assertEquals([1, 3, 6, 12], collect($indodanaPayments)->pluck('tenure')->all());
    }

    public function test_kredivo_falls_back_to_direct_kredivo_api_when_xendit_unconfigured(): void
    {
        Http::fake([
            'https://sandbox.kredivo.com/*' => Http::response([
                'status' => 'OK',
                'payments' => [
                    [
                        'tenure' => 1,
                        'name' => '30_days',
                        'monthly_installment' => 4040000,
                        'admin_fee' => 40000,
                    ],
                    [
                        'tenure' => 3,
                        'name' => '3_months',
                        'monthly_installment' => 1450000,
                        'admin_fee' => 80000,
                    ],
                ],
            ], 200),
            '*' => Http::response(['error' => 'Not configured'], 500),
        ]);

        $response = $this->getJson('/api/v1/public/paylater/simulate?amount=4000000');

        $response->assertStatus(200)
            ->assertJsonPath('channels.ID_KREDIVO.source', 'kredivo_api')
            ->assertJsonPath('channels.ID_KREDIVO.is_estimated', false)
            ->assertJsonCount(2, 'channels.ID_KREDIVO.payments')
            ->assertJsonPath('channels.ID_AKULAKU.source', 'fallback_formula')
            ->assertJsonPath('channels.ID_AKULAKU.is_estimated', true)
            ->assertJsonPath('channels.ID_INDODANA.source', 'fallback_formula')
            ->assertJsonPath('channels.ID_INDODANA.is_estimated', true);
    }

    public function test_legacy_kredivo_simulate_endpoint_remains_backward_compatible_and_accepts_channel(): void
    {
        Http::fake([
            '*' => Http::response(['error' => 'offline'], 500),
        ]);

        $legacyRes = $this->getJson('/api/v1/public/kredivo/simulate?amount=10000000');
        $legacyRes->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'amount',
                'formatted_amount',
                'channel_code',
                'provider_name',
                'source',
                'is_estimated',
                'payments' => [
                    '*' => [
                        'name',
                        'label',
                        'tenure',
                        'amount',
                        'monthly_installment',
                        'formatted_monthly',
                        'interest_rate',
                        'admin_fee',
                        'total_payment',
                        'formatted_total',
                        'is_zero_percent',
                    ],
                ],
            ])
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('amount', 10000000)
            ->assertJsonPath('formatted_amount', 'Rp 10.000.000')
            ->assertJsonPath('channel_code', 'ID_KREDIVO')
            ->assertJsonPath('source', 'fallback_formula');

        $indodanaViaLegacy = $this->getJson('/api/v1/public/kredivo/simulate?amount=10000000&channel=ID_INDODANA');
        $indodanaViaLegacy->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('channel_code', 'ID_INDODANA')
            ->assertJsonPath('provider_name', 'Indodana');
    }
}
