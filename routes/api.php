<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Expo Push Token update endpoint
Route::post('/user/push-token', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'updatePushToken'])
    ->middleware('auth:sanctum')
    ->name('api.user.push-token');

// Chat Init root alias (rate-limited)
Route::post('/chat/init', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'initConversation'])
    ->middleware(['api.client.key', 'throttle:20,1,mobile_chat_init'])
    ->name('api.chat.init');

// Status Jam Operasional Live Chat CS (Publik — untuk Web Syihab, Web GSK & Mobile App)
Route::get('/v1/public/chat/status', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'publicStatus'])
    ->middleware(['api.client.key', 'throttle:60,1'])
    ->name('api.public.chat.status');

// Rating & Ulasan Google Multi-Cabang Ter-cache (Publik — untuk Web Syihab, Web GSK & Mobile App)
Route::get('/v1/public/google-reviews', [\App\Http\Controllers\Api\PublicGoogleReviewController::class, 'index'])
    ->middleware(['api.client.key', 'throttle:60,1'])
    ->name('api.public.google-reviews');
Route::get('/v1/public/reviews', [\App\Http\Controllers\Api\PublicGoogleReviewController::class, 'index'])
    ->middleware(['api.client.key', 'throttle:60,1'])
    ->name('api.public.reviews');
Route::get('/v1/public/about', [\App\Http\Controllers\Api\PublicAboutProfileController::class, 'index'])
    ->middleware(['api.client.key', 'throttle:60,1'])
    ->name('api.public.about');

// Undian Hadiah & Doorprize Stage API (Publik via Nginx Proxy — tanpa throttle ketat agar bebas 429)
Route::match(['get', 'post'], '/v1/public/undian', [\App\Http\Controllers\Api\PublicUndianController::class, 'handle'])
    ->middleware(['api.client.key'])
    ->name('api.public.undian');

