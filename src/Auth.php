<?php
declare(strict_types=1);

/**
 * Autentikasi API Key (header X-API-Key) + otorisasi berbasis peran.
 *  - admin  : boleh baca & tulis, boleh membaca audit-log
 *  - reader : hanya boleh GET data (bukan audit-log)
 * Key dibaca dari environment/.env, dibandingkan dengan hash_equals (constant-time).
 * Key tidak pernah disimpan ke audit_log; hanya sidik jari (8 hex pertama SHA-256).
 */
final class Auth
{
    public static function authenticate(Request $req, Ctx $ctx): void
    {
        $admin  = Config::get('API_KEY_ADMIN');
        $reader = Config::get('API_KEY_READER');
        if (!$admin || !$reader) {
            // Salah konfigurasi server -> 500 generik (detail hanya di log server)
            throw new RuntimeException('API_KEY_ADMIN / API_KEY_READER belum dikonfigurasi.');
        }

        $given = $req->header('x-api-key');
        if ($given === null || $given === '') {
            throw new ApiException(
                401,
                'UNAUTHENTICATED',
                'API key tidak ada. Sertakan header X-API-Key.',
                [],
                ['WWW-Authenticate' => 'ApiKey realm="kos-api"']
            );
        }

        foreach (['admin' => $admin, 'reader' => $reader] as $role => $key) {
            if (hash_equals($key, $given)) {
                $ctx->role        = $role;
                $ctx->actor       = $role;
                $ctx->fingerprint = substr(hash('sha256', $given), 0, 8);
                return;
            }
        }

        throw new ApiException(
            401,
            'UNAUTHENTICATED',
            'API key tidak valid.',
            [],
            ['WWW-Authenticate' => 'ApiKey realm="kos-api"']
        );
    }

    public static function authorize(Ctx $ctx, string $required): void
    {
        // $required: 'any' (admin/reader) atau 'admin'
        if ($required === 'admin' && $ctx->role !== 'admin') {
            throw new ApiException(
                403,
                'FORBIDDEN',
                'API key valid, tetapi tidak berhak melakukan aksi ini (butuh peran admin).'
            );
        }
    }
}
