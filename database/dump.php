<?php
declare(strict_types=1);

/**
 * Menampilkan isi tabel (kos, pemesanan, audit_log) langsung dari database SQLite,
 * sebagai bukti persistensi. Pemakaian:
 *   php database/dump.php            (semua tabel)
 *   php database/dump.php audit_log  (satu tabel)
 *   php database/dump.php kos 5      (satu tabel, 5 baris terakhir)
 */
$root = dirname(__DIR__);
$path = getenv('DB_PATH') ?: 'data/kos.db';
if ($path[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
    $path = $root . '/' . $path;
}
if (!is_file($path)) {
    fwrite(STDERR, "Database tidak ditemukan: $path (jalankan: php database/init_db.php)\n");
    exit(1);
}
$pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$only  = $argv[1] ?? null;
$limit = isset($argv[2]) ? max(1, (int) $argv[2]) : 50;
$cols  = [
    'kos'        => 'id, nama, kecamatan, tipe, harga_per_bulan AS harga, jumlah_kamar_tersedia AS kamar, status',
    'pemesanan'  => 'id, kos_id, nama_pemesan, tanggal_mulai, durasi_bulan AS bln, total_harga, status',
    'audit_log'  => "id, substr(timestamp,1,19) AS waktu, action, resource, resource_id AS rid, actor, key_fingerprint AS fp, status_code AS code, result, substr(summary,1,60) AS ringkasan",
];

echo "Database: $path\n";
foreach ($cols as $table => $select) {
    if ($only !== null && $only !== $table) {
        continue;
    }
    $rows = $pdo->query("SELECT * FROM (SELECT $select FROM $table ORDER BY id DESC LIMIT $limit) ORDER BY id")->fetchAll();
    $total = (int) $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    echo "\n== $table ($total baris, ditampilkan maks. $limit terakhir) ==\n";
    if (!$rows) {
        echo "(kosong)\n";
        continue;
    }
    $w = [];
    foreach (array_keys($rows[0]) as $c) {
        $w[$c] = max(mb_strlen($c), ...array_map(fn($r) => mb_strlen((string) $r[$c]), $rows));
        $w[$c] = min($w[$c], 60);
    }
    $line = fn(array $r) => implode(' | ', array_map(fn($c) => str_pad(mb_substr((string) $r[$c], 0, $w[$c]), $w[$c]), array_keys($w)));
    echo $line(array_combine(array_keys($w), array_keys($w))), "\n", str_repeat('-', array_sum($w) + 3 * (count($w) - 1)), "\n";
    foreach ($rows as $r) {
        echo $line($r), "\n";
    }
}
