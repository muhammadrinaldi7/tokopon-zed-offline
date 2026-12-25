<?php

use App\Ai\Agents\DatabaseAnalyzerAgent;
use App\Http\Controllers\AiReportController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\QzTrayController;
use App\Http\Controllers\WarrantyReportPdfController;
use App\Livewire\Admin\Accurate\AccurateInvoiceExport;
use App\Livewire\Admin\Employe\EmployeManage;
use App\Livewire\Admin\Vendor\VendorManage;
// use App\Livewire\Admin\Pos\CekStock;
use App\Livewire\Admin\Reporting\Dashboard;
use App\Livewire\Admin\Users\DuplicateUsers;
use App\Livewire\Admin\Users\UserOperational;
use App\Livewire\Pages\SellPhone;
use App\Livewire\Pages\SellPhoneHistory;
use App\Livewire\Pages\TradeIn;
use App\Livewire\Pages\UserProfile;
use App\Livewire\Zoffline\Qc\ActivationList;
use App\Livewire\Zoffline\Reporting\WarrantyReport;
use App\Livewire\Zoffline\Reporting\MonitoringKasir;
use App\Livewire\Zoffline\Warehouse\CekStock;
use App\Livewire\Zoffline\Warehouse\CheckSerialNumber;
use App\Livewire\Zoffline\Warehouse\SerialNumberHistory;
use App\Livewire\Zoffline\Warranty\WarrantyClaim;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Ai\Exceptions\ProviderOverloadedException;

// ─── QZ Tray Silent Print Signing Route ─────────────────────────────
Route::get('/qz/sign', [QzTrayController::class, 'sign'])->name('qz.sign');

