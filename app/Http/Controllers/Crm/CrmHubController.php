<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\BuybackDevice;
use App\Models\BuybackTier;
use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\EcommerceBanner;
use App\Models\EcommerceCoupon;
use App\Models\EcommerceFaq;
use App\Models\EcommerceFlashSale;
use App\Models\GoogleReviewLocation;
use App\Models\Message;
use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class CrmHubController extends Controller
{
    /**
     * Halaman utama Command Center CRM & Online Store (menggantikan beranda POS di domain mobileapp-api).
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();
        $canChat = $user && ($user->hasRole('superadmin') || $user->can('access-cs-chat'));
        $canPipeline = $user && ($user->hasRole('superadmin') || $user->can('view-crm-pipeline') || $user->can('access-cs-chat'));
        $canViewAllLeads = $user && ($user->hasRole('superadmin') || $user->can('view-all-crm-leads'));

        $secondBuId = $this->safeQuery(function () {
            if (!Schema::hasTable('business_units')) {
                return null;
            }

            return BusinessUnit::where('code', 'second')
                ->orWhere('mobile_category', 'SECOND')
                ->value('id');
        }, null);

        $stats = [
            'unassigned_chats' => $canChat
                ? $this->safeCount('conversations', fn () => Conversation::whereNull('assigned_to_user_id')->where('status', 'open')->count())
                : 0,
            'my_open_chats' => $canChat
                ? $this->safeCount('conversations', fn () => Conversation::where('assigned_to_user_id', $user->id)->where('status', 'open')->count())
                : 0,
            'total_open_chats' => $canChat
                ? $this->safeCount('conversations', fn () => Conversation::where('status', 'open')->count())
                : 0,
            'active_leads' => $canPipeline
                ? $this->safeCount('crm_leads', fn () => CrmLead::whereNull('won_at')
                    ->whereNull('lost_at')
                    ->when(!$canViewAllLeads, fn ($q) => $q->where('assigned_to_user_id', $user->id))
                    ->count())
                : 0,
            'overdue_followups' => $canPipeline
                ? $this->safeCount('crm_leads', fn () => CrmLead::whereNull('won_at')
                    ->whereNull('lost_at')
                    ->whereNotNull('next_follow_up_at')
                    ->where('next_follow_up_at', '<', now())
                    ->when(!$canViewAllLeads, fn ($q) => $q->where('assigned_to_user_id', $user->id))
                    ->count())
                : 0,
            'won_today' => $canPipeline
                ? $this->safeCount('crm_leads', fn () => CrmLead::whereNotNull('won_at')->whereDate('won_at', today())->count())
                : 0,
            'pending_online_orders' => $this->safeCount('orders', fn () => Order::where('order_channel', 'MOBILE_APP')
                ->whereIn('order_status', ['WAITING_PAYMENT', 'WAITING_VERIFICATION', 'PAID', 'PROCESSING'])
                ->count()),
            'waiting_verification_orders' => $this->safeCount('orders', fn () => Order::where('order_channel', 'MOBILE_APP')
                ->where('order_status', 'WAITING_VERIFICATION')
                ->count()),
            'unpriced_second_units' => $this->safeCount('product_serial_numbers', fn () => ProductSerialNumber::where('status', 'Available')
                ->where(function ($q) {
                    $q->whereNull('sell_price')->orWhere('sell_price', '<=', 0);
                })
                ->when($secondBuId, fn ($q) => $q->where('business_unit_id', $secondBuId))
                ->count()),
            'active_flash_sales' => $this->safeCount('ecommerce_flash_sales', fn () => EcommerceFlashSale::where('is_active', true)
                ->where('start_time', '<=', now())
                ->where('end_time', '>=', now())
                ->count()),
            'active_coupons' => $this->safeCount('ecommerce_coupons', fn () => EcommerceCoupon::where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('end_date')->orWhere('end_date', '>=', now());
                })
                ->count()),
            'active_banners' => $this->safeCount('ecommerce_banners', fn () => EcommerceBanner::where('is_active', true)->count()),
            'active_faqs' => $this->safeCount('ecommerce_faqs', fn () => EcommerceFaq::where('is_active', true)->count()),
            'pending_withdrawals' => $this->safeCount('referral_withdrawals', fn () => DB::table('referral_withdrawals')
                ->where('status', 'PENDING')
                ->count()),
            'buyback_priced_devices' => $this->safeCount('product_accurates', fn () => ProductAccurate::where('buy_price', '>', 0)->count()),
            'buyback_tiers_count' => $this->safeCount('buyback_tiers', fn () => BuybackTier::count()),
            'buyback_mapped_count' => $this->safeCount('buyback_devices', fn () => BuybackDevice::where('is_active', true)->count()),
            'google_review_locations_count' => $this->safeCount('google_review_locations', fn () => GoogleReviewLocation::where('is_active', true)->count()),
        ];

        $recentQueues = [];
        if ($canChat && Schema::hasTable('conversations')) {
            $recentQueues = $this->safeQuery(function () {
                $convs = Conversation::with(['user:id,name', 'businessUnit:id,name', 'assignedTo:id,name'])
                    ->where('status', 'open')
                    ->orderByRaw('CASE WHEN assigned_to_user_id IS NULL THEN 0 ELSE 1 END ASC')
                    ->orderByDesc('updated_at')
                    ->limit(4)
                    ->get();

                $convIds = $convs->pluck('id')->all();
                $latestMessagesByConv = [];
                if (!empty($convIds) && Schema::hasTable('messages')) {
                    $latestMessages = Message::whereIn('conversation_id', $convIds)
                        ->orderByDesc('id')
                        ->get(['conversation_id', 'message']);

                    foreach ($latestMessages as $msg) {
                        if (!isset($latestMessagesByConv[$msg->conversation_id])) {
                            $text = trim((string) ($msg->message ?? ''));
                            $latestMessagesByConv[$msg->conversation_id] = $text !== ''
                                ? $text
                                : 'Mengirim lampiran media';
                        }
                    }
                }

                return $convs->map(fn (Conversation $c) => [
                    'id' => $c->id,
                    'customerName' => $c->user?->name ?: ($c->guest_name ?: 'Tamu Online #' . $c->id),
                    'businessUnitName' => $c->businessUnit?->name ?? 'Umum',
                    'assignedToName' => $c->assignedTo?->name,
                    'isUnassigned' => $c->assigned_to_user_id === null,
                    'lastMessage' => $latestMessagesByConv[$c->id] ?? 'Menunggu balasan CS...',
                    'updatedAtHuman' => $c->updated_at ? $c->updated_at->diffForHumans() : 'Baru saja',
                ])->values()->all();
            }, []);
        }

        return Inertia::render('CrmHub/Index', [
            'stats' => $stats,
            'recentQueues' => $recentQueues,
        ]);
    }

    private function safeCount(string $table, callable $queryFn): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        return (int) $this->safeQuery($queryFn, 0);
    }

    private function safeQuery(callable $fn, mixed $default): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
