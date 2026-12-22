<?php
declare(strict_types=1);

/**
 * Klien uji PHP cURL (proses & lingkungan terpisah dari server API).
 *
 * Pemakaian:
 *   php clients/client_php.php --mode=functional                       (skenario S01-S25)
 *   php clients/client_php.php --mode=failure                          (simulasi gangguan F01-F13)
 *   php clients/client_php.php --mode=dberror --base=http://127.0.0.1:8002   (error database D01-D04)
 *
 * Opsi:  --base=URL (default http://127.0.0.1:8000)   --dead=URL (default http://127.0.0.1:8999)
 * API key dibaca dari environment API_KEY_ADMIN / API_KEY_READER (default: kunci demo di .env.example).
 */

$opt   = getopt('', ['mode::', 'base::', 'dead::']);
$mode  = $opt['mode'] ?? 'functional';
$base  = rtrim($opt['base'] ?? 'http://127.0.0.1:8000', '/');
$dead  = rtrim($opt['dead'] ?? 'http://127.0.0.1:8999', '/');
$ADMIN  = getenv('API_KEY_ADMIN') ?: 'demo-admin-key-2026';
$READER = getenv('API_KEY_READER') ?: 'demo-reader-key-2026';
$API = '/api/v1';

$stat = ['pass' => 0, 'fail' => 0];
$JSON = ['Content-Type: application/json'];

function mask(string $h): string
{
    return preg_replace_callback('/^(X-API-Key:\s*)(.{4})(.*)$/i', fn($m) => $m[1] . $m[2] . str_repeat('*', 6), $h);
}

/**
 * @param array<int,string> $headers
 * @return array{status:?int,json:mixed,raw:string,headers:array<string,string>,errno:int,error:string,ms:int}
 */
function call(string $id, string $title, string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 10, ?int $expect = null, ?int $expectErrno = null): array
{
    global $stat;
    echo str_repeat('=', 78), "\n";
    echo "[$id] $title\n";
    echo '>>> REQUEST', "\n", "$method $url\n";
    foreach ($headers as $h) {
        echo mask($h), "\n";
    }
    echo 'Timeout klien: ', $timeout, " detik\n";
    if ($body !== null) {
        $dec = json_decode($body, true);
        echo "Body:\n", ($dec !== null ? json_encode($dec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $body), "\n";
    }

    $resHeaders = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min($timeout, 3),
        CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$resHeaders): int {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $resHeaders[strtolower(trim($k))] = trim($v);
            }
            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $t0 = microtime(true);
    $raw = curl_exec($ch);
    $ms = (int) round((microtime(true) - $t0) * 1000);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = $errno === 0 ? (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) : null;

    echo '<<< RESPONSE', "\n";
    $ok = false;
    if ($errno !== 0) {
        echo "KLIEN GAGAL: cURL error $errno - $error  ($ms ms)\n";
        echo "Tidak ada kode status HTTP yang diterima klien.\n";
        $ok = $expectErrno !== null && $errno === $expectErrno;
        $json = null;
        $raw = '';
    } else {
        echo "HTTP $status  ($ms ms)\n";
        foreach (['content-type', 'x-request-id', 'location', 'allow', 'www-authenticate', 'idempotent-replay'] as $h) {
            if (isset($resHeaders[$h])) {
                echo ucwords($h, '-'), ': ', $resHeaders[$h], "\n";
            }
        }
        echo 'Set-Cookie: ', $resHeaders['set-cookie'] ?? '(tidak ada -> stateless)', "\n";
        $json = json_decode((string) $raw, true);
        echo $json !== null ? json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $raw, "\n";
        $ok = $expect !== null && $status === $expect;
    }
    if ($expect !== null || $expectErrno !== null) {
        $exp = $expect !== null ? "HTTP $expect" : "cURL errno $expectErrno";
        echo 'HASIL: ', $ok ? 'PASS' : 'FAIL', " (diharapkan $exp)\n";
        $ok ? $stat['pass']++ : $stat['fail']++;
    }
    return ['status' => $status, 'json' => $json, 'raw' => (string) $raw, 'headers' => $resHeaders, 'errno' => $errno, 'error' => $error, 'ms' => $ms];
}

function check(string $label, bool $cond, string $detail = ''): void
{
    global $stat;
    echo "CEK: $label => ", $cond ? 'PASS' : 'FAIL', $detail !== '' ? "  ($detail)" : '', "\n";
    $cond ? $stat['pass']++ : $stat['fail']++;
}

function summary(): void
{
    global $stat;
    echo str_repeat('=', 78), "\n";
    echo "RINGKASAN: PASS={$stat['pass']}  FAIL={$stat['fail']}\n";
    exit($stat['fail'] === 0 ? 0 : 1);
}

