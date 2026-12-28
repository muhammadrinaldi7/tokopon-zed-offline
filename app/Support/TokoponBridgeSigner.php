<?php

namespace App\Support;

class TokoponBridgeSigner
{
    /**
     * Bentuk canonical payload HMAC yang mengikat timestamp, method, path+query, dan raw body
     * agar signature GET tidak bisa dipakai ulang lintas endpoint dalam jendela anti-replay.
     */
    public static function canonicalPayload(
        int|string $timestamp,
        string $method,
        string $pathWithQuery,
        string $rawBody = ''
    ): string {
        $normalizedMethod = strtoupper(trim($method));
        $normalizedPath = trim($pathWithQuery);
        if ($normalizedPath === '') {
            $normalizedPath = '/';
        } elseif (!str_starts_with($normalizedPath, '/')) {
            $normalizedPath = '/' . $normalizedPath;
        }

        return "{$timestamp}.{$normalizedMethod}.{$normalizedPath}.{$rawBody}";
    }

    /**
     * Hitung HMAC-SHA256 hex digest untuk autentikasi antar-server ZEDPOS <-> Tokopon Core.
     */
    public static function sign(
        string $secret,
        int|string $timestamp,
        string $method,
        string $pathWithQuery,
        string $rawBody = ''
    ): string {
        return hash_hmac(
            'sha256',
            self::canonicalPayload($timestamp, $method, $pathWithQuery, $rawBody),
            $secret
        );
    }

    /**
     * Resolusi daftar key aktif [keyId => secret] untuk mendukung rotasi kunci tanpa downtime.
     *
     * @return array<string, string>
     */
    public static function resolveActiveSecrets(): array
    {
        $cfg = (array) config('services.tokopon_bridge', []);
        $secrets = [];

        $primarySecret = trim((string) ($cfg['secret'] ?? ''));
        if ($primarySecret !== '') {
            $primaryKeyId = trim((string) ($cfg['key_id'] ?? 'zedpos-primary'));
            $secrets[$primaryKeyId !== '' ? $primaryKeyId : 'zedpos-primary'] = $primarySecret;
        }

        $secondaryKeyId = trim((string) ($cfg['secondary_key_id'] ?? ''));
        $secondarySecret = trim((string) ($cfg['secondary_secret'] ?? ''));
        if ($secondaryKeyId !== '' && $secondarySecret !== '') {
            $secrets[$secondaryKeyId] = $secondarySecret;
        }

        return $secrets;
    }

    /**
     * Normalisasi IMEI/SN (hapus spasi & huruf besar) untuk hashing & pencocokan konsisten.
     */
    public static function normalizeImei(?string $rawImei): string
    {
        if ($rawImei === null) {
            return '';
        }

        return preg_replace('/\s+/', '', strtoupper(trim($rawImei))) ?? '';
    }

    /**
     * Hash IMEI dengan SHA-256 + pepper untuk anti-duplikat lintas platform tanpa mengekspos IMEI asli.
     */
    public static function hashImei(?string $rawImei): ?string
    {
        $normalized = self::normalizeImei($rawImei);
        if ($normalized === '') {
            return null;
        }

        $pepper = trim((string) config('services.tokopon_bridge.imei_pepper', ''));
        if ($pepper === '') {
            $pepper = trim((string) config('services.tokopon_bridge.secret', ''));
        }
        if ($pepper === '') {
            $pepper = (string) config('app.key', '');
        }

        return hash('sha256', $normalized . '|' . $pepper);
    }

    /**
     * Ambil 4 karakter terakhir IMEI/SN untuk tampilan aman pelanggan/katalog.
     */
    public static function extractImeiLast4(?string $rawImei): ?string
    {
        $normalized = self::normalizeImei($rawImei);
        if ($normalized === '') {
            return null;
        }

        return strlen($normalized) >= 4 ? substr($normalized, -4) : $normalized;
    }
}
