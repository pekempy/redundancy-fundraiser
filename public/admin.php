<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/view.php';

require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_id'])) {
    $id = (int) $_POST['confirm_id'];
    $pdo->prepare("UPDATE submissions SET status = 'confirmed', confirmed_at = :now WHERE id = :id AND status = 'pending'")
        ->execute(['now' => gmdate('Y-m-d H:i:s'), 'id' => $id]);

    $webhookUrl = env('WEBHOOK_URL', '');
    if ($webhookUrl) {
        $row = $pdo->prepare('SELECT * FROM submissions WHERE id = :id');
        $row->execute(['id' => $id]);
        $submission = $row->fetch();
        if ($submission) {
            $ch = curl_init($webhookUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['event' => 'submission.confirmed'] + $submission),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT => 5,
                CURLOPT_RETURNTRANSFER => true,
            ]);
            curl_exec($ch);
            curl_close($ch);
        }
    }

    header('Location: admin.php');
    exit;
}

$submissions = $pdo->query('SELECT * FROM submissions ORDER BY created_at DESC')->fetchAll();
$itemsBySubmission = [];
if ($submissions) {
    $rows = $pdo->query('SELECT * FROM submission_items ORDER BY id')->fetchAll();
    foreach ($rows as $row) {
        $itemsBySubmission[(int) $row['submission_id']][] = $row;
    }
}

render_head('Admin');
?>
<main style="max-width: 1000px;">
  <header>
    <h1>Submissions</h1>
    <p class="brand"><a href="logout.php" style="color: var(--muted);">Log out</a></p>
  </header>

  <section>
    <?php if (!$submissions): ?>
      <p class="muted">No submissions yet.</p>
    <?php else: ?>
      <div class="table-scroll"><table>
        <thead>
          <tr><th>#</th><th>Email</th><th>Videos</th><th>Total</th><th>Status</th><th>Submitted</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($submissions as $s): ?>
            <tr>
              <td>#<?= (int) $s['id'] ?></td>
              <td><?= e($s['email']) ?></td>
              <td>
                <?php foreach ($itemsBySubmission[(int) $s['id']] ?? [] as $item): ?>
                  <div class="meta"><?= e($item['show_name']) ?> <?= e($item['tour']) ?></div>
                <?php endforeach; ?>
              </td>
              <td>
                <?= money((int) $s['total_cents']) ?>
                <?php if ((int) $s['discount_cents'] > 0): ?>
                  <div class="meta"><?= money((int) $s['subtotal_cents']) ?> &minus; <?= money((int) $s['discount_cents']) ?> discount</div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-<?= e($s['status']) ?>"><?= e($s['status']) ?></span>
              </td>
              <td class="meta"><?= e($s['created_at']) ?></td>
              <td>
                <?php if ($s['status'] === 'pending'): ?>
                  <form method="post" style="margin:0;">
                    <input type="hidden" name="confirm_id" value="<?= (int) $s['id'] ?>">
                    <button type="submit" class="btn btn-primary" style="padding:0.4rem 0.9rem; font-size:0.85rem;">Mark confirmed</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>
</main>
<?php render_foot(); ?>
