<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/view.php';

$videos = db()->query("
    SELECT id, master, show_name, tour, date_text, price_cents, first_seen_at,
           nft_status, cast_list, notes, screenshots_url, encora_url
    FROM videos
    WHERE active = 1
    ORDER BY master, date_text
")->fetchAll();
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
          <?php foreach ($videos as $v):
            $heading = implode(' &middot; ', array_filter([
                e($v['show_name']),
                e($v['tour']),
                e($v['date_text']),
                e($v['master']),
            ]));
            $nftStatus = trim((string) $v['nft_status']);
            $hasNftStatus = $nftStatus !== '' && strtolower($nftStatus) !== 'none';
          ?>
            <label class="video-item">
              <input type="checkbox" name="videos[]" value="<?= e($v['id']) ?>" data-price="<?= (int) $v['price_cents'] ?>">
              <div class="video-body">
                <div class="video-top">
                  <span class="title">
                    <?= $heading ?>
                    <?php if (strtotime((string) $v['first_seen_at']) >= $newCutoff): ?>
                      <span class="badge badge-new">New in!</span>
                    <?php endif; ?>
                  </span>
                  <span class="price"><?= money((int) $v['price_cents']) ?></span>
                </div>
                <?php if ($hasNftStatus): ?>
                  <div class="nft-status"><?= e($nftStatus) ?></div>
                <?php endif; ?>
                <?php if ($v['cast_list']): ?>
                  <div class="cast"><?= e($v['cast_list']) ?></div>
                <?php endif; ?>
                <?php if ($v['notes']): ?>
                  <div class="notes"><?= e($v['notes']) ?></div>
                <?php endif; ?>
                <?php if ($v['screenshots_url'] || $v['encora_url']): ?>
                  <div class="video-links">
                    <?php if ($v['screenshots_url']): ?>
                      <a class="btn-small" href="<?= e($v['screenshots_url']) ?>" target="_blank" rel="noopener">Screenshots</a>
                    <?php endif; ?>
                    <?php if ($v['encora_url']): ?>
                      <a class="icon-btn" href="<?= e($v['encora_url']) ?>" target="_blank" rel="noopener" title="View on Encora">
                        <img src="https://encora.it/images/favicon.png" alt="Encora" width="16" height="16">
                      </a>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>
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