function noLeak(string $raw): void
{
    $bad = ['SQLSTATE', 'Stack trace', '.php', 'PDOException', '/home/', 'vendor/'];
    $found = array_filter($bad, fn($b) => stripos($raw, $b) !== false);
    check('Respons tidak membocorkan stack trace / detail SQL / path internal', !$found, $found ? implode(',', $found) : 'bersih');
}

$H_ADMIN  = array_merge(["X-API-Key: $ADMIN"], $JSON);
$H_READER = ["X-API-Key: $READER"];
$suffix   = date('His');

// =====================================================================================
if ($mode === 'functional') {
    echo "KLIEN PHP cURL - MODE FUNGSIONAL - target $base\n";
    $kosBaru = [
        'nama' => "Kos Uji Klien $suffix", 'alamat' => 'Jl. Pemuda No. 99', 'kecamatan' => 'Semarang Tengah',
        'tipe' => 'campur', 'harga_per_bulan' => 1200000, 'jumlah_kamar_tersedia' => 4,
        'fasilitas' => ['WiFi', 'AC'],
    ];

    call('S01', 'Health check (tanpa API key)', 'GET', "$base$API/health", [], null, 10, 200);
    call('S02', 'Daftar kos (peran reader)', 'GET', "$base$API/kos?per_page=3", $H_READER, null, 10, 200);
    call('S03', 'Filter kecamatan & tipe', 'GET', "$base$API/kos?kecamatan=Tembalang&tipe=putri", $H_READER, null, 10, 200);
    call('S04', 'Detail kos id=1', 'GET', "$base$API/kos/1", $H_READER, null, 10, 200);

    $r = call('S05', 'CREATE kos baru (admin)', 'POST', "$base$API/kos", $H_ADMIN, json_encode($kosBaru), 10, 201);
    $id = (int) ($r['json']['data']['id'] ?? 0);
    call('S06', "Baca kos baru id=$id (bukti data tersimpan)", 'GET', "$base$API/kos/$id", $H_READER, null, 10, 200);

    $put = $kosBaru;
    $put['harga_per_bulan'] = 1350000;
    $put['jumlah_kamar_tersedia'] = 3;
    call('S07', 'UPDATE penuh (PUT)', 'PUT', "$base$API/kos/$id", $H_ADMIN, json_encode($put), 10, 200);
    call('S08', 'UPDATE sebagian (PATCH)', 'PATCH', "$base$API/kos/$id", $H_ADMIN, json_encode(['fasilitas' => ['WiFi', 'AC', 'Laundry']]), 10, 200);

    call('S09', 'POST tanpa X-API-Key -> 401', 'POST', "$base$API/kos", $JSON, json_encode($kosBaru), 10, 401);
    call('S10', 'POST dengan API key salah -> 401', 'POST', "$base$API/kos", array_merge(['X-API-Key: kunci-salah-123'], $JSON), json_encode($kosBaru), 10, 401);
    call('S11', 'POST dengan key reader -> 403 (terautentikasi, tidak berhak)', 'POST', "$base$API/kos", array_merge($H_READER, $JSON), json_encode($kosBaru), 10, 403);
    call('S12', 'GET kos id=9999 -> 404', 'GET', "$base$API/kos/9999", $H_READER, null, 10, 404);
    call('S13', 'DELETE pada koleksi /kos -> 405', 'DELETE', "$base$API/kos", $H_ADMIN, null, 10, 405);
    call('S14', 'POST dengan Content-Type text/plain -> 415', 'POST', "$base$API/kos", ["X-API-Key: $ADMIN", 'Content-Type: text/plain'], json_encode($kosBaru), 10, 415);
    call('S15', 'POST JSON rusak (sintaks) -> 400', 'POST', "$base$API/kos", $H_ADMIN, '{"nama": "Kos Rusak", "alamat": ', 10, 400);
    call('S16', 'POST field wajib kurang & tipe salah -> 400', 'POST', "$base$API/kos", $H_ADMIN,
        json_encode(['nama' => 'Kos Tanpa Alamat', 'kecamatan' => 'Tembalang', 'tipe' => 'putri', 'harga_per_bulan' => '850000', 'jumlah_kamar_tersedia' => 2]), 10, 400);
    call('S17', 'POST aturan domain dilanggar (harga negatif, tipe tak dikenal) -> 400', 'POST', "$base$API/kos", $H_ADMIN,
        json_encode(['nama' => 'Kos Salah Aturan', 'alamat' => 'Jl. Contoh No. 1', 'kecamatan' => 'Tembalang', 'tipe' => 'campuran', 'harga_per_bulan' => -500, 'jumlah_kamar_tersedia' => 2]), 10, 400);
    call('S18', 'POST duplikat (nama+alamat sama) -> 409', 'POST', "$base$API/kos", $H_ADMIN, json_encode($kosBaru), 10, 409);

    $pesan = ['kos_id' => $id, 'nama_pemesan' => 'Andi Pratama', 'no_hp' => '081234567890', 'tanggal_mulai' => date('Y-m-d', strtotime('+7 days')), 'durasi_bulan' => 3];
    $r = call('S19', 'CREATE pemesanan (kamar kos berkurang 1)', 'POST', "$base$API/pemesanan", $H_ADMIN, json_encode($pesan), 10, 201);
    $pid = (int) ($r['json']['data']['id'] ?? 0);
    call('S20', 'DELETE kos yang masih punya pemesanan -> 409', 'DELETE', "$base$API/kos/$id", $H_ADMIN, null, 10, 409);
    call('S21', 'DELETE pemesanan (kamar dikembalikan)', 'DELETE', "$base$API/pemesanan/$pid", $H_ADMIN, null, 10, 200);
    call('S22', 'DELETE kos', 'DELETE', "$base$API/kos/$id", $H_ADMIN, null, 10, 200);
    call('S23', 'GET kos yang sudah dihapus -> 404', 'GET', "$base$API/kos/$id", $H_READER, null, 10, 404);
    call('S24', 'Baca audit_log (admin)', 'GET', "$base$API/audit-log?limit=8", $H_ADMIN, null, 10, 200);
    call('S25', 'Baca audit_log dengan key reader -> 403', 'GET', "$base$API/audit-log", $H_READER, null, 10, 403);
    summary();
}

