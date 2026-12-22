<?php
declare(strict_types=1);

final class KosController
{
    /** @param array<string,mixed> $r @return array<string,mixed> */
    public static function fmt(array $r): array
    {
        return [
            'id'                    => (int) $r['id'],
            'nama'                  => $r['nama'],
            'alamat'                => $r['alamat'],
            'kecamatan'             => $r['kecamatan'],
            'tipe'                  => $r['tipe'],
            'harga_per_bulan'       => (int) $r['harga_per_bulan'],
            'jumlah_kamar_tersedia' => (int) $r['jumlah_kamar_tersedia'],
            'fasilitas'             => json_decode((string) $r['fasilitas'], true) ?: [],
            'status'                => $r['status'],
            'created_at'            => $r['created_at'],
            'updated_at'            => $r['updated_at'],
        ];
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM kos WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ? self::fmt($row) : null;
    }

    private static function notFound(int $id): ApiException
    {
        return new ApiException(404, 'NOT_FOUND', "Kos dengan id $id tidak ditemukan.");
    }

    /** @param array<string,string> $p */
    public static function list(Request $req, Ctx $ctx, array $p): Response
    {
        $q = $req->query;
        $err = [];
        $where = [];
        $args = [];

        foreach (['page' => 1, 'per_page' => 10] as $k => $def) {
            if (isset($q[$k]) && (!is_string($q[$k]) || !ctype_digit($q[$k]) || (int) $q[$k] < 1)) {
                $err[] = ['field' => $k, 'message' => 'Harus bilangan bulat >= 1.'];
            }
        }
        $page = (int) ($q['page'] ?? 1);
        $per  = (int) ($q['per_page'] ?? 10);
        if ($per > 100) {
            $err[] = ['field' => 'per_page', 'message' => 'Maksimal 100.'];
        }
        if (isset($q['tipe'])) {
            if (!is_string($q['tipe']) || !in_array($q['tipe'], Validator::TIPE, true)) {
                $err[] = ['field' => 'tipe', 'message' => 'Harus salah satu dari: putra, putri, campur.'];
            } else {
                $where[] = 'tipe = ?';
                $args[] = $q['tipe'];
            }
        }
        if (isset($q['status'])) {
            if (!is_string($q['status']) || !in_array($q['status'], ['tersedia', 'penuh'], true)) {
                $err[] = ['field' => 'status', 'message' => 'Harus tersedia atau penuh.'];
            } else {
                $where[] = 'status = ?';
                $args[] = $q['status'];
            }
        }
        if (isset($q['harga_max'])) {
            if (!is_string($q['harga_max']) || !ctype_digit($q['harga_max'])) {
                $err[] = ['field' => 'harga_max', 'message' => 'Harus bilangan bulat.'];
            } else {
                $where[] = 'harga_per_bulan <= ?';
                $args[] = (int) $q['harga_max'];
            }
        }
        foreach (['kecamatan' => 'kecamatan = ? COLLATE NOCASE', 'q' => 'nama LIKE ?'] as $k => $sql) {
            if (isset($q[$k])) {
                if (!is_string($q[$k]) || $q[$k] === '' || mb_strlen($q[$k]) > 100) {
                    $err[] = ['field' => $k, 'message' => 'Harus string 1-100 karakter.'];
                } else {
                    $where[] = $sql;
                    $args[] = $k === 'q' ? '%' . $q[$k] . '%' : $q[$k];
                }
            }
        }
        if ($err) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Parameter query tidak valid.', $err);
        }

        $db = Db::pdo();
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $cnt = $db->prepare('SELECT COUNT(*) FROM kos' . $cond);
        $cnt->execute($args);
        $total = (int) $cnt->fetchColumn();

        $st = $db->prepare('SELECT * FROM kos' . $cond . ' ORDER BY id LIMIT ? OFFSET ?');
        $st->execute([...$args, $per, ($page - 1) * $per]);
        $rows = array_map([self::class, 'fmt'], $st->fetchAll());

