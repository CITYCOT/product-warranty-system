<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    // One clock (Phase 5B): the API stores every time in UTC (UTC_TIMESTAMP(),
    // gmdate()). Make DEFAULT CURRENT_TIMESTAMP and NOW() use UTC as well, so
    // a record's created_at is never hours after its own later events on a
    // server whose local time zone is not UTC.
    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}