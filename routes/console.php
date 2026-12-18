<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:test-mailtrap {email=test@example.com}', function (string $email) {
    $this->info("Menyiapkan pengujian pengiriman email POS via Mailtrap SMTP...");
    $this->line("Host: " . config('mail.mailers.pos_sales.host'));
    $this->line("Port: " . config('mail.mailers.pos_sales.port'));
    $this->line("From: " . config('mail.mailers.pos_sales.from.address'));
    $this->line("To  : " . $email);

    if (config('mail.mailers.pos_sales.password') === '<YOUR_API_TOKEN>' || empty(config('mail.mailers.pos_sales.password'))) {
        $this->warn("⚠️ Perhatian: Nilai MAIL_POS_PASSWORD di .env masih placeholder atau kosong. Pastikan sudah mengisi API Token Mailtrap Anda.");
    }

    try {
        \Illuminate\Support\Facades\Mail::mailer('pos_sales')->raw(
            "Halo!\n\nIni adalah email uji coba untuk memverifikasi integrasi Mailtrap SMTP pada fitur POS TokoPun.\n\nDikirim pada: " . now()->toDateTimeString(),
            function ($message) use ($email) {
                $message->to($email)
                    ->subject('Test Integrasi Mailtrap POS - ' . config('app.name'));
            }
        );

        $this->info("✅ Email pengujian BERHASIL dikirim!");
        $this->comment("👉 Cek status pengiriman di: https://mailtrap.io/sending/email_logs");
    } catch (\Throwable $e) {
        $this->error("❌ Gagal mengirim email: " . $e->getMessage());
        $this->line("Jika terjadi error otentikasi, periksa kembali API Token di MAIL_POS_PASSWORD pada file .env");
    }
})->purpose('Menguji koneksi pengiriman email POS via Mailtrap SMTP');

\Illuminate\Support\Facades\Schedule::command('accurate:renew-webhooks')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(function () {
        $frequency = app(\App\Services\SettingService::class)->get('accurate_webhook_renew_frequency', 'monthly');
        if ($frequency === 'disabled') {
            return false;
        }

        $lastRenewedAt = app(\App\Services\SettingService::class)->get('accurate_webhook_last_renewed_at');
        if (!$lastRenewedAt) {
            return true;
        }

        try {
            $lastDate = \Carbon\Carbon::parse($lastRenewedAt);
            $diffInSeconds = $lastDate->diffInSeconds(now());
            $diffInMinutes = $lastDate->diffInMinutes(now());
            $daysDiff = $lastDate->diffInDays(now());

            return match ($frequency) {
                'every_minute' => $diffInSeconds >= 50,
                'every_five_minutes' => $diffInMinutes >= 5,
                'daily' => $diffInMinutes >= 1440 || $daysDiff >= 1,
                'weekly' => $daysDiff >= 7,
                'biweekly' => $daysDiff >= 14,
                'monthly' => $daysDiff >= 28,
                default => false,
            };
        } catch (\Throwable $e) {
            return true;
        }
    });

// Otomatis batalkan pesanan mobile yang lewat batas waktu bayar (expired) dan pulihkan stok & SN
\Illuminate\Support\Facades\Schedule::command('orders:expire-mobile')
    ->everyTenMinutes()
    ->withoutOverlapping();

// Rekonsiliasi periodik stok gudang online aktif dari Accurate (jaring pengaman jika ada webhook terlewat)
\Illuminate\Support\Facades\Schedule::command('accurate:sync-online-stocks')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Otomatis lepaskan komisi referral yang melewati batas hold_until H+7 dan pesanan selesai
\Illuminate\Support\Facades\Schedule::command('referral:release-holds')
    ->dailyAt('01:00')
    ->withoutOverlapping();

// Rekap Harian CRM & Live Chat otomatis ke Telegram / Webhook n8n Owner (cek jadwal dinamis tiap 5 menit)
\Illuminate\Support\Facades\Schedule::command('crm:send-daily-digest')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Sinkronisasi berkala Google Reviews multi-cabang (menghormati batas cache TTL dinamis, default 12 jam)
\Illuminate\Support\Facades\Schedule::command('google-reviews:sync')
    ->hourly()
    ->withoutOverlapping();

// Otomatisasi retry transaksi penjualan POS yang tertunda (pending/gagal sync) ke Accurate
// Frekuensi dinamis dapat diatur melalui menu Admin > Log & Antrean Sinkronisasi Accurate
\Illuminate\Support\Facades\Schedule::command('accurate:retry-pending-sales')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(function () {
        $settingService = app(\App\Services\SettingService::class);
        $frequency = $settingService->get('accurate_sales_retry_frequency', 'every_ten_minutes');

        if ($frequency === 'disabled') {
            return false;
        }

        $lastRunAt = $settingService->get('accurate_sales_retry_last_run_at');
        if (!$lastRunAt) {
            return true;
        }

        try {
            $lastDate = \Carbon\Carbon::parse($lastRunAt);
            $diffInSeconds = $lastDate->diffInSeconds(now());
            $diffInMinutes = $lastDate->diffInMinutes(now());

            return match ($frequency) {
                'every_minute' => $diffInSeconds >= 50,
                'every_five_minutes' => $diffInMinutes >= 5,
                'every_ten_minutes' => $diffInMinutes >= 10,
                'every_fifteen_minutes' => $diffInMinutes >= 15,
                'every_thirty_minutes' => $diffInMinutes >= 30,
                'hourly' => $diffInMinutes >= 60,
                default => false,
            };
        } catch (\Throwable $e) {
            return true;
        }
    });
