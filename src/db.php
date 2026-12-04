<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dbPath = env('DB_PATH', 'data/app.sqlite');
    $fullPath = str_starts_with($dbPath, '/') ? $dbPath : root_path($dbPath);

    $dir = dirname($fullPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $fullPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 10000');

    $schemaPath = root_path('schema.sql');
    $pdo->exec((string) file_get_contents($schemaPath));
    migrate_videos_table($pdo);
    migrate_submissions_table($pdo);

    return $pdo;
}

/** Adds columns introduced after the initial schema to databases created before them. */
function migrate_videos_table(PDO $pdo): void
{
    $columns = array_column($pdo->query('PRAGMA table_info(videos)')->fetchAll(), 'name');
    if (!in_array('first_seen_at', $columns, true)) {
        $pdo->exec("ALTER TABLE videos ADD COLUMN first_seen_at TEXT NOT NULL DEFAULT '1970-01-01 00:00:00'");
    }
    if (!in_array('nft_status', $columns, true)) {
        $pdo->exec('ALTER TABLE videos ADD COLUMN nft_status TEXT');
    }
    if (!in_array('cast_list', $columns, true)) {
        $pdo->exec('ALTER TABLE videos ADD COLUMN cast_list TEXT');
    }
    if (!in_array('language', $columns, true)) {
        $pdo->exec('ALTER TABLE videos ADD COLUMN language TEXT');
    }
}

function migrate_submissions_table(PDO $pdo): void
{
    $columns = array_column($pdo->query('PRAGMA table_info(submissions)')->fetchAll(), 'name');
    if (!in_array('subtotal_cents', $columns, true)) {
        // Backfill: no discount existed before this column, so subtotal equals the recorded total.
        $pdo->exec('ALTER TABLE submissions ADD COLUMN subtotal_cents INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('UPDATE submissions SET subtotal_cents = total_cents WHERE subtotal_cents = 0');
    }
    if (!in_array('discount_cents', $columns, true)) {
        $pdo->exec('ALTER TABLE submissions ADD COLUMN discount_cents INTEGER NOT NULL DEFAULT 0');
    }
}
