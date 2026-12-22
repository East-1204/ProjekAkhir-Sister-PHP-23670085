<?php
declare(strict_types=1);

/** Pembacaan audit_log (hanya peran admin). */
final class AuditController
{
    /** @param array<string,string> $p */
    public static function list(Request $req, Ctx $ctx, array $p): Response
    {
        $q = $req->query;
        $err = [];
        $where = [];
        $args = [];

        $limit = 20;
        if (isset($q['limit'])) {
            if (!is_string($q['limit']) || !ctype_digit($q['limit']) || (int) $q['limit'] < 1 || (int) $q['limit'] > 200) {
                $err[] = ['field' => 'limit', 'message' => 'Harus bilangan bulat 1-200.'];
            } else {
                $limit = (int) $q['limit'];
            }
        }
        $filters = [
            'action'   => ['CREATE', 'UPDATE', 'DELETE', 'READ'],
            'result'   => ['SUCCESS', 'FAILED'],
            'resource' => ['kos', 'pemesanan', 'audit-log'],
        ];
        foreach ($filters as $k => $allowed) {
            if (isset($q[$k])) {
                if (!is_string($q[$k]) || !in_array($q[$k], $allowed, true)) {
                    $err[] = ['field' => $k, 'message' => 'Harus salah satu dari: ' . implode(', ', $allowed) . '.'];
                } else {
                    $where[] = "$k = ?";
                    $args[] = $q[$k];
                }
            }
        }
        if ($err) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Parameter query tidak valid.', $err);
        }

        $sql = 'SELECT * FROM audit_log' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT ?';
        $st = Db::pdo()->prepare($sql);
        $st->execute([...$args, $limit]);
        $rows = array_map(static function (array $r): array {
            $r['id'] = (int) $r['id'];
            $r['resource_id'] = $r['resource_id'] === null ? null : (int) $r['resource_id'];
            $r['status_code'] = (int) $r['status_code'];
            $r['summary'] = $r['summary'] === null ? null : json_decode($r['summary'], true);
            return $r;
        }, $st->fetchAll());

        return Response::ok($rows, ['count' => count($rows), 'limit' => $limit]);
    }
}
