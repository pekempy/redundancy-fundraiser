<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/view.php';

$cutoff = fundraiser_cutoff();
$fundraiserOpen = fundraiser_is_open();
$lastAdded = null;
$availableVideoCount = 0;
if ($fundraiserOpen) {
    $homeStats = db()->query(
        'SELECT (SELECT COUNT(*) FROM videos WHERE active = 1) AS available_count, MAX(first_seen_at) AS last_added_at FROM videos'
    )->fetch();
    $availableVideoCount = (int) $homeStats['available_count'];
    $lastAddedRaw = $homeStats['last_added_at'];
    if ($lastAddedRaw && $lastAddedRaw !== '1970-01-01 00:00:00') {
        $dt = new DateTime($lastAddedRaw, new DateTimeZone('UTC'));
        $lastAdded = $dt->format('F j, Y \\a\\t H:i') . ' GMT';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Encora Dev - Redundancy Fundraiser</title>
<meta name="description" content="Help support TroubledMind, solo developer of Encora, facing redundancy this Christmas.">
<style>
  :root {
    color-scheme: dark;
    --bg: #0f1115;
    --surface: #171a21;
    --border: #262b36;
    --fg: #e8eaed;
    --muted: #9aa3b2;
    --accent: #6ea8fe;
    --success: #4caf7d;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    background: var(--bg);
    color: var(--fg);
    line-height: 1.6;
  }
  main {
    max-width: min(760px, 94vw);
    margin: 0 auto;
    padding: 3rem 1.25rem 5rem;
  }
  header {
    text-align: center;
    margin-bottom: 2.5rem;
  }
  h1 {
    font-size: 1.9rem;
    margin: 0 0 0.5rem;
  }
  .brand {
    color: var(--muted);
    font-size: 0.95rem;
  }
  section {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 1.5rem;
    margin-bottom: 1.25rem;
  }
  section h2 {
    margin-top: 0;
    font-size: 1.1rem;
  }
  p { color: var(--fg); }
  p.muted { color: var(--muted); }
  .cta {
    display: block;
    text-align: center;
    padding: 1rem;
  }
  .countdown { text-align: center; }
  .countdown-value {
    color: var(--accent);
    font-size: clamp(1.25rem, 4vw, 2rem);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.3;
    margin: 0.5rem 0;
  }
  .cta[hidden] { display: none; }
  .btn {
    display: inline-block;
    padding: 0.85rem 1.75rem;
    border-radius: 999px;
    font-weight: 600;
    text-decoration: none;
    font-size: 1.05rem;
    margin: 0.35rem;
  }
  .btn-primary {
    background: var(--accent);
    color: #0f1115;
  }
  .btn-secondary {
    background: transparent;
    color: var(--fg);
    border: 1px solid var(--border);
  }
  .btn:hover { filter: brightness(1.1); }
  details {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 1rem 1.5rem;
    margin-bottom: 1.25rem;
  }
  details summary {
    cursor: pointer;
    font-weight: 600;
  }
  footer {
    text-align: center;
    color: var(--muted);
    font-size: 0.85rem;
    margin-top: 2.5rem;
  }
  @media (max-width: 640px) {
    main { padding: 1.75rem 1rem 3rem; }
    h1 { font-size: 1.5rem; }
    section, details { padding: 1.1rem; }
    .btn { padding: 0.75rem 1.25rem; font-size: 0.95rem; }
  }
</style>
</head>
<body>
<main>
  <header>
    <h1>Encora Dev - Redundancy Fundraising</h1>
  </header>

  <section>
    <h2>What's going on</h2>
    <p>
      In November, <strong>TroubledMind</strong> (the dev behind Encora) found out
      his role's getting made redundant come January. He's out of a job, right as
      Christmas hits. He's already on the hunt for new work, but there's no telling
      how long that'll take.
    </p>
    <p>
      He's getting a redundancy payout, sure, but that's earmarked for the boring
      essentials: mortgage, bills, food. So a handful of community members got
      together and decided to organise something to help him out a bit more this
      Christmas.
    </p>
  </section>

  <section>
    <h2>Who's TroubledMind, anyway?</h2>
    <p>
      He's the one-man band behind Encora. Not just hosting it either, he's coded
      all of it himself, keeps it running, moderates the place, and basically built
      the community's go-to database for tracking which recordings exist. A lot of
      what works around here only works because he's put the hours in, over the last six years.
    </p>
  </section>

  <?php if ($fundraiserOpen): ?>
  <section class="countdown" id="fundraiser-countdown" data-deadline="<?= $cutoff->getTimestamp() * 1000 ?>">
    <h2>Time until New Year's Day</h2>
    <p class="countdown-value" id="countdown-value" role="timer" aria-live="off">
      <?= e($cutoff->format('F j, Y \\a\\t g:i A T')) ?>
    </p>
    <p class="muted">New York City time</p>
  </section>
  <section class="cta" id="fundraiser-cta">
    <h2>Want to chip in?</h2>
    <p><strong><?= number_format($availableVideoCount) ?> video<?= $availableVideoCount === 1 ? '' : 's' ?> available to choose from.</strong></p>
    <p class="muted">
      Pick which recordings you'd like, we'll work out a suggested donation based
      on what you choose, then you donate the total through PayPal. Links get
      emailed after your donation is confirmed. Most videos arrive within 7 days
      (often sooner), though bikinibottomday's videos will be sent out in early
      January once the fundraiser closes.
    </p>
    <a class="btn btn-primary" href="select.php">Pick your videos</a>
    <p class="muted" style="font-size:0.85rem; margin-top:0.75rem;">
      More recordings may get added as things come in.
      <?php if ($lastAdded): ?>
        <br>Last video added: <?= htmlspecialchars($lastAdded, ENT_QUOTES, 'UTF-8') ?>.
      <?php endif; ?>
    </p>
  </section>
  <?php else: ?>
  <section id="fundraiser-closed">
    <h2>Fundraiser closed</h2>
    <p>Orders closed at midnight on January 1, 2027, New York City time.</p>
  </section>
  <?php endif; ?>

  <details>
    <summary>Terms & rules of engagement</summary>
    <p>Standard trading rules apply:</p>
    <ul>
      <li>No trading before the NFT date listed for a recording.</li>
      <li>Never post any part of these videos online. That includes X, TikTok, Tumblr, YouTube (even unlisted), and any other public site.</li>
      <li>Don't share these with anyone else.</li>
    </ul>
    <p class="muted">Buying in bulk? 5+ videos in one order gets 10% off, 10+ gets 20% off, per transaction.</p>
    <p>
      If any of these recordings results in a leak, we'll have a record of everyone
      who's purchased them, and repercussions may be applied.
    </p>
    <p class="muted">You're welcome to list these on your personal list, or collect them on Encora, as usual.</p>
  </details>

  <footer>
    <p>Put together by the community, for TroubledMind. Cheers for reading this far.</p>
  </footer>
</main>
<script>
(() => {
  const timer = document.getElementById('fundraiser-countdown');
  if (!timer) return;

  const display = document.getElementById('countdown-value');
  const pickerCta = document.getElementById('fundraiser-cta');
  const deadline = Number(timer.dataset.deadline);

  function updateCountdown() {
    const secondsLeft = Math.ceil((deadline - Date.now()) / 1000);
    if (secondsLeft <= 0) {
      display.textContent = 'The fundraiser is now closed.';
      pickerCta.hidden = true;
      return false;
    }

    const days = Math.floor(secondsLeft / 86400);
    const hours = Math.floor((secondsLeft % 86400) / 3600);
    const minutes = Math.floor((secondsLeft % 3600) / 60);
    const seconds = secondsLeft % 60;
    display.textContent = `${days}d ${String(hours).padStart(2, '0')}h ${String(minutes).padStart(2, '0')}m ${String(seconds).padStart(2, '0')}s remaining`;
    display.setAttribute('aria-label', `${days} days, ${hours} hours, ${minutes} minutes, and ${seconds} seconds remaining until New Year's Day in New York City.`);
    return true;
  }

  if (updateCountdown()) {
    const interval = window.setInterval(() => {
      if (!updateCountdown()) window.clearInterval(interval);
    }, 1000);
  }
})();
</script>
</body>
</html>
