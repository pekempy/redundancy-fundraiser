<?php
declare(strict_types=1);

function money(int $cents): string
{
    return '$' . number_format($cents / 100, 2);
}

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function render_head(string $title): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . '</title>';
    echo '<link rel="stylesheet" href="assets/style.css">';
    echo '</head><body>';
}

function render_foot(): void
{
    echo '</body></html>';
}

function fundraiser_cutoff(): DateTimeImmutable
{
    static $cutoff = null;
    if ($cutoff === null) {
        $cutoff = new DateTimeImmutable('2027-01-01 00:00:00', new DateTimeZone('America/New_York'));
    }
    return $cutoff;
}

function fundraiser_is_open(?DateTimeImmutable $now = null): bool
{
    $now ??= new DateTimeImmutable('now', fundraiser_cutoff()->getTimezone());
    return $now < fundraiser_cutoff();
}

function require_fundraiser_open(?DateTimeImmutable $now = null): void
{
    if (fundraiser_is_open($now)) {
        return;
    }

    http_response_code(410);
    render_head('Fundraiser closed');
    echo '<main><section><h1>Fundraiser closed</h1><p>Orders closed at midnight on January 1, 2027, New York City time.</p>';
    echo '<p><a class="btn btn-secondary" href="index.php">Back to home</a></p></section></main>';
    render_foot();
    exit;
}

/** Extracts performer names from a "Name (Role), Name2 (Role2)" cast list, roles dropped. */
function extract_performers(?string $castList): array
{
    if (!$castList) {
        return [];
    }
    preg_match_all('/([^,()]+)\(/', $castList, $matches);
    $names = [];
    foreach ($matches[1] as $name) {
        $name = trim(rtrim(trim($name), '* '));
        if ($name !== '') {
            $names[] = $name;
        }
    }
    return array_values(array_unique($names));
}

/** Renders a cast list as safe HTML with each performer's name wrapped for highlighting. */
function render_cast(?string $castList): string
{
    if (!$castList) {
        return '';
    }
    $escaped = e($castList);
    return (string) preg_replace_callback('/(^|,\s*)([^,()]+)\(/', static function (array $m): string {
        $separator = $m[1];
        $name = rtrim(trim($m[2]), '* ');
        return $separator . '<span class="performer">' . $name . '</span> (';
    }, $escaped);
}

/**
 * Fixed moment this feature's baseline was set. Videos already in the catalog
 * before this point never get the "New in!" badge, even if first_seen_at
 * happens to fall inside the decay window below (e.g. from earlier test syncs).
 */
const NEW_BADGE_BASELINE = '2026-12-03 21:24:19';
const NEW_BADGE_DECAY_DAYS = 2;

/** True only for videos first synced after the baseline, within the decay window. */
function is_newly_added(string $firstSeenAt): bool
{
    $seen = strtotime($firstSeenAt);
    if ($seen === false) {
        return false;
    }
    return $seen > strtotime(NEW_BADGE_BASELINE)
        && $seen >= time() - NEW_BADGE_DECAY_DAYS * 24 * 60 * 60;
}
