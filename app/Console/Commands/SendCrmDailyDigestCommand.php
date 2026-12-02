<?php

namespace App\Console\Commands;

use App\Services\CrmAnalyticsService;
use App\Services\SettingService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendCrmDailyDigestCommand extends Command
{
    protected $signature = 'crm:send-daily-digest {--force : Kirim paksa tanpa cek jam jadwal & status sudah terkirim hari ini} {--date= : Tanggal laporan opsional (YYYY-MM-DD)}';

    protected $description = 'Kirim Rekap Harian CRM & Live Chat otomatis ke Telegram Bot dan/atau Webhook n8n/WA Owner';

    public function handle(CrmAnalyticsService $analyticsService, SettingService $settingService): int
    {
        $force = (bool) $this->option('force');
        $op = CrmAnalyticsService::getOperationalHoursStatus($settingService);
        $tz = $op['timezone'] ?? 'Asia/Makassar';
        $now = Carbon::now($tz);

        $enabled = filter_var($settingService->get('crm_daily_digest_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $targetTime = (string) $settingService->get('crm_daily_digest_time', '21:00');
        $lastSentDate = (string) $settingService->get('crm_daily_digest_last_sent_date', '');

        if (!$force) {
            if (!$enabled) {
                $this->line('Rekap harian CRM nonaktif di Pengaturan.');
                return self::SUCCESS;
            }

            if ($lastSentDate === $now->toDateString()) {
                $this->line("Rekap harian untuk {$lastSentDate} sudah terkirim sebelumnya.");
                return self::SUCCESS;
            }

            if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($targetTime), $m)) {
                $scheduledAt = $now->copy()->setTime((int) $m[1], (int) $m[2], 0);
                if ($now->lt($scheduledAt)) {
                    $this->line("Belum masuk jadwal kirim ({$targetTime} {$op['timezone_label']}).");
                    return self::SUCCESS;
                }
            }
        }

        $dateOpt = $this->option('date');
        $targetDate = $dateOpt ? Carbon::parse($dateOpt, $tz) : $now;

        $result = $analyticsService->sendDailyDigest($targetDate, false, $settingService);

        if (!$result['has_target']) {
            $this->warn('Belum ada Telegram Bot Token/Chat ID maupun Webhook URL yang diisi.');
            return self::SUCCESS;
        }

        if (!empty($result['sent_channels'])) {
            if (!$force || !$dateOpt) {
                $settingService->set('crm_daily_digest_last_sent_date', $targetDate->toDateString(), 'string', 'crm');
            }
            $this->info('Rekap harian CRM berhasil dikirim ke: ' . implode(', ', $result['sent_channels']));
        }

        foreach ($result['errors'] as $err) {
            $this->error($err);
        }

        return empty($result['errors']) ? self::SUCCESS : self::FAILURE;
    }
}