// Dynamic Sitemap XML (Publik bebas X-Client-Key — untuk Search Engine Crawler & Nginx Proxy)
Route::get('/v1/public/sitemap.xml', [\App\Http\Controllers\Api\PublicSitemapController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('api.public.sitemap');

// Lightweight Product SEO HTML (Publik bebas X-Client-Key — untuk Social Crawler & Nginx Proxy /produk/{id})
Route::get('/v1/public/seo/produk/{id}', [\App\Http\Controllers\Api\PublicProductSeoController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('api.public.seo.product');

// Xendit Webhooks
Route::post('/webhooks/xendit/invoice', [\App\Http\Controllers\Api\XenditWebhookController::class, 'handleInvoiceCallback'])
    ->name('api.webhooks.xendit.invoice');

// Accurate API Sync (Wajib Auth Sanctum + Admin/Superadmin)
Route::get('/accurate/import-items', [\App\Http\Controllers\Api\AccurateImportController::class, 'importItems'])
    ->middleware(['auth:sanctum', 'role:superadmin|admin'])
    ->name('api.accurate.import-items');

Route::post('/webhooks/accurate', [\App\Http\Controllers\Api\AccurateWebhookController::class, 'handle'])
    ->name('api.webhooks.accurate');

// Webhook untuk Approval Telegram Callback (n8n)
Route::post('/webhooks/approval', [\App\Http\Controllers\ApprovalController::class, 'apiProcess'])
    ->name('api.webhooks.approval');

// Webhook Mekari Qontak Omnichannel (otomatis sinkron qontak_room_id)
Route::post('/webhooks/qontak', [\App\Http\Controllers\Api\QontakWebhookController::class, 'handle'])
    ->name('api.webhooks.qontak');

// ============================================
// API UNTUK QZ PRINT SIGNATURE (Wajib Auth Staf/Admin)
// ============================================
Route::post('/sign-qz', function (Request $request) {
    $toSign = (string) $request->input('request', '');
    if ($toSign === '' || strlen($toSign) > 4096) {
        return response()->json(['message' => 'Payload tanda tangan tidak valid.'], 422);
    }

    $keyPath = storage_path('app/private-key.pem');
    if (!is_file($keyPath)) {
        return response()->json(['message' => 'Private key QZ tidak ditemukan.'], 500);
    }

    $privateKey = file_get_contents($keyPath);
    $signature = '';
    openssl_sign($toSign, $signature, $privateKey, OPENSSL_ALGO_SHA512);

    return base64_encode($signature);
})->middleware(['auth:sanctum', 'role:superadmin|admin|kasir|kasir_sju|cashier|staff']);

// ============================================
// PUBLIC READ-ONLY TRADE-IN & PRICING API
// ============================================
Route::prefix('v1/public/trade-in')->middleware(['api.client.key', 'throttle:60,1'])->group(function () {
    Route::get('/brands', [\App\Http\Controllers\Api\PublicTradeInController::class, 'getBrands'])
        ->name('api.public.trade-in.brands');
    Route::get('/old-devices', [\App\Http\Controllers\Api\PublicTradeInController::class, 'getOldDevices'])
        ->name('api.public.trade-in.old-devices');
    Route::get('/target-devices', [\App\Http\Controllers\Api\PublicTradeInController::class, 'getTargetDevices'])
        ->name('api.public.trade-in.target-devices');
    Route::post('/calculate', [\App\Http\Controllers\Api\PublicTradeInController::class, 'calculate'])
        ->name('api.public.trade-in.calculate');
    Route::get('/device/{id}', [\App\Http\Controllers\Api\PublicTradeInController::class, 'getSingleDevicePrice'])
        ->name('api.public.trade-in.device');
    Route::get('/banners', [\App\Http\Controllers\Api\Mobile\BannerController::class, 'index'])
        ->name('api.public.trade-in.banners');
});

// ============================================
// PUBLIC KREDIVO INSTALLMENT SIMULATION API
// ============================================
Route::prefix('v1/public/kredivo')->middleware(['api.client.key', 'throttle:60,1'])->group(function () {
    Route::get('/simulate', [\App\Http\Controllers\Api\PublicKredivoController::class, 'simulate'])
        ->name('api.public.kredivo.simulate');
});

// ============================================
// PUBLIC PAYLATER INSTALLMENT SIMULATION API (KREDIVO, AKULAKU, INDODANA)
// ============================================
Route::prefix('v1/public/paylater')->middleware(['api.client.key', 'throttle:60,1'])->group(function () {
    Route::get('/channels', [\App\Http\Controllers\Api\PublicPaylaterController::class, 'channels'])
        ->name('api.public.paylater.channels');
    Route::get('/simulate', [\App\Http\Controllers\Api\PublicPaylaterController::class, 'simulate'])
        ->name('api.public.paylater.simulate');
});

// ============================================
// EXECUTIVE & DIRECTORS API (STAGE 1)
// ============================================
Route::prefix('v1/executive')->group(function () {
    // Auth login endpoint (rate-limited)
    Route::post('/login', [\App\Http\Controllers\Api\Executive\ExecutiveAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.executive.login');

    // Authenticated & role-guarded endpoints
    Route::middleware(['auth:sanctum', 'role:superadmin|admin|director'])->group(function () {
        Route::get('/me', [\App\Http\Controllers\Api\Executive\ExecutiveAuthController::class, 'me'])
            ->name('api.executive.me');
        Route::post('/logout', [\App\Http\Controllers\Api\Executive\ExecutiveAuthController::class, 'logout'])
            ->name('api.executive.logout');

        // Analytics & Metrics Endpoints
        Route::get('/filters', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'filterOptions'])
            ->name('api.executive.filters');
        Route::get('/kpi-summary', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'kpiSummary'])
            ->name('api.executive.kpi-summary');
        Route::get('/branch-comparison', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'branchComparison'])
            ->name('api.executive.branch-comparison');
        Route::get('/sales-trend', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'salesTrend'])
            ->name('api.executive.sales-trend');
        Route::get('/top-products', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'topProducts'])
            ->name('api.executive.top-products');
        Route::get('/payment-breakdown', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'paymentBreakdown'])
            ->name('api.executive.payment-breakdown');
        Route::get('/overview', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'dashboardOverview'])
            ->name('api.executive.overview');
        Route::get('/staff-kpi', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'staffKpi'])
            ->name('api.executive.staff-kpi');
        Route::get('/brand-analytics', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'brandAnalytics'])
            ->name('api.executive.brand-analytics');
        Route::get('/cashier-audit', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'cashierAudit'])
            ->name('api.executive.cashier-audit');
        Route::get('/promo-claims', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'promoClaims'])
            ->name('api.executive.promo-claims');
        Route::get('/project-sales', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'projectSales'])
            ->name('api.executive.project-sales');
        Route::get('/project-sales/detail', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'projectSalesDetail'])
            ->name('api.executive.project-sales.detail');
        Route::get('/branch-transactions', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'branchTransactions'])
            ->name('api.executive.branch-transactions');
        Route::get('/piutang', [\App\Http\Controllers\Api\Executive\ExecutiveDashboardController::class, 'piutangReport'])
            ->name('api.executive.piutang');

        // Financial & Accurate Real-time Accounting (AR, AP, Working Capital, Cash/Bank)
        Route::prefix('inventory')->group(function () {
            Route::get('/valuation', [\App\Http\Controllers\Api\Executive\ExecutiveInventoryController::class, 'valuation'])
                ->name('api.executive.inventory.valuation');
            Route::post('/sync', [\App\Http\Controllers\Api\Executive\ExecutiveInventoryController::class, 'sync'])
                ->name('api.executive.inventory.sync');
        });

        Route::prefix('financial')->group(function () {
            Route::get('/ar-ap-summary', [\App\Http\Controllers\Api\Executive\ExecutiveFinancialController::class, 'arApSummary'])
                ->name('api.executive.financial.ar-ap-summary');
            Route::get('/receivables', [\App\Http\Controllers\Api\Executive\ExecutiveFinancialController::class, 'receivables'])
                ->name('api.executive.financial.receivables');
            Route::get('/payables', [\App\Http\Controllers\Api\Executive\ExecutiveFinancialController::class, 'payables'])
                ->name('api.executive.financial.payables');
            Route::get('/cash-bank', [\App\Http\Controllers\Api\Executive\ExecutiveFinancialController::class, 'cashBank'])
                ->name('api.executive.financial.cash-bank');
            Route::post('/sync', [\App\Http\Controllers\Api\Executive\ExecutiveFinancialController::class, 'sync'])
                ->name('api.executive.financial.sync');
        });

        // AI Executive Assistant Endpoints (Server-Verified Tool-Calling & Rate-Limited)
        Route::prefix('ai')->middleware('throttle:15,1')->group(function () {
            Route::post('/chat', [\App\Http\Controllers\Api\Executive\ExecutiveAiController::class, 'chat'])
                ->name('api.executive.ai.chat');
            Route::post('/chat/stream', [\App\Http\Controllers\Api\Executive\ExecutiveAiController::class, 'stream'])
                ->name('api.executive.ai.stream');
            Route::get('/history', [\App\Http\Controllers\Api\Executive\ExecutiveAiController::class, 'history'])
                ->name('api.executive.ai.history');
            Route::post('/summarize', [\App\Http\Controllers\Api\Executive\ExecutiveAiController::class, 'summarize'])
                ->name('api.executive.ai.summarize');
            Route::delete('/history', [\App\Http\Controllers\Api\Executive\ExecutiveAiController::class, 'clearHistory'])
                ->name('api.executive.ai.clear');
        });
    });
});

