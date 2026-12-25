<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ChatMediaConfigService
{
    public const DEFAULT_VIDEO_ENABLED = true;

    public const DEFAULT_VIDEO_MAX_MB = 20;

    public const DEFAULT_IMAGE_MAX_MB = 5;

    public const ALLOWED_VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm', 'm4v'];

    public const ALLOWED_IMAGE_EXTENSIONS = ['jpeg', 'png', 'jpg', 'webp', 'pdf'];

    public function __construct(
        private readonly SettingService $settingService,
    ) {}

    /**
     * Ambil konfigurasi batas ukuran & izin upload lampiran Live Chat dari Settings CRM.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $hasSettings = Schema::hasTable('settings');

        $videoEnabled = $hasSettings
            ? filter_var($this->settingService->get('crm_chat_video_enabled', self::DEFAULT_VIDEO_ENABLED), FILTER_VALIDATE_BOOLEAN)
            : self::DEFAULT_VIDEO_ENABLED;

        $videoMaxMb = $hasSettings
            ? (int) $this->settingService->get('crm_chat_video_max_mb', self::DEFAULT_VIDEO_MAX_MB)
            : self::DEFAULT_VIDEO_MAX_MB;
        $videoMaxMb = max(1, min(100, $videoMaxMb ?: self::DEFAULT_VIDEO_MAX_MB));

        $imageMaxMb = $hasSettings
            ? (int) $this->settingService->get('crm_chat_image_max_mb', self::DEFAULT_IMAGE_MAX_MB)
            : self::DEFAULT_IMAGE_MAX_MB;
        $imageMaxMb = max(1, min(25, $imageMaxMb ?: self::DEFAULT_IMAGE_MAX_MB));

        return [
            'video_enabled' => $videoEnabled,
            'video_max_mb' => $videoMaxMb,
            'video_max_kb' => $videoMaxMb * 1024,
            'video_max_bytes' => $videoMaxMb * 1024 * 1024,
            'image_max_mb' => $imageMaxMb,
            'image_max_kb' => $imageMaxMb * 1024,
            'image_max_bytes' => $imageMaxMb * 1024 * 1024,
            'allowed_video_mimes' => self::ALLOWED_VIDEO_EXTENSIONS,
            'allowed_image_mimes' => self::ALLOWED_IMAGE_EXTENSIONS,
            'server_php_max_mb' => $this->detectServerPhpMaxMb(),
        ];
    }

    public function isVideoUploadedFile(UploadedFile $file): bool
    {
        $mime = strtolower((string) $file->getMimeType());
        $clientMime = strtolower((string) $file->getClientMimeType());
        $ext = strtolower((string) $file->getClientOriginalExtension());

        return str_starts_with($mime, 'video/')
            || str_starts_with($clientMime, 'video/')
            || in_array($ext, self::ALLOWED_VIDEO_EXTENSIONS, true);
    }

    /**
     * Bangun aturan validasi dinamis untuk field attachment berdasarkan pengaturan CRM.
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function buildAttachmentValidationRules(Request $request, string $field = 'attachment'): array
    {
        $cfg = $this->getConfig();

        if ($request->hasFile($field)) {
            $file = $request->file($field);
            if ($file instanceof UploadedFile && $this->isVideoUploadedFile($file)) {
                if (!$cfg['video_enabled']) {
                    throw ValidationException::withMessages([
                        $field => 'Upload video di Live Chat sedang dinonaktifkan di Pengaturan CRM.',
                    ]);
                }

                $videoMimes = implode(',', self::ALLOWED_VIDEO_EXTENSIONS);

                return [
                    $field => "nullable|file|mimes:{$videoMimes}|max:{$cfg['video_max_kb']}",
                ];
            }
        }

        $mimes = $cfg['video_enabled']
            ? implode(',', array_merge(self::ALLOWED_IMAGE_EXTENSIONS, self::ALLOWED_VIDEO_EXTENSIONS))
            : implode(',', self::ALLOWED_IMAGE_EXTENSIONS);

        return [
            $field => "nullable|file|mimes:{$mimes}|max:{$cfg['image_max_kb']}",
        ];
    }

    /**
     * Pesan error validasi lampiran dalam bahasa Indonesia sesuai batas aktif.
     *
     * @return array<string, string>
     */
    public function buildAttachmentValidationMessages(string $field = 'attachment'): array
    {
        $cfg = $this->getConfig();
        $allowedFormats = $cfg['video_enabled']
            ? 'JPG, PNG, WEBP, PDF, MP4, MOV, WebM, atau M4V'
            : 'JPG, PNG, WEBP, atau PDF';

        return [
            "{$field}.max" => "Ukuran file melebihi batas maksimal (Video maks. {$cfg['video_max_mb']} MB, Foto/PDF maks. {$cfg['image_max_mb']} MB).",
            "{$field}.mimes" => "Format file tidak didukung. Gunakan format: {$allowedFormats}.",
        ];
    }

    /**
     * Pastikan batas internal Spatie MediaLibrary tidak lebih kecil dari pengaturan CRM.
     */
    public function syncSpatieMaxFileSize(?array $config = null): void
    {
        $cfg = $config ?? $this->getConfig();
        $current = (int) config('media-library.max_file_size', 0);
        $needed = max($current, (int) $cfg['video_max_bytes'], (int) $cfg['image_max_bytes']);

        config(['media-library.max_file_size' => $needed]);
    }

    protected function detectServerPhpMaxMb(): ?float
    {
        $uploadMb = $this->parseIniSizeToMb(ini_get('upload_max_filesize'));
        $postMb = $this->parseIniSizeToMb(ini_get('post_max_size'));

        $positive = array_values(array_filter([$uploadMb, $postMb], fn ($v) => $v !== null && $v > 0));
        if (empty($positive)) {
            return null;
        }

        return round(min($positive), 1);
    }

    protected function parseIniSizeToMb(string|false $value): ?float
    {
        if ($value === false) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || !preg_match('/^(\d+(?:\.\d+)?)\s*([KMG])?B?$/i', $trimmed, $m)) {
            return null;
        }

        $num = (float) $m[1];
        $unit = strtoupper($m[2] ?? '');

        return match ($unit) {
            'G' => $num * 1024,
            'M' => $num,
            'K' => $num / 1024,
            default => $num / (1024 * 1024),
        };
    }
}
