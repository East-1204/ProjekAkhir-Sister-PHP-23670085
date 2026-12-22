<?php
declare(strict_types=1);

/** Pencatatan audit_log. Sukses ditulis dalam transaksi yang sama dengan perubahan data. */
final class Audit
{
    public static function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d\TH:i:sP');
    }

    /** @param array<string,mixed>|null $summary */
    public static function write(Ctx $ctx, string $result, int $status, ?array $summary): void
    {
        $stmt = Db::pdo()->prepare(
            'INSERT INTO audit_log
             (timestamp, request_id, action, resource, resource_id, actor, key_fingerprint,
              http_method, path, status_code, result, summary, client_ip)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            self::now(),
            $ctx->requestId,
            $ctx->action,
            $ctx->resource,
            $ctx->resourceId,
            $ctx->actor,
            $ctx->fingerprint,
            $ctx->method,
            $ctx->path,
            $status,
            $result,
            $summary === null ? null : json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $ctx->ip,
        ]);
    }
}
