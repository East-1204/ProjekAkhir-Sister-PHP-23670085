<?php
declare(strict_types=1);

/**
 * Config: membaca konfigurasi dari environment variable (prioritas utama)
 * lalu dari berkas .env (opsional). Secret TIDAK ditulis di kode sumber.
 */
final class Config
{
    /** @var array<string,string> */
    private static array $values = [];

    public static function load(string $root): void
    {
        $file = $root . '/.env';
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            self::$values[trim($key)] = trim($val, " \t\"'");
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        return self::$values[$key] ?? $default;
    }

    public static function bool(string $key): bool
    {
        return in_array(strtolower((string) self::get($key, '0')), ['1', 'true', 'yes', 'on'], true);
    }
}
