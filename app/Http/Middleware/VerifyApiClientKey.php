<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyApiClientKey
{
    /**
     * Memverifikasi header X-Client-Key (diisi oleh Nginx reverse proxy / Mobile App)
     * ketika `api_security.require_client_key` diaktifkan.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('api_security.require_client_key', false)) {
            return $next($request);
        }

        if ($request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $headerName = (string) config('api_security.header_name', 'X-Client-Key');
        $provided = trim((string) $request->header($headerName, ''));

        $allowedKeys = config('api_security.client_keys', []);
        if (is_string($allowedKeys)) {
            $allowedKeys = array_values(array_filter(array_map('trim', explode(',', $allowedKeys))));
        }

        if ($provided !== '' && is_array($allowedKeys)) {
            foreach ($allowedKeys as $allowedKey) {
                if (is_string($allowedKey) && $allowedKey !== '' && hash_equals($allowedKey, $provided)) {
                    return $next($request);
                }
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Akses API ditolak.',
        ], 403);
    }
}
