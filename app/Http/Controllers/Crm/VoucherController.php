<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\EcommerceCoupon;
use App\Models\EcommerceCouponRedemption;
use App\Models\ProductAccurate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class VoucherController extends Controller
{
    /**
     * Tampilan utama Manajemen Voucher & Kupon Promo (Inertia React)
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search', '');
        $filterType = $request->input('type', '');
        $filterStatus = $request->input('status', 'all');
        $filterBu = $request->input('bu', null);
        $filterSource = $request->input('source', 'all');
        $filterVisibility = $request->input('visibility', 'all');

        $hasEnhanced = Schema::hasColumn('ecommerce_coupons', 'is_public');

        $query = EcommerceCoupon::query()
            ->withCount('redemptions')
            ->with('businessUnit:id,name,code');

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (!empty($filterType)) {
            $query->where('type', $filterType);
        }

        if ($filterStatus === 'active') {
            $query->where('is_active', true);
        } elseif ($filterStatus === 'inactive') {
            $query->where('is_active', false);
        }

        if (!empty($filterBu)) {
            $query->where('business_unit_id', $filterBu);
        }

        if ($hasEnhanced && in_array($filterSource, [EcommerceCoupon::SOURCE_MARKETING, EcommerceCoupon::SOURCE_CS_QUICK], true)) {
            $query->where('source', $filterSource);
        }

        if ($hasEnhanced && $filterVisibility === 'public') {
            $query->where('is_public', true);
        } elseif ($hasEnhanced && $filterVisibility === 'private') {
            $query->where('is_public', false);
        }

        $productIdsToResolve = [];
        $paginator = $query->orderByDesc('id')->paginate(12)->withQueryString();

        foreach ($paginator->items() as $c) {
            if ($hasEnhanced && $c->scope_type === EcommerceCoupon::SCOPE_PRODUCTS && is_array($c->scope_values)) {
                foreach ($c->scope_values as $pid) {
                    if (is_numeric($pid)) {
                        $productIdsToResolve[] = (int) $pid;
                    }
                }
            }
        }

        $resolvedProducts = !empty($productIdsToResolve)
            ? ProductAccurate::whereIn('id', array_values(array_unique($productIdsToResolve)))
                ->get(['id', 'name', 'item_no'])
                ->keyBy('id')
            : collect();

        $coupons = $paginator->through(function ($coupon) use ($hasEnhanced, $resolvedProducts) {
            $scopeType = $hasEnhanced ? ($coupon->scope_type ?: EcommerceCoupon::SCOPE_ALL) : EcommerceCoupon::SCOPE_ALL;
            $scopeValues = $hasEnhanced && is_array($coupon->scope_values) ? $coupon->scope_values : [];
            $scopeProductLabels = [];
            if ($scopeType === EcommerceCoupon::SCOPE_PRODUCTS) {
                foreach ($scopeValues as $pid) {
                    $prod = $resolvedProducts->get((int) $pid);
                    $scopeProductLabels[] = [
                        'id' => (int) $pid,
                        'name' => $prod?->name ?? "SKU #{$pid}",
                        'item_no' => $prod?->item_no ?? '',
                    ];
                }
            }

            return [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'title' => $coupon->title,
                'description' => $coupon->description,
                'type' => $coupon->type,
                'discount_value' => (float) $coupon->discount_value,
                'max_discount_amount' => $coupon->max_discount_amount !== null ? (float) $coupon->max_discount_amount : null,
                'min_purchase_amount' => (float) $coupon->min_purchase_amount,
                'usage_limit_total' => $coupon->usage_limit_total,
                'usage_limit_per_user' => $coupon->usage_limit_per_user,
                'used_count' => (int) $coupon->used_count,
                'redemptions_count' => (int) $coupon->redemptions_count,
                'start_date' => $coupon->start_date?->format('Y-m-d H:i'),
                'end_date' => $coupon->end_date?->format('Y-m-d H:i'),
                'start_date_iso' => $coupon->start_date?->format('Y-m-d\TH:i'),
                'end_date_iso' => $coupon->end_date?->format('Y-m-d\TH:i'),
                'is_active' => (bool) $coupon->is_active,
                'is_public' => $hasEnhanced ? (bool) $coupon->is_public : true,
                'source' => $hasEnhanced ? ($coupon->source ?: EcommerceCoupon::SOURCE_MARKETING) : EcommerceCoupon::SOURCE_MARKETING,
                'scope_type' => $scopeType,
                'scope_values' => $scopeValues,
                'scope_products' => $scopeProductLabels,
                'allow_stack_flash_sale' => $hasEnhanced ? (bool) $coupon->allow_stack_flash_sale : false,
                'fulfillment_scope' => $hasEnhanced ? ($coupon->fulfillment_scope ?: EcommerceCoupon::FULFILLMENT_ALL) : EcommerceCoupon::FULFILLMENT_ALL,
                'first_order_only' => $hasEnhanced ? (bool) $coupon->first_order_only : false,
                'business_unit_id' => $coupon->business_unit_id,
                'business_unit_name' => $coupon->businessUnit?->name,
                'is_expired' => $coupon->end_date ? $coupon->end_date->isPast() : false,
            ];
        });

        $stats = [
            'total_active' => EcommerceCoupon::where('is_active', true)->count(),
            'total_coupons' => EcommerceCoupon::count(),
            'total_redemptions' => EcommerceCouponRedemption::count(),
            'total_savings' => (float) EcommerceCouponRedemption::sum('discount_applied'),
            'total_marketing' => $hasEnhanced ? EcommerceCoupon::where('source', EcommerceCoupon::SOURCE_MARKETING)->count() : EcommerceCoupon::count(),
            'total_cs_quick' => $hasEnhanced ? EcommerceCoupon::where('source', EcommerceCoupon::SOURCE_CS_QUICK)->count() : 0,
        ];

        $availableBrands = ProductAccurate::query()
            ->whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName')
            ->map(fn($b) => trim((string) $b))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $availableCategories = ProductAccurate::query()
            ->whereNotNull('categoryName')
            ->where('categoryName', '!=', '')
            ->distinct()
            ->orderBy('categoryName')
            ->pluck('categoryName')
            ->map(fn($c) => trim((string) $c))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Inertia::render('Vouchers/Index', [
            'coupons' => $coupons,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'type' => $filterType,
                'status' => $filterStatus,
                'bu' => $filterBu,
                'source' => $filterSource,
                'visibility' => $filterVisibility,
            ],
            'availableBrands' => $availableBrands,
            'availableCategories' => $availableCategories,
            'couponTypes' => [
                ['value' => EcommerceCoupon::TYPE_PRODUCT_FIXED, 'label' => 'Diskon Produk (Nominal Rp)'],
                ['value' => EcommerceCoupon::TYPE_PRODUCT_PERCENT, 'label' => 'Diskon Produk (Persen %)'],
                ['value' => EcommerceCoupon::TYPE_SHIPPING_FIXED, 'label' => 'Potongan Ongkir (Nominal Rp)'],
                ['value' => EcommerceCoupon::TYPE_SHIPPING_PERCENT, 'label' => 'Potongan Ongkir (Persen %)'],
            ],
        ]);
    }

    /**
     * Simpan kupon promo baru
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', ''))),
        ]);

        $validated = $this->validateCouponRequest($request);
        $validated['used_count'] = 0;

        if (Schema::hasColumn('ecommerce_coupons', 'source')) {
            $validated['source'] = EcommerceCoupon::SOURCE_MARKETING;
        }

        EcommerceCoupon::create($this->stripMissingColumns($validated));

        return redirect()->back()->with('success', "Voucher promo #{$validated['code']} berhasil dibuat.");
    }

    /**
     * Perbarui kupon promo yang ada
     */
    public function update(Request $request, EcommerceCoupon $coupon): RedirectResponse
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', ''))),
        ]);

        $validated = $this->validateCouponRequest($request, $coupon->id);
        $coupon->update($this->stripMissingColumns($validated));

        return redirect()->back()->with('success', "Voucher #{$coupon->code} berhasil diperbarui.");
    }

    /**
     * Pencarian produk untuk target scope = products
     */
    public function searchProducts(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('q', ''));
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        $tokens = array_slice(array_values(array_filter(preg_split('/\s+/', $search) ?: [])), 0, 5);
        $query = ProductAccurate::query();
        foreach ($tokens as $tok) {
            $like = '%' . mb_strtolower($tok) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(item_no) LIKE ?', [$like]);
            });
        }

        $results = $query->orderBy('name')
            ->take(20)
            ->get(['id', 'name', 'item_no', 'brandName', 'base_price'])
            ->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'item_no' => $p->item_no,
                'brand' => $p->brandName,
                'base_price' => (float) $p->base_price,
            ])
            ->values();

        return response()->json($results);
    }

    /**
     * Toggle status aktif kupon
     */
    public function toggleActive(EcommerceCoupon $coupon): JsonResponse
    {
        $coupon->update(['is_active' => !$coupon->is_active]);

        $statusStr = $coupon->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'success' => true,
            'is_active' => $coupon->is_active,
            'message' => "Voucher #{$coupon->code} berhasil {$statusStr}.",
        ]);
    }

    /**
     * Hapus kupon (hanya jika belum pernah digunakan/diklaim)
     */
    public function destroy(EcommerceCoupon $coupon): RedirectResponse
    {
        if ($coupon->used_count > 0 || $coupon->redemptions()->exists()) {
            return redirect()->back()->with('error', "Voucher #{$coupon->code} tidak dapat dihapus karena sudah memiliki riwayat transaksi/klaim.");
        }

        $code = $coupon->code;
        $coupon->delete();

        return redirect()->back()->with('success', "Voucher #{$code} berhasil dihapus.");
    }

    /**
     * Ambil riwayat pemakaian / klaim kupon oleh customer
     */
    public function redemptions(EcommerceCoupon $coupon): JsonResponse
    {
        $redemptions = EcommerceCouponRedemption::with(['user.profile', 'order'])
            ->where('coupon_id', $coupon->id)
            ->latest()
            ->take(50)
            ->get()
            ->map(function ($r) {
                return [
                    'id' => $r->id,
                    'customer_name' => $r->user?->name ?? 'Guest/Tamu',
                    'customer_phone' => $r->user?->profile?->phone_number ?? '-',
                    'order_number' => $r->order?->order_number ?? ("#INV-" . $r->order_id),
                    'discount_applied' => (float) $r->discount_applied,
                    'created_at' => $r->created_at?->format('d M Y, H:i') ?? '-',
                ];
            });

        return response()->json([
            'coupon' => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'title' => $coupon->title,
                'used_count' => $coupon->used_count,
            ],
            'redemptions' => $redemptions,
        ]);
    }

    protected function validateCouponRequest(Request $request, ?int $ignoreId = null): array
    {
        $type = (string) $request->input('type', '');
        $isPercent = str_contains($type, 'PERCENT');

        $uniqueRule = $ignoreId
            ? 'required|string|max:50|unique:ecommerce_coupons,code,' . $ignoreId
            : 'required|string|max:50|unique:ecommerce_coupons,code';

        $validated = $request->validate([
            'code' => $uniqueRule,
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'type' => 'required|in:' . implode(',', [
                EcommerceCoupon::TYPE_PRODUCT_PERCENT,
                EcommerceCoupon::TYPE_PRODUCT_FIXED,
                EcommerceCoupon::TYPE_SHIPPING_PERCENT,
                EcommerceCoupon::TYPE_SHIPPING_FIXED,
            ]),
            'discount_value' => $isPercent ? 'required|numeric|min:1|max:100' : 'required|numeric|min:1',
            'max_discount_amount' => 'nullable|numeric|min:0',
            'min_purchase_amount' => 'nullable|numeric|min:0',
            'usage_limit_total' => 'nullable|integer|min:1',
            'usage_limit_per_user' => 'nullable|integer|min:1',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'boolean',
            'is_public' => 'nullable|boolean',
            'scope_type' => 'nullable|in:' . implode(',', EcommerceCoupon::VALID_SCOPE_TYPES),
            'scope_values' => 'nullable|array',
            'allow_stack_flash_sale' => 'nullable|boolean',
            'fulfillment_scope' => 'nullable|in:' . implode(',', EcommerceCoupon::VALID_FULFILLMENT_SCOPES),
            'first_order_only' => 'nullable|boolean',
            'business_unit_id' => 'nullable|exists:business_units,id',
        ]);

        $scopeType = $validated['scope_type'] ?? EcommerceCoupon::SCOPE_ALL;
        $scopeValues = is_array($validated['scope_values'] ?? null) ? $validated['scope_values'] : [];

        if ($scopeType === EcommerceCoupon::SCOPE_ALL || empty($scopeValues)) {
            $validated['scope_type'] = $scopeType === EcommerceCoupon::SCOPE_ALL ? EcommerceCoupon::SCOPE_ALL : $scopeType;
            $validated['scope_values'] = $scopeType === EcommerceCoupon::SCOPE_ALL ? null : [];
        } elseif ($scopeType === EcommerceCoupon::SCOPE_PRODUCTS) {
            $validated['scope_values'] = array_values(array_unique(array_map('intval', $scopeValues)));
        } else {
            $validated['scope_values'] = array_values(array_unique(array_filter(array_map(fn($v) => trim((string) $v), $scopeValues))));
        }

        $validated['is_public'] = array_key_exists('is_public', $validated) ? (bool) $validated['is_public'] : true;
        $validated['allow_stack_flash_sale'] = (bool) ($validated['allow_stack_flash_sale'] ?? false);
        $validated['fulfillment_scope'] = $validated['fulfillment_scope'] ?? EcommerceCoupon::FULFILLMENT_ALL;
        $validated['first_order_only'] = (bool) ($validated['first_order_only'] ?? false);

        return $validated;
    }

    protected function stripMissingColumns(array $data): array
    {
        $optionalCols = [
            'is_public',
            'source',
            'scope_type',
            'scope_values',
            'allow_stack_flash_sale',
            'fulfillment_scope',
            'first_order_only',
        ];
        foreach ($optionalCols as $col) {
            if (!Schema::hasColumn('ecommerce_coupons', $col)) {
                unset($data[$col]);
            }
        }
        return $data;
    }
}
