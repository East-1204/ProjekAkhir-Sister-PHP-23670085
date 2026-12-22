<?php
declare(strict_types=1);

/**
 * Membuat (atau mereset) database SQLite dari schema.sql + seed.sql.
 * Pemakaian:  php database/init_db.php
 * Opsi DB_PATH lewat environment variable, contoh:  DB_PATH=data/test.db php database/init_db.php
 */
$root = dirname(__DIR__);
$path = getenv('DB_PATH') ?: 'data/kos.db';
if ($path[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
    $path = $root . '/' . $path;
}
if (!is_dir(dirname($path))) {
    mkdir(dirname($path), 0775, true);
}

$pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
$pdo->exec(file_get_contents(__DIR__ . '/seed.sql'));

$n = (int) $pdo->query('SELECT COUNT(*) FROM kos')->fetchColumn();
echo "Database siap: $path\n";
echo "Jumlah data kos (seed): $n\n";
