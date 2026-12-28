<?php

namespace App\Http\Controllers\Api\Bridge;

use App\Http\Controllers\Controller;
use App\Jobs\SyncSalesOrderToAccurateJob;
use App\Models\Branch;
use App\Models\OnlineStockReservation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\TokoponBridgeFeeSummary;
use App\Models\TokoponBridgeOrderLink;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\OnlineStockService;
use App\Services\SecondUnitShowcaseService;
use App\Services\SettingService;
use App\Support\InputSanitizer;
use App\Support\TokoponBridgeSigner;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class MarketplaceBridgeOrderController extends Controller
{
    public function __construct(
        protected OnlineStockService $onlineStockService,
        protected SecondUnitShowcaseService $secondUnitService,
        protected SettingService $settingService
    ) {}

    /**
     * Terima pesanan OFFICIAL_1P yang sudah LUNAS dari Tokopon Core secara idempotent,
     * kunci stok/unit atomik, masukkan ke antrian Admin Gudang (`order_channel = MOBILE_APP`),
     * lalu kirim Sales Order (SO) ke Accurate ERP di background.
     */
    public function store1pOrder(Request $request): JsonResponse
    {
        $idempotencyKey = (string) $request->attributes->get('tokopon_idempotency_key', '');
        if ($idempotencyKey === '') {
            $idempotencyKey = trim((string) ($request->header('X-Tokopon-Idempotency-Key') ?: $request->input('idempotency_key', '')));
        }

        $validated = $request->validate([
            'seller_order_id' => 'required|string|max:64',
            'order_number' => 'required|string|max:64',
            'business_unit_ref' => 'nullable|string|max:32',
            'business_unit_id' => 'nullable|integer',
            'fulfillment_type' => 'nullable|string|max:32',
            'pickup_warehouse_id' => 'nullable|integer',
            'pickup_branch_code' => 'nullable|string|max:32',
            'customer' => 'required|array',
            'customer.name' => 'required|string|max:150',
            'customer.phone' => 'required|string|max:32',
            'customer.email' => 'nullable|email|max:160',
            'shipping_address' => 'required|array',
            'shipping_address.address' => 'required|string|max:500',
            'shipping_address.city' => 'nullable|string|max:100',
            'shipping_address.postal_code' => 'nullable|string|max:16',
            'paid_at' => 'required|date',
            'payment_ref' => 'required|string|max:120',
            'items' => 'required|array|min:1',
            'items.*.external_product_id' => 'required',
            'items.*.external_unit_id' => 'nullable',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'shipping_cost' => 'nullable|numeric|min:0',
            'seller_discount' => 'nullable|numeric|min:0',
            'grand_total' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        // 1. Cek Idempotency sebelum menyentuh stok/transaksi
        $existingLink = TokoponBridgeOrderLink::query()
            ->where('idempotency_key', $idempotencyKey)
            ->orWhere('external_seller_order_id', $validated['seller_order_id'])
            ->with(['order.items', 'order.warehouse', 'order.pickupWarehouse', 'order.shipping'])
            ->first();

        if ($existingLink && $existingLink->order) {
            return response()->json([
                'success' => true,
                'idempotent_replay' => true,
                'data' => $this->formatBridgeOrderResponse($existingLink),
            ], 200);
        }

        // 2. Sanitasi teks pelanggan & pengiriman
        $customerName = InputSanitizer::cleanPlainText($validated['customer']['name'], 120) ?: 'Pelanggan Tokopon';
        $customerPhone = preg_replace('/[^0-9+]/', '', (string) $validated['customer']['phone']) ?: '';
        $customerEmail = !empty($validated['customer']['email']) ? strtolower(trim((string) $validated['customer']['email'])) : null;
        $shippingAddrText = InputSanitizer::cleanPlainText($validated['shipping_address']['address'], 500);
        $shippingCity = InputSanitizer::cleanPlainText($validated['shipping_address']['city'] ?? 'Indonesia', 100);
        $shippingPostal = InputSanitizer::cleanPlainText($validated['shipping_address']['postal_code'] ?? '', 16);
        $notes = isset($validated['notes']) ? (InputSanitizer::cleanPlainText($validated['notes'], 500) ?: null) : null;

        // 3. Normalisasi fulfillment type & gudang
        $rawFulfillment = strtoupper(trim((string) ($validated['fulfillment_type'] ?? 'DELIVERY')));
        $fulfillmentType = in_array($rawFulfillment, ['PICK_UP', 'PICKUP', 'PICKUP_BRANCH', 'O2O_QC_BRANCH'], true)
            ? 'PICK_UP'
            : 'DELIVERY';

        $pickupWarehouseId = isset($validated['pickup_warehouse_id']) ? (int) $validated['pickup_warehouse_id'] : null;
        if (!$pickupWarehouseId && !empty($validated['pickup_branch_code']) && preg_match('/^WH-(\d+)$/i', trim((string) $validated['pickup_branch_code']), $m)) {
            $pickupWarehouseId = (int) $m[1];
        }

        // 4. Resolusi Business Unit
        $businessUnitId = $this->resolveBusinessUnitId(
            $validated['business_unit_id'] ?? null,
            $validated['business_unit_ref'] ?? null
        );
        if (!$businessUnitId) {
            $firstProductId = (int) ($validated['items'][0]['external_product_id'] ?? 0);
            if ($firstProductId > 0) {
                $firstProduct = ProductAccurate::find($firstProductId);
                if ($firstProduct && $firstProduct->business_unit_id) {
                    $businessUnitId = (int) $firstProduct->business_unit_id;
                }
            }
        }

        $this->onlineStockService->releaseExpiredReservations();

        $pickupWarehouse = null;
        $defaultOrderWarehouse = null;

        if ($fulfillmentType === 'PICK_UP') {
            if ($pickupWarehouseId) {
                $pickupWarehouse = Warehouse::where('id', $pickupWarehouseId)
                    ->storePickup()
                    ->when($businessUnitId, fn ($q) => $q->where('business_unit_id', $businessUnitId))
                    ->first();
            }

            if (!$pickupWarehouse) {
                return response()->json([
                    'success' => false,
                    'code' => 'BRIDGE_PICKUP_WAREHOUSE_INVALID',
                    'message' => 'Cabang pengambilan (Store Pick Up) tidak valid atau belum aktif.',
                ], 422);
            }

            $defaultOrderWarehouse = $pickupWarehouse;
            if (!$businessUnitId && $pickupWarehouse->business_unit_id) {
                $businessUnitId = (int) $pickupWarehouse->business_unit_id;
            }
        } else {
            $deliveryWarehouses = $this->onlineStockService->getOnlineWarehouses($businessUnitId, 'delivery');
            if ($deliveryWarehouses->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'code' => 'BRIDGE_DELIVERY_WAREHOUSE_MISSING',
                    'message' => 'Tidak ada gudang online Delivery yang aktif untuk Unit Bisnis ini.',
                ], 422);
            }
            $defaultOrderWarehouse = $deliveryWarehouses->first();
            if (!$businessUnitId && $defaultOrderWarehouse->business_unit_id) {
                $businessUnitId = (int) $defaultOrderWarehouse->business_unit_id;
            }
        }

        // 5. Validasi aritmetika sebelum transaksi DB
        $shippingCost = $fulfillmentType === 'PICK_UP' ? 0.0 : (float) ($validated['shipping_cost'] ?? 0);
        $sellerDiscount = (float) ($validated['seller_discount'] ?? 0);
        $grandTotal = (float) $validated['grand_total'];

        $computedSubtotal = 0.0;
        $lineDiscountTotal = 0.0;
        foreach ($validated['items'] as $row) {
            $computedSubtotal += ((float) $row['unit_price']) * ((int) $row['qty']);
            $lineDiscountTotal += (float) ($row['discount'] ?? 0);
        }
        $totalDiscount = $lineDiscountTotal + $sellerDiscount;
        if (abs(($computedSubtotal - $totalDiscount + $shippingCost) - $grandTotal) > 1.0) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_AMOUNT_MISMATCH',
                'message' => 'Total grand_total tidak sesuai dengan penjumlahan item, diskon, dan ongkos kirim.',
            ], 422);
        }

        $customerUser = $this->resolveBridgeCustomerUser($customerName, $customerPhone, $customerEmail);
        $paidAt = Carbon::parse($validated['paid_at']);

        try {
            $link = DB::transaction(function () use (
                $validated,
                $idempotencyKey,
                $customerUser,
                $customerName,
                $customerPhone,
                $customerEmail,
                $shippingAddrText,
                $shippingCity,
                $shippingPostal,
                $notes,
                $businessUnitId,
                $fulfillmentType,
                $pickupWarehouse,
                $defaultOrderWarehouse,
                $shippingCost,
                $totalDiscount,
                $computedSubtotal,
                $grandTotal,
                $paidAt
            ) {
                $deliveryOnlineWarehouseIds = $fulfillmentType === 'DELIVERY'
                    ? $this->onlineStockService->getOnlineWarehouses($businessUnitId, 'delivery')->pluck('id')->map(fn ($id) => (int) $id)->all()
                    : [];

                $orderItemsToCreate = [];
                $reservationsToCreate = [];

                foreach ($validated['items'] as $row) {
                    $productId = (int) $row['external_product_id'];
                    $qty = (int) $row['qty'];
                    $unitPrice = (float) $row['unit_price'];
                    $discount = (float) ($row['discount'] ?? 0);
                    $requestedUnitId = !empty($row['external_unit_id']) ? (int) $row['external_unit_id'] : null;

                    $product = ProductAccurate::with('businessUnit')->findOrFail($productId);
                    $isSecondSerialized = $this->secondUnitService->isSecondProduct($product) && (bool) $product->has_sn;

                    $selectedSnModel = null;
                    $cleanSns = [];
                    $itemReservations = [];

                    if ($requestedUnitId) {
                        if ($qty !== 1) {
                            throw new Exception("Pemilihan unit spesifik ('{$product->name}') hanya berlaku untuk qty = 1 per baris.");
                        }

                        $selectedSnModel = ProductSerialNumber::where('id', $requestedUnitId)
                            ->where('status', 'Available')
                            ->where(function ($q) use ($product) {
                                $q->where('product_accurate_id', $product->id);
                                if (!empty($product->item_no)) {
                                    $q->orWhere(function ($sub) use ($product) {
                                        $sub->where('item_no', $product->item_no);
                                        if ($product->business_unit_id) {
                                            $sub->where('business_unit_id', $product->business_unit_id);
                                        }
                                    });
                                }
                            })
                            ->lockForUpdate()
                            ->first();

                        if (!$selectedSnModel) {
                            throw new Exception("Unit spesifik '{$product->name}' (UNIT-{$requestedUnitId}) sudah tidak tersedia.");
                        }

                        $snAlreadyReserved = OnlineStockReservation::active()
                            ->where('product_serial_number_id', $selectedSnModel->id)
                            ->exists();
                        if ($snAlreadyReserved) {
                            throw new Exception("Unit spesifik '{$product->name}' (UNIT-{$requestedUnitId}) sedang dikunci pesanan lain.");
                        }

                        if ($fulfillmentType === 'PICK_UP' && $pickupWarehouse && (int) $selectedSnModel->warehouse_id !== (int) $pickupWarehouse->id) {
                            throw new Exception("Unit spesifik tidak berada di cabang pengambilan '{$pickupWarehouse->name}'.");
                        }
                        if ($fulfillmentType === 'DELIVERY' && !in_array((int) $selectedSnModel->warehouse_id, $deliveryOnlineWarehouseIds, true)) {
                            throw new Exception('Unit spesifik tidak berada di gudang pengiriman online aktif.');
                        }

                        $selectedSnModel->update(['status' => 'Reserved']);
                        $cleanSns = [(string) $selectedSnModel->serial_number];
                        $itemReservations[] = [
                            'product_accurate_id' => $product->id,
                            'business_unit_id' => $businessUnitId,
                            'warehouse_id' => (int) $selectedSnModel->warehouse_id,
                            'product_serial_number_id' => $selectedSnModel->id,
                            'qty' => 1,
                        ];
                    } elseif ($isSecondSerialized) {
                        $targetWhIds = $fulfillmentType === 'PICK_UP'
                            ? ($pickupWarehouse ? [(int) $pickupWarehouse->id] : [])
                            : $deliveryOnlineWarehouseIds;

                        $reservedSnIds = OnlineStockReservation::active()
                            ->whereNotNull('product_serial_number_id')
                            ->pluck('product_serial_number_id')
                            ->map(fn ($id) => (int) $id)
                            ->all();

                        $eligibleSns = ProductSerialNumber::where('status', 'Available')
                            ->whereNotNull('sell_price')
                            ->where('sell_price', '>', 0)
                            ->whereIn('warehouse_id', $targetWhIds)
                            ->where(function ($q) use ($product) {
                                $q->where('product_accurate_id', $product->id);
                                if (!empty($product->item_no)) {
                                    $q->orWhere(function ($sub) use ($product) {
                                        $sub->where('item_no', $product->item_no);
                                        if ($product->business_unit_id) {
                                            $sub->where('business_unit_id', $product->business_unit_id);
                                        }
                                    });
                                }
                            })
                            ->when(!empty($reservedSnIds), fn ($q) => $q->whereNotIn('id', $reservedSnIds))
                            ->lockForUpdate()
                            ->orderBy('id')
                            ->get();

                        if ($eligibleSns->count() < $qty) {
                            throw new Exception("Stok unit siap jual '{$product->name}' tidak mencukupi (tersedia: {$eligibleSns->count()}, diminta: {$qty}).");
                        }

                        // Kunci seluruh SN yang dialokasikan (termasuk qty > 1) agar tidak muncul AVAILABLE di feed
                        $selectedSns = $eligibleSns->take($qty);
                        foreach ($selectedSns as $snModel) {
                            $snModel->update(['status' => 'Reserved']);
                            $cleanSns[] = (string) $snModel->serial_number;
                            $itemReservations[] = [
                                'product_accurate_id' => $product->id,
                                'business_unit_id' => $businessUnitId,
                                'warehouse_id' => (int) $snModel->warehouse_id,
                                'product_serial_number_id' => $snModel->id,
                                'qty' => 1,
                            ];
                        }
                    } else {
                        // Kunci baris produk, stok gudang terkait, dan reservasi aktif untuk mencegah oversell saat konkurensi tinggi
                        ProductAccurate::whereKey($product->id)->lockForUpdate()->first();

                        $lockWhIds = $fulfillmentType === 'PICK_UP'
                            ? ($pickupWarehouse ? [(int) $pickupWarehouse->id] : [])
                            : $deliveryOnlineWarehouseIds;

                        if (!empty($lockWhIds)) {
                            WarehouseStock::query()
                                ->where('variant_id', $product->id)
                                ->whereIn('variant_type', [
                                    ProductAccurate::class,
                                    'App\\Models\\ProductAccurate',
                                    'ProductAccurate',
                                ])
                                ->whereIn('warehouse_id', $lockWhIds)
                                ->orderBy('id')
                                ->lockForUpdate()
                                ->get();
                        }

                        OnlineStockReservation::query()
                            ->active()
                            ->where('product_accurate_id', $product->id)
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get();

                        $breakdown = $this->onlineStockService->getProductStockBreakdown($product, refreshLiveFromAccurate: false);

                        if ($fulfillmentType === 'PICK_UP') {
                            $whStock = (int) ($breakdown['per_warehouse_map'][$pickupWarehouse->id] ?? 0);
                            if ($whStock < $qty) {
                                throw new Exception("Stok '{$product->name}' di cabang {$pickupWarehouse->name} tidak mencukupi (tersedia: {$whStock}, diminta: {$qty}).");
                            }
                            $reservationWarehouseId = (int) $pickupWarehouse->id;
                        } else {
                            $deliveryStock = (int) ($breakdown['total_delivery_stock'] ?? 0);
                            if ($deliveryStock < $qty) {
                                throw new Exception("Stok online '{$product->name}' tidak mencukupi (tersedia: {$deliveryStock}, diminta: {$qty}).");
                            }
                            $reservationWarehouseId = null;
                        }

                        $itemReservations[] = [
                            'product_accurate_id' => $product->id,
                            'business_unit_id' => $businessUnitId,
                            'warehouse_id' => $reservationWarehouseId,
                            'product_serial_number_id' => null,
                            'qty' => $qty,
                        ];
                    }

                    $orderItemsToCreate[] = [
                        'product_variant_id' => $product->id,
                        'product_variant_type' => ProductAccurate::class,
                        'product_name' => $product->name,
                        'qty' => $qty,
                        'price_at_checkout' => $unitPrice,
                        'subtotal' => $unitPrice * $qty,
                        'discount_amount' => $discount,
                        'promo_discount_amount' => 0,
                        'serial_number' => !empty($cleanSns) ? implode(', ', $cleanSns) : null,
                    ];

                    $reservationsToCreate[] = $itemReservations;
                }

                $defaultSalesId = $this->settingService->get("ecommerce_sales_{$businessUnitId}", $this->settingService->get('ecommerce_default_sales_id'));
                $defaultBranchName = $this->settingService->get("ecommerce_branch_{$businessUnitId}", $this->settingService->get('ecommerce_default_branch_name', 'Banjarbaru'));
                $branchId = Branch::where('name', $defaultBranchName)->value('id');
                $defaultHandledById = $this->settingService->get("ecommerce_handled_by_{$businessUnitId}", $this->settingService->get('ecommerce_default_handled_by_id'));

                $initialWarehouseId = $pickupWarehouse?->id
                    ?? ($reservationsToCreate[0][0]['warehouse_id'] ?? null)
                    ?? $defaultOrderWarehouse?->id;

                $dateNow = now();
                $orderNumber = 'MOB-' . $dateNow->format('Ymd') . '-' . mt_rand(1000, 9999) . '-' . str_pad(
                    (string) (Order::whereDate('order_date', $dateNow->format('Y-m-d'))
                        ->where('order_channel', 'MOBILE_APP')
                        ->count() + 1),
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                $shippingSnapshot = [
                    'type' => $fulfillmentType,
                    'store' => $pickupWarehouse?->name ?? $defaultOrderWarehouse?->name,
                    'name' => $customerName,
                    'customer_name' => $customerName,
                    'phone' => $customerPhone,
                    'email' => $customerEmail,
                    'address' => $shippingAddrText,
                    'city' => $shippingCity,
                    'postal_code' => $shippingPostal,
                    'bridge_source' => 'TOKOPON_CORE',
                    'external_seller_order_id' => $validated['seller_order_id'],
                    'external_order_number' => $validated['order_number'],
                ];

                // Order channel tetap MOBILE_APP agar antrian Admin Gudang, fulfillment & Accurate Sync berjalan mulus
                $order = Order::create([
                    'business_unit_id' => $businessUnitId,
                    'user_id' => $customerUser->id,
                    'warehouse_id' => $initialWarehouseId,
                    'pickup_warehouse_id' => $pickupWarehouse?->id,
                    'branch_id' => $branchId,
                    'sales_id' => !empty($defaultSalesId) ? (int) $defaultSalesId : null,
                    'handled_by' => !empty($defaultHandledById) ? (int) $defaultHandledById : null,
                    'order_number' => $orderNumber,
                    'order_date' => $dateNow->format('Y-m-d'),
                    'total_amount' => $computedSubtotal,
                    'shipping_cost' => $shippingCost,
                    'discount_amount' => $totalDiscount,
                    'grand_total' => $grandTotal,
                    'order_status' => 'PROCESSING',
                    'fulfillment_type' => $fulfillmentType,
                    'fulfillment_status' => 'PENDING_ALLOCATION',
                    'order_channel' => 'MOBILE_APP',
                    'payment_expired_at' => null,
                    'shipping_address_snapshot' => $shippingSnapshot,
                    'notes' => $notes,
                ]);

                foreach ($orderItemsToCreate as $idx => $itemData) {
                    $itemData['order_id'] = $order->id;
                    $orderItem = OrderItem::create($itemData);

                    foreach ($reservationsToCreate[$idx] as $resPayload) {
                        OnlineStockReservation::create([
                            'order_id' => $order->id,
                            'order_item_id' => $orderItem->id,
                            'product_accurate_id' => $resPayload['product_accurate_id'],
                            'business_unit_id' => $resPayload['business_unit_id'],
                            'warehouse_id' => $resPayload['warehouse_id'],
                            'product_serial_number_id' => $resPayload['product_serial_number_id'],
                            'qty' => $resPayload['qty'],
                            'status' => 'ACTIVE',
                            'expires_at' => null,
                        ]);
                    }
                }

                OrderPayment::create([
                    'order_id' => $order->id,
                    'xendit_external_id' => 'TP-BRG-' . substr(hash('sha256', $idempotencyKey), 0, 24),
                    'amount' => $grandTotal,
                    'status' => 'PAID',
                    'paid_at' => $paidAt,
                ]);

                $bridgeLink = TokoponBridgeOrderLink::create([
                    'idempotency_key' => $idempotencyKey,
                    'external_seller_order_id' => $validated['seller_order_id'],
                    'external_order_number' => $validated['order_number'],
                    'order_id' => $order->id,
                    'business_unit_id' => $businessUnitId,
                    'payment_ref' => $validated['payment_ref'],
                    'paid_at' => $paidAt,
                    'request_payload' => $validated,
                ]);

                return $bridgeLink->load(['order.items', 'order.warehouse', 'order.pickupWarehouse', 'order.shipping']);
            });
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_ORDER_REJECTED',
                'message' => $e->getMessage(),
            ], 422);
        }

        // Order sudah lunas di Tokopon Core -> langsung terbitkan Sales Order (SO) ke Accurate di background
        SyncSalesOrderToAccurateJob::dispatch($link->order->id);

        return response()->json([
            'success' => true,
            'idempotent_replay' => false,
            'data' => $this->formatBridgeOrderResponse($link),
        ], 201);
    }

    /**
     * Cek status fulfillment, nomor SO Accurate & resi pengiriman khusus order 1P hasil bridge.
     */
    public function show1pOrder(string $identifier): JsonResponse
    {
        $link = TokoponBridgeOrderLink::query()
            ->where('external_seller_order_id', $identifier)
            ->orWhere('external_order_number', $identifier)
            ->orWhereHas('order', fn ($q) => $q->where('order_number', $identifier))
            ->with(['order.items', 'order.warehouse', 'order.pickupWarehouse', 'order.shipping'])
            ->first();

        if (!$link || !$link->order) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_ORDER_NOT_FOUND',
                'message' => 'Pesanan bridge 1P tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatBridgeOrderResponse($link),
        ]);
    }

    /**
     * Catat ringkasan harian pendapatan platform (komisi 3P, biaya layanan, ad boost, jasa QC O2O).
     * Sengaja disimpan terpisah di `tokopon_bridge_fee_summaries` — TIDAK pernah dicampur ke tabel `orders`.
     */
    public function recordDailyFeeSummary(Request $request): JsonResponse
    {
        $idempotencyKey = (string) $request->attributes->get('tokopon_idempotency_key', '');
        if ($idempotencyKey === '') {
            $idempotencyKey = trim((string) ($request->header('X-Tokopon-Idempotency-Key') ?: $request->input('idempotency_key', '')));
        }

        $validated = $request->validate([
            'summary_date' => 'required|date_format:Y-m-d',
            'currency' => 'nullable|string|max:8',
            'merchant_commission_total' => 'required|integer|min:0',
            'buyer_service_fee_total' => 'required|integer|min:0',
            'ad_boost_revenue_total' => 'required|integer|min:0',
            'o2o_qc_fee_total' => 'nullable|integer|min:0',
            'settled_orders_count' => 'required|integer|min:0',
            'breakdown' => 'nullable|array',
        ]);

        $existingByKey = TokoponBridgeFeeSummary::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existingByKey) {
            return response()->json([
                'success' => true,
                'idempotent_replay' => true,
                'data' => $this->formatFeeSummary($existingByKey),
            ], 200);
        }

        $existingByDate = TokoponBridgeFeeSummary::query()
            ->whereDate('summary_date', $validated['summary_date'])
            ->first();

        if ($existingByDate) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_FEE_SUMMARY_DATE_CONFLICT',
                'message' => 'Rekap fee untuk tanggal tersebut sudah tercatat dengan idempotency_key berbeda.',
                'data' => $this->formatFeeSummary($existingByDate),
            ], 409);
        }

        $commission = (int) $validated['merchant_commission_total'];
        $buyerFee = (int) $validated['buyer_service_fee_total'];
        $adBoost = (int) $validated['ad_boost_revenue_total'];
        $o2oQcFee = (int) ($validated['o2o_qc_fee_total'] ?? 0);
        $grossPlatformRevenue = $commission + $buyerFee + $adBoost + $o2oQcFee;

        $summary = TokoponBridgeFeeSummary::create([
            'idempotency_key' => $idempotencyKey,
            'summary_date' => $validated['summary_date'],
            'currency' => strtoupper(trim((string) ($validated['currency'] ?? 'IDR'))) ?: 'IDR',
            'merchant_commission_total' => $commission,
            'buyer_service_fee_total' => $buyerFee,
            'ad_boost_revenue_total' => $adBoost,
            'o2o_qc_fee_total' => $o2oQcFee,
            'gross_platform_revenue' => $grossPlatformRevenue,
            'settled_orders_count' => (int) $validated['settled_orders_count'],
            'breakdown_payload' => $validated['breakdown'] ?? [],
            'sync_status' => 'RECORDED',
        ]);

        return response()->json([
            'success' => true,
            'idempotent_replay' => false,
            'data' => $this->formatFeeSummary($summary),
        ], 201);
    }

    protected function resolveBridgeCustomerUser(string $name, string $phone, ?string $email): User
    {
        if ($email !== null && $email !== '') {
            $existing = User::where('email', $email)->first();
            if ($existing) {
                $hasStaffRole = $existing->roles()->whereNotIn('name', ['customer', 'user'])->exists();
                $hasDirectPerms = $existing->permissions()->exists();
                if (!$hasStaffRole && !$hasDirectPerms) {
                    return $existing;
                }
            }
        }

        $seed = ($email ?: '') . '|' . $phone . '|' . $name;
        $safeEmail = 'tp-' . substr(hash('sha256', strtolower($seed)), 0, 16) . '@customer.tokopon.local';

        $user = User::firstOrCreate(
            ['email' => $safeEmail],
            [
                'name' => $name,
                'password' => Hash::make(Str::random(40)),
            ]
        );

        if ($phone !== '') {
            UserProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['phone_number' => $phone]
            );
        }

        if (class_exists(Role::class)) {
            $customerRole = Role::where('name', 'customer')->where('guard_name', 'web')->first();
            if ($customerRole && !$user->hasRole('customer')) {
                $user->assignRole($customerRole);
            }
        }

        return $user;
    }

    protected function resolveBusinessUnitId(mixed $rawBuId, mixed $rawBuRef): ?int
    {
        if (is_numeric($rawBuId) && (int) $rawBuId > 0) {
            return (int) $rawBuId;
        }

        if (is_string($rawBuRef) && preg_match('/^BU-(\d+)$/i', trim($rawBuRef), $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    protected function formatBridgeOrderResponse(TokoponBridgeOrderLink $link): array
    {
        $order = $link->order;
        $isCompleted = strtoupper((string) $order->order_status) === 'COMPLETED';

        $items = $order->items->map(function ($item) use ($isCompleted) {
            $rawSns = !empty($item->serial_number)
                ? array_values(array_filter(array_map('trim', explode(',', (string) $item->serial_number))))
                : [];

            return [
                'id' => (int) $item->id,
                'external_product_id' => (string) $item->product_variant_id,
                'product_name' => (string) $item->product_name,
                'qty' => (int) $item->qty,
                'unit_price' => (float) $item->price_at_checkout,
                'discount' => (float) ($item->discount_amount ?? 0),
                'subtotal' => (float) $item->subtotal,
                'imei_hashes' => array_values(array_filter(array_map([TokoponBridgeSigner::class, 'hashImei'], $rawSns))),
                'imei_last4_list' => array_values(array_filter(array_map([TokoponBridgeSigner::class, 'extractImeiLast4'], $rawSns))),
                'serial_numbers' => $isCompleted ? $rawSns : [],
            ];
        })->values()->all();

        return [
            'bridge_link_id' => (int) $link->id,
            'idempotency_key' => (string) $link->idempotency_key,
            'external_seller_order_id' => (string) $link->external_seller_order_id,
            'external_order_number' => (string) $link->external_order_number,
            'zedpos_order_id' => (int) $order->id,
            'zedpos_order_number' => (string) $order->order_number,
            'business_unit_id' => (int) $order->business_unit_id,
            'business_unit_ref' => 'BU-' . $order->business_unit_id,
            'order_channel' => (string) $order->order_channel,
            'order_status' => (string) $order->order_status,
            'fulfillment_type' => (string) $order->fulfillment_type,
            'fulfillment_status' => $order->fulfillment_status,
            'accurate_so_number' => $order->accurate_so_number,
            'payment_ref' => $link->payment_ref,
            'paid_at' => $link->paid_at?->toIso8601String(),
            'warehouse' => $order->warehouse ? [
                'id' => (int) $order->warehouse->id,
                'branch_code' => 'WH-' . $order->warehouse->id,
                'name' => (string) $order->warehouse->name,
            ] : null,
            'pickup_warehouse' => $order->pickupWarehouse ? [
                'id' => (int) $order->pickupWarehouse->id,
                'branch_code' => 'WH-' . $order->pickupWarehouse->id,
                'name' => (string) $order->pickupWarehouse->name,
            ] : null,
            'shipping' => $order->shipping ? [
                'courier_company' => $order->shipping->courier_company,
                'courier_type' => $order->shipping->courier_type,
                'tracking_number' => $order->shipping->tracking_number,
                'status' => $order->shipping->status,
            ] : null,
            'subtotal' => (float) $order->total_amount,
            'discount_total' => (float) $order->discount_amount,
            'shipping_cost' => (float) $order->shipping_cost,
            'grand_total' => (float) $order->grand_total,
            'items' => $items,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    protected function formatFeeSummary(TokoponBridgeFeeSummary $summary): array
    {
        return [
            'id' => (int) $summary->id,
            'idempotency_key' => (string) $summary->idempotency_key,
            'summary_date' => $summary->summary_date?->format('Y-m-d'),
            'currency' => (string) $summary->currency,
            'merchant_commission_total' => (int) $summary->merchant_commission_total,
            'buyer_service_fee_total' => (int) $summary->buyer_service_fee_total,
            'ad_boost_revenue_total' => (int) $summary->ad_boost_revenue_total,
            'o2o_qc_fee_total' => (int) $summary->o2o_qc_fee_total,
            'gross_platform_revenue' => (int) $summary->gross_platform_revenue,
            'settled_orders_count' => (int) $summary->settled_orders_count,
            'breakdown' => $summary->breakdown_payload ?? [],
            'accurate_journal_ref' => $summary->accurate_journal_ref,
            'sync_status' => (string) $summary->sync_status,
            'created_at' => $summary->created_at?->toIso8601String(),
        ];
    }
}
