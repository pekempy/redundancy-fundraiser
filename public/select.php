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

$payloadVideos = [];
$newCount = 0;

foreach ($videos as $v) {
    $show = (string) $v['show_name'];
    $master = (string) $v['master'];
    // Store values (not keys) so numeric titles like "1776" stay strings after deduplication.
    $shows[$show] = $show;
    $masters[$master] = $master;

    $videoPerformers = extract_performers($v['cast_list']);
    foreach ($videoPerformers as $performer) {
        $performers[$performer] = $performer;
    }

    $videoLanguages = [];
    foreach (explode(',', (string) $v['language']) as $language) {
        $language = trim($language);
        if ($language !== '') {
            $languageOptions[strtolower($language)] = $language;
            $videoLanguages[] = $language;
        }
    }

    $nftStatus = trim((string) $v['nft_status']);
    $hasNftStatus = $nftStatus !== '' && strtolower($nftStatus) !== 'none';
    $languageRaw = trim((string) $v['language']);
    $hasNonEnglish = $languageRaw !== '' && !in_array(strtolower($languageRaw), ['english', 'eng', 'en'], true);

    $flags = [];
    foreach ($videoLanguages as $videoLanguage) {
        $key = strtolower($videoLanguage);
        if (isset($languageFlagMap[$key])) {
            $flags[$key] = ['n' => $videoLanguage, 'e' => $languageFlagMap[$key]];
        }
    }

    $isNew = is_newly_added((string) $v['first_seen_at']);
    if ($isNew) {
        $newCount++;
    }

    $payloadVideos[] = [
        'id' => (string) $v['id'],
        'm' => $master,
        's' => $show,
        't' => (string) $v['tour'],
        'd' => (string) $v['date_text'],
        'p' => (int) $v['price_cents'],
        'nw' => $isNew ? 1 : 0,
        'nf' => $hasNftStatus ? $nftStatus : '',
        'lg' => $hasNonEnglish ? $languageRaw : '',
        'lgs' => array_values(array_map('strtolower', $videoLanguages)),
        'fl' => array_values($flags),
        'c' => (string) ($v['cast_list'] ?? ''),
        'pf' => array_values(array_map('strtolower', $videoPerformers)),
        'nt' => (string) ($v['notes'] ?? ''),
        'sc' => (string) ($v['screenshots_url'] ?? ''),
        'en' => (string) ($v['encora_url'] ?? ''),
    ];
}

$shows = array_values($shows);
$masters = array_values($masters);
$performers = array_values($performers);
$languages = array_values($languageOptions);
sort($languages, SORT_NATURAL | SORT_FLAG_CASE);
sort($shows, SORT_NATURAL | SORT_FLAG_CASE);
sort($masters, SORT_NATURAL | SORT_FLAG_CASE);
sort($performers, SORT_NATURAL | SORT_FLAG_CASE);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;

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
      <select id="filter-show" aria-label="Filter by show">
        <option value="">All shows (<?= count($shows) ?>)</option>
        <?php foreach ($shows as $show): ?>
          <option value="<?= e($show) ?>"><?= e($show) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="filter-master" aria-label="Filter by master">
        <option value="">All masters (<?= count($masters) ?>)</option>
        <?php foreach ($masters as $master): ?>
          <option value="<?= e($master) ?>"><?= e($master) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="filter-language" aria-label="Filter by language">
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
    </div>

    <form method="post" action="checkout.php" id="pick-form" data-paypal-handle="<?= e($paypalHandle) ?>">
      <input type="hidden" name="paypal_opened" id="paypal-opened-flag" value="0">
      <section>
        <div class="results-header">
          <h2>Available recordings</h2>
          <div class="results-controls">
            <span id="results-count" class="results-count"><?= count($payloadVideos) ?> recordings</span>
            <?php if ($newCount > 0): ?>
              <button type="button" class="filter-chip" id="toggle-new" aria-pressed="false">New in! (<?= $newCount ?>)</button>
            <?php endif; ?>
            <button type="button" class="filter-chip" id="toggle-selected" aria-pressed="false" hidden>Selected (0)</button>
            <button type="button" class="filter-chip filter-chip-clear" id="clear-filters" hidden>Clear filters</button>
          </div>
        </div>
        <noscript>
          <p class="error-box">JavaScript is required to browse and select recordings.</p>
        </noscript>
        <div class="video-list" id="video-list"></div>
        <p id="no-results" class="muted" hidden>No videos match your search.</p>
        <div class="load-more-bar" id="load-more-bar" hidden>
          <button type="button" class="btn btn-secondary load-more-btn" id="load-more-btn">Load more</button>
          <button type="button" class="btn btn-secondary load-more-btn" id="show-all-btn">Show all</button>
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

    <script type="application/json" id="videos-data"><?= json_encode($payloadVideos, $jsonFlags) ?></script>
    <script type="application/json" id="performers-data"><?= json_encode($performers, $jsonFlags) ?></script>
  <?php endif; ?>
