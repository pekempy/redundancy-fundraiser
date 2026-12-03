<?php
declare(strict_types=1);

function money(int $cents): string
{
    return '$' . number_format($cents / 100, 2);
}

function e(?string $value): string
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
