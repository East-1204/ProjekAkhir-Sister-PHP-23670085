<?php
declare(strict_types=1);

/**
 * Db: koneksi SQLite (PDO) tunggal per request.
 * Berkas database harus sudah ada (dibuat oleh database/init_db.php) agar
 * kesalahan path tidak diam-diam membuat database kosong baru.
 */
final class Db
{
    private static ?PDO $pdo = null;
    private static bool $inTx = false;

    public static function path(): string
    {
        $path = Config::get('DB_PATH', 'data/kos.db');
        if ($path[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
            $path = ROOT . '/' . $path;
        }
        return $path;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $path = self::path();
        if (!is_file($path)) {
            throw new RuntimeException('Berkas database tidak ditemukan: ' . $path);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
        return self::$pdo = $pdo;
    }

    /**
     * Transaksi ditulis manual (BEGIN IMMEDIATE) agar kunci tulis diambil di awal dan
     * status transaksi dilacak sendiri (PDO::inTransaction() tidak melacak BEGIN manual).
     */
    public static function begin(): void
    {
        self::pdo()->exec('BEGIN IMMEDIATE');
        self::$inTx = true;
    }

    public static function commit(): void
    {
        self::pdo()->exec('COMMIT');
        self::$inTx = false;
    }

    public static function rollbackIfNeeded(): void
    {
        if (self::$inTx && self::$pdo !== null) {
            self::$inTx = false;
            self::$pdo->exec('ROLLBACK');
        }
    }
}