// ============================================
// MOBILE APP E-COMMERCE & REALTIME CHAT API
// ============================================
Route::prefix('v1/mobile')->middleware(['api.client.key', 'throttle:120,1'])->group(function () {
    // 0. Remote Config & Feature Flags
    Route::get('/config', [\App\Http\Controllers\Api\Mobile\ConfigController::class, 'index'])
        ->name('api.mobile.config');

    // 0.1 Autentikasi Pengguna Mobile App (Rate Limit Ketat Anti Brute-Force & Spam)
    Route::post('/auth/login', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'login'])
        ->middleware('throttle:10,1,mobile_login')
        ->name('api.mobile.auth.login');
    Route::post('/auth/register', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'register'])
        ->middleware('throttle:5,1,mobile_register')
        ->name('api.mobile.auth.register');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'me'])
            ->name('api.mobile.auth.me');
        Route::put('/auth/profile', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'updateProfile'])
            ->name('api.mobile.auth.profile');
        Route::post('/auth/logout', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'logout'])
            ->name('api.mobile.auth.logout');
        Route::post('/user/push-token', [\App\Http\Controllers\Api\Mobile\AuthController::class, 'updatePushToken'])
            ->name('api.mobile.user.push-token');
    });

    // 1. Daftar Unit Bisnis / Toko Online (Store Switcher) & Daftar Cabang Pick Up
    Route::get('/business-units', [\App\Http\Controllers\Api\Mobile\BusinessUnitController::class, 'index'])
        ->name('api.mobile.business-units.index');
    Route::get('/warehouses', [\App\Http\Controllers\Api\Mobile\WarehouseController::class, 'index'])
        ->name('api.mobile.warehouses.index');

    // 1.1 Promo Banners & Flash Sales
    Route::get('/banners', [\App\Http\Controllers\Api\Mobile\BannerController::class, 'index'])
        ->name('api.mobile.banners.index');
    Route::get('/faqs', [\App\Http\Controllers\Api\Mobile\FaqController::class, 'index'])
        ->name('api.mobile.faqs.index');
    Route::get('/flash-sales', [\App\Http\Controllers\Api\Mobile\FlashSaleController::class, 'index'])
        ->name('api.mobile.flash-sales.index');
    Route::get('/google-reviews', [\App\Http\Controllers\Api\PublicGoogleReviewController::class, 'index'])
        ->name('api.mobile.google-reviews');
    Route::get('/reviews', [\App\Http\Controllers\Api\PublicGoogleReviewController::class, 'index'])
        ->name('api.mobile.reviews');
    Route::get('/about', [\App\Http\Controllers\Api\PublicAboutProfileController::class, 'index'])
        ->name('api.mobile.about');

    // 2. Katalog Produk Toko Online
    Route::get('/products', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'index'])
        ->name('api.mobile.products.index');
    Route::get('/products/filters', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'filters'])
        ->name('api.mobile.products.filters');
    Route::get('/products/categories', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'categories'])
        ->name('api.mobile.products.categories');
    Route::get('/products/brands', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'brands'])
        ->name('api.mobile.products.brands');
    Route::get('/products/{id}', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'show'])
        ->name('api.mobile.products.show');
    Route::get('/products/{id}/serial-numbers', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'serialNumbers'])
        ->name('api.mobile.products.serial-numbers');
    Route::get('/products/{id}/units', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'serialNumbers'])
        ->name('api.mobile.products.units');
    Route::get('/second-units', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'secondUnits'])
        ->name('api.mobile.second-units.index');
    Route::get('/second-units/{unitId}', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'showSecondUnit'])
        ->name('api.mobile.second-units.show');

    // 3. Rekening Pembayaran Manual
    Route::get('/payment-methods', [\App\Http\Controllers\Api\Mobile\PaymentMethodController::class, 'index'])
        ->name('api.mobile.payment-methods.index');

    // 4. Transaksi & Checkout Pesanan (Wajib Auth Sanctum — Anti IDOR & Anti Kuras Poin)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/orders', [\App\Http\Controllers\Api\Mobile\OrderController::class, 'index'])
            ->name('api.mobile.orders.index');
        Route::post('/orders/checkout', [\App\Http\Controllers\Api\Mobile\OrderController::class, 'checkout'])
            ->middleware('throttle:15,1,mobile_checkout')
            ->name('api.mobile.orders.checkout');
        Route::get('/orders/{orderNumber}', [\App\Http\Controllers\Api\Mobile\OrderController::class, 'show'])
            ->name('api.mobile.orders.show');
        Route::post('/orders/{orderNumber}/upload-proof', [\App\Http\Controllers\Api\Mobile\OrderController::class, 'uploadProof'])
            ->middleware('throttle:15,1,mobile_upload_proof')
            ->name('api.mobile.orders.upload-proof');
        Route::post('/orders/{orderNumber}/cancel', [\App\Http\Controllers\Api\Mobile\OrderController::class, 'cancel'])
            ->middleware('throttle:15,1,mobile_order_cancel')
            ->name('api.mobile.orders.cancel');
    });

    // 5. Realtime Chat (Customer Login & Guest dengan Server-Generated Token)
    Route::post('/chat/init', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'initConversation'])
        ->middleware('throttle:20,1,mobile_chat_init')
        ->name('api.mobile.chat.init');
    Route::get('/chat/conversations/{conversationId}/messages', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'getMessages'])
        ->name('api.mobile.chat.messages');
    Route::post('/chat/conversations/{conversationId}/messages', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'sendMessage'])
        ->middleware('throttle:30,1,mobile_chat_send')
        ->name('api.mobile.chat.send');
    Route::post('/chat/conversations/{conversationId}/read', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'markAsRead'])
        ->name('api.mobile.chat.read');
    Route::post('/chat/conversations/{conversationId}/contact', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'updateContact'])
        ->middleware('throttle:20,1,mobile_chat_contact')
        ->name('api.mobile.chat.contact');
    Route::get('/chat/conversations/{conversationId}/whatsapp-handoff', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'previewWhatsappHandoff'])
        ->name('api.mobile.chat.whatsapp-handoff.preview');
    Route::post('/chat/conversations/{conversationId}/whatsapp-handoff', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'createWhatsappHandoff'])
        ->middleware('throttle:20,1,mobile_chat_wa_handoff')
        ->name('api.mobile.chat.whatsapp-handoff');
    Route::post('/broadcasting/auth', [\App\Http\Controllers\Api\Mobile\ChatController::class, 'broadcastAuth'])
        ->name('api.mobile.broadcasting.auth');

    // 6. Loyalty & Membership Poin (Wajib Auth Sanctum — Anti IDOR)
    Route::middleware('auth:sanctum')->prefix('loyalty')->name('api.mobile.loyalty.')->group(function () {
        Route::get('/summary', [\App\Http\Controllers\Api\Mobile\LoyaltyController::class, 'summary'])
            ->name('summary');
        Route::get('/history', [\App\Http\Controllers\Api\Mobile\LoyaltyController::class, 'history'])
            ->name('history');
    });

    // 7. Voucher & Kupon Diskon E-Commerce
    Route::prefix('coupons')->name('api.mobile.coupons.')->group(function () {
        Route::get('/available', [\App\Http\Controllers\Api\Mobile\CouponController::class, 'available'])
            ->name('available');
        Route::post('/validate', [\App\Http\Controllers\Api\Mobile\CouponController::class, 'validateCoupon'])
            ->name('validate');
    });
    // 8. Program Referral & Komisi
    Route::get('/referral/validate', [\App\Http\Controllers\Api\Mobile\ReferralController::class, 'validateCode'])
        ->name('api.mobile.referral.validate');

    Route::middleware('auth:sanctum')->prefix('referral')->name('api.mobile.referral.')->group(function () {
        Route::get('/summary', [\App\Http\Controllers\Api\Mobile\ReferralController::class, 'summary'])
            ->name('summary');
        Route::get('/history', [\App\Http\Controllers\Api\Mobile\ReferralController::class, 'history'])
            ->name('history');
        Route::post('/withdraw', [\App\Http\Controllers\Api\Mobile\ReferralController::class, 'withdraw'])
            ->name('withdraw');
    });
});

