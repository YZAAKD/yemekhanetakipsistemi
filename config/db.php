<?php
/**
 * YemekKart - PDO Veritabanı Bağlantısı
 */

require_once __DIR__ . '/config.php';

/**
 * Tekil (singleton) PDO bağlantısını döndürür.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

/**
 * Veritabanının kurulup kurulmadığını kontrol eder.
 */
function db_is_installed(): bool
{
    try {
        $pdo = get_db();
        $stmt = $pdo->query("SHOW TABLES LIKE 'students'");
        if (!$stmt->fetch()) {
            return false;
        }
        $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
        return (bool) $stmt->fetch();
    } catch (Throwable $e) {
        return false;
    }
}