// ─── POS Landing Page (requires auth + admin role) ──────────────
// Route::get('/tesrenaldi', \App\Livewire\Admin\Pos\PointOfSale::class)->middleware(['auth', 'admin'])->name('/');
Route::middleware(['auth'])->group(function () {
    // AI Assistant Routes
    Route::get('/ai/export-report', [AiReportController::class, 'download'])->name('ai.export.report');
    Route::prefix('admin/ai-assistant')->name('admin.ai-assistant.')->group(function () {
        Route::get('/', \App\Livewire\Admin\AiAssistant\Chat::class)->name('index');
        Route::get('/settings', \App\Livewire\Admin\AiAssistant\Settings::class)->name('settings');
    });

    Route::get('/', [\App\Http\Controllers\Crm\CrmHubController::class, 'index'])->name('zoffline')->middleware('admin');
    Route::get('/zoffline/pos-home', \App\Livewire\Zoffline\Home::class)->name('zoffline.pos-home');
    Route::get('/zoffline/monitoring-kasir', MonitoringKasir::class)->name('zoffline.monitoring-kasir')->middleware('can:monitoring-kasir');
    Route::get('/zoffline/pos', \App\Livewire\Zoffline\Pos\Pos::class)->name('zoffline.pos')->middleware('can:view-pos');
    Route::get('/zoffline/pos/open-shift', \App\Livewire\Zoffline\Pos\OpenShift::class)->name('zoffline.pos.open-shift')->middleware('can:view-pos');
    Route::get('/zoffline/pos/closing-kasir', \App\Livewire\Zoffline\Pos\ClosingKasir::class)->name('zoffline.pos.closing-kasir')->middleware('can:view-pos');
    Route::get('/zoffline/riwayat', \App\Livewire\Zoffline\Reporting\RiwayatPenjualan::class)->name('zoffline.pos.riwayat')->middleware('can:view-pos');
    Route::get('/zoffline/riwayat-kasir', \App\Livewire\Admin\Pos\RiwayatKasir::class)->name('zoffline.riwayat-kasir')->middleware('can:view-riwayat-kasir');
    Route::get('/zoffline/trade-in', \App\Livewire\Zoffline\TradeIn\TradeIn::class)->name('zoffline.trade-in')->middleware('can:trade-in');
    Route::get('/zoffline/sell-phone', \App\Livewire\Zoffline\SellPhone\SellPhone::class)->name('zoffline.sell-phone')->middleware('can:sell-phone');
    Route::get('/zoffline/sell-phone-history', \App\Livewire\Zoffline\SellPhone\History::class)->name('zoffline.sell-phone-history')->middleware('can:sell-phone-history');
    Route::get('/zoffline/estimasi-harga-beli', \App\Livewire\Zoffline\SellPhone\PriceEstimator::class)->name('zoffline.estimasi-harga-beli')->middleware('can:use-buyback-estimator');
    Route::get('/zoffline/warranty-activation', \App\Livewire\Zoffline\Qc\WarrantyActivation::class)->name('zoffline.warranty-activation')->middleware('can:warranty-activation');
    Route::get('/zoffline/warranty-claim', WarrantyClaim::class)->name('zoffline.warranty-claim')->middleware('can:warranty-activation');
    Route::get('/zoffline/cek-stock', CekStock::class)->name('zoffline.cek-stock')->middleware('can:view-stock');
    Route::get('/zoffline/pemakaian-inventaris', \App\Livewire\Admin\Inventory\StockAdjustment\Index::class)->name('zoffline.pemakaian-inventaris')->middleware('can:view-stock');
    Route::get('/zoffline/reporting', \App\Livewire\Zoffline\Reporting\Reporting::class)->name('zoffline.reporting')->middleware('can:view-reporting');
    Route::get('/zoffline/reporting/cek-harga', \App\Livewire\Zoffline\Reporting\CheckPrice::class)->name('zoffline.reporting.cek-harga')->middleware('can:view-reporting');
    Route::get('/zoffline/reporting/pembelian', \App\Livewire\Zoffline\Reporting\LaporanPembelian::class)->name('zoffline.reporting.pembelian')->middleware('can:view-reporting');
    Route::get('/zoffline/reporting/monitoring-kasir-report', \App\Livewire\Zoffline\Reporting\MonitoringKasirReport::class)->name('reporting.monitoring-kasir-report')->middleware('can:report-monitoring-kasir');
    Route::get('/zoffline/check-serial-number', CheckSerialNumber::class)->name('zoffline.check-serial-number')->middleware('can:view-warehouse-stocks');
    Route::get('/zoffline/check-serial-number/history', SerialNumberHistory::class)->name('zoffline.warehouse.sn-history')->middleware('can:view-warehouse-stocks');
    Route::get('/zoffline/unit-pricing', \App\Livewire\Zoffline\Warehouse\SecondUnitPricing::class)->name('zoffline.unit-pricing')->middleware('can:manage-second-unit-price');
    Route::get('/zoffline/qc/list-activation', ActivationList::class)->name('zoffline.qc.list-activation');

    Route::get('/zoffline/qc-returns', \App\Livewire\Zoffline\Qc\ReturnIndex::class)->name('zoffline.qc-returns');
    Route::get('/zoffline/qc-returns/{claim}/inspect', \App\Livewire\Zoffline\Qc\ReturnInspect::class)->name('zoffline.qc-returns.inspect');
    Route::get('/zoffline/device-passport', \App\Livewire\Zoffline\DevicePassport::class)->name('zoffline.device-passport');

    // Zoffline Inbound PO
    Route::middleware('can:manage-inbound')->group(function () {
        Route::get('/zoffline/inbound', \App\Livewire\Zoffline\Inbound\Index::class)->name('zoffline.inbound.index');
        Route::get('/zoffline/inbound/{po}/scan', \App\Livewire\Zoffline\Inbound\Scan::class)->name('zoffline.inbound.scan');
    });

    // Zoffline Stock Opname Cabang
    Route::prefix('zoffline/stock-opname')->name('zoffline.stock-opname.')->group(function () {
        Route::get('/', \App\Livewire\Zoffline\StockOpname\Index::class)->name('index');
        Route::get('/create', \App\Livewire\Zoffline\StockOpname\Create::class)->name('create');
        Route::get('/{opname}/count', \App\Livewire\Zoffline\StockOpname\Count::class)->name('count');
        Route::get('/{opname}/summary', \App\Livewire\Zoffline\StockOpname\Summary::class)->name('summary');
        Route::get('/{opname}/pdf', [\App\Http\Controllers\StockOpnamePdfController::class, 'export'])->name('pdf');
        Route::get('/{opname}/export-excel', [\App\Http\Controllers\StockOpnamePdfController::class, 'exportExcel'])->name('export-excel');
    });

    // Zoffline Approvals & Settings
    Route::get('/zoffline/approvals', \App\Livewire\Admin\Approvals\Index::class)->name('zoffline.approvals.index');
    Route::get('/zoffline/approval-rules', \App\Livewire\Admin\Settings\ApprovalRule\Index::class)->name('zoffline.approval-rules.index')->middleware('can:manage-settings');

    // Zoffline E-Commerce & CS Live Chat (Legacy Livewire & React Hub)
    Route::get('/zoffline/cs-chat', function () {
        return redirect()->route('crm.chat');
    })->name('zoffline.cs-chat')->middleware('can:access-cs-chat');
    Route::get('/zoffline/cs-chat-legacy', \App\Livewire\Zoffline\Ecommerce\CsChat::class)->name('zoffline.cs-chat-legacy')->middleware('can:access-cs-chat');

    Route::prefix('zoffline/ecommerce')->name('zoffline.ecommerce.')->middleware('admin')->group(function () {
        Route::get('/flash-sale', \App\Livewire\Zoffline\Ecommerce\FlashSaleManager::class)->name('flash-sale')->middleware('can:manage-flash-sales');
        Route::get('/banners', \App\Livewire\Zoffline\Ecommerce\BannerManager::class)->name('banners')->middleware('can:manage-banners');
        Route::get('/products', \App\Livewire\Zoffline\Ecommerce\ProductCuration::class)->name('products')->middleware('can:manage-ecommerce-catalog');
        Route::get('/closing-analytics', \App\Livewire\Zoffline\Ecommerce\ClosingAnalytics::class)->name('closing-analytics')->middleware('can:view-cs-analytics');
        Route::get('/payment-methods', \App\Livewire\Zoffline\Ecommerce\PaymentMethodManager::class)->name('payment-methods')->middleware('can:manage-payment-methods');
        Route::get('/loyalty', \App\Livewire\Zoffline\Ecommerce\LoyaltyManager::class)->name('loyalty')->middleware('can:manage-loyalty');
        Route::get('/referral', \App\Livewire\Zoffline\Ecommerce\ReferralManager::class)->name('referral')->middleware('can:manage-referrals');
        Route::get('/vouchers', \App\Livewire\Zoffline\Ecommerce\VoucherManager::class)->name('vouchers')->middleware('can:manage-vouchers');
        Route::get('/settings', function (\Illuminate\Http\Request $request) {
            return redirect()->route('crm.settings', $request->only(['bu', 'tab']));
        })->name('settings')->middleware('can:manage-crm-settings');
    });

    // ─── Modern React Inertia CRM Suite ───
    Route::prefix('crm')->name('crm.')->middleware('admin')->group(function () {
        // ─── Sub-Modul: Live Chat CS ───
        Route::middleware('can:access-cs-chat')->group(function () {
            Route::get('/chat', [\App\Http\Controllers\Crm\CsChatController::class, 'index'])->name('chat');
            Route::post('/chat/bulk-clear', [\App\Http\Controllers\Crm\CsChatController::class, 'bulkClearConversations'])->name('chat.bulk-clear')->middleware('can:clear-cs-chat');
            Route::post('/chat/{conversation}/clear-messages', [\App\Http\Controllers\Crm\CsChatController::class, 'clearMessages'])->name('chat.clear-messages')->middleware('can:clear-cs-chat');
            Route::delete('/chat/{conversation}', [\App\Http\Controllers\Crm\CsChatController::class, 'destroyConversation'])->name('chat.destroy')->middleware('can:clear-cs-chat');
            Route::post('/chat/{conversation}/send', [\App\Http\Controllers\Crm\CsChatController::class, 'sendMessage'])->name('chat.send');
            Route::post('/chat/{conversation}/claim', [\App\Http\Controllers\Crm\CsChatController::class, 'claim'])->name('chat.claim');
            Route::post('/chat/{conversation}/release', [\App\Http\Controllers\Crm\CsChatController::class, 'release'])->name('chat.release');
            Route::post('/chat/{conversation}/transfer', [\App\Http\Controllers\Crm\CsChatController::class, 'transfer'])->name('chat.transfer');
            Route::post('/chat/{conversation}/ai-draft', [\App\Http\Controllers\Crm\CsChatController::class, 'generateAiDraft'])->name('chat.ai-draft')->middleware('can:use-cs-chat-ai');
            Route::post('/chat/{conversation}/toggle-ai', [\App\Http\Controllers\Crm\CsChatController::class, 'toggleAiPause'])->name('chat.toggle-ai')->middleware('can:use-cs-chat-ai');
            Route::post('/chat/{conversation}/mekari-followup', [\App\Http\Controllers\Crm\CsChatController::class, 'sendMekariFollowUp'])->name('chat.mekari-followup');
            Route::post('/chat/{conversation}/closing', [\App\Http\Controllers\Crm\CsChatController::class, 'saveClosing'])->name('chat.closing');
            Route::post('/chat/{conversation}/notes', [\App\Http\Controllers\Crm\CsChatController::class, 'saveNotes'])->name('chat.notes');
            Route::post('/chat/{conversation}/send-wa-handoff', [\App\Http\Controllers\Crm\CsChatController::class, 'sendWaHandoff'])->name('chat.send-wa-handoff');
            Route::post('/chat/{conversation}/request-contact', [\App\Http\Controllers\Crm\CsChatController::class, 'sendContactRequest'])->name('chat.request-contact');
            Route::post('/chat/{conversation}/stage', [\App\Http\Controllers\Crm\PipelineController::class, 'moveByConversation'])->name('chat.stage');
            Route::post('/chat/{conversation}/new-lead', [\App\Http\Controllers\Crm\PipelineController::class, 'createNewDealForConversation'])->name('chat.new-lead');
            Route::post('/chat/quick-voucher', [\App\Http\Controllers\Crm\CsChatController::class, 'generateQuickVoucher'])->name('chat.quick-voucher')->middleware('can:create-cs-quick-voucher');
            Route::get('/chat/quick-replies', [\App\Http\Controllers\Crm\ChatQuickReplyController::class, 'index'])->name('chat.quick-replies.index');
            Route::post('/chat/quick-replies', [\App\Http\Controllers\Crm\ChatQuickReplyController::class, 'store'])->name('chat.quick-replies.store')->middleware('can:manage-chat-quick-replies');
            Route::put('/chat/quick-replies/{quickReply}', [\App\Http\Controllers\Crm\ChatQuickReplyController::class, 'update'])->name('chat.quick-replies.update')->middleware('can:manage-chat-quick-replies');
            Route::post('/chat/quick-replies/{quickReply}/toggle', [\App\Http\Controllers\Crm\ChatQuickReplyController::class, 'toggleActive'])->name('chat.quick-replies.toggle')->middleware('can:manage-chat-quick-replies');
            Route::delete('/chat/quick-replies/{quickReply}', [\App\Http\Controllers\Crm\ChatQuickReplyController::class, 'destroy'])->name('chat.quick-replies.destroy')->middleware('can:manage-chat-quick-replies');
            Route::get('/chat/search-products', [\App\Http\Controllers\Crm\CsChatController::class, 'searchProducts'])->name('chat.search-products');
            Route::get('/chat/search-orders', [\App\Http\Controllers\Crm\CsChatController::class, 'searchOrders'])->name('chat.search-orders');
            Route::get('/chat/unit-info/{unitId}', [\App\Http\Controllers\Crm\CsChatController::class, 'unitInfo'])->name('chat.unit-info');
            Route::get('/chat/buyback/filter-options', [\App\Http\Controllers\Crm\BuybackSimulatorController::class, 'getFilterOptions'])->name('chat.buyback.filters');
            Route::get('/chat/buyback/search-devices', [\App\Http\Controllers\Crm\BuybackSimulatorController::class, 'searchDevices'])->name('chat.buyback.search');
            Route::get('/chat/buyback/device-rules/{id}', [\App\Http\Controllers\Crm\BuybackSimulatorController::class, 'getDeviceRules'])->name('chat.buyback.rules');
            Route::get('/chat/poll-messages', [\App\Http\Controllers\Crm\CsChatController::class, 'pollMessages'])->name('chat.poll');
        });

        // ─── Sub-Modul: CRM Sales Pipeline (Kualifikasi Customer sampai WON) ───
        Route::middleware('can:view-crm-pipeline')->group(function () {
            Route::get('/pipeline', [\App\Http\Controllers\Crm\PipelineController::class, 'index'])->name('pipeline');
            Route::post('/pipeline/leads', [\App\Http\Controllers\Crm\PipelineController::class, 'store'])->name('pipeline.leads.store');
            Route::put('/pipeline/leads/{lead}', [\App\Http\Controllers\Crm\PipelineController::class, 'update'])->name('pipeline.leads.update');
            Route::post('/pipeline/leads/{lead}/stage', [\App\Http\Controllers\Crm\PipelineController::class, 'moveStage'])->name('pipeline.leads.stage');
            Route::post('/pipeline/leads/{lead}/activities', [\App\Http\Controllers\Crm\PipelineController::class, 'addActivity'])->name('pipeline.leads.activities');
            Route::post('/pipeline/leads/{lead}/mekari-followup', [\App\Http\Controllers\Crm\PipelineController::class, 'sendMekariFollowUp'])->name('pipeline.leads.mekari-followup');
            Route::delete('/pipeline/leads/{lead}', [\App\Http\Controllers\Crm\PipelineController::class, 'destroy'])->name('pipeline.leads.destroy');
            Route::post('/pipeline/sync-conversations', [\App\Http\Controllers\Crm\PipelineController::class, 'syncConversations'])->name('pipeline.sync')->middleware('can:view-all-crm-leads');
            Route::get('/pipeline/export', [\App\Http\Controllers\Crm\PipelineController::class, 'exportCsv'])->name('pipeline.export')->middleware('can:view-all-crm-leads');
            Route::post('/pipeline/stages', [\App\Http\Controllers\Crm\PipelineController::class, 'storeStage'])->name('pipeline.stages.store')->middleware('can:manage-crm-stages');
            Route::put('/pipeline/stages/{stage}', [\App\Http\Controllers\Crm\PipelineController::class, 'updateStage'])->name('pipeline.stages.update')->middleware('can:manage-crm-stages');
            Route::post('/pipeline/stages/reorder', [\App\Http\Controllers\Crm\PipelineController::class, 'reorderStages'])->name('pipeline.stages.reorder')->middleware('can:manage-crm-stages');
            Route::delete('/pipeline/stages/{stage}', [\App\Http\Controllers\Crm\PipelineController::class, 'destroyStage'])->name('pipeline.stages.destroy')->middleware('can:manage-crm-stages');
        });

        // ─── Sub-Modul: Voucher & Kupon Promo ───
        Route::middleware('can:manage-vouchers')->group(function () {
            Route::get('/vouchers', [\App\Http\Controllers\Crm\VoucherController::class, 'index'])->name('vouchers');
            Route::get('/vouchers/search-products', [\App\Http\Controllers\Crm\VoucherController::class, 'searchProducts'])->name('vouchers.search-products');
            Route::post('/vouchers', [\App\Http\Controllers\Crm\VoucherController::class, 'store'])->name('vouchers.store');
            Route::put('/vouchers/{coupon}', [\App\Http\Controllers\Crm\VoucherController::class, 'update'])->name('vouchers.update');
            Route::post('/vouchers/{coupon}/toggle-active', [\App\Http\Controllers\Crm\VoucherController::class, 'toggleActive'])->name('vouchers.toggle-active');
            Route::delete('/vouchers/{coupon}', [\App\Http\Controllers\Crm\VoucherController::class, 'destroy'])->name('vouchers.destroy');
            Route::get('/vouchers/{coupon}/redemptions', [\App\Http\Controllers\Crm\VoucherController::class, 'redemptions'])->name('vouchers.redemptions');
        });

        // ─── Sub-Modul: Analitik Closing CS ───
        Route::middleware('can:view-cs-analytics')->group(function () {
            Route::get('/analytics', [\App\Http\Controllers\Crm\ClosingAnalyticsController::class, 'index'])->name('analytics');
            Route::get('/analytics/export', [\App\Http\Controllers\Crm\ClosingAnalyticsController::class, 'export'])->name('analytics.export');
        });

        // ─── Sub-Modul: Flash Sale Kilat ───
        Route::middleware('can:manage-flash-sales')->group(function () {
            Route::get('/flash-sale', [\App\Http\Controllers\Crm\FlashSaleController::class, 'index'])->name('flash-sale');
            Route::post('/flash-sale/event', [\App\Http\Controllers\Crm\FlashSaleController::class, 'storeEvent'])->name('flash-sale.event.store');
            Route::post('/flash-sale/event/{flashSale}/toggle', [\App\Http\Controllers\Crm\FlashSaleController::class, 'toggleEvent'])->name('flash-sale.event.toggle');
            Route::delete('/flash-sale/event/{flashSale}', [\App\Http\Controllers\Crm\FlashSaleController::class, 'destroyEvent'])->name('flash-sale.event.destroy');
            Route::post('/flash-sale/item', [\App\Http\Controllers\Crm\FlashSaleController::class, 'storeItem'])->name('flash-sale.item.store');
            Route::put('/flash-sale/item/{item}', [\App\Http\Controllers\Crm\FlashSaleController::class, 'updateItem'])->name('flash-sale.item.update');
            Route::post('/flash-sale/items/batch', [\App\Http\Controllers\Crm\FlashSaleController::class, 'storeItemsBatch'])->name('flash-sale.items.batch');
            Route::delete('/flash-sale/item/{item}', [\App\Http\Controllers\Crm\FlashSaleController::class, 'destroyItem'])->name('flash-sale.item.destroy');
            Route::get('/flash-sale/search-products', [\App\Http\Controllers\Crm\FlashSaleController::class, 'searchProducts'])->name('flash-sale.search-products');
            Route::get('/flash-sale/variant-targets', [\App\Http\Controllers\Crm\FlashSaleController::class, 'variantTargets'])->name('flash-sale.variant-targets');
            Route::get('/flash-sale/search-second-units', [\App\Http\Controllers\Crm\FlashSaleController::class, 'searchSecondUnits'])->name('flash-sale.search-second-units');
        });

        // ─── Sub-Modul: Banner Promo Mobile ───
        Route::middleware('can:manage-banners')->group(function () {
            Route::get('/banners', [\App\Http\Controllers\Crm\BannerController::class, 'index'])->name('banners');
            Route::post('/banners', [\App\Http\Controllers\Crm\BannerController::class, 'store'])->name('banners.store');
            Route::post('/banners/{banner}/update', [\App\Http\Controllers\Crm\BannerController::class, 'update'])->name('banners.update');
            Route::post('/banners/{banner}/toggle-active', [\App\Http\Controllers\Crm\BannerController::class, 'toggleActive'])->name('banners.toggle-active');
            Route::delete('/banners/{banner}', [\App\Http\Controllers\Crm\BannerController::class, 'destroy'])->name('banners.destroy');
            Route::post('/banners/reorder', [\App\Http\Controllers\Crm\BannerController::class, 'reorder'])->name('banners.reorder');
            Route::post('/banners/placements', [\App\Http\Controllers\Crm\BannerController::class, 'storePlacement'])->name('banners.placements.store');
            Route::put('/banners/placements/{key}', [\App\Http\Controllers\Crm\BannerController::class, 'updatePlacement'])->name('banners.placements.update');
            Route::delete('/banners/placements/{key}', [\App\Http\Controllers\Crm\BannerController::class, 'destroyPlacement'])->name('banners.placements.destroy');
        });

        // ─── Sub-Modul: FAQ Dinamis Web & Mobile ───
        Route::middleware('can:manage-faqs')->group(function () {
            Route::get('/faqs', [\App\Http\Controllers\Crm\FaqController::class, 'index'])->name('faqs');
            Route::post('/faqs', [\App\Http\Controllers\Crm\FaqController::class, 'store'])->name('faqs.store');
            Route::post('/faqs/seed-defaults', [\App\Http\Controllers\Crm\FaqController::class, 'seedDefaults'])->name('faqs.seed-defaults');
            Route::post('/faqs/reorder', [\App\Http\Controllers\Crm\FaqController::class, 'reorder'])->name('faqs.reorder');
            Route::put('/faqs/{faq}', [\App\Http\Controllers\Crm\FaqController::class, 'update'])->whereNumber('faq')->name('faqs.update');
            Route::post('/faqs/{faq}/toggle-active', [\App\Http\Controllers\Crm\FaqController::class, 'toggleActive'])->whereNumber('faq')->name('faqs.toggle-active');
            Route::post('/faqs/{faq}/toggle-featured', [\App\Http\Controllers\Crm\FaqController::class, 'toggleFeatured'])->whereNumber('faq')->name('faqs.toggle-featured');
            Route::delete('/faqs/{faq}', [\App\Http\Controllers\Crm\FaqController::class, 'destroy'])->whereNumber('faq')->name('faqs.destroy');
        });

        // ─── Sub-Modul: Profil & Tentang Kami (Sosmed, Showcase Pembayaran, Keunggulan) ───
        Route::middleware('permission:manage-crm-settings|manage-banners|manage-faqs')->group(function () {
            Route::get('/about-profile', [\App\Http\Controllers\Crm\AboutProfileController::class, 'index'])->name('about-profile');
            Route::post('/about-profile/profile', [\App\Http\Controllers\Crm\AboutProfileController::class, 'saveProfile'])->name('about-profile.profile.save');
            Route::post('/about-profile/socials', [\App\Http\Controllers\Crm\AboutProfileController::class, 'saveSocials'])->name('about-profile.socials.save');
            Route::post('/about-profile/payments', [\App\Http\Controllers\Crm\AboutProfileController::class, 'savePayments'])->name('about-profile.payments.save');
            Route::post('/about-profile/payments/upload-logo', [\App\Http\Controllers\Crm\AboutProfileController::class, 'uploadPaymentLogo'])->name('about-profile.payments.upload-logo');
            Route::post('/about-profile/highlights-contact', [\App\Http\Controllers\Crm\AboutProfileController::class, 'saveHighlightsContact'])->name('about-profile.highlights-contact.save');
            Route::post('/about-profile/seed-defaults', [\App\Http\Controllers\Crm\AboutProfileController::class, 'seedDefaults'])->name('about-profile.seed-defaults');
        });

        // ─── Sub-Modul: Katalog Produk Mobile ───
        Route::middleware('can:manage-ecommerce-catalog')->group(function () {
            Route::get('/products', [\App\Http\Controllers\Crm\ProductCurationController::class, 'index'])->name('products');
            Route::get('/products/export-missing-photos', [\App\Http\Controllers\Crm\ProductCurationController::class, 'exportMissingPhotos'])->name('products.export-missing-photos');
            Route::get('/products/spec-sources', [\App\Http\Controllers\Crm\ProductCurationController::class, 'specSources'])->name('products.spec-sources');
            Route::get('/products/{product}/spec-targets', [\App\Http\Controllers\Crm\ProductCurationController::class, 'specTargets'])->name('products.spec-targets');
            Route::post('/products/{product}/specifications', [\App\Http\Controllers\Crm\ProductCurationController::class, 'saveSpecifications'])->name('products.specifications');
            Route::get('/products/photo-sources', [\App\Http\Controllers\Crm\ProductCurationController::class, 'photoSources'])->name('products.photo-sources');
            Route::get('/products/{product}/photo-targets', [\App\Http\Controllers\Crm\ProductCurationController::class, 'photoTargets'])->name('products.photo-targets');
            Route::post('/products/{product}/photos', [\App\Http\Controllers\Crm\ProductCurationController::class, 'uploadPhotos'])->name('products.photos');
            Route::post('/products/{product}/link-photo-source', [\App\Http\Controllers\Crm\ProductCurationController::class, 'linkPhotoSource'])->name('products.link-photo-source');
            Route::delete('/products/{product}/cover', [\App\Http\Controllers\Crm\ProductCurationController::class, 'removeCoverPhoto'])->name('products.cover.destroy');
            Route::delete('/products/{product}/gallery/{mediaId}', [\App\Http\Controllers\Crm\ProductCurationController::class, 'removeGalleryPhoto'])->name('products.gallery.destroy');
            Route::get('/products/exclusions/preview', [\App\Http\Controllers\Crm\ProductCurationController::class, 'previewExclusion'])->name('products.exclusions.preview');
            Route::post('/products/exclusions', [\App\Http\Controllers\Crm\ProductCurationController::class, 'storeExclusion'])->name('products.exclusions.store');
            Route::post('/products/exclusions/{exclusion}/toggle', [\App\Http\Controllers\Crm\ProductCurationController::class, 'toggleExclusion'])->whereNumber('exclusion')->name('products.exclusions.toggle');
            Route::delete('/products/exclusions/{exclusion}', [\App\Http\Controllers\Crm\ProductCurationController::class, 'destroyExclusion'])->whereNumber('exclusion')->name('products.exclusions.destroy');
            Route::post('/products/{product}/toggle-exclusion', [\App\Http\Controllers\Crm\ProductCurationController::class, 'toggleProductExclusion'])->whereNumber('product')->name('products.toggle-exclusion');
            Route::post('/products/{product}/toggle-featured', [\App\Http\Controllers\Crm\ProductCurationController::class, 'toggleFeatured'])->whereNumber('product')->name('products.toggle-featured');
        });

        // ─── Sub-Modul: Member Loyalty & Poin ───
        Route::middleware('can:manage-loyalty')->group(function () {
            Route::get('/loyalty', [\App\Http\Controllers\Crm\LoyaltyController::class, 'index'])->name('loyalty');
            Route::post('/loyalty/{account}/adjust', [\App\Http\Controllers\Crm\LoyaltyController::class, 'adjustPoints'])->name('loyalty.adjust');
            Route::get('/loyalty/{account}/history', [\App\Http\Controllers\Crm\LoyaltyController::class, 'history'])->name('loyalty.history');
            Route::post('/loyalty/settings', [\App\Http\Controllers\Crm\LoyaltyController::class, 'saveSettings'])->name('loyalty.settings');
            Route::post('/loyalty/sync', [\App\Http\Controllers\Crm\LoyaltyController::class, 'syncUsers'])->name('loyalty.sync');
        });

        // ─── Sub-Modul: Referral & Komisi Afiliasi ───
        Route::middleware('can:manage-referrals')->group(function () {
            Route::get('/referral', [\App\Http\Controllers\Crm\ReferralController::class, 'index'])->name('referral');
            Route::post('/referral/settings', [\App\Http\Controllers\Crm\ReferralController::class, 'saveSettings'])->name('referral.settings');
            Route::post('/referral/withdrawals/{withdrawal}/approve', [\App\Http\Controllers\Crm\ReferralController::class, 'approveWithdrawal'])->name('referral.withdrawals.approve');
            Route::post('/referral/withdrawals/{withdrawal}/reject', [\App\Http\Controllers\Crm\ReferralController::class, 'rejectWithdrawal'])->name('referral.withdrawals.reject');
            Route::post('/referral/release-holds', [\App\Http\Controllers\Crm\ReferralController::class, 'releaseHolds'])->name('referral.release-holds');
        });

        // ─── Sub-Modul: Rekening Bank Toko ───
        Route::middleware('can:manage-payment-methods')->group(function () {
            Route::get('/payments', [\App\Http\Controllers\Crm\PaymentMethodController::class, 'index'])->name('payments');
            Route::post('/payments', [\App\Http\Controllers\Crm\PaymentMethodController::class, 'store'])->name('payments.store');
            Route::put('/payments/{paymentMethod}', [\App\Http\Controllers\Crm\PaymentMethodController::class, 'update'])->name('payments.update');
            Route::post('/payments/{paymentMethod}/toggle-active', [\App\Http\Controllers\Crm\PaymentMethodController::class, 'toggleActive'])->name('payments.toggle-active');
            Route::post('/payments/{paymentMethod}/toggle-mobile', [\App\Http\Controllers\Crm\PaymentMethodController::class, 'toggleMobile'])->name('payments.toggle-mobile');
            Route::delete('/payments/{paymentMethod}', [\App\Http\Controllers\Crm\PaymentMethodController::class, 'destroy'])->name('payments.destroy');
        });

        // ─── Sub-Modul: Pengaturan E-Commerce ───
        Route::middleware('can:manage-crm-settings')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'index'])->name('settings');
            Route::post('/settings/global', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'saveGlobalSettings'])->name('settings.global');
            Route::post('/settings/test-digest', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'testDailyDigest'])->name('settings.test-digest');
            Route::post('/settings/business-unit', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'saveBusinessUnitSettings'])->name('settings.business-unit');
            Route::post('/settings/referral', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'saveReferralSettings'])->name('settings.referral');
            Route::post('/settings/trade-in', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'saveTradeInSettings'])->name('settings.trade-in');
            Route::post('/settings/ai-cs', [\App\Http\Controllers\Crm\EcommerceSettingsController::class, 'saveAiCsSettings'])->name('settings.ai-cs');
        });

        // ─── Sub-Modul: Google Reviews Multi-Cabang (Places API New) ───
        Route::middleware('can:manage-google-reviews')->group(function () {
            Route::get('/google-reviews', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'index'])->name('google-reviews');
            Route::post('/google-reviews/settings', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'saveSettings'])->name('google-reviews.settings');
            Route::post('/google-reviews/sync-all', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'syncAll'])->name('google-reviews.sync-all');
            Route::post('/google-reviews/locations', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'storeLocation'])->name('google-reviews.locations.store');
            Route::put('/google-reviews/locations/{location}', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'updateLocation'])->whereNumber('location')->name('google-reviews.locations.update');
            Route::delete('/google-reviews/locations/{location}', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'destroyLocation'])->whereNumber('location')->name('google-reviews.locations.destroy');
            Route::post('/google-reviews/locations/{location}/sync', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'syncLocation'])->whereNumber('location')->name('google-reviews.locations.sync');
            Route::post('/google-reviews/reviews', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'storeManualReview'])->name('google-reviews.reviews.store');
            Route::post('/google-reviews/reviews/bulk-screenshots', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'storeBulkScreenshots'])->name('google-reviews.reviews.bulk-screenshots');
            Route::post('/google-reviews/reviews/{review}', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'updateManualReview'])->whereNumber('review')->name('google-reviews.reviews.update');
            Route::delete('/google-reviews/reviews/{review}', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'destroyReview'])->whereNumber('review')->name('google-reviews.reviews.destroy');
            Route::post('/google-reviews/reviews/{review}/toggle-visibility', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'toggleReviewVisibility'])->whereNumber('review')->name('google-reviews.reviews.toggle-visibility');
            Route::post('/google-reviews/reviews/{review}/toggle-featured', [\App\Http\Controllers\Crm\GoogleReviewController::class, 'toggleReviewFeatured'])->whereNumber('review')->name('google-reviews.reviews.toggle-featured');
        });
    });

    // ─── Modern React Inertia Buyback & Trade-In Suite ───
    Route::prefix('crm/buyback')->name('crm.buyback.')->middleware('can:manage-buyback')->group(function () {
        Route::get('/devices', [\App\Http\Controllers\Crm\BuybackController::class, 'devices'])->name('devices');
        Route::get('/devices/export', [\App\Http\Controllers\Crm\BuybackController::class, 'exportDevices'])->name('devices.export');
        Route::post('/devices/import', [\App\Http\Controllers\Crm\BuybackController::class, 'importDevices'])->name('devices.import');
        Route::put('/devices/{product}', [\App\Http\Controllers\Crm\BuybackController::class, 'updateDevice'])->whereNumber('product')->name('devices.update');

        Route::get('/tiers', [\App\Http\Controllers\Crm\BuybackController::class, 'tiers'])->name('tiers');
        Route::post('/tiers', [\App\Http\Controllers\Crm\BuybackController::class, 'storeTier'])->name('tiers.store');
        Route::put('/tiers/{tier}', [\App\Http\Controllers\Crm\BuybackController::class, 'updateTier'])->whereNumber('tier')->name('tiers.update');
        Route::post('/tiers/{tier}/duplicate', [\App\Http\Controllers\Crm\BuybackController::class, 'duplicateTier'])->whereNumber('tier')->name('tiers.duplicate');
        Route::delete('/tiers/{tier}', [\App\Http\Controllers\Crm\BuybackController::class, 'destroyTier'])->whereNumber('tier')->name('tiers.destroy');
        Route::get('/search-products', [\App\Http\Controllers\Crm\BuybackController::class, 'searchProducts'])->name('search-products');

        Route::get('/mapped-devices', [\App\Http\Controllers\Crm\BuybackController::class, 'mappedDevices'])->name('mapped-devices');
        Route::post('/mapped-devices/assign', [\App\Http\Controllers\Crm\BuybackController::class, 'assignMappedDevices'])->name('mapped-devices.assign');
        Route::get('/mapped-devices/export', [\App\Http\Controllers\Crm\BuybackController::class, 'exportMappedDevices'])->name('mapped-devices.export');
        Route::post('/mapped-devices/import', [\App\Http\Controllers\Crm\BuybackController::class, 'importMappedDevices'])->name('mapped-devices.import');
        Route::delete('/mapped-devices/{buybackDevice}', [\App\Http\Controllers\Crm\BuybackController::class, 'destroyMappedDevice'])->whereNumber('buybackDevice')->name('mapped-devices.destroy');
    });

    // Reporting
    Route::prefix('reporting')->name('reporting.')->middleware('can:view-reporting')->group(function () {
        Route::get('/sales', \App\Livewire\Zoffline\Reporting\SalesReport::class)->name('sales');
        Route::get('/sales-management', \App\Livewire\Zoffline\Reporting\ManagementSalesReport::class)->name('sales-management');
        Route::get('/sales-project', \App\Livewire\Zoffline\Reporting\ProjectSalesReport::class)->name('sales-project');
        Route::get('/promo', \App\Livewire\Zoffline\Reporting\PromoReport::class)->name('promo');
        Route::get('/products', \App\Livewire\Zoffline\Reporting\ProductReport::class)->name('products');
        Route::get('/stock', \App\Livewire\Zoffline\Reporting\StockReport::class)->name('stock');
        Route::get('/laporan-stok', \App\Livewire\Zoffline\Reporting\LaporanStok::class)->name('laporan-stok');
        Route::get('/laporan-unit-harga', \App\Livewire\Zoffline\Reporting\LaporanUnitRentangHarga::class)->name('laporan-unit-harga')->middleware('can:cek-unit-rentang-harga');
        Route::get('/staff', \App\Livewire\Zoffline\Reporting\StaffReport::class)->name('staff');
        Route::get('/laba-rugi', \App\Livewire\Zoffline\Reporting\IncomeStatement::class)->name('income-statement');
        Route::get('/profit', \App\Livewire\Zoffline\Reporting\ProfitReport::class)->name('profit');
        Route::get('/closing-kasir', \App\Livewire\Zoffline\Reporting\ClosingKasirReport::class)->name('closing-kasir');
        Route::get('/pembatalan', \App\Livewire\Zoffline\Reporting\CancellationReport::class)->name('pembatalan');
        Route::get('/sales-order', \App\Livewire\Zoffline\Reporting\SalesOrderReport::class)->name('sales-order');
        Route::get('/warranty', WarrantyReport::class)->name('warranty');
        Route::get('/warranty/pdf', [WarrantyReportPdfController::class, 'export'])->name('warranty.pdf');
        Route::get('/return-report', \App\Livewire\Zoffline\Reporting\ReturnReport::class)->name('return-report');
        Route::get('/dashboard', \App\Livewire\Zoffline\Reporting\Dashboard::class)->name('dashboard-bm');
        Route::get('/laporan-pembayaran', \App\Livewire\Zoffline\Reporting\InvoiceReport::class)->name('pembayaran');
        Route::get('/order-issues', \App\Livewire\Admin\Orders\OrderIssuesIndex::class)->name('order-issues');
        Route::get('/sell-phone-issues', \App\Livewire\Admin\SellPhone\SellPhoneIssuesIndex::class)->name('sell-phone-issues');
        Route::get('/message-logs', \App\Livewire\Zoffline\Reporting\MessageLogReport::class)->name('message-logs')->middleware('can:view-message-logs');
        Route::get('/message-logs/{id}/attachment', [\App\Http\Controllers\MessageLogAttachmentController::class, 'show'])->name('message-logs.attachment')->middleware('can:view-message-logs');
    });
});

