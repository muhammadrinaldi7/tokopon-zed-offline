<?php

namespace App\Services;

use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class BannerImageService
{
    public const MAX_WIDTH = 1920;
    public const MAX_HEIGHT = 1080;
    public const WEBP_QUALITY = 82;
    public const JPEG_QUALITY = 84;

    /**
     * Kompres dan simpan gambar banner ke disk storage secara proporsional (tanpa crop).
     */
    public function storeCompressed(
        UploadedFile $file,
        string $defaultDisk = 'public',
        string $directory = 'banners',
        string $prefix = 'banner'
    ): string {
        $diskName = config('media-library.disk_name', $defaultDisk);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        // SVG & GIF (termasuk animasi) disimpan langsung tanpa re-encode raster
        if (in_array($ext, ['svg', 'gif'], true)) {
            return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
        }

        $realPath = $file->getRealPath();
        if (
            !$realPath ||
            !is_file($realPath) ||
            !extension_loaded('gd') ||
            !function_exists('imagecreatefromstring')
        ) {
            return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
        }

        $rawBytes = @file_get_contents($realPath);
        if ($rawBytes === false) {
            return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
        }

        $src = @imagecreatefromstring($rawBytes);
        if (!$src) {
            return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
        }

        $dst = null;
        $tmpPath = null;

        try {
            if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
                $exif = @exif_read_data($realPath);
                $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
                $src = $this->applyExifOrientation($src, $orientation);
            }

            $origW = imagesx($src);
            $origH = imagesy($src);

            // Resize proporsional hanya jika melebihi batas (tidak pernah crop atau upscale)
            $scale = min(1.0, self::MAX_WIDTH / max(1, $origW), self::MAX_HEIGHT / max(1, $origH));
            $targetW = max(1, (int) round($origW * $scale));
            $targetH = max(1, (int) round($origH * $scale));

            if ($scale < 1.0) {
                $dst = imagecreatetruecolor($targetW, $targetH);
                if (!$dst) {
                    return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
                }
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $transparent);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
            } else {
                $dst = $src;
                $src = null;
                if (function_exists('imageistruecolor') && !imageistruecolor($dst)) {
                    imagepalettetotruecolor($dst);
                }
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }

            $baseTmp = @tempnam(sys_get_temp_dir(), 'banner_cmp_');
            if ($baseTmp === false) {
                return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
            }
            @unlink($baseTmp);

            $useWebp = function_exists('imagewebp');
            $targetExt = $useWebp ? 'webp' : 'jpg';
            $tmpPath = $baseTmp . '.' . $targetExt;

            if ($useWebp) {
                $encoded = @imagewebp($dst, $tmpPath, self::WEBP_QUALITY);
            } else {
                $flat = imagecreatetruecolor($targetW, $targetH);
                if ($flat) {
                    $bg = imagecolorallocate($flat, 6, 6, 6);
                    imagefilledrectangle($flat, 0, 0, $targetW, $targetH, $bg);
                    imagecopy($flat, $dst, 0, 0, 0, 0, $targetW, $targetH);
                    imagedestroy($dst);
                    $dst = $flat;
                }
                $encoded = @imagejpeg($dst, $tmpPath, self::JPEG_QUALITY);
            }

            if (!$encoded || !is_file($tmpPath)) {
                return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
            }

            $compressedSize = @filesize($tmpPath);
            $originalSize = $file->getSize();
            if ($scale >= 1.0 && $originalSize && $compressedSize !== false && $compressedSize >= $originalSize) {
                return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
            }

            $fileName = $this->generateFilename($targetExt, $prefix);
            $storedPath = Storage::disk($diskName)->putFileAs($directory, new File($tmpPath), $fileName);
            if (!$storedPath) {
                return $this->storeRaw($file, $diskName, $ext, $directory, $prefix);
            }

            return Storage::disk($diskName)->url($storedPath);
        } finally {
            if ($src instanceof \GdImage) {
                imagedestroy($src);
            }
            if ($dst instanceof \GdImage) {
                imagedestroy($dst);
            }
            if ($tmpPath && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * Kompres binary gambar menjadi file WebP sementara (proporsional tanpa crop, jaga transparansi PNG/WebP).
     * Mengembalikan null bila format tidak didukung (svg/gif) atau GD gagal memproses.
     *
     * @return array{path: string, file_name: string, mime_type: string, size: int, width: int, height: int, was_resized: bool}|null
     */
    public function compressRawBytesToWebpTemp(
        string $rawBytes,
        string $originalName,
        int $maxWidth = 1400,
        int $maxHeight = 1400,
        int $webpQuality = 82,
        int $exifOrientation = 1
    ): ?array {
        $ext = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if (in_array($ext, ['svg', 'gif'], true)) {
            return null;
        }

        if (!extension_loaded('gd') || !function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return null;
        }

        $src = @imagecreatefromstring($rawBytes);
        if (!$src) {
            return null;
        }

        $dst = null;
        $tmpPath = null;

        try {
            if ($exifOrientation > 1) {
                $src = $this->applyExifOrientation($src, $exifOrientation);
            }

            $origW = imagesx($src);
            $origH = imagesy($src);
            $scale = min(1.0, $maxWidth / max(1, $origW), $maxHeight / max(1, $origH));
            $targetW = max(1, (int) round($origW * $scale));
            $targetH = max(1, (int) round($origH * $scale));

            if ($scale < 1.0) {
                $dst = imagecreatetruecolor($targetW, $targetH);
                if (!$dst) {
                    return null;
                }
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $transparent);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
            } else {
                $dst = $src;
                $src = null;
                if (function_exists('imageistruecolor') && !imageistruecolor($dst)) {
                    imagepalettetotruecolor($dst);
                }
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }

            $baseTmp = @tempnam(sys_get_temp_dir(), 'media_webp_');
            if ($baseTmp === false) {
                return null;
            }
            @unlink($baseTmp);
            $tmpPath = $baseTmp . '.webp';

            $encoded = @imagewebp($dst, $tmpPath, max(1, min(100, $webpQuality)));
            if (!$encoded || !is_file($tmpPath)) {
                return null;
            }

            $compressedSize = @filesize($tmpPath);
            if ($compressedSize === false || $compressedSize <= 0) {
                @unlink($tmpPath);
                $tmpPath = null;
                return null;
            }

            $baseName = (string) pathinfo($originalName, PATHINFO_FILENAME);
            $safeBase = preg_replace('/[^a-zA-Z0-9\-_]+/', '-', $baseName) ?? 'image';
            $safeBase = trim($safeBase, '-_') ?: 'image';
            $cleanFileName = $safeBase . '.webp';

            $result = [
                'path' => $tmpPath,
                'file_name' => $cleanFileName,
                'mime_type' => 'image/webp',
                'size' => (int) $compressedSize,
                'width' => $targetW,
                'height' => $targetH,
                'was_resized' => $scale < 1.0,
            ];

            // Jangan hapus temp file karena dipakai caller
            $tmpPath = null;

            return $result;
        } finally {
            if ($src instanceof \GdImage) {
                imagedestroy($src);
            }
            if ($dst instanceof \GdImage) {
                imagedestroy($dst);
            }
            if ($tmpPath && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * Siapkan UploadedFile untuk Spatie MediaLibrary: kompres ke WebP sementara bila lebih hemat/perlu resize.
     * Caller WAJIB unlink $result['path'] bila $result['is_temp'] === true.
     *
     * @return array{path: string, file_name: string, is_temp: bool}
     */
    public function compressUploadedFileToTemp(
        UploadedFile $file,
        int $maxWidth = 1400,
        int $maxHeight = 1400,
        int $webpQuality = 82
    ): array {
        $realPath = $file->getRealPath();
        $originalName = $file->getClientOriginalName() ?: 'image.jpg';
        $fallback = [
            'path' => (string) $realPath,
            'file_name' => $originalName,
            'is_temp' => false,
        ];

        if (!$realPath || !is_file($realPath)) {
            return $fallback;
        }

        $ext = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if (in_array($ext, ['svg', 'gif'], true)) {
            return $fallback;
        }

        $rawBytes = @file_get_contents($realPath);
        if ($rawBytes === false) {
            return $fallback;
        }

        $exifOrientation = 1;
        if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            if (is_array($exif)) {
                $exifOrientation = (int) ($exif['Orientation'] ?? 1);
            }
        }

        $compressed = $this->compressRawBytesToWebpTemp(
            $rawBytes,
            $originalName,
            $maxWidth,
            $maxHeight,
            $webpQuality,
            $exifOrientation
        );

        if (!$compressed) {
            return $fallback;
        }

        $originalSize = $file->getSize() ?: strlen($rawBytes);
        if (!$compressed['was_resized'] && $compressed['size'] >= $originalSize) {
            @unlink($compressed['path']);
            return $fallback;
        }

        return [
            'path' => $compressed['path'],
            'file_name' => $compressed['file_name'],
            'is_temp' => true,
        ];
    }

    /**
     * Terapkan rotasi EXIF agar foto tidak miring saat di-reencode.
     */
    protected function applyExifOrientation(\GdImage $img, int $orientation): \GdImage
    {
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $img;
        }

        $rotated = @imagerotate($img, $angle, 0);
        if ($rotated instanceof \GdImage) {
            imagedestroy($img);
            return $rotated;
        }

        return $img;
    }

    protected function storeRaw(
        UploadedFile $file,
        string $diskName,
        string $ext,
        string $directory = 'banners',
        string $prefix = 'banner'
    ): string {
        $fileName = $this->generateFilename($ext, $prefix);
        $path = $file->storeAs($directory, $fileName, $diskName);
        return Storage::disk($diskName)->url($path);
    }

    protected function generateFilename(string $ext, string $prefix = 'banner'): string
    {
        return trim($prefix, '-') . '-' . time() . '-' . uniqid() . '.' . ltrim($ext, '.');
    }
}
