<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\CrmPipelineStage;
use App\Models\Message;
use App\Models\ProductAccurate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class CrmAnalyticsService
{
    public const CHANNEL_LABELS = [
        'mobile_chat' => 'Aplikasi Mobile',
        'web_syihab' => 'Web Syihab Store',
        'web_gsk' => 'Web GSK (Second)',
        'trade_in' => 'Trade-In / Buyback',
        'whatsapp' => 'WhatsApp',
        'walk_in' => 'Walk-in Store',
        'manual' => 'Input Manual',
    ];

    public const UTM_SOURCE_LABELS = [
        'tiktok' => 'TikTok',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'google' => 'Google Search / Ads',
        'youtube' => 'YouTube',
        'whatsapp' => 'WhatsApp',
        'qr_store' => 'QR Code Store',
        'direct' => 'Direct / Ketik Langsung',
        'mobile_app' => 'Aplikasi Mobile',
        'other' => 'Lainnya',
    ];

    public const DEVICE_LABELS = [
        'mobile_web' => 'Mobile Web',
        'desktop_web' => 'Desktop Web',
        'android_app' => 'Android App',
        'ios_app' => 'iOS App',
        'unknown' => 'Tidak Terdeteksi',
    ];

    /**
     * Hitung SLA Kecepatan Respon CS (FRT & ART) dan status menunggu balasan
     * Hanya menghitung balasan CS manusia (sender_type = 'cs' AND user_id IS NOT NULL)
     * agar auto-greeting / away message tidak memalsukan kecepatan respon.
     */
    public function computeSlaMetrics(array $conversationIds, array $operationalConfig = []): array
    {
        if (empty($conversationIds)) {
            return [
                'summary' => [
                    'avg_frt_minutes' => 0,
                    'median_frt_minutes' => 0,
                    'avg_art_minutes' => 0,
                    'fast_reply_under_5m_percent' => 0,
                    'fast_reply_under_15m_percent' => 0,
                    'responded_chats_count' => 0,
                    'waiting_now_count' => 0,
                    'waiting_over_15m_count' => 0,
                ],
                'per_agent' => [],
                'per_conversation_frt' => [],
            ];
        }

        // Ambil pesan minimal dalam batch agar hemat memori
        $messagesByConv = Message::whereIn('conversation_id', $conversationIds)
            ->orderBy('conversation_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'conversation_id', 'user_id', 'sender_type', 'created_at'])
            ->groupBy('conversation_id');

        $frtList = [];
        $artList = [];
        $perAgentFrt = [];
        $perConvFrt = [];
        $waitingNowCount = 0;
        $waitingOver15mCount = 0;
        $now = Carbon::now();

        foreach ($messagesByConv as $convId => $msgs) {
            $firstCustomerTime = null;
            $firstHumanReplyRecorded = false;
            $pendingCustomerTime = null;
            $lastNonBotSender = null;
            $lastNonBotTime = null;

            foreach ($msgs as $msg) {
                $isCustomer = in_array($msg->sender_type, ['customer', 'guest'], true);
                $isHumanCs = $msg->sender_type === 'cs' && !is_null($msg->user_id);

                if (!$isCustomer && !$isHumanCs) {
                    // Abaikan pesan bot/auto-greeting/away (user_id === null)
                    continue;
                }

                $ts = $msg->created_at instanceof Carbon ? $msg->created_at : Carbon::parse($msg->created_at);
                $lastNonBotSender = $isCustomer ? 'customer' : 'cs';
                $lastNonBotTime = $ts;

                if ($isCustomer) {
                    if ($firstCustomerTime === null) {
                        $firstCustomerTime = $ts;
                    }
                    if ($pendingCustomerTime === null) {
                        $pendingCustomerTime = $ts;
                    }
                } elseif ($isHumanCs) {
                    if ($firstCustomerTime !== null && !$firstHumanReplyRecorded) {
                        $frtMinutes = round(max(0, $firstCustomerTime->diffInSeconds($ts)) / 60, 1);
                        $frtList[] = $frtMinutes;
                        $perConvFrt[(int) $convId] = $frtMinutes;
                        $firstHumanReplyRecorded = true;

                        $uid = (int) $msg->user_id;
                        if (!isset($perAgentFrt[$uid])) {
                            $perAgentFrt[$uid] = ['frt_samples' => [], 'under_5m' => 0];
                        }
                        $perAgentFrt[$uid]['frt_samples'][] = $frtMinutes;
                        if ($frtMinutes <= 5.0) {
                            $perAgentFrt[$uid]['under_5m']++;
                        }
                    }

                    if ($pendingCustomerTime !== null) {
                        $turnMinutes = round(max(0, $pendingCustomerTime->diffInSeconds($ts)) / 60, 1);
                        $artList[] = $turnMinutes;
                        $pendingCustomerTime = null;
                    }
                }
            }

            // Cek apakah saat ini pelanggan sedang menunggu balasan CS manusia
            if ($lastNonBotSender === 'customer' && $lastNonBotTime !== null) {
                $waitingNowCount++;
                if ($lastNonBotTime->diffInMinutes($now) >= 15) {
                    $waitingOver15mCount++;
                }
            }
        }

        $respondedCount = count($frtList);
        $avgFrt = $respondedCount > 0 ? round(array_sum($frtList) / $respondedCount, 1) : 0;

        $medianFrt = 0;
        if ($respondedCount > 0) {
            sort($frtList);
            $mid = intdiv($respondedCount, 2);
            $medianFrt = ($respondedCount % 2 === 0)
                ? round(($frtList[$mid - 1] + $frtList[$mid]) / 2, 1)
                : round($frtList[$mid], 1);
        }

        $avgArt = count($artList) > 0 ? round(array_sum($artList) / count($artList), 1) : 0;
        $under5m = count(array_filter($frtList, fn($m) => $m <= 5.0));
        $under15m = count(array_filter($frtList, fn($m) => $m <= 15.0));

        $perAgentSummary = [];
        foreach ($perAgentFrt as $uid => $info) {
            $cnt = count($info['frt_samples']);
            $perAgentSummary[$uid] = [
                'avg_frt_minutes' => $cnt > 0 ? round(array_sum($info['frt_samples']) / $cnt, 1) : null,
                'sla_under_5m_percent' => $cnt > 0 ? round(($info['under_5m'] / $cnt) * 100, 1) : 0,
                'first_replies_count' => $cnt,
            ];
        }

        return [
            'summary' => [
                'avg_frt_minutes' => $avgFrt,
                'median_frt_minutes' => $medianFrt,
                'avg_art_minutes' => $avgArt,
                'fast_reply_under_5m_percent' => $respondedCount > 0 ? round(($under5m / $respondedCount) * 100, 1) : 0,
                'fast_reply_under_15m_percent' => $respondedCount > 0 ? round(($under15m / $respondedCount) * 100, 1) : 0,
                'responded_chats_count' => $respondedCount,
                'waiting_now_count' => $waitingNowCount,
                'waiting_over_15m_count' => $waitingOver15mCount,
            ],
            'per_agent' => $perAgentSummary,
            'per_conversation_frt' => $perConvFrt,
        ];
    }

    /**
     * Top 10 Produk Paling Banyak Ditanyakan vs Closing (Product Demand Gap)
     */
    public function computeProductDemand(array $conversationIds, Collection $allLeads): array
    {
        if (empty($conversationIds) && $allLeads->isEmpty()) {
            return [];
        }

        // Kumpulkan (product_accurate_id => set of conversation_ids) agar spam di 1 room tetap dihitung 1 minat unik
        $productConvSets = [];
        $productMentions = [];

        if (!empty($conversationIds)) {
            $msgProds = Message::whereIn('conversation_id', $conversationIds)
                ->whereNotNull('product_accurate_id')
                ->get(['conversation_id', 'product_accurate_id']);

            foreach ($msgProds as $row) {
                $pid = (int) $row->product_accurate_id;
                $cid = (int) $row->conversation_id;
                $productConvSets[$pid][$cid] = true;
                $productMentions[$pid] = ($productMentions[$pid] ?? 0) + 1;
            }

            $convProds = Conversation::whereIn('id', $conversationIds)
                ->whereNotNull('product_accurate_id')
                ->get(['id', 'product_accurate_id']);

            foreach ($convProds as $row) {
                $pid = (int) $row->product_accurate_id;
                $cid = (int) $row->id;
                $productConvSets[$pid][$cid] = true;
                if (!isset($productMentions[$pid])) {
                    $productMentions[$pid] = 1;
                }
            }
        }

        // Cross-reference hasil CRM Leads per produk
        $leadStatsByProduct = [];
        foreach ($allLeads as $lead) {
            if (!$lead->product_accurate_id) {
                continue;
            }
            $pid = (int) $lead->product_accurate_id;
            if ($lead->conversation_id) {
                $productConvSets[$pid][(int) $lead->conversation_id] = true;
            }
            if (!isset($leadStatsByProduct[$pid])) {
                $leadStatsByProduct[$pid] = [
                    'won' => 0,
                    'lost' => 0,
                    'open' => 0,
                    'revenue' => 0.0,
                    'lost_reasons' => [],
                ];
            }
            $stType = $lead->stage?->stage_type;
            if ($stType === CrmPipelineStage::TYPE_WON) {
                $leadStatsByProduct[$pid]['won']++;
                $leadStatsByProduct[$pid]['revenue'] += (float) ($lead->won_amount ?? $lead->estimated_value ?? 0);
            } elseif ($stType === CrmPipelineStage::TYPE_LOST) {
                $leadStatsByProduct[$pid]['lost']++;
                $reason = $lead->lost_reason ?: 'Lainnya';
                $leadStatsByProduct[$pid]['lost_reasons'][$reason] = ($leadStatsByProduct[$pid]['lost_reasons'][$reason] ?? 0) + 1;
            } else {
                $leadStatsByProduct[$pid]['open']++;
            }
        }

        if (empty($productConvSets)) {
            return [];
        }

        // Urutkan dari produk paling banyak ditanyakan, ambil top 10
        $ranked = [];
        foreach ($productConvSets as $pid => $convSet) {
            $ranked[$pid] = count($convSet);
        }
        arsort($ranked);
        $topProductIds = array_slice(array_keys($ranked), 0, 10);

        $products = ProductAccurate::with(['businessUnit:id,name', 'warehouseStocks'])
            ->whereIn('id', $topProductIds)
            ->get()
            ->keyBy('id');

        $rows = [];
        foreach ($topProductIds as $pid) {
            $prod = $products->get($pid);
            if (!$prod) {
                continue;
            }
            $inquiryCount = (int) $ranked[$pid];
            $lStat = $leadStatsByProduct[$pid] ?? ['won' => 0, 'lost' => 0, 'open' => 0, 'revenue' => 0.0, 'lost_reasons' => []];
            $convRate = $inquiryCount > 0 ? round(($lStat['won'] / $inquiryCount) * 100, 1) : 0;
            $currentStock = (int) ($prod->warehouseStocks?->sum('stock') ?? 0);

            $topLostReason = null;
            if (!empty($lStat['lost_reasons'])) {
                arsort($lStat['lost_reasons']);
                $topLostReason = array_key_first($lStat['lost_reasons']);
            }

            $rows[] = [
                'product_id' => $pid,
                'name' => $prod->name,
                'item_no' => $prod->item_no,
                'brand' => $prod->brandName,
                'business_unit' => $prod->businessUnit?->name ?? 'Umum',
                'price' => (float) ($prod->base_price ?? 0),
                'formatted_price' => 'Rp ' . number_format((float) ($prod->base_price ?? 0), 0, ',', '.'),
                'current_stock' => $currentStock,
                'inquiry_count' => $inquiryCount,
                'mentions_count' => (int) ($productMentions[$pid] ?? $inquiryCount),
                'won_count' => (int) $lStat['won'],
                'lost_count' => (int) $lStat['lost'],
                'open_count' => (int) $lStat['open'],
                'won_revenue' => (float) $lStat['revenue'],
                'formatted_revenue' => 'Rp ' . number_format((float) $lStat['revenue'], 0, ',', '.'),
                'conversion_rate' => $convRate,
                'top_lost_reason' => $topLostReason,
                'is_missed_opportunity' => ($inquiryCount >= 2 && $lStat['won'] === 0) || ($currentStock <= 0 && $inquiryCount > 0),
            ];
        }

        return $rows;
    }

    /**
     * Heatmap Jam Sibuk (00–23) & Hari Ramai (Sen–Min) serta porsi chat di luar jam operasional
     */
    public function computePeakHours(array $conversationIds, string $openTime = '09:00', string $closeTime = '21:00'): array
    {
        $hourly = [];
        for ($h = 0; $h < 24; $h++) {
            $hourly[$h] = [
                'hour' => $h,
                'label' => sprintf('%02d:00', $h),
                'messages_count' => 0,
                'is_off_hours' => false,
            ];
        }

        $dayNames = [
            1 => 'Sen',
            2 => 'Sel',
            3 => 'Rab',
            4 => 'Kam',
            5 => 'Jum',
            6 => 'Sab',
            7 => 'Min',
        ];
        $daily = [];
        foreach ($dayNames as $iso => $label) {
            $daily[$iso] = [
                'day_iso' => $iso,
                'label' => $label,
                'messages_count' => 0,
            ];
        }

        $openMin = $this->timeToMinutes($openTime, 9 * 60);
        $closeMin = $this->timeToMinutes($closeTime, 21 * 60);

        for ($h = 0; $h < 24; $h++) {
            $hStart = $h * 60;
            $hourly[$h]['is_off_hours'] = !$this->isMinuteWithinRange($hStart, $openMin, $closeMin);
        }

        $totalIncoming = 0;
        $offHoursIncoming = 0;

        if (!empty($conversationIds)) {
            $incomingMsgs = Message::whereIn('conversation_id', $conversationIds)
                ->whereIn('sender_type', ['customer', 'guest'])
                ->get(['created_at']);

            foreach ($incomingMsgs as $m) {
                $ts = $m->created_at instanceof Carbon ? $m->created_at : Carbon::parse($m->created_at);
                $h = (int) $ts->format('G');
                $isoDay = (int) $ts->dayOfWeekIso;
                $minuteOfDay = ($h * 60) + (int) $ts->format('i');

                $hourly[$h]['messages_count']++;
                $daily[$isoDay]['messages_count']++;
                $totalIncoming++;

                if (!$this->isMinuteWithinRange($minuteOfDay, $openMin, $closeMin)) {
                    $offHoursIncoming++;
                }
            }
        }

        $maxHourCount = max(1, ...array_column($hourly, 'messages_count'));
        $peakHourRow = collect($hourly)->sortByDesc('messages_count')->first();
        $peakDayRow = collect($daily)->sortByDesc('messages_count')->first();

        return [
            'hourly' => array_values($hourly),
            'daily' => array_values($daily),
            'max_hour_count' => $maxHourCount,
            'total_incoming_messages' => $totalIncoming,
            'off_hours_messages' => $offHoursIncoming,
            'off_hours_percent' => $totalIncoming > 0 ? round(($offHoursIncoming / $totalIncoming) * 100, 1) : 0,
            'peak_hour_label' => ($peakHourRow && $peakHourRow['messages_count'] > 0) ? $peakHourRow['label'] : '-',
            'peak_day_label' => ($peakDayRow && $peakDayRow['messages_count'] > 0) ? $peakDayRow['label'] : '-',
            'operational_hours_label' => "{$openTime} - {$closeTime}",
        ];
    }

    /**
     * Perbandingan Performa Side-by-Side antar Unit Bisnis (Syihab vs GSK vs Umum)
     */
    public function computeBusinessUnitComparison(string $period, ?string $startDate, ?string $endDate, array $perConvFrt = []): array
    {
        $convQuery = Conversation::query();
        $this->applyPeriodFilter($convQuery, $period, $startDate, $endDate);
        $convs = $convQuery->get(['id', 'business_unit_id']);

        $leadQuery = CrmLead::with('stage');
        $this->applyPeriodFilter($leadQuery, $period, $startDate, $endDate);
        $leads = Schema::hasTable('crm_leads') ? $leadQuery->get() : collect();

        $bus = Schema::hasTable('business_units')
            ? BusinessUnit::orderBy('id')->get(['id', 'name'])
            : collect();

        $buckets = [];
        foreach ($bus as $bu) {
            $buckets[$bu->id] = [
                'bu_id' => $bu->id,
                'bu_name' => $bu->name,
                'chats_count' => 0,
                'leads_count' => 0,
                'won_count' => 0,
                'lost_count' => 0,
                'revenue' => 0.0,
                'frt_samples' => [],
            ];
        }
        $buckets['unassigned'] = [
            'bu_id' => 'unassigned',
            'bu_name' => 'Umum / Belum Ditandai',
            'chats_count' => 0,
            'leads_count' => 0,
            'won_count' => 0,
            'lost_count' => 0,
            'revenue' => 0.0,
            'frt_samples' => [],
        ];

        foreach ($convs as $c) {
            $key = $c->business_unit_id && isset($buckets[$c->business_unit_id]) ? $c->business_unit_id : 'unassigned';
            $buckets[$key]['chats_count']++;
            if (isset($perConvFrt[(int) $c->id])) {
                $buckets[$key]['frt_samples'][] = $perConvFrt[(int) $c->id];
            }
        }

        foreach ($leads as $l) {
            $key = $l->business_unit_id && isset($buckets[$l->business_unit_id]) ? $l->business_unit_id : 'unassigned';
            $buckets[$key]['leads_count']++;
            $stType = $l->stage?->stage_type;
            if ($stType === CrmPipelineStage::TYPE_WON) {
                $buckets[$key]['won_count']++;
                $buckets[$key]['revenue'] += (float) ($l->won_amount ?? $l->estimated_value ?? 0);
            } elseif ($stType === CrmPipelineStage::TYPE_LOST) {
                $buckets[$key]['lost_count']++;
            }
        }

        $result = [];
        foreach ($buckets as $b) {
            $denom = $b['leads_count'] > 0 ? $b['leads_count'] : $b['chats_count'];
            $convRate = $denom > 0 ? round(($b['won_count'] / $denom) * 100, 1) : 0;
            $avgDeal = $b['won_count'] > 0 ? round($b['revenue'] / $b['won_count']) : 0;
            $frtCount = count($b['frt_samples']);
            $avgFrt = $frtCount > 0 ? round(array_sum($b['frt_samples']) / $frtCount, 1) : null;

            $result[] = [
                'bu_id' => $b['bu_id'],
                'bu_name' => $b['bu_name'],
                'chats_count' => $b['chats_count'],
                'leads_count' => $b['leads_count'],
                'won_count' => $b['won_count'],
                'lost_count' => $b['lost_count'],
                'conversion_rate' => $convRate,
                'revenue' => $b['revenue'],
                'formatted_revenue' => 'Rp ' . number_format($b['revenue'], 0, ',', '.'),
                'avg_deal_size' => $avgDeal,
                'formatted_avg_deal_size' => 'Rp ' . number_format($avgDeal, 0, ',', '.'),
                'avg_frt_minutes' => $avgFrt,
            ];
        }

        usort($result, fn($a, $b) => $b['revenue'] <=> $a['revenue'] ?: $b['chats_count'] <=> $a['chats_count']);

        return $result;
    }

    /**
     * Retensi Pelanggan, Guest vs Member, dan Atribusi Channel/Sumber Chat
     */
    public function computeRetentionAndChannels(Collection $conversations, Collection $allLeads): array
    {
        $totalChats = $conversations->count();
        $memberChats = $conversations->filter(fn($c) => !is_null($c->user_id))->count();
        $guestChats = $totalChats - $memberChats;

        // Hitung Repeat Buyer dari leads yang WON (dikelompokkan berdasarkan conversation_id / user_id / customer_phone)
        $wonLeads = $allLeads->filter(fn($l) => $l->stage?->stage_type === CrmPipelineStage::TYPE_WON);
        $buyerWinCounts = [];
        foreach ($wonLeads as $wl) {
            $key = $wl->user_id
                ? 'u_' . $wl->user_id
                : ($wl->customer_phone ? 'p_' . preg_replace('/[^0-9]/', '', (string) $wl->customer_phone) : 'c_' . $wl->conversation_id);
            $buyerWinCounts[$key] = ($buyerWinCounts[$key] ?? 0) + 1;
        }
        $uniqueBuyers = count($buyerWinCounts);
        $repeatBuyers = count(array_filter($buyerWinCounts, fn($cnt) => $cnt >= 2));

        // Breakdown Channel / Source dari CRM Leads
        $channelMap = [];
        foreach ($allLeads as $lead) {
            $src = $lead->source ?: 'mobile_chat';
            if (!isset($channelMap[$src])) {
                $channelMap[$src] = [
                    'source' => $src,
                    'label' => self::CHANNEL_LABELS[$src] ?? ucfirst(str_replace('_', ' ', $src)),
                    'leads_count' => 0,
                    'won_count' => 0,
                    'lost_count' => 0,
                    'revenue' => 0.0,
                ];
            }
            $channelMap[$src]['leads_count']++;
            if ($lead->stage?->stage_type === CrmPipelineStage::TYPE_WON) {
                $channelMap[$src]['won_count']++;
                $channelMap[$src]['revenue'] += (float) ($lead->won_amount ?? $lead->estimated_value ?? 0);
            } elseif ($lead->stage?->stage_type === CrmPipelineStage::TYPE_LOST) {
                $channelMap[$src]['lost_count']++;
            }
        }

        $channels = collect($channelMap)->map(function ($row) {
            $row['conversion_rate'] = $row['leads_count'] > 0
                ? round(($row['won_count'] / $row['leads_count']) * 100, 1)
                : 0;
            $row['formatted_revenue'] = 'Rp ' . number_format($row['revenue'], 0, ',', '.');
            return $row;
        })->sortByDesc('leads_count')->values()->all();

        return [
            'retention' => [
                'member_chats' => $memberChats,
                'guest_chats' => $guestChats,
                'member_share_percent' => $totalChats > 0 ? round(($memberChats / $totalChats) * 100, 1) : 0,
                'guest_share_percent' => $totalChats > 0 ? round(($guestChats / $totalChats) * 100, 1) : 0,
                'unique_buyers' => $uniqueBuyers,
                'repeat_buyers' => $repeatBuyers,
                'repeat_buyer_rate' => $uniqueBuyers > 0 ? round(($repeatBuyers / $uniqueBuyers) * 100, 1) : 0,
            ],
            'channels' => $channels,
        ];
    }

    /**
     * Fase 2: Laporan Jangkauan & Marketing ROI berdasarkan UTM Source, Campaign Iklan, dan Perangkat.
     */
    public function computeAttributionMetrics(Collection $conversations, Collection $allLeads): array
    {
        $sourceBuckets = [];
        $campaignBuckets = [];
        $deviceBuckets = [];

        $normalizeSource = function (?string $utmSource, ?string $leadSource): string {
            $u = strtolower(trim((string) $utmSource));
            if ($u !== '') {
                if (str_contains($u, 'tiktok')) return 'tiktok';
                if (str_contains($u, 'insta') || $u === 'ig') return 'instagram';
                if (str_contains($u, 'face') || $u === 'fb') return 'facebook';
                if (str_contains($u, 'google')) return 'google';
                if (str_contains($u, 'youtube') || $u === 'yt') return 'youtube';
                if (str_contains($u, 'wa') || str_contains($u, 'whatsapp')) return 'whatsapp';
                return $u;
            }
            if ($leadSource === 'mobile_chat') return 'mobile_app';
            if ($leadSource === 'whatsapp') return 'whatsapp';
            return 'direct';
        };

        // 1. Hitung volume chat & perangkat dari conversations
        $convById = $conversations->keyBy('id');
        foreach ($conversations as $conv) {
            $srcKey = $normalizeSource($conv->utm_source ?? null, null);
            if (!isset($sourceBuckets[$srcKey])) {
                $sourceBuckets[$srcKey] = [
                    'source_key' => $srcKey,
                    'label' => self::UTM_SOURCE_LABELS[$srcKey] ?? ucfirst(str_replace('_', ' ', $srcKey)),
                    'chats_count' => 0,
                    'leads_count' => 0,
                    'won_count' => 0,
                    'lost_count' => 0,
                    'revenue' => 0.0,
                ];
            }
            $sourceBuckets[$srcKey]['chats_count']++;

            $devKey = !empty($conv->device_type) ? strtolower((string) $conv->device_type) : 'unknown';
            if (!isset($deviceBuckets[$devKey])) {
                $deviceBuckets[$devKey] = [
                    'device_key' => $devKey,
                    'label' => self::DEVICE_LABELS[$devKey] ?? ucfirst(str_replace('_', ' ', $devKey)),
                    'chats_count' => 0,
                    'won_count' => 0,
                    'leads_count' => 0,
                    'revenue' => 0.0,
                ];
            }
            $deviceBuckets[$devKey]['chats_count']++;
        }

        // 2. Hitung leads, WON, LOST & omset per UTM Source, Campaign, dan Device
        foreach ($allLeads as $lead) {
            $conv = $lead->conversation_id ? $convById->get($lead->conversation_id) : null;
            $rawUtmSource = $lead->utm_source ?: $conv?->utm_source;
            $rawCampaign = trim((string) ($lead->utm_campaign ?: $conv?->utm_campaign ?: ''));
            $rawDevice = $lead->device_type ?: $conv?->device_type;

            $srcKey = $normalizeSource($rawUtmSource, $lead->source);
            if (!isset($sourceBuckets[$srcKey])) {
                $sourceBuckets[$srcKey] = [
                    'source_key' => $srcKey,
                    'label' => self::UTM_SOURCE_LABELS[$srcKey] ?? ucfirst(str_replace('_', ' ', $srcKey)),
                    'chats_count' => 0,
                    'leads_count' => 0,
                    'won_count' => 0,
                    'lost_count' => 0,
                    'revenue' => 0.0,
                ];
            }

            $isWon = $lead->stage?->stage_type === CrmPipelineStage::TYPE_WON;
            $isLost = $lead->stage?->stage_type === CrmPipelineStage::TYPE_LOST;
            $amt = $isWon ? (float) ($lead->won_amount ?? $lead->estimated_value ?? 0) : 0.0;

            $sourceBuckets[$srcKey]['leads_count']++;
            if ($isWon) {
                $sourceBuckets[$srcKey]['won_count']++;
                $sourceBuckets[$srcKey]['revenue'] += $amt;
            } elseif ($isLost) {
                $sourceBuckets[$srcKey]['lost_count']++;
            }

            if ($rawCampaign !== '') {
                $campKey = strtolower($rawCampaign);
                if (!isset($campaignBuckets[$campKey])) {
                    $campaignBuckets[$campKey] = [
                        'campaign' => $rawCampaign,
                        'utm_source' => self::UTM_SOURCE_LABELS[$srcKey] ?? ucfirst($srcKey),
                        'leads_count' => 0,
                        'won_count' => 0,
                        'lost_count' => 0,
                        'revenue' => 0.0,
                    ];
                }
                $campaignBuckets[$campKey]['leads_count']++;
                if ($isWon) {
                    $campaignBuckets[$campKey]['won_count']++;
                    $campaignBuckets[$campKey]['revenue'] += $amt;
                } elseif ($isLost) {
                    $campaignBuckets[$campKey]['lost_count']++;
                }
            }

            $devKey = !empty($rawDevice) ? strtolower((string) $rawDevice) : 'unknown';
            if (!isset($deviceBuckets[$devKey])) {
                $deviceBuckets[$devKey] = [
                    'device_key' => $devKey,
                    'label' => self::DEVICE_LABELS[$devKey] ?? ucfirst(str_replace('_', ' ', $devKey)),
                    'chats_count' => 0,
                    'won_count' => 0,
                    'leads_count' => 0,
                    'revenue' => 0.0,
                ];
            }
            $deviceBuckets[$devKey]['leads_count']++;
            if ($isWon) {
                $deviceBuckets[$devKey]['won_count']++;
                $deviceBuckets[$devKey]['revenue'] += $amt;
            }
        }

        $utmSources = collect($sourceBuckets)->map(function ($row) {
            $denom = $row['leads_count'] > 0 ? $row['leads_count'] : $row['chats_count'];
            $row['conversion_rate'] = $denom > 0 ? round(($row['won_count'] / $denom) * 100, 1) : 0;
            $avg = $row['won_count'] > 0 ? round($row['revenue'] / $row['won_count']) : 0;
            $row['avg_deal_size'] = $avg;
            $row['formatted_avg_deal_size'] = 'Rp ' . number_format($avg, 0, ',', '.');
            $row['formatted_revenue'] = 'Rp ' . number_format($row['revenue'], 0, ',', '.');
            return $row;
        })->sortByDesc('revenue')->sortByDesc('leads_count')->values()->all();

        // Urutkan ulang utmSources: omset tertinggi dulu, lalu jumlah leads
        usort($utmSources, fn($a, $b) => $b['revenue'] <=> $a['revenue'] ?: $b['leads_count'] <=> $a['leads_count']);

        $campaigns = collect($campaignBuckets)->map(function ($row) {
            $row['conversion_rate'] = $row['leads_count'] > 0
                ? round(($row['won_count'] / $row['leads_count']) * 100, 1)
                : 0;
            $row['formatted_revenue'] = 'Rp ' . number_format($row['revenue'], 0, ',', '.');
            return $row;
        })->values()->all();
        usort($campaigns, fn($a, $b) => $b['revenue'] <=> $a['revenue'] ?: $b['leads_count'] <=> $a['leads_count']);
        $campaigns = array_slice($campaigns, 0, 10);

        $totalDevChats = max(1, (int) collect($deviceBuckets)->sum('chats_count'));
        $devices = collect($deviceBuckets)->map(function ($row) use ($totalDevChats) {
            $denom = $row['leads_count'] > 0 ? $row['leads_count'] : $row['chats_count'];
            $row['share_percent'] = round(($row['chats_count'] / $totalDevChats) * 100, 1);
            $row['conversion_rate'] = $denom > 0 ? round(($row['won_count'] / $denom) * 100, 1) : 0;
            $row['formatted_revenue'] = 'Rp ' . number_format($row['revenue'], 0, ',', '.');
            return $row;
        })->values()->all();
        usort($devices, fn($a, $b) => $b['chats_count'] <=> $a['chats_count']);

        return [
            'utm_sources' => $utmSources,
            'campaigns' => $campaigns,
            'devices' => $devices,
        ];
    }

    /**
     * Susun ringkasan Rekap Harian CRM (untuk Telegram Bot / Webhook n8n / WA Gateway).
     */
    public function buildDailyDigestPayload(?Carbon $date = null): array
    {
        $op = self::getOperationalHoursStatus();
        $tz = $op['timezone'] ?? 'Asia/Makassar';
        $targetDate = ($date ? $date->copy() : Carbon::now($tz));
        $start = $targetDate->copy()->startOfDay();
        $end = $targetDate->copy()->endOfDay();

        $convs = Conversation::whereBetween('created_at', [$start, $end])
            ->get(['id', 'user_id', 'business_unit_id', 'utm_source', 'utm_campaign', 'device_type']);
        $convIds = $convs->pluck('id')->map(fn($id) => (int) $id)->all();

        $leads = Schema::hasTable('crm_leads')
            ? CrmLead::with(['stage', 'wonBy:id,name', 'assignedTo:id,name', 'businessUnit:id,name'])
            ->whereBetween('created_at', [$start, $end])
            ->get()
            : collect();

        // Hitung juga transaksi WON yang di-closing hari ini (meskipun lead dibuat kemarin)
        $wonTodayLeads = Schema::hasTable('crm_leads')
            ? CrmLead::with(['stage', 'wonBy:id,name', 'assignedTo:id,name', 'businessUnit:id,name'])
            ->whereHas('stage', fn($q) => $q->where('stage_type', CrmPipelineStage::TYPE_WON))
            ->whereBetween('won_at', [$start, $end])
            ->get()
            : collect();

        $sla = $this->computeSlaMetrics($convIds)['summary'];
        $demand = $this->computeProductDemand($convIds, $leads);
        $attr = $this->computeAttributionMetrics($convs, $leads);

        $totalWon = $wonTodayLeads->count();
        $totalRevenue = (float) $wonTodayLeads->sum(fn($l) => (float) ($l->won_amount ?? $l->estimated_value ?? 0));

        // Breakdown omset hari ini per Unit Bisnis
        $buLines = [];
        $byBu = $wonTodayLeads->groupBy(fn($l) => $l->businessUnit?->name ?: 'Umum');
        foreach ($byBu as $buName => $group) {
            $rev = (float) $group->sum(fn($l) => (float) ($l->won_amount ?? $l->estimated_value ?? 0));
            $buLines[] = [
                'name' => $buName,
                'won_count' => $group->count(),
                'revenue' => $rev,
                'formatted_revenue' => 'Rp ' . number_format($rev, 0, ',', '.'),
            ];
        }
        usort($buLines, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

        // Top 3 CS hari ini
        $csMap = [];
        foreach ($wonTodayLeads as $wl) {
            $agent = $wl->wonBy ?: $wl->assignedTo;
            $name = $agent?->name ?: 'Admin CS';
            if (!isset($csMap[$name])) {
                $csMap[$name] = ['name' => $name, 'won_count' => 0, 'revenue' => 0.0];
            }
            $csMap[$name]['won_count']++;
            $csMap[$name]['revenue'] += (float) ($wl->won_amount ?? $wl->estimated_value ?? 0);
        }
        usort($csMap, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        $topCs = array_slice(array_values($csMap), 0, 3);

        $topSource = $attr['utm_sources'][0] ?? null;
        $topCampaign = $attr['campaigns'][0] ?? null;
        $topProduct = $demand[0] ?? null;

        $webCount = $convs->filter(fn($c) => in_array($c->device_type, ['mobile_web', 'desktop_web'], true))->count();
        $appCount = max(0, $convs->count() - $webCount);

        $dateLabel = $targetDate->locale('id')->translatedFormat('l, d M Y');
        $lines = [
            "📊 REKAP HARIAN CRM & LIVE CHAT",
            "📅 {$dateLabel}",
            "",
            "💬 Operasional Chat & SLA",
            "• Chat Masuk: {$convs->count()} chat ({$webCount} Web, {$appCount} App/Lainnya)",
            "• Menunggu Balasan: {$sla['waiting_now_count']} chat (>15m: {$sla['waiting_over_15m_count']})",
            "• Rata-rata Respon (FRT): {$sla['avg_frt_minutes']} menit ({$sla['fast_reply_under_5m_percent']}% < 5 mnt)",
            "",
            "💰 Hasil Closing Hari Ini",
            "• Total WON: {$totalWon} transaksi | Omset: Rp " . number_format($totalRevenue, 0, ',', '.'),
        ];

        foreach ($buLines as $b) {
            $lines[] = "  - {$b['name']}: {$b['won_count']} WON ({$b['formatted_revenue']})";
        }

        if (!empty($topCs)) {
            $lines[] = "";
            $lines[] = "🏆 Top CS Hari Ini";
            foreach ($topCs as $i => $cs) {
                $rank = $i + 1;
                $lines[] = "{$rank}. {$cs['name']} — {$cs['won_count']} WON (Rp " . number_format($cs['revenue'], 0, ',', '.') . ")";
            }
        }

        if ($topSource || $topCampaign || $topProduct) {
            $lines[] = "";
            $lines[] = "📣 Jangkauan & Minat Produk";
            if ($topSource) {
                $lines[] = "• Sumber Teratas: {$topSource['label']} ({$topSource['chats_count']} chat, {$topSource['won_count']} WON)";
            }
            if ($topCampaign) {
                $lines[] = "• Campaign Terbaik: {$topCampaign['campaign']} ({$topCampaign['leads_count']} leads, {$topCampaign['formatted_revenue']})";
            }
            if ($topProduct) {
                $lines[] = "• Produk Terbanyak Ditanya: {$topProduct['name']} ({$topProduct['inquiry_count']} chat)";
            }
        }

        $formattedText = implode("\n", $lines);

        return [
            'date' => $targetDate->toDateString(),
            'date_label' => $dateLabel,
            'summary' => [
                'total_chats' => $convs->count(),
                'web_chats' => $webCount,
                'app_chats' => $appCount,
                'sla' => $sla,
                'total_won' => $totalWon,
                'total_revenue' => $totalRevenue,
                'formatted_revenue' => 'Rp ' . number_format($totalRevenue, 0, ',', '.'),
                'by_business_unit' => $buLines,
                'top_cs' => $topCs,
                'top_source' => $topSource,
                'top_campaign' => $topCampaign,
                'top_product' => $topProduct,
            ],
            'formatted_text' => $formattedText,
        ];
    }

    /**
     * Kirim Rekap Harian ke Telegram Bot API dan/atau Webhook URL (n8n / WA Gateway) sesuai pengaturan CRM.
     */
    public function sendDailyDigest(?Carbon $date = null, bool $isTest = false, ?SettingService $settingService = null): array
    {
        $settingService = $settingService ?: app(SettingService::class);
        $payload = $this->buildDailyDigestPayload($date);

        $botToken = trim((string) $settingService->get('crm_daily_digest_telegram_bot_token', ''));
        $chatId = trim((string) $settingService->get('crm_daily_digest_telegram_chat_id', ''));
        $webhookUrl = trim((string) $settingService->get('crm_daily_digest_webhook_url', ''));

        $textToSend = ($isTest ? "[TES REKAP HARIAN]\n" : '') . $payload['formatted_text'];

        $sentChannels = [];
        $errors = [];

        if ($botToken !== '' && $chatId !== '') {
            try {
                $resp = Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $textToSend,
                    'disable_web_page_preview' => true,
                ]);
                if ($resp->successful()) {
                    $sentChannels[] = 'telegram';
                } else {
                    $errors[] = 'Telegram gagal (' . $resp->status() . '): ' . mb_substr($resp->body(), 0, 150);
                }
            } catch (\Throwable $e) {
                $errors[] = 'Telegram error: ' . $e->getMessage();
            }
        }

        if ($webhookUrl !== '') {
            try {
                $resp = Http::timeout(10)->post($webhookUrl, [
                    'event' => 'crm.daily_digest',
                    'is_test' => $isTest,
                    'date' => $payload['date'],
                    'date_label' => $payload['date_label'],
                    'summary' => $payload['summary'],
                    'formatted_text' => $textToSend,
                ]);
                if ($resp->successful()) {
                    $sentChannels[] = 'webhook';
                } else {
                    $errors[] = 'Webhook gagal (' . $resp->status() . '): ' . mb_substr($resp->body(), 0, 150);
                }
            } catch (\Throwable $e) {
                $errors[] = 'Webhook error: ' . $e->getMessage();
            }
        }

        return [
            'success' => !empty($sentChannels) && empty($errors),
            'has_target' => ($botToken !== '' && $chatId !== '') || $webhookUrl !== '',
            'sent_channels' => $sentChannels,
            'errors' => $errors,
            'payload' => $payload,
        ];
    }

    /**
     * Evaluasi status Jam Operasional Live Chat saat ini (untuk Web Widget, Mobile, & Auto-Reply)
     */
    public static function getOperationalHoursStatus(?SettingService $settingService = null): array
    {
        $settingService = $settingService ?: app(SettingService::class);

        $enabled = filter_var($settingService->get('crm_operational_hours_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $openTime = (string) $settingService->get('crm_operational_open_time', '09:00');
        $closeTime = (string) $settingService->get('crm_operational_close_time', '21:00');
        $timezone = (string) $settingService->get('crm_operational_timezone', 'Asia/Makassar');
        $activeDaysRaw = $settingService->get('crm_operational_days', [1, 2, 3, 4, 5, 6, 7]);

        if (is_string($activeDaysRaw)) {
            $decoded = json_decode($activeDaysRaw, true);
            $activeDays = is_array($decoded) ? array_map('intval', $decoded) : [1, 2, 3, 4, 5, 6, 7];
        } elseif (is_array($activeDaysRaw)) {
            $activeDays = array_map('intval', $activeDaysRaw);
        } else {
            $activeDays = [1, 2, 3, 4, 5, 6, 7];
        }

        $awayEnabled = filter_var($settingService->get('crm_away_autoreply_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $defaultAwayMsg = "Terima kasih sudah menghubungi kami! Saat ini tim CS sedang di luar jam operasional ({$openTime} - {$closeTime} WITA). Pesan Anda sudah kami terima dan akan kami balas prioritas saat toko buka kembali.";
        $awayMessage = (string) $settingService->get('crm_away_autoreply_message', $defaultAwayMsg);
        $awayMessage = (string) preg_replace('/\bTokopon(?:\s+(?:Gadget|Store))?\b/iu', 'Syihab Store', $awayMessage);
        $awayMessage = (string) preg_replace('/\bSyihab\s*(?:&|\/|dan)\s*GSK(?:\s+(?:Store|Second))?\b/iu', 'Syihab Store', $awayMessage);

        $tzLabel = match ($timezone) {
            'Asia/Jakarta' => 'WIB',
            'Asia/Jayapura' => 'WIT',
            default => 'WITA',
        };

        try {
            $now = Carbon::now($timezone);
        } catch (\Throwable $e) {
            $now = Carbon::now('Asia/Makassar');
        }

        $isOnline = true;
        if ($enabled) {
            $todayIso = (int) $now->dayOfWeekIso;
            $nowMin = ((int) $now->format('G') * 60) + (int) $now->format('i');
            $openMin = self::parseMinutesStatic($openTime, 9 * 60);
            $closeMin = self::parseMinutesStatic($closeTime, 21 * 60);

            $inDay = in_array($todayIso, $activeDays, true);
            $inTime = self::minuteInRangeStatic($nowMin, $openMin, $closeMin);
            $isOnline = $inDay && $inTime;
        }

        return [
            'enabled' => $enabled,
            'is_online' => $isOnline,
            'open_time' => $openTime,
            'close_time' => $closeTime,
            'timezone' => $timezone,
            'timezone_label' => $tzLabel,
            'active_days' => $activeDays,
            'hours_label' => "{$openTime} - {$closeTime} {$tzLabel}",
            'away_autoreply_enabled' => $awayEnabled,
            'away_autoreply_message' => $awayMessage,
            'status_text' => $isOnline
                ? "Online Jam kerja"
                : "Di Luar Jam Kerja (Buka {$openTime} - {$closeTime} {$tzLabel})",
            'checked_at' => $now->toIso8601String(),
        ];
    }

    protected function applyPeriodFilter($query, string $period, ?string $startDate, ?string $endDate): void
    {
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
    }

    protected function timeToMinutes(string $hhmm, int $fallback): int
    {
        return self::parseMinutesStatic($hhmm, $fallback);
    }

    protected function isMinuteWithinRange(int $minute, int $openMin, int $closeMin): bool
    {
        return self::minuteInRangeStatic($minute, $openMin, $closeMin);
    }

    protected static function parseMinutesStatic(string $hhmm, int $fallback): int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($hhmm), $m)) {
            $h = max(0, min(23, (int) $m[1]));
            $min = max(0, min(59, (int) $m[2]));
            return ($h * 60) + $min;
        }
        return $fallback;
    }

    protected static function minuteInRangeStatic(int $minute, int $openMin, int $closeMin): bool
    {
        if ($openMin <= $closeMin) {
            return $minute >= $openMin && $minute <= $closeMin;
        }
        // Shift lintas tengah malam (misal 20:00 - 04:00)
        return $minute >= $openMin || $minute <= $closeMin;
    }
}
