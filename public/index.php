<?php
declare(strict_types=1);

/**
 * Front controller KosSemarang.id REST API v1.
 *
 * Urutan pemeriksaan tiap request (menentukan kode status):
 *   autentikasi (401) -> rute (404/405) -> otorisasi (403) -> Content-Type (415) -> ukuran (413)
 *   -> JSON (400) -> [transaksi: idempotency -> handler: 404/400/409 -> audit -> commit]
 */

define('ROOT', dirname(__DIR__));
foreach (['Config', 'Http', 'Db', 'Auth', 'Audit', 'Validator', 'Idempotency', 'KosController', 'PemesananController', 'AuditController'] as $f) {
    require ROOT . '/src/' . $f . '.php';
}
Config::load(ROOT);

// Jangan pernah menampilkan error/stack trace ke klien; catat ke log server.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
    throw new ErrorException($str, 0, $no, $file, $line);
});
date_default_timezone_set('Asia/Jakarta');

/** Tabel rute: [method, regex, handler, hak akses ('any'|'admin')] */
$routes = [
    ['GET',    '#^/api/v1/kos$#',                  [KosController::class, 'list'],           'any'],
    ['POST',   '#^/api/v1/kos$#',                  [KosController::class, 'create'],         'admin'],
    ['GET',    '#^/api/v1/kos/(?<id>\d+)$#',       [KosController::class, 'show'],           'any'],
    ['PUT',    '#^/api/v1/kos/(?<id>\d+)$#',       [KosController::class, 'replace'],        'admin'],
    ['PATCH',  '#^/api/v1/kos/(?<id>\d+)$#',       [KosController::class, 'patch'],          'admin'],
    ['DELETE', '#^/api/v1/kos/(?<id>\d+)$#',       [KosController::class, 'delete'],         'admin'],
    ['GET',    '#^/api/v1/pemesanan$#',            [PemesananController::class, 'list'],     'any'],
    ['POST',   '#^/api/v1/pemesanan$#',            [PemesananController::class, 'create'],   'admin'],
    ['GET',    '#^/api/v1/pemesanan/(?<id>\d+)$#', [PemesananController::class, 'show'],     'any'],
    ['DELETE', '#^/api/v1/pemesanan/(?<id>\d+)$#', [PemesananController::class, 'delete'],   'admin'],
    ['GET',    '#^/api/v1/audit-log$#',            [AuditController::class, 'list'],         'admin'],
];

function errorResponse(ApiException $e, Ctx $ctx): Response
{
    $err = ['code' => $e->errorCode, 'message' => $e->getMessage(), 'request_id' => $ctx->requestId];
    if ($e->details) {
        $err['details'] = $e->details;
    }
    return new Response($e->status, ['status' => 'error', 'error' => $err], $e->headers);
}

