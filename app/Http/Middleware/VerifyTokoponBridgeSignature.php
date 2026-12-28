<?php

namespace App\Http\Middleware;

use App\Support\TokoponBridgeSigner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTokoponBridgeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('services.tokopon_bridge.enabled', true)) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_DISABLED',
                'message' => 'Tokopon Bridge sedang dinonaktifkan.',
            ], 503);
        }

        $secrets = TokoponBridgeSigner::resolveActiveSecrets();
        if (empty($secrets)) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_UNCONFIGURED',
                'message' => 'TOKOPON_BRIDGE_SECRET belum dikonfigurasi.',
            ], 503);
        }

        $timestamp = trim((string) $request->header('X-Tokopon-Timestamp', ''));
        $tolerance = max(30, (int) config('services.tokopon_bridge.timestamp_tolerance_seconds', 300));
        if ($timestamp === '' || preg_match('/^\d+$/', $timestamp) !== 1 || abs(time() - (int) $timestamp) > $tolerance) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_TIMESTAMP_EXPIRED',
                'message' => 'Header X-Tokopon-Timestamp tidak valid atau sudah melewati batas waktu.',
            ], 401);
        }

        $keyId = trim((string) $request->header('X-Tokopon-Key-Id', ''));
        if ($keyId !== '') {
            if (!isset($secrets[$keyId])) {
                return response()->json([
                    'success' => false,
                    'code' => 'BRIDGE_UNKNOWN_KEY_ID',
                    'message' => 'X-Tokopon-Key-Id tidak dikenali.',
                ], 401);
            }
            $candidateSecrets = [$secrets[$keyId]];
        } else {
            $candidateSecrets = array_values($secrets);
        }

        $providedSig = strtolower(trim((string) $request->header('X-Tokopon-Signature', '')));
        if (str_starts_with($providedSig, 'sha256=')) {
            $providedSig = substr($providedSig, 7);
        }
        if ($providedSig === '') {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_SIGNATURE_MISSING',
                'message' => 'Header X-Tokopon-Signature wajib disertakan.',
            ], 401);
        }

        $pathWithQuery = $request->getRequestUri();
        if (!is_string($pathWithQuery) || $pathWithQuery === '') {
            $pathWithQuery = '/' . ltrim($request->path(), '/');
        }
        $rawBody = (string) $request->getContent();

        $matched = false;
        foreach ($candidateSecrets as $secret) {
            $expected = TokoponBridgeSigner::sign(
                $secret,
                $timestamp,
                $request->method(),
                $pathWithQuery,
                $rawBody
            );
            if (hash_equals($expected, $providedSig)) {
                $matched = true;
                break;
            }
        }

        if (!$matched) {
            return response()->json([
                'success' => false,
                'code' => 'BRIDGE_INVALID_SIGNATURE',
                'message' => 'Tanda tangan HMAC X-Tokopon-Signature tidak valid.',
            ], 401);
        }

        if (in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $idemKey = trim((string) ($request->header('X-Tokopon-Idempotency-Key') ?: $request->input('idempotency_key', '')));
            if ($idemKey === '' || strlen($idemKey) > 120) {
                return response()->json([
                    'success' => false,
                    'code' => 'BRIDGE_IDEMPOTENCY_REQUIRED',
                    'message' => 'Header X-Tokopon-Idempotency-Key atau field idempotency_key (maks 120 karakter) wajib disertakan.',
                ], 422);
            }
            $request->attributes->set('tokopon_idempotency_key', $idemKey);
        }

        return $next($request);
    }
}
