<?php
declare(strict_types=1);

function root_path(string $rel = ''): string
{
    static $root;
    if ($root === null) {
        $root = dirname(__DIR__);
    }
    return $rel === '' ? $root : $root . '/' . ltrim($rel, '/');
}

function load_env(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $path = root_path('.env');
    if (!is_file($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$value}");
        }
    }
}

function env(string $key, ?string $default = null): ?string
{
    load_env();
    $value = getenv($key);
    return $value === false ? $default : $value;
}

/** Logs to logs/app_errors.log (in the persisted logs volume), surviving container recreation. */
function log_app_error(string $context, Throwable $e): void
{
    $logPath = root_path('logs/app_errors.log');
    $dir = dirname($logPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $line = sprintf(
        "[%s] %s: %s in %s:%d\n%s\n",
        gmdate('Y-m-d H:i:s'),
        $context,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    );
    file_put_contents($logPath, $line, FILE_APPEND);
}