// ─── Trade In & Sell Phone Client Pages (accessible by authenticated users, e.g. FL or customer) ───
Route::middleware(['auth'])->group(function () {
    Route::get('/sell-phone', SellPhone::class)->name('sell-phone');
    Route::get('/sell-phone-history', SellPhoneHistory::class)->name('sell-phone-history');
    Route::get('/sell-phone/{sellPhone}/detail', \App\Livewire\Pages\SellPhoneDetail::class)->name('sell-phone.show');

    Route::get('/trade-in/{product:slug?}', TradeIn::class)->name('trade-in');
    Route::get('/trade-in-history', \App\Livewire\Pages\TradeInHistory::class)->name('trade-in-history');
    Route::get('/trade-in/{product}/submit', \App\Livewire\Pages\SubmitTradeIn::class)->name('trade-in.submit');
    Route::get('/trade-in/{tradeIn}/detail', \App\Livewire\Pages\TradeInDetail::class)->name('trade-ins.show');
    // Route::get('/orders', \App\Livewire\Pages\OrderHistory::class)->name('orders.index');
    // Route::get('/orders/{order}', \App\Livewire\Pages\OrderDetail::class)->name('orders.show');
    // Route::get('/orders/{order}/confirmation', \App\Livewire\Pages\OrderConfirmation::class)->name('orders.confirmation');

    Route::get('/profile', UserProfile::class)->name('profile');
});

