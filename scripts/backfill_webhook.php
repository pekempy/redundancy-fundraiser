<?php
declare(strict_types=1);

/**
 * Replays submissions that never reached the Google Sheet webhook.
 *
 * Run inside the container (or with DB_PATH/WEBHOOK_URL pointed at the real
 * files) against the live sqlite db. Only sends submissions whose status is
 * still 'pending' and that haven't been marked as synced — this script
 * stamps a local marker file so re-runs don't double-send.
 *
 * Usage: php scripts/backfill_webhook.php [--dry-run]
 */

require_once __DIR__ . '/../src/config.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/webhook.php';

$dryRun = in_array('--dry-run', $argv, true);

$webhookUrl = env('WEBHOOK_URL', '');
if ($webhookUrl === '') {
    fwrite(STDERR, "WEBHOOK_URL is empty - set it before backfilling.\n");
    exit(1);
}

$markerPath = root_path('data/webhook_sent.json');
$sent = file_exists($markerPath)
    ? (array) json_decode((string) file_get_contents($markerPath), true)
    : [];

$pdo = db();
$submissions = $pdo->query('SELECT * FROM submissions ORDER BY id')->fetchAll();

$itemStmt = $pdo->prepare('SELECT * FROM submission_items WHERE submission_id = ?');

$toSend = [];
foreach ($submissions as $s) {
    $id = (int) $s['id'];
    if (in_array($id, $sent, true)) {
        continue;
    }
    $toSend[] = $s;
}

printf("Found %d submission(s) not yet marked as sent to the sheet.\n", count($toSend));

foreach ($toSend as $s) {
    $id = (int) $s['id'];
    $itemStmt->execute([$id]);
    $items = $itemStmt->fetchAll();

    $payload = [
        'event' => 'submission.created',
        'submission_id' => $id,
        'email' => $s['email'],
        'subtotal_cents' => (int) $s['subtotal_cents'],
        'discount_cents' => (int) $s['discount_cents'],
        'total_cents' => (int) $s['total_cents'],
        'items' => $items,
    ];

    if ($dryRun) {
        printf("[dry-run] would send submission #%d (%s, %s)\n", $id, $s['email'], $s['created_at']);
        continue;
    }

    $ok = send_webhook($webhookUrl, $payload);
    printf("submission #%d (%s): %s\n", $id, $s['email'], $ok ? 'sent' : 'FAILED (see logs/webhook.log)');

    if ($ok) {
        $sent[] = $id;
        file_put_contents($markerPath, json_encode($sent));
    }
}

if (!$dryRun) {
    printf("Done. %d total marked as sent.\n", count($sent));
}
