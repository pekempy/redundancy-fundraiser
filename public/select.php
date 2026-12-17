<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/view.php';

require_fundraiser_open();

$paypalHandle = env('PAYPAL_HANDLE', 'troubledmindtrade');

$videos = db()->query("
    SELECT id, master, show_name, tour, date_text, language, price_cents, first_seen_at,
           nft_status, cast_list, notes, screenshots_url, encora_url
    FROM videos
    WHERE active = 1
    ORDER BY show_name, tour, date_text, master
")->fetchAll();

$shows = [];
$masters = [];
$performers = [];
$languageOptions = [];
$languageFlagMap = [
    'american sign language' => '🧏',
    'dutch' => '🇳🇱',
    'german' => '🇩🇪',
    'portuguese (br)' => '🇧🇷',
    'spanish' => '🇪🇸',
    'spanish (latin)' => '🇲🇽',
];
foreach ($videos as $v) {
    $show = (string) $v['show_name'];
    $master = (string) $v['master'];
    // Store values (not keys) so numeric titles like "1776" stay strings after deduplication.
    $shows[$show] = $show;
    $masters[$master] = $master;
    foreach (extract_performers($v['cast_list']) as $performer) {
        $performers[$performer] = $performer;
    }
    foreach (explode(',', (string) $v['language']) as $language) {
        $language = trim($language);
        if ($language !== '') {
            $languageOptions[strtolower($language)] = $language;
        }
    }
}
$shows = array_values($shows);
$masters = array_values($masters);
$performers = array_values($performers);
$languages = array_values($languageOptions);
sort($languages, SORT_NATURAL | SORT_FLAG_CASE);
sort($shows, SORT_NATURAL | SORT_FLAG_CASE);
sort($masters, SORT_NATURAL | SORT_FLAG_CASE);
sort($performers, SORT_NATURAL | SORT_FLAG_CASE);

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
    <div class="search-bar">
      <input type="search" id="search-text" placeholder="Search shows, tours, cast, notes..." autocomplete="off">
      <select id="filter-show">
        <option value="">All shows</option>
        <?php foreach ($shows as $show): ?>
          <option value="<?= e($show) ?>"><?= e($show) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="filter-master">
        <option value="">All masters</option>
        <?php foreach ($masters as $master): ?>
          <option value="<?= e($master) ?>"><?= e($master) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="filter-language">
        <option value="">All languages</option>
        <?php foreach ($languages as $language): ?>
          <option value="<?= e(strtolower($language)) ?>"><?= e($language) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="tag-input" id="performer-tag-input">
        <span class="tags" id="performer-tags"></span>
        <input type="text" id="filter-performer" placeholder="Type a performer, press Enter" autocomplete="off">
        <ul class="performer-suggestions" id="performer-suggestions" hidden></ul>
      </div>
      <datalist id="performer-options">
        <?php foreach ($performers as $performer): ?>
          <option value="<?= e($performer) ?>">
        <?php endforeach; ?>
      </datalist>
    </div>

    <form method="post" action="checkout.php" id="pick-form" data-paypal-handle="<?= e($paypalHandle) ?>">
      <input type="hidden" name="paypal_opened" id="paypal-opened-flag" value="0">
      <section>
        <h2>Available recordings</h2>
        <div class="video-list">
          <?php foreach ($videos as $v):
            $heading = implode(' &middot; ', array_filter([
                e($v['show_name']),
                e($v['tour']),
                e($v['date_text']),
                e($v['master']),
            ], static fn(string $part): bool => $part !== ''));
            $nftStatus = trim((string) $v['nft_status']);
            $hasNftStatus = $nftStatus !== '' && strtolower($nftStatus) !== 'none';
            $language = trim((string) $v['language']);
            $hasLanguage = $language !== '' && !in_array(strtolower($language), ['english', 'eng', 'en'], true);
            $videoLanguages = array_values(array_filter(array_map('trim', explode(',', (string) $v['language']))));
            $languageTokens = '|' . implode('|', array_map('strtolower', $videoLanguages)) . '|';
            $languageFlags = [];
            foreach ($videoLanguages as $videoLanguage) {
                $languageKey = strtolower($videoLanguage);
                if (isset($languageFlagMap[$languageKey])) {
                    $languageFlags[$languageKey] = [
                        'name' => $videoLanguage,
                        'emoji' => $languageFlagMap[$languageKey],
                    ];
                }
            }
            $videoPerformers = extract_performers($v['cast_list']);
            $searchable = strtolower(implode(' ', array_filter([
                $v['show_name'], $v['tour'], $v['date_text'], $v['master'],
                $nftStatus, $v['cast_list'], $v['notes'],
            ])));
            $hasDetails = $hasLanguage || $v['cast_list'] || $v['notes'] || $v['screenshots_url'] || $v['encora_url'];
          ?>
            <label class="video-item"
              data-search="<?= e($searchable) ?>"
              data-show="<?= e($v['show_name']) ?>"
              data-master="<?= e($v['master']) ?>"
              data-performers="<?= e(strtolower(implode('|', $videoPerformers))) ?>"
              data-languages="<?= e($languageTokens) ?>">
              <input type="checkbox" name="videos[]" value="<?= e($v['id']) ?>" data-price="<?= (int) $v['price_cents'] ?>">
              <div class="video-body">
                <div class="video-top">
                  <span class="title">
                    <?= $heading ?>
                    <?php if (is_newly_added((string) $v['first_seen_at'])): ?>
                      <span class="badge badge-new">New in!</span>
                    <?php endif; ?>
                  </span>
                  <span class="price"><?= money((int) $v['price_cents']) ?></span>
                </div>
                <?php if ($hasNftStatus): ?>
                  <div class="nft-status"><?= e($nftStatus) ?></div>
                <?php endif; ?>

                <?php if ($hasDetails): ?>
                  <button type="button" class="expand-toggle">Show details <span class="chevron">&#9662;</span></button>
                  <div class="video-details">
                    <?php if ($hasLanguage): ?>
                      <div class="language"><strong>Language:</strong> <?= e($language) ?></div>
                    <?php endif; ?>
                    <?php if ($v['cast_list']): ?>
                      <div class="cast"><strong>Cast:</strong> <?= render_cast($v['cast_list']) ?></div>
                    <?php endif; ?>
                    <?php if ($v['notes']): ?>
                      <div class="notes"><strong>Notes:</strong> <?= e($v['notes']) ?></div>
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
                <?php endif; ?>
                <?php if ($languageFlags): ?>
                  <div class="language-flags" role="group" aria-label="Recording language flags">
                    <?php foreach ($languageFlags as $languageFlag): ?>
                      <span class="language-flag" role="img" aria-label="<?= e($languageFlag['name']) ?>" title="<?= e($languageFlag['name']) ?>"><?= e($languageFlag['emoji']) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </label>
          <?php endforeach; ?>
          <p id="no-results" class="muted" style="display:none;">No videos match your search.</p>
        </div>
      </section>

      <section>
        <h2>Your details</h2>
        <div class="field">
          <label for="email">PayPal email address</label>
          <input type="email" id="email" name="email" required placeholder="you@example.com" aria-describedby="email-hint">
          <p id="email-hint" class="muted" style="margin-top:0.4rem; font-size:0.85rem;">
            Use this email so we can match your PayPal payment and send your video links after confirmation.
          </p>
        </div>
        <div class="field agreement-field">
          <label class="agreement-label" for="recording-rules">
            <input type="checkbox" id="recording-rules" name="agree_to_rules" value="1" required>
            <span>I agree to follow all applicable rules and restrictions, and I will not share any recording where sharing is restricted.</span>
          </label>
        </div>
      </section>

      <div class="floating-bar">
        <span class="summary">
          <strong id="count">0</strong> selected
          <span id="discount-note"></span>
          &middot; suggested total <strong id="total">$0.00</strong>
        </span>
        <button type="submit" class="btn btn-primary" id="submit-btn" hidden disabled>Donate via PayPal</button>
      </div>
    </form>
  <?php endif; ?>
</main>

<script>
(function () {
  const form = document.getElementById('pick-form');
  if (!form) return;

  const items = Array.from(document.querySelectorAll('.video-item'));
  const checkboxes = Array.from(form.querySelectorAll('input[name="videos[]"]'));
  const countEl = document.getElementById('count');
  const totalEl = document.getElementById('total');
  const discountNoteEl = document.getElementById('discount-note');
  const submitBtn = document.getElementById('submit-btn');
  const agreementCheckbox = form.querySelector('#recording-rules');
  const noResults = document.getElementById('no-results');
  const paypalOpenedFlag = document.getElementById('paypal-opened-flag');
  const paypalHandle = form.dataset.paypalHandle;
  let currentTotalCents = 0;

  function bulkDiscountRate(count) {
    if (count >= 10) return 0.20;
    if (count >= 5) return 0.10;
    return 0;
  }

  function updateSummary() {
    const selected = checkboxes.filter(cb => cb.checked);
    const subtotalCents = selected.reduce((sum, cb) => sum + parseInt(cb.dataset.price, 10), 0);
    const rate = bulkDiscountRate(selected.length);
    let totalCents = subtotalCents;
    let discountCents = 0;
    if (rate > 0) {
      const rawTotalCents = subtotalCents * (1 - rate);
      totalCents = Math.ceil(rawTotalCents / 100) * 100;
      discountCents = subtotalCents - totalCents;
    }
    currentTotalCents = totalCents;

    countEl.textContent = selected.length;
    totalEl.textContent = '$' + (totalCents / 100).toFixed(2);
    discountNoteEl.textContent = discountCents > 0
      ? '(' + Math.round(rate * 100) + '% bulk discount, -$' + (discountCents / 100).toFixed(2) + ')'
      : '';
    submitBtn.hidden = !agreementCheckbox.checked;
    submitBtn.disabled = selected.length === 0;
  }
  checkboxes.forEach(cb => cb.addEventListener('change', updateSummary));
  agreementCheckbox.addEventListener('change', updateSummary);
  updateSummary();

  // Submits via fetch instead of a normal form POST so we can tell "the
  // request finished, navigate on purpose" apart from "the user tried to
  // leave while it was still in flight" - a plain form POST fires
  // beforeunload for both cases identically, so there's no way to only
  // warn on the second one without this.
  let submitInFlight = false;
  window.addEventListener('beforeunload', (e) => {
    if (submitInFlight) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (submitInFlight) return;
    submitInFlight = true;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Submitting...';

    // Open PayPal in the same click gesture as before, popup blockers allow
    // this because it's still synchronous within the submit handler.
    const amount = (currentTotalCents / 100).toFixed(2);
    const paypalUrl = 'https://paypal.me/' + paypalHandle + '/' + amount;
    window.open(paypalUrl, '_blank', 'noopener');
    paypalOpenedFlag.value = '1';

    fetch(form.action, { method: 'POST', body: new FormData(form) })
      .then((response) => response.text())
      .then((html) => {
        submitInFlight = false; // the real work is done and saved; safe to leave now
        document.open();
        document.write(html);
        document.close();
      })
      .catch(() => {
        submitInFlight = false;
        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit';
        alert('Could not reach the server. Check your connection and try again - nothing has been recorded yet.');
      });
  });
  // Collapsible card details.
  document.querySelectorAll('.expand-toggle').forEach(btn => {
    btn.addEventListener('click', () => {
      const item = btn.closest('.video-item');
      const expanded = item.classList.toggle('expanded');
      item.dataset.manualExpanded = expanded ? '1' : '0';
      btn.firstChild.textContent = expanded ? 'Hide details ' : 'Show details ';
    });
  });

  // Search + dropdown filters.
  const searchText = document.getElementById('search-text');
  const filterShow = document.getElementById('filter-show');
  const filterMaster = document.getElementById('filter-master');
  const filterLanguage = document.getElementById('filter-language');
  const filterPerformer = document.getElementById('filter-performer');
  const performerTagsEl = document.getElementById('performer-tags');
  const performerOptions = Array.from(document.querySelectorAll('#performer-options option')).map(o => o.value);
  const performerOptionsLower = performerOptions.map(p => p.toLowerCase());
  let performerTags = [];

  function renderPerformerTags() {
    performerTagsEl.innerHTML = '';
    performerTags.forEach((name, idx) => {
      const tag = document.createElement('span');
      tag.className = 'tag';
      tag.textContent = name;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'tag-remove';
      remove.textContent = '\u00d7';
      remove.setAttribute('aria-label', 'Remove ' + name);
      remove.addEventListener('click', () => {
        performerTags.splice(idx, 1);
        renderPerformerTags();
        applyFilters();
      });
      tag.appendChild(remove);
      performerTagsEl.appendChild(tag);
    });
  }

  function addPerformerTag(raw) {
    const name = raw.trim();
    if (name === '') return;
    const lower = name.toLowerCase();
    if (performerTags.some(t => t.toLowerCase() === lower)) return;
    // Prefer the datalist's canonical casing when the typed text matches one.
    const matchIdx = performerOptionsLower.indexOf(lower);
    performerTags.push(matchIdx !== -1 ? performerOptions[matchIdx] : name);
    renderPerformerTags();
    filterPerformer.value = '';
    applyFilters();
  }

  const suggestionsEl = document.getElementById('performer-suggestions');
  let activeSuggestion = -1;

  function closeSuggestions() {
    suggestionsEl.hidden = true;
    suggestionsEl.innerHTML = '';
    activeSuggestion = -1;
  }

  function renderSuggestions() {
    const q = filterPerformer.value.trim().toLowerCase();
    const taken = performerTags.map(t => t.toLowerCase());
    const matches = q === ''
      ? []
      : performerOptions.filter((name, i) => performerOptionsLower[i].includes(q) && !taken.includes(performerOptionsLower[i])).slice(0, 50);

    if (matches.length === 0) {
      closeSuggestions();
      return;
    }

    suggestionsEl.innerHTML = '';
    matches.forEach((name, idx) => {
      const li = document.createElement('li');
      li.textContent = name;
      li.className = idx === activeSuggestion ? 'active' : '';
      li.addEventListener('mousedown', (e) => {
        e.preventDefault();
        addPerformerTag(name);
        closeSuggestions();
      });
      suggestionsEl.appendChild(li);
    });
    suggestionsEl.hidden = false;
  }

  filterPerformer.addEventListener('input', () => {
    activeSuggestion = -1;
    renderSuggestions();
  });
  filterPerformer.addEventListener('focus', renderSuggestions);
  document.addEventListener('click', (e) => {
    if (!document.getElementById('performer-tag-input').contains(e.target)) {
      closeSuggestions();
    }
  });

  filterPerformer.addEventListener('keydown', (e) => {
    const items = Array.from(suggestionsEl.children);
    if (e.key === 'ArrowDown' && items.length > 0) {
      e.preventDefault();
      activeSuggestion = Math.min(activeSuggestion + 1, items.length - 1);
      renderSuggestions();
      items[activeSuggestion] && items[activeSuggestion].scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'ArrowUp' && items.length > 0) {
      e.preventDefault();
      activeSuggestion = Math.max(activeSuggestion - 1, 0);
      renderSuggestions();
      items[activeSuggestion] && items[activeSuggestion].scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (activeSuggestion >= 0 && items[activeSuggestion]) {
        addPerformerTag(items[activeSuggestion].textContent);
      } else {
        addPerformerTag(filterPerformer.value);
      }
      closeSuggestions();
    } else if (e.key === 'Escape') {
      closeSuggestions();
    } else if (e.key === 'Backspace' && filterPerformer.value === '' && performerTags.length > 0) {
      performerTags.pop();
      renderPerformerTags();
      applyFilters();
    }
  });

  function applyFilters() {
    const q = searchText.value.trim().toLowerCase();
    const show = filterShow.value.toLowerCase();
    const master = filterMaster.value.toLowerCase();
    const language = filterLanguage.value;
    const performerTerms = performerTags.map(p => p.toLowerCase());
    const active = q !== '' || show !== '' || master !== '' || language !== '' || performerTerms.length > 0;

    let anyVisible = false;

    items.forEach(item => {
      const matchesText = q === '' || (item.dataset.search || '').includes(q);
      const matchesShow = show === '' || (item.dataset.show || '').toLowerCase() === show;
      const matchesMaster = master === '' || (item.dataset.master || '').toLowerCase() === master;
      const matchesLanguage = language === '' || (item.dataset.languages || '||').includes('|' + language + '|');
      const itemPerformers = item.dataset.performers || '';
      const matchesPerformer = performerTerms.length === 0
        || performerTerms.some(term => itemPerformers.includes(term));
      const matches = matchesText && matchesShow && matchesMaster && matchesLanguage && matchesPerformer;

      item.style.display = matches ? '' : 'none';
      if (matches) anyVisible = true;

      item.querySelectorAll('.performer').forEach(span => {
        const name = span.textContent.trim().toLowerCase();
        const isMatch = performerTerms.length > 0 && performerTerms.some(term => name.includes(term));
        span.classList.toggle('performer-match', isMatch);
      });

      const toggle = item.querySelector('.expand-toggle');
      if (matches && active) {
        item.classList.add('expanded');
      } else {
        item.classList.toggle('expanded', item.dataset.manualExpanded === '1');
      }
      if (toggle) {
        const expanded = item.classList.contains('expanded');
        toggle.firstChild.textContent = expanded ? 'Hide details ' : 'Show details ';
      }
    });

    noResults.style.display = anyVisible ? 'none' : '';
  }

  [searchText, filterShow, filterMaster, filterLanguage].forEach(el => {
    el.addEventListener('input', applyFilters);
    el.addEventListener('change', applyFilters);
  });
})();
</script>
<?php render_foot(); ?>
