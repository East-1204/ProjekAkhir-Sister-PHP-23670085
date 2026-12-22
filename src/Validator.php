<?php
declare(strict_types=1);

/**
 * Validator berlapis: field dikenal -> kelengkapan -> tipe -> format/rentang -> aturan domain.
 * Mengembalikan [data_bersih, daftar_error]. Tidak ada yang ditulis ke DB bila ada error.
 */
final class Validator
{
    public const TIPE = ['putra', 'putri', 'campur'];

    /**
     * @param array<string,mixed> $in
     * @return array{0:array<string,mixed>,1:array<int,array<string,string>>}
     */
    public static function kos(array $in, bool $partial): array
    {
        $allowed  = ['nama', 'alamat', 'kecamatan', 'tipe', 'harga_per_bulan', 'jumlah_kamar_tersedia', 'fasilitas'];
        $required = ['nama', 'alamat', 'kecamatan', 'tipe', 'harga_per_bulan', 'jumlah_kamar_tersedia'];
        $out = [];
        $err = [];

        foreach (array_keys($in) as $k) {
            if (!in_array($k, $allowed, true)) {
                $err[] = ['field' => (string) $k, 'message' => 'Field tidak dikenal.'];
            }
        }
        if ($partial && !$in) {
            $err[] = ['field' => '(body)', 'message' => 'Minimal satu field harus dikirim.'];
        }
        if (!$partial) {
            foreach ($required as $f) {
                if (!array_key_exists($f, $in)) {
                    $err[] = ['field' => $f, 'message' => 'Field wajib diisi.'];
                }
            }
        }

        self::str($in, $out, $err, 'nama', 3, 100);
        self::str($in, $out, $err, 'alamat', 5, 200);
        self::str($in, $out, $err, 'kecamatan', 3, 50);

        if (array_key_exists('tipe', $in)) {
            if (!is_string($in['tipe']) || !in_array($in['tipe'], self::TIPE, true)) {
                $err[] = ['field' => 'tipe', 'message' => 'Harus salah satu dari: putra, putri, campur.'];
            } else {
                $out['tipe'] = $in['tipe'];
            }
        }
        self::int($in, $out, $err, 'harga_per_bulan', 100000, 20000000);
        self::int($in, $out, $err, 'jumlah_kamar_tersedia', 0, 500);

        if (array_key_exists('fasilitas', $in)) {
            $f = $in['fasilitas'];
            $ok = is_array($f) && array_is_list($f) && count($f) <= 15;
            if ($ok) {
                foreach ($f as $item) {
                    if (!is_string($item) || mb_strlen(trim($item)) < 1 || mb_strlen(trim($item)) > 30) {
                        $ok = false;
                        break;
                    }
                }
            }
            if (!$ok) {
                $err[] = ['field' => 'fasilitas', 'message' => 'Harus array berisi maksimal 15 string (1-30 karakter).'];
            } else {
                $out['fasilitas'] = array_map('trim', $f);
            }
        } elseif (!$partial) {
            $out['fasilitas'] = [];
        }

        return [$out, $err];
    }

    /**
     * @param array<string,mixed> $in
     * @return array{0:array<string,mixed>,1:array<int,array<string,string>>}
     */
    public static function pemesanan(array $in): array
    {
        $allowed = ['kos_id', 'nama_pemesan', 'no_hp', 'tanggal_mulai', 'durasi_bulan'];
        $out = [];
        $err = [];
        foreach (array_keys($in) as $k) {
            if (!in_array($k, $allowed, true)) {
                $err[] = ['field' => (string) $k, 'message' => 'Field tidak dikenal.'];
            }
        }
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $in)) {
                $err[] = ['field' => $f, 'message' => 'Field wajib diisi.'];
            }
        }
        self::int($in, $out, $err, 'kos_id', 1, PHP_INT_MAX);
        self::str($in, $out, $err, 'nama_pemesan', 3, 80);
        self::int($in, $out, $err, 'durasi_bulan', 1, 12);

        if (array_key_exists('no_hp', $in)) {
            if (!is_string($in['no_hp']) || !preg_match('/^08[0-9]{8,11}$/', $in['no_hp'])) {
                $err[] = ['field' => 'no_hp', 'message' => 'Format nomor HP Indonesia: diawali 08, total 10-13 digit.'];
            } else {
                $out['no_hp'] = $in['no_hp'];
            }
        }
        if (array_key_exists('tanggal_mulai', $in)) {
            $v = $in['tanggal_mulai'];
            $d = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v, new DateTimeZone('Asia/Jakarta')) : false;
            if (!$d || $d->format('Y-m-d') !== $v) {
                $err[] = ['field' => 'tanggal_mulai', 'message' => 'Format harus YYYY-MM-DD dan tanggal valid.'];
            } else {
                $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
                if ($d < $today) {
                    $err[] = ['field' => 'tanggal_mulai', 'message' => 'Tanggal mulai tidak boleh di masa lalu.'];
                } else {
                    $out['tanggal_mulai'] = $v;
                }
            }
        }
        return [$out, $err];
    }

    /** @param array<string,mixed> $in @param array<string,mixed> $out @param array<int,array<string,string>> $err */
    private static function str(array $in, array &$out, array &$err, string $f, int $min, int $max): void
    {
        if (!array_key_exists($f, $in)) {
            return;
        }
        if (!is_string($in[$f])) {
            $err[] = ['field' => $f, 'message' => 'Harus bertipe string.'];
            return;
        }
        $v = trim($in[$f]);
        $len = mb_strlen($v);
        if ($len < $min || $len > $max) {
            $err[] = ['field' => $f, 'message' => "Panjang harus $min-$max karakter."];
            return;
        }
        $out[$f] = $v;
    }

    /** @param array<string,mixed> $in @param array<string,mixed> $out @param array<int,array<string,string>> $err */
    private static function int(array $in, array &$out, array &$err, string $f, int $min, int $max): void
    {
        if (!array_key_exists($f, $in)) {
            return;
        }
        if (!is_int($in[$f])) {
            $err[] = ['field' => $f, 'message' => 'Harus bertipe integer (angka bulat, bukan string/desimal).'];
            return;
        }
        if ($in[$f] < $min || $in[$f] > $max) {
            $err[] = ['field' => $f, 'message' => $max === PHP_INT_MAX ? "Harus >= $min." : "Harus antara $min dan $max."];
            return;
        }
        $out[$f] = $in[$f];
    }
}
