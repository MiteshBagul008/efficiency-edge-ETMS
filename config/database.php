<?php
/**
 * Database settings for Efficiency Edge.
 *
 * XAMPP defaults are: host 127.0.0.1, port 3306, user "root", EMPTY password.
 * Your installation may differ - check phpMyAdmin / XAMPP, then edit the
 * values below. You may also override any value with an environment
 * variable (EE_DB_HOST, EE_DB_PORT, EE_DB_NAME, EE_DB_USER, EE_DB_PASS).
 */

declare(strict_types=1);

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('EE_DB_HOST') !== false ? getenv('EE_DB_HOST') : '127.0.0.1');
    define('DB_PORT', getenv('EE_DB_PORT') !== false ? getenv('EE_DB_PORT') : '3306');
    define('DB_NAME', getenv('EE_DB_NAME') !== false ? getenv('EE_DB_NAME') : 'efficiency_edge_db');
    define('DB_USER', getenv('EE_DB_USER') !== false ? getenv('EE_DB_USER') : 'root');
    define('DB_PASS', getenv('EE_DB_PASS') !== false ? getenv('EE_DB_PASS') : '');
}

/**
 * Returns one shared PDO connection.
 * Throws PDOException on failure (callers must not show its message to users).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
