<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

[, $username, $password] = array_pad($argv, 3, null);

if (!$username || !$password) {
    fwrite(STDERR, "Usage: php scripts/init_admin.php <username> <password>\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);

db()->prepare('
    INSERT INTO admin_users (username, password_hash) VALUES (:u, :h)
    ON CONFLICT(username) DO UPDATE SET password_hash = excluded.password_hash
')->execute(['u' => $username, 'h' => $hash]);

printf("Admin user '%s' set.\n", $username);