// ============================================
// UNIFIED CATALOG & STORE API (WEB E-COMMERCE & MOBILE ALIAS)
// ============================================
Route::prefix('v1/catalog')->middleware(['api.client.key', 'throttle:120,1'])->name('api.catalog.')->group(function () {
    Route::get('/business-units', [\App\Http\Controllers\Api\Mobile\BusinessUnitController::class, 'index'])
        ->name('business-units.index');
    Route::get('/warehouses', [\App\Http\Controllers\Api\Mobile\WarehouseController::class, 'index'])
        ->name('warehouses.index');
    Route::get('/banners', [\App\Http\Controllers\Api\Mobile\BannerController::class, 'index'])
        ->name('banners.index');
    Route::get('/faqs', [\App\Http\Controllers\Api\Mobile\FaqController::class, 'index'])
        ->name('faqs.index');
    Route::get('/flash-sales', [\App\Http\Controllers\Api\Mobile\FlashSaleController::class, 'index'])
        ->name('flash-sales.index');

    Route::get('/products', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'index'])
        ->name('products.index');
    Route::get('/products/filters', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'filters'])
        ->name('products.filters');
    Route::get('/products/categories', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'categories'])
        ->name('products.categories');
    Route::get('/products/brands', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'brands'])
        ->name('products.brands');
    Route::get('/products/{id}', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'show'])
        ->name('products.show');
    Route::get('/products/{id}/units', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'serialNumbers'])
        ->name('products.units');
    Route::get('/products/{id}/serial-numbers', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'serialNumbers'])
        ->name('products.serial-numbers');
    Route::get('/second-units', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'secondUnits'])
        ->name('second-units.index');
    Route::get('/second-units/{unitId}', [\App\Http\Controllers\Api\Mobile\ProductController::class, 'showSecondUnit'])
        ->name('second-units.show');
});