// ─── Admin Routes (requires auth + admin role) ──────────────────
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    // Route::get('/pos', \App\Livewire\Admin\Pos\PointOfSale::class)->name('pos')->middleware('can:view-pos');
    Route::livewire('/dashboard', 'pages::admin.dashboard')->name('dashboard')->middleware('can:view_dashboard');
    // QC & Inspeksi
    Route::get('/purchase-invoice-export', AccurateInvoiceExport::class)->name('purchase.invoice.export');

    // Administrator
    Route::livewire('/users', 'pages::admin.user-management')->name('users')->middleware('can:manage-users');
    Route::get('/users/duplicates', DuplicateUsers::class)->name('users.duplicates')->middleware('can:manage-users');
    Route::livewire('/roles', 'pages::admin.role-permission')->name('roles')->middleware('can:manage-users');
    Route::get('/user/operational', UserOperational::class)->name('user.operational')->middleware('can:manage-users');
    Route::get('/user/employes', EmployeManage::class)->name('user.employes')->middleware('can:manage-users');
    Route::get('/user/vendors', VendorManage::class)->name('user.vendors')->middleware('can:manage-users');

    // Katalog Pusat
    Route::get('/products', \App\Livewire\Admin\Products\ProductManagement::class)->name('products')->middleware('can:manage-new-catalog');
    Route::get('/second-products', \App\Livewire\Admin\Products\SecondProductManagement::class)->name('second-products')->middleware('can:manage-second-catalog');
    Route::get('/categories', \App\Livewire\Admin\Products\CategoryManagement::class)->name('categories')->middleware('can:manage-categories');
    Route::get('/brands', \App\Livewire\Admin\Products\BrandManagement::class)->name('brands')->middleware('can:manage-brands');
    Route::get('/products/{product}/variants', \App\Livewire\Admin\Products\VariantManagement::class)->name('products.variants')->middleware('can:manage-new-catalog');
    Route::get('/second-products/{product}/variants', \App\Livewire\Admin\Products\SecondVariantManagement::class)->name('second-products.variants')->middleware('can:manage-second-catalog');
    Route::get('/accurate-products', \App\Livewire\Admin\Accurate\ProductAccurateManagement::class)->name('accurate-products')->middleware('can:manage-accurate-products');
    Route::get('/accurate-customers', \App\Livewire\Admin\Accurate\CustomerAccurateManagement::class)->name('accurate-customers')->middleware('can:manage-accurate-customers');
    Route::get('/accurate-sync-sn', \App\Livewire\Admin\Accurate\SerialNumberSync::class)->name('accurate-sync-sn')->middleware('can:manage-accurate-products');
    Route::get('/accurate/sync-issues', \App\Livewire\Admin\Accurate\SyncIssuesIndex::class)->name('accurate.sync-issues')->middleware('can:manage-accurate-products');
    Route::get('/accurate/sales-sync-logs', \App\Livewire\Admin\Accurate\SalesSyncLogsIndex::class)->name('accurate.sales-sync-logs')->middleware('can:manage-orders');
    Route::get('/warehouse-stocks', \App\Livewire\Admin\Warehouse\StockManagement::class)->name('warehouse-stocks')->middleware('can:view-warehouse-stocks');



    // Pesanan
    Route::get('/orders', \App\Livewire\Admin\Orders\OrderManagement::class)->name('orders.management')->middleware('can:manage-orders');
    Route::get('/orders/issues', \App\Livewire\Admin\Orders\OrderIssuesIndex::class)->name('orders.issues')->middleware('can:manage-orders');
    Route::get('/orders/import-draft', \App\Livewire\Admin\Orders\ImportDraft::class)->name('orders.import-draft')->middleware('can:manage-orders');
    Route::get('/orders/reset-to-draft', \App\Livewire\Admin\Orders\ResetToDraft::class)->name('orders.reset-to-draft')->middleware('can:manage-orders');

    // Customer Deposits
    Route::get('/customer-deposits', \App\Livewire\Admin\Finance\CustomerDeposit\Index::class)->name('customer-deposits.index')->middleware('can:manage-orders');

    // Finance Dashboard
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/warranty-return', \App\Livewire\Admin\Finance\WarrantyReturn::class)->name('warranty-return');
        Route::get('/warranty-return/{claim}', \App\Livewire\Admin\Finance\WarrantyReturnShow::class)->name('warranty-return.show');
    });

    // Sales Order (Mini Accurate)
    Route::prefix('sales-orders')->name('sales-orders.')->middleware('can:manage-orders')->group(function () {
        Route::get('/', \App\Livewire\Admin\Orders\SalesOrder\Index::class)->name('index');
        Route::get('/create', \App\Livewire\Admin\Orders\SalesOrder\Create::class)->name('create');
        Route::get('/{order}', \App\Livewire\Admin\Orders\SalesOrder\Show::class)->name('show');
    });

    // Settings
    Route::get('/settings/whatsapp', \App\Livewire\Admin\Settings\WhatsAppSettings::class)->name('settings.whatsapp')->middleware('can:manage-settings');
    Route::get('/settings/system-reset', \App\Livewire\Admin\Settings\SystemReset::class)->name('settings.system-reset')->middleware('can:manage-settings');
    Route::get('/settings/system-reset/export', [\App\Http\Controllers\SystemResetExportController::class, 'exportSo'])->name('settings.system-reset.export-so')->middleware('can:manage-settings');
    Route::get('/settings/telegram', \App\Livewire\Admin\Settings\TelegramConnection::class)->name('settings.telegram')->middleware('can:manage-settings');
    Route::get('/settings/business-units', \App\Livewire\Admin\Settings\BusinessUnitIndex::class)->name('settings.business-units')->middleware('can:manage-settings');
    Route::get('/settings/payment-methods', \App\Livewire\Admin\Settings\PaymentMethodIndex::class)->name('settings.payment-methods')->middleware('can:manage-settings');
    Route::get('/settings/shipping', \App\Livewire\Admin\Settings\ShippingSettings::class)->name('settings.shipping')->middleware('can:manage-settings');
    Route::get('/settings/catalog', \App\Livewire\Admin\Settings\CatalogSettings::class)->name('settings.catalog')->middleware('can:manage-settings');
    Route::get('/settings/warehouse', \App\Livewire\Admin\Settings\Warehouse\Index::class)->name('settings.warehouse')->middleware('can:manage-settings');
    Route::livewire('/settings/pos', 'pages::admin.settings.pos-settings')->name('settings.pos')->middleware('can:manage-settings');
    Route::get('/settings/approval-rules', \App\Livewire\Admin\Settings\ApprovalRule\Index::class)->name('settings.approval-rules')->middleware('can:manage-settings');
    Route::get('/inventory/stock-adjustment', \App\Livewire\Admin\Inventory\StockAdjustment\Index::class)->name('adjustment.index')->middleware('can:view-stock');

    // Approvals
    Route::get('/approvals', \App\Livewire\Admin\Approvals\Index::class)->name('approvals.index');


    Route::prefix('promos')->name('promos.')->middleware('can:manage-promos')->group(function () {
        Route::get('/', App\Livewire\Admin\Promo\Index::class)->name('index');
        Route::get('/create', App\Livewire\Admin\Promo\Form::class)->name('create');
        Route::get('/{promo}/edit', App\Livewire\Admin\Promo\Form::class)->name('edit');
    });

    Route::prefix('manual-discount')->name('manual-discount.')->middleware('can:manage-promos')->group(function () {
        Route::get('/', App\Livewire\Admin\ManualDiscount\Index::class)->name('index');
        Route::get('/create', App\Livewire\Admin\ManualDiscount\Form::class)->name('create');
        Route::get('/{id}/edit', App\Livewire\Admin\ManualDiscount\Form::class)->name('edit');
    });

    Route::get('/trade-ins', App\Livewire\Admin\TradeIn\Index::class)->name('trade-ins.index')->middleware('can:manage-trade-in');
    Route::get('/trade-ins/{tradeIn}', App\Livewire\Admin\TradeIn\Show::class)->name('trade-ins.show')->middleware('can:manage-trade-in');

    Route::get('/sell-phones', App\Livewire\Admin\SellPhone\Index::class)->name('sell-phones.index')->middleware('can:manage-trade-in');
    Route::get('/sell-phones/issues', App\Livewire\Admin\SellPhone\SellPhoneIssuesIndex::class)->name('sell-phones.issues')->middleware('can:manage-trade-in');
    Route::get('/sell-phones/{sellPhone}', App\Livewire\Admin\SellPhone\Show::class)->name('sell-phones.show')->middleware('can:manage-trade-in');

    Route::prefix('buyback')->name('buyback.')->middleware('can:manage-buyback')->group(function () {
        Route::get('/devices', App\Livewire\Admin\Buyback\DeviceIndex::class)->name('index');
        Route::get('/mapped-devices', App\Livewire\Admin\Buyback\MappedDeviceIndex::class)->name('mapped-devices');
        Route::get('/mapped-devices/{tier_id}', App\Livewire\Admin\Buyback\MappedDeviceShow::class)->name('mapped-devices.show');
        Route::get('/devices/create', App\Livewire\Admin\Buyback\DeviceForm::class)->name('create');
        Route::get('/tiers', App\Livewire\Admin\Buyback\TierIndex::class)->name('tiers');
    });

    Route::prefix('warranty')->name('warranty.')->group(function () {
        Route::get('/policies', \App\Livewire\Admin\Warranty\PolicyManagement::class)->name('policies');
        Route::get('/claims', \App\Livewire\Admin\Warranty\ClaimManagement::class)->name('claims');
        Route::get('/pending-activations', \App\Livewire\Admin\Warranty\PendingActivationManagement::class)->name('pending-activations');
    });

    Route::prefix('qc')->name('qc.')->group(function () {
        Route::get('/templates', App\Livewire\Admin\Qc\TemplateIndex::class)->name('templates')->middleware('can:manage-qc-templates');
        Route::get('/inbound', App\Livewire\Admin\Qc\VendorInboundQc::class)->name('inbound')->middleware('can:manage-qc-inspections');
        Route::get('/device', App\Livewire\Admin\Qc\DeviceSearch::class)->name('device-search')->middleware('can:manage-qc-inspections');
        Route::get('/device/{imei}', App\Livewire\Admin\Qc\DevicePassport::class)->name('device-passport')->middleware('can:manage-qc-inspections');
        Route::get('/inspect/{secondProductVariant}', App\Livewire\Admin\Qc\InspectionForm::class)->name('inspect')->middleware('can:manage-qc-inspections');
    });
});

