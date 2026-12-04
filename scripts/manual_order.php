<?php
declare(strict_types=1);

/**
 * Manually record an order that paid via PayPal but was never captured by
 * checkout.php (lost to a DB/server error before persistent logging existed).
 * Inserts into submissions/submission_items exactly like checkout.php would,
 * marks it confirmed immediately (payment already happened), and fires the
 * same webhook events so it lands in the Orders sheet.
 *
 * Usage:
 *   php scripts/manual_order.php --email=foo@bar.com --search="Hadestown Broadway" --search="Six London"
 *
 * Each --search is a case-insensitive substring matched against
 * show_name/tour/date_text/master/cast_list. Ambiguous or zero matches abort
 * with the candidates listed, so you can narrow the search instead of
 * silently picking the wrong video.
 */

require_once __DIR__ . '/../src/config.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/webhook.php';

$email = null;
$searches = [];
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--email=')) {
        $email = substr($arg, 8);
    } elseif (str_starts_with($arg, '--search=')) {
        $searches[] = substr($arg, 9);
    }
}

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$searches) {
    fwrite(STDERR, "Usage: php scripts/manual_order.php --email=foo@bar.com --search=\"show or tour text\" [--search=... ]\n");
    exit(1);
}

$pdo = db();
$stmt = $pdo->prepare("
    SELECT * FROM videos
    WHERE active = 1 AND (
        show_name LIKE :q OR tour LIKE :q OR date_text LIKE :q OR master LIKE :q OR cast_list LIKE :q
    )
");

$matched = [];
foreach ($searches as $search) {
    $stmt->execute(['q' => '%' . $search . '%']);
    $rows = $stmt->fetchAll();
    if (count($rows) !== 1) {
        fwrite(STDERR, sprintf("Search \"%s\" matched %d video(s), need exactly 1:\n", $search, count($rows)));
        foreach ($rows as $r) {
            fwrite(STDERR, sprintf("  - %s | %s | %s | %s (id=%s)\n", $r['show_name'], $r['tour'], $r['date_text'], $r['master'], $r['id']));
        }
        exit(1);
    }
    $matched[] = $rows[0];
}

$pricing = apply_bulk_discount(count($matched), array_sum(array_column($matched, 'price_cents')));

echo "About to record:\n";
echo "  Email: {$email}\n";
foreach ($matched as $v) {
    echo "  - {$v['show_name']} | {$v['tour']} | {$v['date_text']} | {$v['master']}\n";
}
printf("  Total: %.2f (subtotal %.2f, discount %.2f)\n", $pricing['total_cents'] / 100, $pricing['subtotal_cents'] / 100, $pricing['discount_cents'] / 100);
echo "Proceed? [y/N] ";
$confirm = trim((string) fgets(STDIN));
if (strtolower($confirm) !== 'y') {
    echo "Aborted.\n";
    exit(0);
}

$pdo->beginTransaction();
$pdo->prepare('
    INSERT INTO submissions (email, subtotal_cents, discount_cents, total_cents, status, ip, created_at, confirmed_at)
    VALUES (:email, :subtotal, :discount, :total, :status, :ip, :created, :confirmed)
')->execute([
    'email' => $email,
    'subtotal' => $pricing['subtotal_cents'],
    'discount' => $pricing['discount_cents'],
    'total' => $pricing['total_cents'],
    'status' => 'confirmed',
    'ip' => 'manual-entry',
    'created' => gmdate('Y-m-d H:i:s'),
    'confirmed' => gmdate('Y-m-d H:i:s'),
]);
$submissionId = (int) $pdo->lastInsertId();

$itemStmt = $pdo->prepare('
    INSERT INTO submission_items (submission_id, video_id, master, show_name, tour, price_cents)
    VALUES (:sid, :vid, :master, :show, :tour, :price)
');
foreach ($matched as $v) {
    $itemStmt->execute([
        'sid' => $submissionId,
        'vid' => $v['id'],
        'master' => $v['master'],
        'show' => $v['show_name'],
        'tour' => $v['tour'],
        'price' => $v['price_cents'],
    ]);
}
$pdo->commit();

echo "Inserted submission #{$submissionId}.\n";

$webhookUrl = env('WEBHOOK_URL', '');
if ($webhookUrl) {
    $ok = send_webhook($webhookUrl, [
        'event' => 'submission.created',
        'submission_id' => $submissionId,
        'email' => $email,
        'subtotal_cents' => $pricing['subtotal_cents'],
        'discount_cents' => $pricing['discount_cents'],
        'total_cents' => $pricing['total_cents'],
        'items' => $matched,
    ]);
    echo 'submission.created webhook: ' . ($ok ? 'ok' : 'FAILED (see logs/webhook.log)') . "\n";

    $row = $pdo->prepare('SELECT * FROM submissions WHERE id = :id');
    $row->execute(['id' => $submissionId]);
    $ok2 = send_webhook($webhookUrl, ['event' => 'submission.confirmed'] + $row->fetch());
    echo 'submission.confirmed webhook: ' . ($ok2 ? 'ok' : 'FAILED (see logs/webhook.log)') . "\n";
}
