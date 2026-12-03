<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_SECONDS = 3 * 60 * 60; // 3 hours

function client_ip(): string
{
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($forwarded !== '') {
        $first = trim(explode(',', $forwarded)[0]);
        if ($first !== '') {
            return $first;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function is_ip_locked(string $ip): bool
{
    $row = db()->prepare('SELECT locked_until FROM login_attempts WHERE ip = :ip');
    $row->execute(['ip' => $ip]);
    $lockedUntil = $row->fetchColumn();
    if ($lockedUntil === false || $lockedUntil === null) {
        return false;
    }
    return strtotime((string) $lockedUntil) > time();
}

/** Record a failed attempt; silently locks the IP after LOGIN_MAX_ATTEMPTS. Never reveals lock state. */
function record_login_failure(string $ip): void
{
    $pdo = db();
    $pdo->prepare('
        INSERT INTO login_attempts (ip, fail_count, locked_until)
        VALUES (:ip, 1, NULL)
        ON CONFLICT(ip) DO UPDATE SET fail_count = fail_count + 1
    ')->execute(['ip' => $ip]);

    $row = $pdo->prepare('SELECT fail_count FROM login_attempts WHERE ip = :ip');
    $row->execute(['ip' => $ip]);
    $count = (int) $row->fetchColumn();

    if ($count >= LOGIN_MAX_ATTEMPTS) {
        $lockedUntil = gmdate('Y-m-d H:i:s', time() + LOGIN_LOCKOUT_SECONDS);
        $pdo->prepare('UPDATE login_attempts SET locked_until = :u WHERE ip = :ip')
            ->execute(['u' => $lockedUntil, 'ip' => $ip]);
    }
}

function record_login_success(string $ip): void
{
    db()->prepare('DELETE FROM login_attempts WHERE ip = :ip')->execute(['ip' => $ip]);
}

function start_admin_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name(env('SESSION_NAME', 'fundraiser_admin'));
        session_start();
    }
}

function is_admin_logged_in(): bool
{
    start_admin_session();
    return !empty($_SESSION['admin_user']);
}

function require_admin(): void
{
    if (!is_admin_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function attempt_admin_login(string $username, string $password): bool
{
    $ip = client_ip();

    if (is_ip_locked($ip)) {
        // Still run a dummy check so timing doesn't differ from the unlocked path.
        password_verify($password, '$2y$10$abcdefghijklmnopqrstuuvwxyzabcdefghijklmnopqrstuvwx');
        return false;
    }

    $stmt = db()->prepare('SELECT password_hash FROM admin_users WHERE username = :u');
    $stmt->execute(['u' => $username]);
    $hash = $stmt->fetchColumn();

    $valid = $hash !== false && password_verify($password, (string) $hash);

    if ($valid) {
        record_login_success($ip);
        start_admin_session();
        session_regenerate_id(true);
        $_SESSION['admin_user'] = $username;
        return true;
    }

    record_login_failure($ip);
    return false;
}