// Route::get('/qc/device/{imei}', App\Livewire\Pages\PublicDeviceQc::class)->name('public.device-qc');

// ─── CS Chat Route (Unified with Zoffline E-Commerce) ──
Route::get('/admin/cs-chat', function () {
    return redirect()->route('crm.chat');
})->middleware(['auth', 'can:access-cs-chat'])->name('admin.cs-chat');

// ─── Logout ─────────────────────────────────────────────────────
Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/');
})->middleware('auth')->name('logout');

// ─── Google OAuth Routes ────────────────────────────────────────
Route::get('/auth/google', [\App\Http\Controllers\GoogleCallbackController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [\App\Http\Controllers\GoogleCallbackController::class, 'handleGoogleCallback'])->name('auth.google.callback');


// ─── Erzap Webhook Routes (Dynamic Source Support) ────────────────
Route::post('/web_service/import_produk_json/new.json', [\App\Http\Controllers\Api\ErzapProductController::class, 'store']);
Route::post('/web_service/import_produk_json/new', [\App\Http\Controllers\Api\ErzapProductController::class, 'store']);
Route::post('/web_service/sinkronisasi_stok/new', [\App\Http\Controllers\Api\ErzapProductController::class, 'syncStock']);

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/ai-test', function () {
        $response = \Laravel\Ai\agent(instructions: 'Anda adalah asisten AI untuk Chatbot Tokopon')
            ->prompt('Buatkan pantun 2 baris tentang tokopon');

        return $response;
    });

    Route::get('/ai-analyze-db', function () {
        $agent = new DatabaseAnalyzerAgent();

        try {
            $response = $agent->prompt('Tolong hitung ada berapa jumlah data di dalam tabel users.');
            return $response;
        } catch (ProviderOverloadedException $e) {
            // Tangkap error jika server Gemini kepenuhan
            return response()->json([
                'status' => 'error',
                'message' => 'Maaf, server AI sedang sibuk memproses terlalu banyak permintaan. Silakan coba beberapa detik lagi.'
            ], 503);
        } catch (\Exception $e) {
            // Tangkap error umum lainnya
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
            ], 500);
        }
    });
});

// Cloudflare R2 Media Proxy (bypasses Indonesian ISP block on *.r2.dev)
Route::get('/media-r2/{path}', [\App\Http\Controllers\R2MediaProxyController::class, 'show'])
    ->where('path', '.*')
    ->name('r2.media');
Route::get('/media-r2-legacy/{path}', [\App\Http\Controllers\R2MediaProxyController::class, 'showLegacy'])
    ->where('path', '.*')
    ->name('r2.media.legacy');