// ============================================
// TOKOPON SUPER-COMMERCE 1P BRIDGE API (HMAC-SHA256)
// ============================================
Route::prefix('v1/bridge')->middleware(['tokopon.bridge', 'throttle:240,1'])->name('api.bridge.')->group(function () {
    Route::get('/health', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeCatalogController::class, 'health'])
        ->name('health');
    Route::get('/branches', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeCatalogController::class, 'branches'])
        ->name('branches');
    Route::get('/catalog/products', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeCatalogController::class, 'products'])
        ->name('catalog.products');
    Route::get('/catalog/second-units', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeCatalogController::class, 'secondUnits'])
        ->name('catalog.second-units');
    Route::get('/buyback/reference-models', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeCatalogController::class, 'buybackReferenceModels'])
        ->name('buyback.reference-models');

    Route::post('/orders/1p', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeOrderController::class, 'store1pOrder'])
        ->name('orders.1p.store');
    Route::get('/orders/1p/{identifier}', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeOrderController::class, 'show1pOrder'])
        ->name('orders.1p.show');
    Route::post('/finance/daily-fee-summary', [\App\Http\Controllers\Api\Bridge\MarketplaceBridgeOrderController::class, 'recordDailyFeeSummary'])
        ->name('finance.daily-fee-summary');
});