        return Response::ok($rows, ['page' => $page, 'per_page' => $per, 'total' => $total]);
    }

    /** @param array<string,string> $p */
    public static function show(Request $req, Ctx $ctx, array $p): Response
    {
        $row = self::find((int) $p['id']);
        if (!$row) {
            throw self::notFound((int) $p['id']);
        }
        return Response::ok($row);
    }

    /** @param array<string,string> $p */
    public static function create(Request $req, Ctx $ctx, array $p): Response
    {
        [$c, $err] = Validator::kos($req->json, false);
        if ($err) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Data tidak valid.', $err);
        }
        $db = Db::pdo();
        self::assertUnique($c['nama'], $c['alamat'], null);

        $now = Audit::now();
        $status = $c['jumlah_kamar_tersedia'] > 0 ? 'tersedia' : 'penuh';
        $db->prepare(
            'INSERT INTO kos (nama, alamat, kecamatan, tipe, harga_per_bulan, jumlah_kamar_tersedia, fasilitas, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $c['nama'], $c['alamat'], $c['kecamatan'], $c['tipe'], $c['harga_per_bulan'],
            $c['jumlah_kamar_tersedia'], json_encode($c['fasilitas'], JSON_UNESCAPED_UNICODE), $status, $now, $now,
        ]);
        $id = (int) $db->lastInsertId();
        $row = self::find($id);

        $ctx->resourceId = $id;
        Audit::write($ctx, 'SUCCESS', 201, ['after' => $row]);
        return Response::ok($row, [], 201, ['Location' => "/api/v1/kos/$id"]);
    }

    /** @param array<string,string> $p */
    public static function replace(Request $req, Ctx $ctx, array $p): Response
    {
        return self::apply((int) $p['id'], $req, $ctx, false);
    }

    /** @param array<string,string> $p */
    public static function patch(Request $req, Ctx $ctx, array $p): Response
    {
        return self::apply((int) $p['id'], $req, $ctx, true);
    }

    private static function apply(int $id, Request $req, Ctx $ctx, bool $partial): Response
    {
        $before = self::find($id);
        if (!$before) {
            throw self::notFound($id);
        }
        [$c, $err] = Validator::kos($req->json, $partial);
        if ($err) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Data tidak valid.', $err);
        }
        $new = array_merge($before, $c);
        self::assertUnique($new['nama'], $new['alamat'], $id);

        $new['status'] = $new['jumlah_kamar_tersedia'] > 0 ? 'tersedia' : 'penuh';
        $now = Audit::now();
        Db::pdo()->prepare(
            'UPDATE kos SET nama=?, alamat=?, kecamatan=?, tipe=?, harga_per_bulan=?, jumlah_kamar_tersedia=?,
                            fasilitas=?, status=?, updated_at=? WHERE id=?'
        )->execute([
            $new['nama'], $new['alamat'], $new['kecamatan'], $new['tipe'], $new['harga_per_bulan'],
            $new['jumlah_kamar_tersedia'], json_encode($new['fasilitas'], JSON_UNESCAPED_UNICODE), $new['status'], $now, $id,
        ]);
        $after = self::find($id);

        $changes = [];
        foreach ($after as $k => $v) {
            if ($k !== 'updated_at' && $before[$k] !== $v) {
                $changes[$k] = ['from' => $before[$k], 'to' => $v];
            }
        }
        $ctx->resourceId = $id;
        Audit::write($ctx, 'SUCCESS', 200, ['changes' => $changes]);
        return Response::ok($after);
    }

    /** @param array<string,string> $p */
    public static function delete(Request $req, Ctx $ctx, array $p): Response
    {
        $id = (int) $p['id'];
        $row = self::find($id);
        if (!$row) {
            throw self::notFound($id);
        }
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM pemesanan WHERE kos_id = ?');
        $st->execute([$id]);
        if ((int) $st->fetchColumn() > 0) {
            throw new ApiException(409, 'CONFLICT', 'Kos masih memiliki pemesanan; hapus/batalkan pemesanan terlebih dahulu.');
        }
        Db::pdo()->prepare('DELETE FROM kos WHERE id = ?')->execute([$id]);

        $ctx->resourceId = $id;
        Audit::write($ctx, 'SUCCESS', 200, ['before' => $row]);
        return Response::ok(['id' => $id, 'deleted' => true]);
    }

    private static function assertUnique(string $nama, string $alamat, ?int $exceptId): void
    {
        $st = Db::pdo()->prepare('SELECT id FROM kos WHERE nama = ? AND alamat = ? AND id <> ?');
        $st->execute([$nama, $alamat, $exceptId ?? 0]);
        if ($st->fetch()) {
            throw new ApiException(409, 'CONFLICT', 'Kos dengan nama dan alamat yang sama sudah ada.');
        }
    }
}