// =====================================================================================
if ($mode === 'failure') {
    echo "KLIEN PHP cURL - MODE SIMULASI GANGGUAN - target $base\n";

    call('F01', 'Layanan/port tujuan mati (tidak ada server di port 8999)', 'GET', "$dead$API/health", [], null, 3, null, 7);

    call('F02', 'Respons lambat 5 dtk, timeout klien 2 dtk (GET)', 'GET', "$base$API/kos/1",
        ["X-API-Key: $READER", 'X-Simulate-Delay: 5'], null, 2, null, 28);

    $r = call('F03', 'Baca jumlah kamar awal kos id=1', 'GET', "$base$API/kos/1", $H_READER, null, 10, 200);
    $awal = (int) $r['json']['data']['jumlah_kamar_tersedia'];
    $tgl = date('Y-m-d', strtotime('+10 days'));
    $budi = ['kos_id' => 1, 'nama_pemesan' => 'Budi Retry Naif', 'no_hp' => '081200000001', 'tanggal_mulai' => $tgl, 'durasi_bulan' => 2];

    call('F04', 'POST pemesanan, server menyimpan lalu respons tertunda 5 dtk, klien timeout 2 dtk', 'POST', "$base$API/pemesanan",
        array_merge($H_ADMIN, ['X-Simulate-Delay: 5']), json_encode($budi), 2, null, 28);
    $r = call('F05', 'Cek: apakah data tersimpan walau klien timeout?', 'GET', "$base$API/kos/1", $H_READER, null, 10, 200);
    check("Kamar berkurang 1 (awal=$awal, sekarang={$r['json']['data']['jumlah_kamar_tersedia']}) -> server MENYIMPAN meski klien timeout",
        $r['json']['data']['jumlah_kamar_tersedia'] === $awal - 1);

    call('F06', 'RETRY OTOMATIS NAIF: kirim ulang POST yang sama tanpa Idempotency-Key', 'POST', "$base$API/pemesanan", $H_ADMIN, json_encode($budi), 10, 201);
    $r = call('F07', 'Cek duplikasi pemesanan atas nama Budi', 'GET', "$base$API/pemesanan?kos_id=1", $H_READER, null, 10, 200);
    $budiRows = array_values(array_filter($r['json']['data'], fn($x) => $x['nama_pemesan'] === 'Budi Retry Naif'));
    check('TERJADI DUPLIKASI: ' . count($budiRows) . ' pemesanan untuk 1 niat pemesanan', count($budiRows) === 2);
    $r2 = call('F07b', 'Cek kamar kos id=1 setelah retry', 'GET', "$base$API/kos/1", $H_READER, null, 10, 200);
    check("Kamar berkurang 2 (efek samping ganda): $awal -> {$r2['json']['data']['jumlah_kamar_tersedia']}", $r2['json']['data']['jumlah_kamar_tersedia'] === $awal - 2);
    foreach ($budiRows as $row) {
        call('F07c', "Bersihkan: hapus pemesanan id={$row['id']}", 'DELETE', "$base$API/pemesanan/{$row['id']}", $H_ADMIN, null, 10, 200);
    }

    $key = 'idem-' . bin2hex(random_bytes(6));
    $sari = ['kos_id' => 1, 'nama_pemesan' => 'Sari Idempotent', 'no_hp' => '081200000002', 'tanggal_mulai' => $tgl, 'durasi_bulan' => 1];
    $hKey = array_merge($H_ADMIN, ["Idempotency-Key: $key"]);
    call('F08', "POST dengan Idempotency-Key=$key, respons tertunda, klien timeout", 'POST', "$base$API/pemesanan",
        array_merge($hKey, ['X-Simulate-Delay: 5']), json_encode($sari), 2, null, 28);
    $r = call('F09', 'RETRY AMAN: kirim ulang dengan Idempotency-Key yang sama', 'POST', "$base$API/pemesanan", $hKey, json_encode($sari), 10, 201);
    check('Header Idempotent-Replay: true (respons diputar ulang, tidak membuat data baru)', ($r['headers']['idempotent-replay'] ?? '') === 'true');
    $r = call('F10', 'Cek pemesanan atas nama Sari', 'GET', "$base$API/pemesanan?kos_id=1", $H_READER, null, 10, 200);
    $sariRows = array_values(array_filter($r['json']['data'], fn($x) => $x['nama_pemesan'] === 'Sari Idempotent'));
    check('Hanya 1 pemesanan tercatat (tidak duplikat): ' . count($sariRows), count($sariRows) === 1);
    $r2 = call('F10b', 'Cek kamar kos id=1', 'GET', "$base$API/kos/1", $H_READER, null, 10, 200);
    check("Kamar hanya berkurang 1: $awal -> {$r2['json']['data']['jumlah_kamar_tersedia']}", $r2['json']['data']['jumlah_kamar_tersedia'] === $awal - 1);
    $sari2 = $sari;
    $sari2['durasi_bulan'] = 6;
    call('F11', 'Idempotency-Key sama tetapi payload berbeda -> 409', 'POST', "$base$API/pemesanan", $hKey, json_encode($sari2), 10, 409);
    foreach ($sariRows as $row) {
        call('F11b', "Bersihkan: hapus pemesanan id={$row['id']}", 'DELETE', "$base$API/pemesanan/{$row['id']}", $H_ADMIN, null, 10, 200);
    }

    $q = "SimulasiRollback$suffix";
    call('F12', 'Kegagalan internal SETELAH data ditulis, SEBELUM commit -> 500 + rollback', 'POST', "$base$API/kos",
        array_merge($H_ADMIN, ['X-Simulate-Error: 1']),
        json_encode(['nama' => $q, 'alamat' => 'Jl. Rollback No. 1', 'kecamatan' => 'Tembalang', 'tipe' => 'putri', 'harga_per_bulan' => 900000, 'jumlah_kamar_tersedia' => 1]), 10, 500);
    $r = call('F13', 'Cek atomisitas: data tidak boleh ada setengah jalan', 'GET', "$base$API/kos?q=$q", $H_READER, null, 10, 200);
    check('Tidak ada data "setengah jadi" (total=0)', ($r['json']['meta']['total'] ?? -1) === 0);
    summary();
}