</main>

<script>
(function () {
  const form = document.getElementById('pick-form');
  const dataEl = document.getElementById('videos-data');
  if (!form || !dataEl) return;

  const PAGE_SIZE = 60;
  const rawVideos = JSON.parse(dataEl.textContent || '[]');
  const performerOptions = JSON.parse(document.getElementById('performers-data')?.textContent || '[]');
  const performerOptionsLower = performerOptions.map((p) => p.toLowerCase());

  // Precompute lowercase search fields once so filtering 865+ items stays under ~2ms.
  const videos = rawVideos.map((v) => ({
    ...v,
    showLower: v.s.toLowerCase(),
    masterLower: v.m.toLowerCase(),
    search: [v.s, v.t, v.d, v.m, v.nf, v.c, v.nt].filter(Boolean).join(' ').toLowerCase(),
    hasDetails: Boolean(v.lg || v.c || v.nt || v.sc || v.en),
  }));
  const videoById = new Map(videos.map((v) => [v.id, v]));

  const listEl = document.getElementById('video-list');
  const noResultsEl = document.getElementById('no-results');
  const resultsCountEl = document.getElementById('results-count');
  const loadMoreBar = document.getElementById('load-more-bar');
  const loadMoreBtn = document.getElementById('load-more-btn');
  const showAllBtn = document.getElementById('show-all-btn');
  const countEl = document.getElementById('count');
  const totalEl = document.getElementById('total');
  const discountNoteEl = document.getElementById('discount-note');
  const submitBtn = document.getElementById('submit-btn');
  const agreementCheckbox = form.querySelector('#recording-rules');
  const paypalOpenedFlag = document.getElementById('paypal-opened-flag');
  const paypalHandle = form.dataset.paypalHandle;

  const searchText = document.getElementById('search-text');
  const filterShow = document.getElementById('filter-show');
  const filterMaster = document.getElementById('filter-master');
  const filterLanguage = document.getElementById('filter-language');
  const filterPerformer = document.getElementById('filter-performer');
  const performerTagsEl = document.getElementById('performer-tags');
  const suggestionsEl = document.getElementById('performer-suggestions');
  const toggleNewBtn = document.getElementById('toggle-new');
  const toggleSelectedBtn = document.getElementById('toggle-selected');
  const clearFiltersBtn = document.getElementById('clear-filters');

  const selectedIds = new Set();
  const manualExpanded = new Set();
  let performerTags = [];
  let onlyNew = false;
  let onlySelected = false;
  let activeSuggestion = -1;
  let currentTotalCents = 0;
  let filteredVideos = videos;
  let renderedCount = 0;

  function esc(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatMoney(cents) {
    return '$' + (cents / 100).toFixed(2);
  }

  function renderCastHtml(castList, performerTerms) {
    const escaped = esc(castList);
    return escaped.replace(/(^|,\s*)([^,()]+)\(/g, (_, sep, rawName) => {
      const name = rawName.trim().replace(/[* ]+$/, '');
      const lower = name.toLowerCase();
      const hit = performerTerms.length > 0 && performerTerms.some((t) => lower.includes(t));
      return sep + '<span class="performer' + (hit ? ' performer-match' : '') + '">' + name + '</span> (';
    });
  }

  function buildDetailsHtml(v, performerTerms) {
    let html = '';
    if (v.lg) html += '<div class="language"><strong>Language:</strong> ' + esc(v.lg) + '</div>';
    if (v.c) html += '<div class="cast"><strong>Cast:</strong> ' + renderCastHtml(v.c, performerTerms) + '</div>';
    if (v.nt) html += '<div class="notes"><strong>Notes:</strong> ' + esc(v.nt) + '</div>';
    if (v.sc || v.en) {
      html += '<div class="video-links">';
      if (v.sc) html += '<a class="btn-small" href="' + esc(v.sc) + '" target="_blank" rel="noopener">Screenshots</a>';
      if (v.en) {
        html += '<a class="icon-btn" href="' + esc(v.en) + '" target="_blank" rel="noopener" title="View on Encora">'
          + '<img src="https://encora.it/images/favicon.png" alt="Encora" width="16" height="16" loading="lazy" decoding="async">'
          + '</a>';
      }
      html += '</div>';
    }
    return html;
  }

  function shouldAutoExpand(v, performerTerms, matchCount) {
    if (manualExpanded.has(v.id)) return true;
    if (performerTerms.length > 0) return true;
    if (matchCount <= 25 && (searchText.value.trim() !== '' || filterShow.value !== '' || filterMaster.value !== '')) {
      return true;
    }
    return false;
  }

  function createVideoCard(v, performerTerms, matchCount) {
    const expanded = v.hasDetails && shouldAutoExpand(v, performerTerms, matchCount);
    const label = document.createElement('label');
    label.className = 'video-item' + (expanded ? ' expanded' : '');
    label.dataset.id = v.id;

    const heading = [v.s, v.t, v.d, v.m].filter((p) => p !== '').map(esc).join(' &middot; ');
    let inner = '<input type="checkbox" name="videos[]" value="' + esc(v.id) + '"' + (selectedIds.has(v.id) ? ' checked' : '') + '>'
      + '<div class="video-body">'
      + '<div class="video-top">'
      + '<span class="title">' + heading
      + (v.nw ? ' <span class="badge badge-new">New in!</span>' : '')
      + '</span>'
      + '<span class="price">' + formatMoney(v.p) + '</span>'
      + '</div>';

    if (v.nf) inner += '<div class="nft-status">' + esc(v.nf) + '</div>';

    if (v.hasDetails) {
      inner += '<button type="button" class="expand-toggle" aria-expanded="' + (expanded ? 'true' : 'false') + '">'
        + (expanded ? 'Hide details ' : 'Show details ')
        + '<span class="chevron">&#9662;</span></button>'
        + '<div class="video-details">' + (expanded ? buildDetailsHtml(v, performerTerms) : '') + '</div>';
    }

    if (v.fl.length > 0) {
      inner += '<div class="language-flags" role="group" aria-label="Recording language flags">';
      for (const flag of v.fl) {
        inner += '<span class="language-flag" role="img" aria-label="' + esc(flag.n) + '" title="' + esc(flag.n) + '">' + esc(flag.e) + '</span>';
      }
      inner += '</div>';
    }

    inner += '</div>';
    label.innerHTML = inner;
    if (expanded) label.dataset.detailsBuilt = '1';
    return label;
  }

  function updateLoadMore() {
    const remaining = filteredVideos.length - renderedCount;
    if (remaining > 0) {
      loadMoreBar.hidden = false;
      loadMoreBtn.textContent = 'Load ' + Math.min(PAGE_SIZE, remaining) + ' more (' + remaining + ' left)';
      showAllBtn.textContent = 'Show all ' + filteredVideos.length;
    } else {
      loadMoreBar.hidden = true;
    }
  }

  function appendNextChunk(count) {
    if (renderedCount >= filteredVideos.length) return;
    const performerTerms = performerTags.map((p) => p.toLowerCase());
    const end = Math.min(filteredVideos.length, renderedCount + count);
    const frag = document.createDocumentFragment();
    for (let i = renderedCount; i < end; i++) {
      frag.appendChild(createVideoCard(filteredVideos[i], performerTerms, filteredVideos.length));
    }
    listEl.appendChild(frag);
    renderedCount = end;
    updateLoadMore();
  }

  function renderList() {
    listEl.textContent = '';
    renderedCount = 0;
    const total = videos.length;
    const matched = filteredVideos.length;
    resultsCountEl.textContent = matched === total
      ? total + ' recordings'
      : matched + ' of ' + total + ' recordings';
    noResultsEl.hidden = matched > 0;
    appendNextChunk(PAGE_SIZE);
  }

  function bulkDiscountRate(count) {
    if (count >= 10) return 0.20;
    if (count >= 5) return 0.10;
    return 0;
  }

  function updateSummary() {
    let subtotalCents = 0;
    for (const id of selectedIds) {
      const v = videoById.get(id);
      if (v) subtotalCents += v.p;
    }
    const count = selectedIds.size;
    const rate = bulkDiscountRate(count);
    let totalCents = subtotalCents;
    let discountCents = 0;
    if (rate > 0) {
      const rawTotalCents = subtotalCents * (1 - rate);
      totalCents = Math.ceil(rawTotalCents / 100) * 100;
      discountCents = subtotalCents - totalCents;
    }
    currentTotalCents = totalCents;

    countEl.textContent = String(count);
    totalEl.textContent = formatMoney(totalCents);
    discountNoteEl.textContent = discountCents > 0
      ? '(' + Math.round(rate * 100) + '% bulk discount, -' + formatMoney(discountCents) + ')'
      : '';
    submitBtn.hidden = !agreementCheckbox.checked;
    submitBtn.disabled = count === 0;

    toggleSelectedBtn.hidden = count === 0 && !onlySelected;
    toggleSelectedBtn.textContent = 'Selected (' + count + ')';
    toggleSelectedBtn.setAttribute('aria-pressed', onlySelected ? 'true' : 'false');
    if (count === 0 && onlySelected) {
      onlySelected = false;
      toggleSelectedBtn.hidden = true;
      toggleSelectedBtn.setAttribute('aria-pressed', 'false');
      applyFilters();
    }
  }

  // Event delegation: 2 listeners total instead of 1,700+ per-card listeners.
  listEl.addEventListener('change', (e) => {
    const cb = e.target;
    if (!(cb instanceof HTMLInputElement) || cb.name !== 'videos[]') return;
    if (cb.checked) selectedIds.add(cb.value);
    else selectedIds.delete(cb.value);
    updateSummary();
  });

  listEl.addEventListener('click', (e) => {
    const btn = e.target instanceof Element ? e.target.closest('.expand-toggle') : null;
    if (!btn) return;
    e.preventDefault();
    const item = btn.closest('.video-item');
    if (!item) return;
    const id = item.dataset.id || '';
    const expanded = item.classList.toggle('expanded');
    if (expanded) {
      manualExpanded.add(id);
      if (item.dataset.detailsBuilt !== '1') {
        const v = videoById.get(id);
        const detailsEl = item.querySelector('.video-details');
        if (v && detailsEl) {
          detailsEl.innerHTML = buildDetailsHtml(v, performerTags.map((p) => p.toLowerCase()));
          item.dataset.detailsBuilt = '1';
        }
      }
    } else {
      manualExpanded.delete(id);
    }
    btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    btn.firstChild.textContent = expanded ? 'Hide details ' : 'Show details ';
  });

  agreementCheckbox.addEventListener('change', updateSummary);

  loadMoreBtn.addEventListener('click', () => appendNextChunk(PAGE_SIZE));
  showAllBtn.addEventListener('click', () => appendNextChunk(filteredVideos.length - renderedCount));

  // Auto-load next batch as the user scrolls near the bottom of the list.
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting) && renderedCount < filteredVideos.length) {
        appendNextChunk(PAGE_SIZE);
      }
    }, { rootMargin: '400px 0px' });
    io.observe(loadMoreBar);
  }

  // Submit via fetch so beforeunload only warns while the request is in flight.
  let submitInFlight = false;
  window.addEventListener('beforeunload', (e) => {
    if (submitInFlight) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (submitInFlight || selectedIds.size === 0) return;
    submitInFlight = true;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Submitting...';

    const amount = (currentTotalCents / 100).toFixed(2);
    const paypalUrl = 'https://paypal.me/' + paypalHandle + '/' + amount;
    window.open(paypalUrl, '_blank', 'noopener');
    paypalOpenedFlag.value = '1';

    const fd = new FormData(form);
    // Include every selected video even if currently hidden by filters or pagination.
    fd.delete('videos[]');
    for (const id of selectedIds) fd.append('videos[]', id);

    fetch(form.action, { method: 'POST', body: fd })
      .then((response) => response.text())
      .then((html) => {
        submitInFlight = false;
        document.open();
        document.write(html);
        document.close();
      })
      .catch(() => {
        submitInFlight = false;
        submitBtn.disabled = false;
        submitBtn.textContent = 'Donate via PayPal';
        alert('Could not reach the server. Check your connection and try again - nothing has been recorded yet.');
      });
  });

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
    if (performerTags.some((t) => t.toLowerCase() === lower)) return;
    const matchIdx = performerOptionsLower.indexOf(lower);
    performerTags.push(matchIdx !== -1 ? performerOptions[matchIdx] : name);
    renderPerformerTags();
    filterPerformer.value = '';
    applyFilters();
  }

  function closeSuggestions() {
    suggestionsEl.hidden = true;
    suggestionsEl.innerHTML = '';
    activeSuggestion = -1;
  }

  function renderSuggestions() {
    const q = filterPerformer.value.trim().toLowerCase();
    const taken = new Set(performerTags.map((t) => t.toLowerCase()));
    const matches = [];
    if (q !== '') {
      for (let i = 0; i < performerOptions.length && matches.length < 50; i++) {
        if (performerOptionsLower[i].includes(q) && !taken.has(performerOptionsLower[i])) {
          matches.push(performerOptions[i]);
        }
      }
    }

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
      items[activeSuggestion]?.scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'ArrowUp' && items.length > 0) {
      e.preventDefault();
      activeSuggestion = Math.max(activeSuggestion - 1, 0);
      renderSuggestions();
      items[activeSuggestion]?.scrollIntoView({ block: 'nearest' });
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
    const performerTerms = performerTags.map((p) => p.toLowerCase());

    const hasFilter = q !== '' || show !== '' || master !== '' || language !== '' || performerTerms.length > 0 || onlyNew || onlySelected;
    clearFiltersBtn.hidden = !hasFilter;

    if (!hasFilter) {
      filteredVideos = videos;
    } else {
      filteredVideos = videos.filter((v) => {
        if (onlySelected && !selectedIds.has(v.id)) return false;
        if (onlyNew && !v.nw) return false;
        if (show !== '' && v.showLower !== show) return false;
        if (master !== '' && v.masterLower !== master) return false;
        if (language !== '' && !v.lgs.includes(language)) return false;
        if (q !== '' && !v.search.includes(q)) return false;
        if (performerTerms.length > 0 && !performerTerms.some((term) => v.pf.some((p) => p.includes(term)))) return false;
        return true;
      });
    }
    renderList();
  }

  let searchTimer = 0;
  searchText.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 110);
  });
  [filterShow, filterMaster, filterLanguage].forEach((el) => el.addEventListener('change', applyFilters));

  if (toggleNewBtn) {
    toggleNewBtn.addEventListener('click', () => {
      onlyNew = !onlyNew;
      toggleNewBtn.setAttribute('aria-pressed', onlyNew ? 'true' : 'false');
      applyFilters();
    });
  }
  toggleSelectedBtn.addEventListener('click', () => {
    onlySelected = !onlySelected;
    toggleSelectedBtn.setAttribute('aria-pressed', onlySelected ? 'true' : 'false');
    applyFilters();
  });
  clearFiltersBtn.addEventListener('click', () => {
    searchText.value = '';
    filterShow.value = '';
    filterMaster.value = '';
    filterLanguage.value = '';
    filterPerformer.value = '';
    performerTags = [];
    onlyNew = false;
    onlySelected = false;
    if (toggleNewBtn) toggleNewBtn.setAttribute('aria-pressed', 'false');
    toggleSelectedBtn.setAttribute('aria-pressed', 'false');
    renderPerformerTags();
    applyFilters();
  });

  updateSummary();
  renderList();
})();
</script>
<?php render_foot(); ?>
