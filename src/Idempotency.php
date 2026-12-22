<?php
declare(strict_types=1);

/**
 * Idempotency-Key (opsional, hanya untuk POST).
 * Respons sukses disimpan dalam transaksi yang sama dengan perubahan data, sehingga
 * retry dengan key yang sama mengembalikan respons semula tanpa efek samping kedua.
 */
final class Idempotency
{
    public static function keyFrom(Request $req): ?string
    {
        $k = $req->header('idempotency-key');
        if ($k === null) {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $k)) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Idempotency-Key harus 8-64 karakter [A-Za-z0-9_-].');
        }
        return $k;
    }

    public static function hash(Request $req): string
    {
        return hash('sha256', $req->method . ' ' . $req->path . "\n" . $req->rawBody);
    }

    /** @return array{request_hash:string,status_code:int,response_body:string}|null */
    public static function find(string $key, string $actor): ?array
    {
        $st = Db::pdo()->prepare('SELECT request_hash, status_code, response_body FROM idempotency_keys WHERE idem_key = ? AND actor = ?');
        $st->execute([$key, $actor]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function store(string $key, string $actor, string $hash, Response $res): void
    {
        $st = Db::pdo()->prepare(
            'INSERT INTO idempotency_keys (idem_key, actor, request_hash, status_code, response_body, created_at)
             VALUES (?,?,?,?,?,?)'
        );
        $st->execute([
            $key, $actor, $hash, $res->status,
            json_encode($res->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            Audit::now(),
        ]);
    }
}
