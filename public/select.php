<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/view.php';

$videos = db()->query('
    SELECT id, master, show_name, tour, date_text, price_cents, first_seen_at
    FROM videos
    WHERE active = 1
    ORDER BY master, date_text
')->fetchAll();
$newCutoff = time() - 7 * 24 * 60 * 60;

render_head('Pick your videos');
?>
<main>
  <header>
    <h1>Pick your videos</h1>
    <p class="brand">Select what you'd like, we'll suggest a donation total.</p>
  </header>

  <?php if (!$videos): ?>
    <section>
      <p>The video list isn't loaded yet. Check back shortly.</p>
    </section>
  <?php else: ?>
    <form method="post" action="checkout.php" id="pick-form">
      <section>
        <h2>Available recordings</h2>
        <div class="video-list">
          <?php foreach ($videos as $v): ?>
            <label class="video-item">
              <input type="checkbox" name="videos[]" value="<?= e($v['id']) ?>" data-price="<?= (int) $v['price_cents'] ?>">
              <span>
                <span class="title"><?= e($v['show_name']) ?></span>
                <?php if (strtotime((string) $v['first_seen_at']) >= $newCutoff): ?>
                  <span class="badge badge-new">New in!</span>
                <?php endif; ?>
                <br>
                <span class="meta"><?= e($v['tour']) ?><?= $v['date_text'] ? ' &middot; ' . e($v['date_text']) : '' ?></span>
              </span>
              <span class="price"><?= money((int) $v['price_cents']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </section>

      <section>
        <h2>Your details</h2>
        <div class="field">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" required placeholder="you@example.com">
          <p class="muted" style="margin-top:0.4rem; font-size:0.85rem;">
            We'll use this to send your video links once your donation is confirmed.
          </p>
        </div>
      </section>

      <div class="floating-bar">
        <span class="summary"><strong id="count">0</strong> selected &middot; suggested total <strong id="total">$0.00</strong></span>
        <button type="submit" class="btn btn-primary" id="submit-btn" disabled>Donate via PayPal</button>
      </div>
    </form>
  <?php endif; ?>
</main>

<script>
(function () {
  const form = document.getElementById('pick-form');
  if (!form) return;
  const checkboxes = Array.from(form.querySelectorAll('input[type="checkbox"]'));
  const countEl = document.getElementById('count');
  const totalEl = document.getElementById('total');
  const submitBtn = document.getElementById('submit-btn');

  function update() {
    const selected = checkboxes.filter(cb => cb.checked);
    const totalCents = selected.reduce((sum, cb) => sum + parseInt(cb.dataset.price, 10), 0);
    countEl.textContent = selected.length;
    totalEl.textContent = '$' + (totalCents / 100).toFixed(2);
    submitBtn.disabled = selected.length === 0;
  }

  checkboxes.forEach(cb => cb.addEventListener('change', update));
  update();
})();
</script>
<?php render_foot(); ?>
