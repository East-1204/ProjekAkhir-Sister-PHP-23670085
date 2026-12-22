<?php
declare(strict_types=1);

/**
 * Pemesanan kamar kos. POST mengurangi jumlah_kamar_tersedia (efek samping) sehingga
 * operasi ini NON-IDEMPOTENT: dipakai untuk mendemonstrasikan risiko retry & Idempotency-Key.
 */
final class PemesananController
{
    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function fmt(array $r): array
    {
        return [
            'id'            => (int) $r['id'],
            'kos_id'        => (int) $r['kos_id'],
            'nama_pemesan'  => $r['nama_pemesan'],
            'no_hp'         => $r['no_hp'],
            'tanggal_mulai' => $r['tanggal_mulai'],
            'durasi_bulan'  => (int) $r['durasi_bulan'],
            'total_harga'   => (int) $r['total_harga'],
            'status'        => $r['status'],
            'created_at'    => $r['created_at'],
        ];
    }

    /** @return array<string,mixed>|null */
    private static function find(int $id): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM pemesanan WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ? self::fmt($row) : null;
    }

    /** @param array<string,string> $p */
    public static function list(Request $req, Ctx $ctx, array $p): Response
    {
        $q = $req->query;
        $where = '';
        $args = [];
        if (isset($q['kos_id'])) {
            if (!is_string($q['kos_id']) || !ctype_digit($q['kos_id'])) {
                throw new ApiException(400, 'VALIDATION_ERROR', 'Parameter query tidak valid.', [
                    ['field' => 'kos_id', 'message' => 'Harus bilangan bulat.'],
                ]);
            }
            $where = ' WHERE kos_id = ?';
            $args[] = (int) $q['kos_id'];
        }
        $st = Db::pdo()->prepare('SELECT * FROM pemesanan' . $where . ' ORDER BY id');
        $st->execute($args);
        $rows = array_map([self::class, 'fmt'], $st->fetchAll());
        return Response::ok($rows, ['total' => count($rows)]);
    }

    /** @param array<string,string> $p */
    public static function show(Request $req, Ctx $ctx, array $p): Response
    {
        $row = self::find((int) $p['id']);
        if (!$row) {
            throw new ApiException(404, 'NOT_FOUND', "Pemesanan dengan id {$p['id']} tidak ditemukan.");
        }
        return Response::ok($row);
    }

    /** @param array<string,string> $p */
    public static function create(Request $req, Ctx $ctx, array $p): Response
    {
        [$c, $err] = Validator::pemesanan($req->json);
        if ($err) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Data tidak valid.', $err);
        }
        $kos = KosController::find($c['kos_id']);
        if (!$kos) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Data tidak valid.', [
                ['field' => 'kos_id', 'message' => 'Tidak merujuk ke kos yang ada.'],
            ]);
        }
        if ($kos['jumlah_kamar_tersedia'] < 1) {
            throw new ApiException(409, 'ROOM_UNAVAILABLE', 'Kamar pada kos ini sudah penuh.');
        }

        $db = Db::pdo();
        $now = Audit::now();
        $total = $kos['harga_per_bulan'] * $c['durasi_bulan'];
        $db->prepare(
            'INSERT INTO pemesanan (kos_id, nama_pemesan, no_hp, tanggal_mulai, durasi_bulan, total_harga, status, created_at)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([$c['kos_id'], $c['nama_pemesan'], $c['no_hp'], $c['tanggal_mulai'], $c['durasi_bulan'], $total, 'aktif', $now]);
        $id = (int) $db->lastInsertId();

        $sisa = $kos['jumlah_kamar_tersedia'] - 1;
        $db->prepare('UPDATE kos SET jumlah_kamar_tersedia = ?, status = ?, updated_at = ? WHERE id = ?')
           ->execute([$sisa, $sisa > 0 ? 'tersedia' : 'penuh', $now, $c['kos_id']]);

        $row = self::find($id);
        $ctx->resourceId = $id;
        Audit::write($ctx, 'SUCCESS', 201, [
            'after'        => $row,
            'efek_samping' => ['kos_id' => $c['kos_id'], 'jumlah_kamar_tersedia' => ['from' => $kos['jumlah_kamar_tersedia'], 'to' => $sisa]],
        ]);
        $row['kamar_tersisa'] = $sisa;
        return Response::ok($row, [], 201, ['Location' => "/api/v1/pemesanan/$id"]);
    }

    /** @param array<string,string> $p */
    public static function delete(Request $req, Ctx $ctx, array $p): Response
    {
        $id = (int) $p['id'];
        $row = self::find($id);
        if (!$row) {
            throw new ApiException(404, 'NOT_FOUND', "Pemesanan dengan id $id tidak ditemukan.");
        }
        $db = Db::pdo();
        $kos = KosController::find($row['kos_id']);
        $db->prepare('DELETE FROM pemesanan WHERE id = ?')->execute([$id]);
        $sisa = $kos['jumlah_kamar_tersedia'] + 1;
        $db->prepare('UPDATE kos SET jumlah_kamar_tersedia = ?, status = ?, updated_at = ? WHERE id = ?')
           ->execute([$sisa, 'tersedia', Audit::now(), $row['kos_id']]);

        $ctx->resourceId = $id;
        Audit::write($ctx, 'SUCCESS', 200, [
            'before'       => $row,
            'efek_samping' => ['kos_id' => $row['kos_id'], 'jumlah_kamar_tersedia' => ['from' => $kos['jumlah_kamar_tersedia'], 'to' => $sisa]],
        ]);
        return Response::ok(['id' => $id, 'deleted' => true, 'kamar_dikembalikan' => true]);
    }
}
