<?php
declare(strict_types=1);

// PHP aborts a running script the instant the client disconnects (tab closed,
// phone locked, navigated away) unless told otherwise. That's a real risk
// window here: a user closing the tab right after clicking submit could kill
// this script before the DB transaction below even commits. Finish recording
// the order regardless of whether the browser is still listening.
ignore_user_abort(true);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/view.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/webhook.php';

require_fundraiser_open();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: select.php');
    exit;
}

$email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
$videoIds = array_values(array_unique(array_filter((array) ($_POST['videos'] ?? []), 'is_string')));
$agreementAccepted = ($_POST['agree_to_rules'] ?? '') === '1';

if ($email === false || !$videoIds || !$agreementAccepted) {
    render_head('Something went wrong');
    echo '<main><section><h1>Hold on</h1><p>Choose at least one video, enter a valid email address, and accept the recording rules.</p>';
    echo '<p><a class="btn btn-secondary" href="select.php">Back to the video list</a></p></section></main>';
    render_foot();
    exit;
}

$placeholders = implode(',', array_fill(0, count($videoIds), '?'));
$stmt = db()->prepare("SELECT id, master, show_name, tour, date_text, price_cents FROM videos WHERE active = 1 AND id IN ($placeholders)");
$stmt->execute($videoIds);
$matched = $stmt->fetchAll();

if (!$matched) {
    render_head('Something went wrong');
    echo '<main><section><h1>Hold on</h1><p>Those selections are no longer available. Please pick again.</p>';
    echo '<p><a class="btn btn-secondary" href="select.php">Back to the video list</a></p></section></main>';
    render_foot();
    exit;
}

$pricing = apply_bulk_discount(count($matched), array_sum(array_column($matched, 'price_cents')));
$totalCents = $pricing['total_cents'];

$pdo = db();
$submissionId = null;
for ($attempt = 1; $attempt <= 3 && $submissionId === null; $attempt++) {
    try {
        $pdo->beginTransaction();
        $pdo->prepare('
            INSERT INTO submissions (email, subtotal_cents, discount_cents, total_cents, status, ip, created_at)
            VALUES (:email, :subtotal, :discount, :total, :status, :ip, :created)
        ')
            ->execute([
                'email' => $email,
                'subtotal' => $pricing['subtotal_cents'],
                'discount' => $pricing['discount_cents'],
                'total' => $totalCents,
                'status' => 'pending',
                'ip' => client_ip(),
                'created' => gmdate('Y-m-d H:i:s'),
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
        enqueue_webhook($pdo, 'submission.created', [
            'submission_id' => $submissionId,
            'email' => $email,
            'subtotal_cents' => $pricing['subtotal_cents'],
            'discount_cents' => $pricing['discount_cents'],
            'total_cents' => $totalCents,
            'items' => $matched,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $submissionId = null;
        log_app_error("checkout insert attempt {$attempt} for {$email}", $e);
        usleep(200000 * $attempt);
    }
}

if ($submissionId === null) {
    render_head('Something went wrong');
    echo '<main><section><h1>Hold on</h1><p>We could not record your order due to a temporary server error. ';
    echo 'Nothing has been charged yet &mdash; please wait a minute and try again. ';
    echo 'If this keeps happening, email us with a screenshot of this page.</p>';
    echo '<p><a class="btn btn-secondary" href="select.php">Back to the video list</a></p></section></main>';
    render_foot();
    exit;
}

$paypalHandle = env('PAYPAL_HANDLE', 'troubledmindtrade');
$amount = number_format($totalCents / 100, 2, '.', '');
$paypalUrl = "https://paypal.me/{$paypalHandle}/{$amount}";
$paypalAlreadyOpened = ($_POST['paypal_opened'] ?? '') === '1';

render_head('Thanks, almost done');
?>
<main>
  <header>
    <h1>Almost done</h1>
    <p class="brand">We've opened PayPal in a new tab for you.</p>
  </header>

  <p class="warning-note warning-note-done">Your donation is recorded, you're safe to leave this page now.</p>

  <section>
    <h2>Your selection</h2>
    <div class="table-scroll"><table>
      <thead><tr><th>Show</th><th>Tour</th><th>Date</th><th>Master</th><th>Price</th></tr></thead>
      <tbody>
        <?php foreach ($matched as $v): ?>
          <tr>
            <td><?= e($v['show_name']) ?></td>
            <td><?= e($v['tour']) ?></td>
            <td><?= e($v['date_text']) ?></td>
            <td><?= e($v['master']) ?></td>
            <td><?= money((int) $v['price_cents']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($pricing['discount_cents'] > 0): ?>
      <p style="margin-top:1rem;">
        Subtotal: <?= money($pricing['subtotal_cents']) ?><br>
        Bulk discount (<?= (int) round($pricing['rate'] * 100) ?>% off, <?= count($matched) ?> videos): &minus;<?= money($pricing['discount_cents']) ?><br>
        <strong>Total suggested donation: <?= money($totalCents) ?></strong>
      </p>
    <?php else: ?>
      <p style="margin-top:1rem;"><strong>Total suggested donation: <?= money($totalCents) ?></strong></p>
    <?php endif; ?>
  </section>

  <section>
    <h2>What happens next</h2>
    <p>
      Complete your donation in the PayPal tab that just opened (amount pre-filled to <?= money($totalCents) ?>).
      Once it's confirmed on our end, we'll email your video links to <strong><?= e($email) ?></strong>.
      Most videos take up to <strong>7 days</strong>, so hang tight. If you picked any
      <strong>bikinibottomday</strong> videos, those will go out in early January once the fundraiser has closed.
    </p>
    <p class="muted">Didn't see the PayPal tab? <a href="<?= e($paypalUrl) ?>" target="_blank" rel="noopener">Open it here</a>.</p>
  </section>

  <p><a class="btn btn-secondary" href="select.php">Pick different videos</a></p>
</main>
<?php if (!$paypalAlreadyOpened): ?>
<script>
window.open(<?= json_encode($paypalUrl) ?>, '_blank', 'noopener');
</script>
<?php endif; ?>
<?php render_foot(); ?>