function sendResponse(Response $res, Ctx $ctx): void
{
    http_response_code($res->status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Request-Id: ' . $ctx->requestId);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    foreach ($res->headers as $k => $v) {
        header("$k: $v");
    }
    echo json_encode($res->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
}

/** Catat kegagalan ke audit_log (best effort: jangan sampai menggagalkan respons). */
function auditFailure(Ctx $ctx, int $status, string $code, string $message): void
{
    // Id hasil INSERT yang di-rollback tidak boleh tercatat: pakai id dari URL saja.
    $ctx->resourceId = $ctx->pathResourceId;
    $logIt = $ctx->method !== 'GET' || in_array($status, [401, 403], true) || $status >= 500;
    if (!$logIt) {
        return;
    }
    try {
        Audit::write($ctx, 'FAILED', $status, ['error_code' => $code, 'message' => $message]);
    } catch (Throwable $e) {
        error_log("[{$ctx->requestId}] audit_log gagal ditulis: " . $e->getMessage());
    }
}

$ctx = new Ctx();
$ctx->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$ctx->ip = $_SERVER['REMOTE_ADDR'] ?? '';
$delay = 0;

try {
    $req = Request::fromGlobals();
    $ctx->path = $req->path;
    $ctx->action = match ($req->method) {
        'POST' => 'CREATE', 'PUT', 'PATCH' => 'UPDATE', 'DELETE' => 'DELETE', default => 'READ',
    };
    if (preg_match('#^/api/v1/(kos|pemesanan|audit-log)(?:/(\d+))?$#', $req->path, $m)) {
        $ctx->resource = $m[1];
        $ctx->resourceId = isset($m[2]) ? (int) $m[2] : null;
        $ctx->pathResourceId = $ctx->resourceId;
    }

    // --- Health check (tanpa autentikasi) ---
    if ($req->path === '/api/v1/health' && $req->method === 'GET') {
        try {
            Db::pdo()->query('SELECT 1')->fetchColumn();
            $res = Response::ok(['service' => 'kos-api', 'version' => 'v1', 'database' => 'ok', 'time' => Audit::now()]);
        } catch (Throwable $e) {
            error_log("[{$ctx->requestId}] health: database tidak tersedia: " . $e->getMessage());
            $res = new Response(503, ['status' => 'error', 'error' => [
                'code' => 'SERVICE_UNAVAILABLE', 'message' => 'Database tidak tersedia.', 'request_id' => $ctx->requestId,
            ]]);
        }
        sendResponse($res, $ctx);
        exit;
    }

    // 1) Autentikasi
    Auth::authenticate($req, $ctx);

    // 2) Resolusi rute: 404 (path tidak dikenal) atau 405 (path dikenal, method salah)
    $matched = null;
    $allowed = [];
    foreach ($routes as [$method, $regex, $handler, $access]) {
        if (preg_match($regex, $req->path, $m)) {
            $allowed[] = $method;
            if ($method === $req->method) {
                $matched = [$handler, $access, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }
    }
    if (!$allowed) {
        throw new ApiException(404, 'NOT_FOUND', 'Endpoint tidak ditemukan.');
    }
    if (!$matched) {
        throw new ApiException(405, 'METHOD_NOT_ALLOWED', "Method {$req->method} tidak diizinkan untuk endpoint ini.", [], [
            'Allow' => implode(', ', array_unique($allowed)),
        ]);
    }
    [$handler, $access, $params] = $matched;

    // 3) Otorisasi
    Auth::authorize($ctx, $access);

    // 4) Body: Content-Type, ukuran, JSON valid
    if (in_array($req->method, ['POST', 'PUT', 'PATCH'], true)) {
        $ct = strtolower(trim(explode(';', $req->header('content-type') ?? '')[0]));
        if ($ct !== 'application/json') {
            throw new ApiException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Content-Type harus application/json.', [
                ['field' => 'Content-Type', 'message' => 'Diterima: ' . ($ct === '' ? '(kosong)' : $ct)],
            ]);
        }
        if (strlen($req->rawBody) > 65536) {
            throw new ApiException(413, 'PAYLOAD_TOO_LARGE', 'Ukuran body maksimal 64 KB.');
        }
        try {
            $data = json_decode($req->rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ApiException(400, 'INVALID_JSON', 'Body bukan JSON yang valid.', [
                ['field' => '(body)', 'message' => $e->getMessage()],
            ]);
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new ApiException(400, 'INVALID_JSON', 'Body harus berupa objek JSON ({...}).');
        }
        $req->json = $data;
    }

    // Injeksi gangguan HANYA aktif bila ENABLE_FAULT_INJECTION=1 (untuk pengujian; matikan di produksi).
    $fault = Config::bool('ENABLE_FAULT_INJECTION');
    if ($fault && ctype_digit($req->header('x-simulate-delay') ?? '')) {
        $delay = min(10, (int) $req->header('x-simulate-delay'));
    }
    $simulateError = $fault && $req->header('x-simulate-error') === '1';

    // 5) Eksekusi
    if ($req->method === 'GET') {
        if ($simulateError) {
            throw new RuntimeException('Simulated internal failure (GET)');
        }
        $res = $handler($req, $ctx, $params);
    } else {
        $idemKey = $req->method === 'POST' ? Idempotency::keyFrom($req) : null;
        Db::begin();
        $replay = null;
        if ($idemKey !== null) {
            $found = Idempotency::find($idemKey, $ctx->actor);
            if ($found) {
                if (!hash_equals($found['request_hash'], Idempotency::hash($req))) {
                    throw new ApiException(409, 'IDEMPOTENCY_KEY_REUSED', 'Idempotency-Key sudah dipakai dengan payload berbeda.');
                }
                $replay = new Response($found['status_code'], json_decode($found['response_body'], true), ['Idempotent-Replay' => 'true']);
            }
        }
        if ($replay !== null) {
            Db::rollbackIfNeeded();
            $res = $replay;
        } else {
            $res = $handler($req, $ctx, $params);
            if ($simulateError) {
                // Gagal SETELAH data & audit ditulis -> rollback membuktikan atomisitas.
                throw new RuntimeException('Simulated internal failure (after write, before commit)');
            }
            if ($idemKey !== null) {
                Idempotency::store($idemKey, $ctx->actor, Idempotency::hash($req), $res);
            }
            Db::commit();
        }
    }
} catch (ApiException $e) {
    Db::rollbackIfNeeded();
    $res = errorResponse($e, $ctx);
    auditFailure($ctx, $e->status, $e->errorCode, $e->getMessage());
} catch (Throwable $e) {
    Db::rollbackIfNeeded();
    // Detail teknis HANYA ke log server; klien menerima pesan generik + request_id.
    error_log(sprintf('[%s] INTERNAL ERROR %s: %s @ %s:%d', $ctx->requestId, get_class($e), $e->getMessage(), basename($e->getFile()), $e->getLine()));
    $res = new Response(500, ['status' => 'error', 'error' => [
        'code' => 'INTERNAL_ERROR', 'message' => 'Terjadi kesalahan internal pada server.', 'request_id' => $ctx->requestId,
    ]]);
    auditFailure($ctx, 500, 'INTERNAL_ERROR', 'Kesalahan internal (lihat log server dengan request_id).');
}

// Simulasi respons lambat: terjadi SETELAH commit (data sudah tersimpan, respons "tertunda").
if ($delay > 0) {
    sleep($delay);
}
sendResponse($res, $ctx);
