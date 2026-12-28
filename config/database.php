<?php
/**
 * Koneksi Database PDO Dual-Mode:
 * 1. Primary: MySQL (XAMPP / phpMyAdmin) — database `avega_pro`
 *    (Impor file database/avega_pro.sql terlebih dahulu di phpMyAdmin)
 * 2. Fallback otomatis: SQLite (`database/avega_pro.sqlite`)
 *    agar aplikasi dapat langsung dijalankan secara lokal tanpa setup manual.
 */

require_once __DIR__ . '/config.php';

// Konfigurasi MySQL (sesuaikan jika XAMPP memakai password)
define('DB_HOST', getenv('AVEGA_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('AVEGA_DB_PORT') ?: '3306');
define('DB_NAME', getenv('AVEGA_DB_NAME') ?: 'avega_pro');
define('DB_USER', getenv('AVEGA_DB_USER') ?: 'root');
define('DB_PASS', getenv('AVEGA_DB_PASS') !== false ? getenv('AVEGA_DB_PASS') : '');
define('DB_MODE', getenv('AVEGA_DB_MODE') ?: 'auto'); // 'auto' | 'mysql' | 'sqlite'

function get_db(): PDO {
    static $pdo = null;
    static $driver = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    // Coba MySQL terlebih dahulu bila mode auto atau mysql
    if (DB_MODE === 'auto' || DB_MODE === 'mysql') {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options + [PDO::ATTR_TIMEOUT => 1]);
            $driver = 'mysql';
            $GLOBALS['avega_db_driver'] = $driver;
            return $pdo;
        } catch (Throwable $e) {
            if (DB_MODE === 'mysql') {
                throw new RuntimeException('Koneksi MySQL gagal: ' . $e->getMessage());
            }
            // Fallback ke SQLite bila MySQL belum aktif / belum diimpor
        }
    }

    $sqlitePath = __DIR__ . '/../database/avega_pro.sqlite';
    $needsSeed = !file_exists($sqlitePath) || filesize($sqlitePath) === 0;

    $dir = dirname($sqlitePath);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $sqlitePath, null, null, $options);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $driver = 'sqlite';
    $GLOBALS['avega_db_driver'] = $driver;

    if ($needsSeed) {
        require_once __DIR__ . '/../database/seed_sqlite.php';
        seed_sqlite_database($pdo);
    }

    return $pdo;
}

function db_driver(): string {
    if (!isset($GLOBALS['avega_db_driver'])) {
        get_db();
    }
    return $GLOBALS['avega_db_driver'] ?? 'sqlite';
}

