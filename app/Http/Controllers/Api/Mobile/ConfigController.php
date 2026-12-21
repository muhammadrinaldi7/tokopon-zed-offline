<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\SettingService;
use App\Support\CatalogMerchandisingHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfigController extends Controller
{
    /**
     * Mengambil konfigurasi remote, status fitur dinamis (logistik, pembayaran, tampilan HP Second), dan kontak toko.
     */
    public function index(Request $request, SettingService $settingService): JsonResponse
    {
        $dynamicShipping = filter_var($settingService->get('ecommerce_dynamic_shipping', false), FILTER_VALIDATE_BOOLEAN);
        $instantPayment = filter_var($settingService->get('ecommerce_instant_payment', false), FILTER_VALIDATE_BOOLEAN);
        $csPhone = (string) $settingService->get('ecommerce_cs_phone', '081298765432');
        $rawSecondMode = (string) $settingService->get('ecommerce_second_display_mode', 'per_imei');
        $secondDisplayMode = in_array($rawSecondMode, ['per_imei', 'grouped_sku'], true) ? $rawSecondMode : 'per_imei';

        return response()->json([
            'success' => true,
            'data' => [
                'app_name' => 'Syihab Online Store',
                'app_version' => '1.0.0',
                'features' => [
                    // Toggle Logistik: false = Free/Pickup, true = Hitung Kurir Ekspedisi Otomatis
                    'dynamic_shipping_enabled' => $dynamicShipping,
                    // Toggle Pembayaran Instan: false = Manual Transfer Saja, true = Xendit QRIS/VA Otomatis
                    'instant_payment_enabled' => $instantPayment,
                    // Mode Tampilan Katalog HP Second: 'per_imei' (1 kartu = 1 unit fisik) | 'grouped_sku' (1 kartu = 1 model + pilih unit di detail)
                    'second_unit_display_mode' => $secondDisplayMode,
                    'manual_transfer_enabled' => true,
                    'guest_checkout_enabled' => true,
                    'trade_in_enabled' => true,
                ],
                'brand_priority' => [
                    'new' => CatalogMerchandisingHelper::getBrandPriorityForBu(1, $settingService),
                    'second' => CatalogMerchandisingHelper::getBrandPriorityForBu(2, $settingService),
                ],
                'shipping' => [
                    'active_mode' => $dynamicShipping ? 'DYNAMIC_COURIER' : 'MANUAL_OR_PICKUP',
                    'options' => [
                        [
                            'code' => 'STORE_PICKUP',
                            'name' => 'Ambil di Toko (Store Pickup)',
                            'description' => 'Ambil langsung barang Anda di cabang Tokopon terdekat.',
                            'cost' => 0,
                            'formatted_cost' => 'Gratis',
                            'is_default' => true,
                        ],
                        [
                            'code' => 'INTERNAL_DELIVERY',
                            'name' => 'Pengiriman Kurir Toko (Free Ongkir)',
                            'description' => 'Diantar langsung oleh armada Tokopon khusus area dalam kota.',
                            'cost' => 0,
                            'formatted_cost' => 'Gratis',
                            'is_default' => false,
                        ],
                    ],
                    'default_shipping_cost' => 0,
                ],
                'payment' => [
                    'expiry_minutes' => 60,
                    'instructions' => 'Silakan transfer tepat sesuai total nominal dan unggah foto struk bukti bayar Anda.',
                ],
                'support' => [
                    'whatsapp' => $csPhone,
                    'operating_hours' => 'Setiap Hari, 09.00 - 21.00 WIB',
                ],
            ]
        ]);
    }
}
