<?php
declare(strict_types=1);

/**
 * Drains webhook_queue one row at a time (naturally serializing against
 * Apps Script's own LockService, no concurrent cold starts piling up).
 * Run on a short loop from the container entrypoint; checkout.php/admin.php
 * only enqueue, they never call Apps Script directly.
 *
 * Failed sends are retried with backoff (next attempt gets skipped until
 * attempts^2 minutes have passed) up to MAX_ATTEMPTS, after which the row is
 * marked 'dead' for manual attention instead of retrying forever.
 */

require_once __DIR__ . '/../src/config.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/webhook.php';

const MAX_ATTEMPTS = 10;

$webhookUrl = env('WEBHOOK_URL', '');
if ($webhookUrl === '') {
    exit(0); // nothing to do without a destination
}

$pdo = db();
$rows = $pdo->query("SELECT * FROM webhook_queue WHERE status = 'pending' ORDER BY id")->fetchAll();

foreach ($rows as $row) {
    $attempts = (int) $row['attempts'];
    if ($attempts > 0) {
        $nextEligible = strtotime($row['created_at']) + ($attempts ** 2) * 60;
        if (time() < $nextEligible) {
            continue; // backing off, try again later
        }
    }

    $payload = json_decode((string) $row['payload'], true);
    $ok = is_array($payload) && send_webhook($webhookUrl, $payload);

    if ($ok) {
        $pdo->prepare("UPDATE webhook_queue SET status = 'sent', sent_at = :now WHERE id = :id")
            ->execute(['now' => gmdate('Y-m-d H:i:s'), 'id' => $row['id']]);
        continue;
    }

    $attempts++;
    $status = $attempts >= MAX_ATTEMPTS ? 'dead' : 'pending';
    $pdo->prepare('UPDATE webhook_queue SET attempts = :attempts, status = :status, last_error = :error WHERE id = :id')
        ->execute([
            'attempts' => $attempts,
            'status' => $status,
            'error' => 'see logs/webhook.log for details',
            'id' => $row['id'],
        ]);
}