// =====================================================================================
if ($mode === 'dberror') {
    echo "KLIEN PHP cURL - MODE ERROR DATABASE - target $base (server dijalankan dengan DB_PATH tidak valid)\n";
    $r = call('D01', 'Health check saat database tidak tersedia -> 503', 'GET', "$base$API/health", [], null, 10, 503);
    noLeak($r['raw']);
    $r = call('D02', 'GET /kos saat database rusak -> 500', 'GET', "$base$API/kos", $H_READER, null, 10, 500);
    noLeak($r['raw']);
    $r = call('D03', 'POST /kos saat database rusak -> 500', 'POST', "$base$API/kos", $H_ADMIN,
        json_encode(['nama' => 'Kos X', 'alamat' => 'Jl. X No. 1', 'kecamatan' => 'Tembalang', 'tipe' => 'putri', 'harga_per_bulan' => 900000, 'jumlah_kamar_tersedia' => 1]), 10, 500);
    noLeak($r['raw']);
    call('D04', 'POST tanpa API key saat database rusak -> tetap 401 (autentikasi tidak butuh DB)', 'POST', "$base$API/kos", $JSON, '{}', 10, 401);
    summary();
}

fwrite(STDERR, "Mode tidak dikenal: $mode (pilih functional | failure | dberror)\n");
exit(2);
