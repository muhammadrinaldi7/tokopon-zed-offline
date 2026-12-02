<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\CrmPipelineStage;
use App\Models\User;
use App\Services\CrmAnalyticsService;
use App\Services\CrmPipelineService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClosingAnalyticsController extends Controller
{
    /**
     * Tampilan utama Dashboard Analitik Closing CS & CRM (Inertia React)
     */
    public function index(Request $request): Response
    {
        $period = $request->input('period', 'this_month'); // today, this_week, this_month, all, custom
        $filterBu = $request->input('bu', null);
        $filterSource = trim((string) $request->input('source', ''));
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Conversation::query();

        // Filter unit bisnis (mendukung 'unassigned' untuk Umum / Belum Ditandai)
        if ($filterBu === 'unassigned') {
            $query->whereNull('business_unit_id');
        } elseif (!empty($filterBu)) {
            $query->where('business_unit_id', $filterBu);
        }

        // Filter sumber trafik / channel (mendukung utm_source maupun crm_leads.source)
        if ($filterSource !== '') {
            $query->where(function ($sq) use ($filterSource) {
                $sq->where('utm_source', $filterSource)
                   ->orWhereHas('leads', function ($lq) use ($filterSource) {
                       $lq->where('source', $filterSource)->orWhere('utm_source', $filterSource);
                   });
            });
        }

        // Filter periode tanggal
        $now = Carbon::now();
        if ($period === 'today') {
            $query->whereDate('created_at', Carbon::today());
        } elseif ($period === 'this_week') {
            $query->whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()]);
        } elseif ($period === 'this_month') {
            $query->whereMonth('created_at', $now->month)->whereYear('created_at', $now->year);
        } elseif ($period === 'custom' && !empty($startDate) && !empty($endDate)) {
            $query->whereBetween('created_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ]);
        }

        // Metrik KPI Utama
        $totalChats = (clone $query)->count();
        $totalDeals = (clone $query)->where('closing_status', 'deal')->count();
        $totalFollowUps = (clone $query)->where('closing_status', 'follow_up')->count();
        $totalLost = (clone $query)->where('closing_status', 'lost')->count();
        $totalRevenue = (float) (clone $query)->where('closing_status', 'deal')->sum('closing_amount');

        $conversionRate = $totalChats > 0 ? round(($totalDeals / $totalChats) * 100, 1) : 0;

        // Rata-rata nilai closing per deal (Average Order Value / Deal Size)
        $avgDealSize = $totalDeals > 0 ? round($totalRevenue / $totalDeals) : 0;

        // Leaderboard Performa CS
        $csLeaderboard = (clone $query)
            ->whereNotNull('closed_by_user_id')
            ->select(
                'closed_by_user_id',
                DB::raw('count(*) as total_handled'),
                DB::raw("sum(case when closing_status = 'deal' then 1 else 0 end) as deal_count"),
                DB::raw("sum(case when closing_status = 'follow_up' then 1 else 0 end) as follow_up_count"),
                DB::raw("sum(case when closing_status = 'lost' then 1 else 0 end) as lost_count"),
                DB::raw("sum(case when closing_status = 'deal' then closing_amount else 0 end) as total_omset")
            )
            ->groupBy('closed_by_user_id')
            ->orderByDesc('total_omset')
            ->get()
            ->map(function ($row, $index) {
                $user = User::find($row->closed_by_user_id);
                $cRate = $row->total_handled > 0 ? round(($row->deal_count / $row->total_handled) * 100, 1) : 0;
                return [
                    'rank' => $index + 1,
                    'user_id' => $row->closed_by_user_id,
                    'agent_name' => $user?->name ?? 'Staf CS #' . $row->closed_by_user_id,
                    'agent_email' => $user?->email,
                    'agent_avatar' => $user?->avatar,
                    'total_handled' => (int) $row->total_handled,
                    'deal_count' => (int) $row->deal_count,
                    'follow_up_count' => (int) $row->follow_up_count,
                    'lost_count' => (int) $row->lost_count,
                    'total_omset' => (float) $row->total_omset,
                    'formatted_omset' => 'Rp ' . number_format($row->total_omset, 0, ',', '.'),
                    'rate' => $cRate,
                ];
            });

        // 15 Transaksi Closing Terakhir
        $recentDeals = (clone $query)
            ->where('closing_status', 'deal')
            ->with([
                'user.profile',
                'closedBy:id,name,avatar',
                'productAccurate:id,name,base_price',
                'businessUnit:id,name',
            ])
            ->orderByDesc('closed_at')
            ->take(15)
            ->get()
            ->map(function ($deal) {
                $customerName = $deal->user?->name ?? ($deal->guest_name ?: 'Pelanggan');
                $customerPhone = $deal->guest_phone ?: ($deal->user?->profile?->phone_number ?? '-');

                return [
                    'id' => $deal->id,
                    'customer_name' => $customerName,
                    'customer_phone' => $customerPhone,
                    'closed_by_name' => $deal->closedBy?->name ?? 'Admin',
                    'closed_by_avatar' => $deal->closedBy?->avatar,
                    'amount' => (float) ($deal->closing_amount ?? 0),
                    'formatted_amount' => 'Rp ' . number_format($deal->closing_amount ?? 0, 0, ',', '.'),
                    'notes' => $deal->closing_notes,
                    'product_name' => $deal->productAccurate?->name,
                    'business_unit' => $deal->businessUnit?->name,
                    'closed_at' => $deal->closed_at ? $deal->closed_at->format('d M Y, H:i') : ($deal->updated_at?->format('d M Y, H:i') ?? '-'),
                ];
            });

        // ─── Fase 3: Analitik Funnel & Pipeline CRM ───
        $funnelStages = [];
        $topLostReasons = [];
        $pipelineMetrics = [
            'total_leads' => 0,
            'active_leads_count' => 0,
            'won_leads_count' => 0,
            'lost_leads_count' => 0,
            'pipeline_value' => 0,
            'formatted_pipeline_value' => 'Rp 0',
            'won_pipeline_revenue' => 0,
            'formatted_won_pipeline_revenue' => 'Rp 0',
            'pipeline_conversion_rate' => 0,
            'avg_hours_to_win' => 0,
            'overdue_follow_ups' => 0,
        ];

        $allLeads = collect();
        if (Schema::hasTable('crm_leads') && Schema::hasTable('crm_pipeline_stages')) {
            app(CrmPipelineService::class)->ensureDefaultStagesExist();

            $leadQuery = CrmLead::visibleTo(Auth::user());
            if ($filterBu === 'unassigned') {
                $leadQuery->whereNull('business_unit_id');
            } elseif (!empty($filterBu)) {
                $leadQuery->where('business_unit_id', $filterBu);
            }
            if ($filterSource !== '') {
                $leadQuery->where(function ($sq) use ($filterSource) {
                    $sq->where('source', $filterSource)->orWhere('utm_source', $filterSource);
                });
            }
            if ($period === 'today') {
                $leadQuery->whereDate('created_at', Carbon::today());
            } elseif ($period === 'this_week') {
                $leadQuery->whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $leadQuery->whereMonth('created_at', $now->month)->whereYear('created_at', $now->year);
            } elseif ($period === 'custom' && !empty($startDate) && !empty($endDate)) {
                $leadQuery->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            }

            $allLeads = (clone $leadQuery)->with('stage')->get();
            $totalLeadsCount = $allLeads->count();
            $stages = CrmPipelineStage::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

            foreach ($stages as $st) {
                $stageLeads = $allLeads->where('stage_id', $st->id);
                $count = $stageLeads->count();
                $val = $st->isWon()
                    ? (float) $stageLeads->sum(fn ($l) => (float) ($l->won_amount ?? $l->estimated_value ?? 0))
                    : (float) $stageLeads->sum('estimated_value');
                $funnelStages[] = [
                    'id' => $st->id,
                    'name' => $st->name,
                    'color' => $st->color,
                    'stageType' => $st->stage_type,
                    'count' => $count,
                    'share_percent' => $totalLeadsCount > 0 ? round(($count / $totalLeadsCount) * 100, 1) : 0,
                    'value' => $val,
                    'formatted_value' => 'Rp ' . number_format($val, 0, ',', '.'),
                ];
            }

            $openLeads = $allLeads->filter(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_OPEN);
            $wonLeads = $allLeads->filter(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_WON);
            $lostLeads = $allLeads->filter(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_LOST);

            $pipeVal = (float) $openLeads->sum('estimated_value');
            $wonPipeRev = (float) $wonLeads->sum(fn ($l) => (float) ($l->won_amount ?? $l->estimated_value ?? 0));

            $avgHoursToWin = 0;
            $wonWithDates = $wonLeads->filter(fn ($l) => $l->won_at && $l->created_at);
            if ($wonWithDates->isNotEmpty()) {
                $totalHours = $wonWithDates->sum(fn ($l) => max(0, $l->created_at->diffInMinutes($l->won_at) / 60));
                $avgHoursToWin = round($totalHours / $wonWithDates->count(), 1);
            }

            $overdueFollowUps = $openLeads->filter(fn ($l) => $l->next_follow_up_at && $l->next_follow_up_at->isPast())->count();

            $pipelineMetrics = [
                'total_leads' => $totalLeadsCount,
                'active_leads_count' => $openLeads->count(),
                'won_leads_count' => $wonLeads->count(),
                'lost_leads_count' => $lostLeads->count(),
                'pipeline_value' => $pipeVal,
                'formatted_pipeline_value' => 'Rp ' . number_format($pipeVal, 0, ',', '.'),
                'won_pipeline_revenue' => $wonPipeRev,
                'formatted_won_pipeline_revenue' => 'Rp ' . number_format($wonPipeRev, 0, ',', '.'),
                'pipeline_conversion_rate' => $totalLeadsCount > 0 ? round(($wonLeads->count() / $totalLeadsCount) * 100, 1) : 0,
                'avg_hours_to_win' => $avgHoursToWin,
                'overdue_follow_ups' => $overdueFollowUps,
            ];

            $topLostReasons = $lostLeads
                ->groupBy(fn ($l) => $l->lost_reason ?: 'Lainnya')
                ->map(fn ($group, $reason) => [
                    'reason' => $reason,
                    'count' => $group->count(),
                    'percent' => $lostLeads->count() > 0 ? round(($group->count() / $lostLeads->count()) * 100, 1) : 0,
                ])
                ->sortByDesc('count')
                ->values()
                ->take(6)
                ->all();

            // Multi-Closing Single Source of Truth:
            // Jika crm_leads memiliki data, hitung Total Deals, Omset, Leaderboard (by won_by_user_id), & Recent Deals dari crm_leads
            // agar 1 customer yg beli 2x di hari yg sama (CS A pagi + CS B malam) tercatat terpisah & akurat!
            if ($totalLeadsCount > 0) {
                $totalDeals = $wonLeads->count();
                $totalFollowUps = $openLeads->count();
                $totalLost = $lostLeads->count();
                $totalRevenue = $wonPipeRev;
                $conversionRate = $totalLeadsCount > 0 ? round(($totalDeals / $totalLeadsCount) * 100, 1) : 0;
                $avgDealSize = $totalDeals > 0 ? round($totalRevenue / $totalDeals) : 0;

                // Leaderboard Multi-Closing per CS berdasarkan won_by_user_id / assigned_to_user_id
                $agentStats = [];
                foreach ($allLeads as $leadRow) {
                    $isWonRow = $leadRow->stage?->stage_type === CrmPipelineStage::TYPE_WON;
                    $isLostRow = $leadRow->stage?->stage_type === CrmPipelineStage::TYPE_LOST;
                    $agentId = $isWonRow
                        ? ($leadRow->won_by_user_id ?: $leadRow->assigned_to_user_id)
                        : $leadRow->assigned_to_user_id;

                    if (!$agentId) {
                        continue;
                    }
                    if (!isset($agentStats[$agentId])) {
                        $agentStats[$agentId] = [
                            'total_handled' => 0,
                            'deal_count' => 0,
                            'follow_up_count' => 0,
                            'lost_count' => 0,
                            'total_omset' => 0.0,
                        ];
                    }
                    $agentStats[$agentId]['total_handled']++;
                    if ($isWonRow) {
                        $agentStats[$agentId]['deal_count']++;
                        $agentStats[$agentId]['total_omset'] += (float) ($leadRow->won_amount ?? $leadRow->estimated_value ?? 0);
                    } elseif ($isLostRow) {
                        $agentStats[$agentId]['lost_count']++;
                    } else {
                        $agentStats[$agentId]['follow_up_count']++;
                    }
                }

                uasort($agentStats, fn ($a, $b) => $b['total_omset'] <=> $a['total_omset'] ?: $b['deal_count'] <=> $a['deal_count']);
                $agentUsers = User::whereIn('id', array_keys($agentStats))->get()->keyBy('id');

                $rankIdx = 1;
                $csLeaderboard = collect($agentStats)->map(function ($st, $uid) use ($agentUsers, &$rankIdx) {
                    $u = $agentUsers->get($uid);
                    $cRate = $st['total_handled'] > 0 ? round(($st['deal_count'] / $st['total_handled']) * 100, 1) : 0;
                    return [
                        'rank' => $rankIdx++,
                        'user_id' => $uid,
                        'agent_name' => $u?->name ?? 'Staf CS #' . $uid,
                        'agent_email' => $u?->email,
                        'agent_avatar' => $u?->avatar,
                        'total_handled' => (int) $st['total_handled'],
                        'deal_count' => (int) $st['deal_count'],
                        'follow_up_count' => (int) $st['follow_up_count'],
                        'lost_count' => (int) $st['lost_count'],
                        'total_omset' => (float) $st['total_omset'],
                        'formatted_omset' => 'Rp ' . number_format($st['total_omset'], 0, ',', '.'),
                        'rate' => $cRate,
                    ];
                })->values();

                // 15 Transaksi Closing (WON) Terbaru dari crm_leads
                $wonLeadIds = $wonLeads->sortByDesc(fn ($l) => $l->won_at ?? $l->updated_at)->take(15)->pluck('id');
                $recentWonModels = CrmLead::with(['wonBy:id,name,avatar', 'assignedTo:id,name,avatar', 'productAccurate:id,name', 'businessUnit:id,name'])
                    ->whereIn('id', $wonLeadIds)
                    ->orderByDesc('won_at')
                    ->orderByDesc('id')
                    ->get();

                $recentDeals = $recentWonModels->map(function ($deal) {
                    $amt = (float) ($deal->won_amount ?? $deal->estimated_value ?? 0);
                    $closer = $deal->wonBy ?: $deal->assignedTo;
                    return [
                        'id' => $deal->id,
                        'customer_name' => $deal->customer_name ?: 'Pelanggan',
                        'customer_phone' => $deal->customer_phone ?: '-',
                        'closed_by_name' => $closer?->name ?? 'Admin',
                        'closed_by_avatar' => $closer?->avatar,
                        'amount' => $amt,
                        'formatted_amount' => 'Rp ' . number_format($amt, 0, ',', '.'),
                        'notes' => $deal->notes,
                        'product_name' => $deal->productAccurate?->name,
                        'business_unit' => $deal->businessUnit?->name,
                        'closed_at' => $deal->won_at ? $deal->won_at->format('d M Y, H:i') : ($deal->updated_at?->format('d M Y, H:i') ?? '-'),
                    ];
                });
            }
        }

        // ─── Fase 1 & 2: SLA FRT/ART, Top Produk Ditanyakan, Heatmap Jam Sibuk, Perbandingan BU, Retensi & ROI UTM ───
        $analyticsService = app(CrmAnalyticsService::class);
        $convSelectCols = ['id', 'user_id', 'business_unit_id'];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'device_type'] as $attrCol) {
            if (Schema::hasColumn('conversations', $attrCol)) {
                $convSelectCols[] = $attrCol;
            }
        }
        $filteredConversations = (clone $query)->get($convSelectCols);
        $filteredConvIds = $filteredConversations->pluck('id')->map(fn ($id) => (int) $id)->all();

        $opStatus = CrmAnalyticsService::getOperationalHoursStatus();
        $slaResult = $analyticsService->computeSlaMetrics($filteredConvIds);
        $slaMetrics = $slaResult['summary'];
        $perAgentSla = $slaResult['per_agent'];

        // Enrich leaderboard CS dengan rata-rata First Response Time (FRT)
        $csLeaderboard = $csLeaderboard->map(function ($row) use ($perAgentSla) {
            $uid = (int) ($row['user_id'] ?? 0);
            $agentSla = $perAgentSla[$uid] ?? null;
            $row['avg_frt_minutes'] = $agentSla['avg_frt_minutes'] ?? null;
            $row['sla_under_5m_percent'] = $agentSla['sla_under_5m_percent'] ?? null;
            return $row;
        })->values();

        $productDemand = $analyticsService->computeProductDemand($filteredConvIds, $allLeads);
        $peakHours = $analyticsService->computePeakHours(
            $filteredConvIds,
            $opStatus['open_time'],
            $opStatus['close_time']
        );

        // Untuk perbandingan antar BU side-by-side, hitung FRT lintas semua BU pada periode sama jika filter BU sedang aktif
        $buPerConvFrt = $slaResult['per_conversation_frt'];
        if (!empty($filterBu) || $filterSource !== '') {
            $allPeriodQuery = Conversation::query();
            if ($period === 'today') {
                $allPeriodQuery->whereDate('created_at', Carbon::today());
            } elseif ($period === 'this_week') {
                $allPeriodQuery->whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $allPeriodQuery->whereMonth('created_at', $now->month)->whereYear('created_at', $now->year);
            } elseif ($period === 'custom' && !empty($startDate) && !empty($endDate)) {
                $allPeriodQuery->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            }
            $allPeriodConvIds = $allPeriodQuery->pluck('id')->map(fn ($id) => (int) $id)->all();
            $buPerConvFrt = $analyticsService->computeSlaMetrics($allPeriodConvIds)['per_conversation_frt'];
        }
        $buComparison = $analyticsService->computeBusinessUnitComparison($period, $startDate, $endDate, $buPerConvFrt);
        $retentionAndChannels = $analyticsService->computeRetentionAndChannels($filteredConversations, $allLeads);
        $attributionMetrics = $analyticsService->computeAttributionMetrics($filteredConversations, $allLeads);

        return Inertia::render('Analytics/Index', [
            'metrics' => [
                'total_chats' => $totalChats,
                'total_deals' => $totalDeals,
                'total_follow_ups' => $totalFollowUps,
                'total_lost' => $totalLost,
                'total_revenue' => $totalRevenue,
                'formatted_revenue' => 'Rp ' . number_format($totalRevenue, 0, ',', '.'),
                'conversion_rate' => $conversionRate,
                'avg_deal_size' => $avgDealSize,
                'formatted_avg_deal_size' => 'Rp ' . number_format($avgDealSize, 0, ',', '.'),
            ],
            'slaMetrics' => $slaMetrics,
            'productDemand' => $productDemand,
            'peakHours' => $peakHours,
            'buComparison' => $buComparison,
            'retentionMetrics' => $retentionAndChannels['retention'],
            'channelBreakdown' => $retentionAndChannels['channels'],
            'attributionMetrics' => $attributionMetrics,
            'csLeaderboard' => $csLeaderboard,
            'recentDeals' => $recentDeals,
            'funnelStages' => $funnelStages,
            'pipelineMetrics' => $pipelineMetrics,
            'topLostReasons' => $topLostReasons,
            'filters' => [
                'period' => $period,
                'bu' => $filterBu,
                'source' => $filterSource,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    /**
     * Fase 2: Export Laporan Analitik CRM ke CSV (Excel-ready dengan UTF-8 BOM)
     * Mendukung type = cs | attribution | products | deals
     */
    public function export(Request $request): StreamedResponse
    {
        $type = in_array($request->input('type'), ['cs', 'attribution', 'products', 'deals'], true)
            ? (string) $request->input('type')
            : 'deals';
        $period = (string) $request->input('period', 'this_month');
        $filterBu = $request->input('bu', null);
        $filterSource = trim((string) $request->input('source', ''));
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $now = Carbon::now();
        $applyPeriod = function ($q) use ($period, $startDate, $endDate, $now) {
            if ($period === 'today') {
                $q->whereDate('created_at', Carbon::today());
            } elseif ($period === 'this_week') {
                $q->whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $q->whereMonth('created_at', $now->month)->whereYear('created_at', $now->year);
            } elseif ($period === 'custom' && !empty($startDate) && !empty($endDate)) {
                $q->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            }
        };

        $convQuery = Conversation::query();
        if ($filterBu === 'unassigned') {
            $convQuery->whereNull('business_unit_id');
        } elseif (!empty($filterBu)) {
            $convQuery->where('business_unit_id', $filterBu);
        }
        if ($filterSource !== '') {
            $convQuery->where(function ($sq) use ($filterSource) {
                $sq->where('utm_source', $filterSource)
                   ->orWhereHas('leads', fn ($lq) => $lq->where('source', $filterSource)->orWhere('utm_source', $filterSource));
            });
        }
        $applyPeriod($convQuery);

        $convSelectCols = ['id', 'user_id', 'business_unit_id'];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'device_type'] as $attrCol) {
            if (Schema::hasColumn('conversations', $attrCol)) {
                $convSelectCols[] = $attrCol;
            }
        }
        $conversations = $convQuery->get($convSelectCols);
        $convIds = $conversations->pluck('id')->map(fn ($id) => (int) $id)->all();

        $allLeads = collect();
        if (Schema::hasTable('crm_leads') && Schema::hasTable('crm_pipeline_stages')) {
            $leadQuery = CrmLead::visibleTo(Auth::user())
                ->with(['stage', 'wonBy:id,name', 'assignedTo:id,name', 'businessUnit:id,name', 'productAccurate:id,name']);
            if ($filterBu === 'unassigned') {
                $leadQuery->whereNull('business_unit_id');
            } elseif (!empty($filterBu)) {
                $leadQuery->where('business_unit_id', $filterBu);
            }
            if ($filterSource !== '') {
                $leadQuery->where(function ($sq) use ($filterSource) {
                    $sq->where('source', $filterSource)->orWhere('utm_source', $filterSource);
                });
            }
            $applyPeriod($leadQuery);
            $allLeads = $leadQuery->get();
        }

        $analyticsService = app(CrmAnalyticsService::class);
        $filename = sprintf('laporan-crm-%s-%s-%s.csv', $type, $period, now()->format('Ymd-His'));

        return response()->streamDownload(function () use ($type, $conversations, $convIds, $allLeads, $analyticsService) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Microsoft Excel langsung mengenali aksen & simbol tanpa berantakan
            fwrite($out, "\xEF\xBB\xBF");

            if ($type === 'cs') {
                fputcsv($out, ['Peringkat', 'Nama CS', 'Total Leads Ditangani', 'Deals (WON)', 'Follow-Up', 'LOST', 'Closing Rate (%)', 'Rata-rata FRT (Menit)', 'Total Omset (Rp)']);
                $slaPerAgent = $analyticsService->computeSlaMetrics($convIds)['per_agent'];
                $agentStats = [];
                foreach ($allLeads as $l) {
                    $isWon = $l->stage?->stage_type === CrmPipelineStage::TYPE_WON;
                    $isLost = $l->stage?->stage_type === CrmPipelineStage::TYPE_LOST;
                    $aid = $isWon ? ($l->won_by_user_id ?: $l->assigned_to_user_id) : $l->assigned_to_user_id;
                    if (!$aid) continue;
                    if (!isset($agentStats[$aid])) {
                        $agentStats[$aid] = ['handled' => 0, 'won' => 0, 'open' => 0, 'lost' => 0, 'omset' => 0.0];
                    }
                    $agentStats[$aid]['handled']++;
                    if ($isWon) {
                        $agentStats[$aid]['won']++;
                        $agentStats[$aid]['omset'] += (float) ($l->won_amount ?? $l->estimated_value ?? 0);
                    } elseif ($isLost) {
                        $agentStats[$aid]['lost']++;
                    } else {
                        $agentStats[$aid]['open']++;
                    }
                }
                uasort($agentStats, fn ($a, $b) => $b['omset'] <=> $a['omset']);
                $users = User::whereIn('id', array_keys($agentStats))->pluck('name', 'id');
                $rank = 1;
                foreach ($agentStats as $uid => $st) {
                    $rate = $st['handled'] > 0 ? round(($st['won'] / $st['handled']) * 100, 1) : 0;
                    $frt = $slaPerAgent[$uid]['avg_frt_minutes'] ?? '-';
                    fputcsv($out, [$rank++, $users[$uid] ?? "CS #{$uid}", $st['handled'], $st['won'], $st['open'], $st['lost'], $rate, $frt, round($st['omset'])]);
                }
            } elseif ($type === 'attribution') {
                $attr = $analyticsService->computeAttributionMetrics($conversations, $allLeads);
                fputcsv($out, ['Tipe', 'Sumber / Campaign', 'Sub-Sumber', 'Chat Masuk', 'Total Leads', 'WON', 'LOST', 'Closing Rate (%)', 'Total Omset (Rp)']);
                foreach ($attr['utm_sources'] as $row) {
                    fputcsv($out, ['Sumber Trafik', $row['label'], $row['source_key'], $row['chats_count'], $row['leads_count'], $row['won_count'], $row['lost_count'], $row['conversion_rate'], round($row['revenue'])]);
                }
                foreach ($attr['campaigns'] as $row) {
                    fputcsv($out, ['Campaign Iklan', $row['campaign'], $row['utm_source'], '-', $row['leads_count'], $row['won_count'], $row['lost_count'], $row['conversion_rate'], round($row['revenue'])]);
                }
            } elseif ($type === 'products') {
                $products = $analyticsService->computeProductDemand($convIds, $allLeads);
                fputcsv($out, ['Nama Produk', 'SKU / Item No', 'Unit Bisnis', 'Harga (Rp)', 'Stok Live', 'Chat Bertanya', 'WON', 'LOST', 'Konversi (%)', 'Omset (Rp)', 'Alasan Batal Terbanyak', 'Peluang Terlewat']);
                foreach ($products as $p) {
                    fputcsv($out, [
                        $p['name'],
                        $p['item_no'],
                        $p['business_unit'],
                        round($p['price']),
                        $p['current_stock'],
                        $p['inquiry_count'],
                        $p['won_count'],
                        $p['lost_count'],
                        $p['conversion_rate'],
                        round($p['won_revenue']),
                        $p['top_lost_reason'] ?? '-',
                        $p['is_missed_opportunity'] ? 'Ya' : 'Tidak',
                    ]);
                }
            } else {
                // deals (WON)
                fputcsv($out, ['Tanggal Closing', 'Nama Pelanggan', 'No HP', 'Unit Bisnis', 'Channel', 'UTM Source', 'UTM Campaign', 'Perangkat', 'Produk', 'CS Closing', 'Nominal (Rp)', 'Catatan']);
                $wonLeads = $allLeads
                    ->filter(fn ($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_WON)
                    ->sortByDesc(fn ($l) => $l->won_at ?? $l->updated_at);
                foreach ($wonLeads as $d) {
                    $closer = $d->wonBy ?: $d->assignedTo;
                    fputcsv($out, [
                        $d->won_at ? $d->won_at->format('Y-m-d H:i') : ($d->updated_at?->format('Y-m-d H:i') ?? '-'),
                        $d->customer_name ?: 'Pelanggan',
                        $d->customer_phone ?: '-',
                        $d->businessUnit?->name ?: 'Umum',
                        $d->source ?: 'mobile_chat',
                        $d->utm_source ?: '-',
                        $d->utm_campaign ?: '-',
                        $d->device_type ?: '-',
                        $d->productAccurate?->name ?: '-',
                        $closer?->name ?: 'Admin',
                        round((float) ($d->won_amount ?? $d->estimated_value ?? 0)),
                        $d->notes ?: '',
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
