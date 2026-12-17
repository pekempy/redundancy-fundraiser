<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Fetch and parse the video list CSV. Column order is read from the header
 * row by name, so the sheet's column order can change without breaking this.
 *
 * @return array<int, array{id:string, master:string, show_name:string, tour:string,
 *   date_text:string, language:string, price_cents:int, screenshots_url:string,
 *   encora_url:string, notes:string, nft_status:string, cast_list:string}>
 */
function fetch_sheet_videos(string $csvUrl, int $defaultPriceCents): array
{
    $context = stream_context_create(['http' => ['timeout' => 20]]);
    $csv = file_get_contents($csvUrl, false, $context);
    if ($csv === false) {
        throw new RuntimeException("Could not fetch sheet CSV from {$csvUrl}");
    }
    return parse_sheet_csv($csv, $defaultPriceCents);
}

/** @return array<int, array<string, mixed>> */
function parse_sheet_csv(string $csv, int $defaultPriceCents): array
{
    $tmp = fopen('php://temp', 'r+');
    fwrite($tmp, $csv);
    rewind($tmp);

    $header = fgetcsv($tmp, 0, ',', '"', '');
    if ($header === false) {
        fclose($tmp);
        return [];
    }

    $col = [];
    foreach ($header as $i => $name) {
        $col[strtolower(trim((string) $name))] = $i;
    }

    $need = static fn(string $key): ?int => $col[$key] ?? null;
    $iMaster = $need('master');
    $iShow = $need('show');
    $iTour = $need('tour');
    $iDate = $need('date');
    $iPrice = $need('price');
    $iScreenshots = $need('screenshots');
    $iEncora = $need('encora');
    $iNotes = $need('notes');
    $iNftStatus = $need('nft status');
    $iCast = $need('cast');
    $iLanguage = $need('language');

    $videos = [];
    while (($row = fgetcsv($tmp, 0, ',', '"', '')) !== false) {
        $get = static function (?int $idx) use ($row): string {
            if ($idx === null || !array_key_exists($idx, $row)) {
                return '';
            }
            return trim((string) $row[$idx]);
        };

        $master = $get($iMaster);
        $show = $get($iShow);
        if ($master === '' || $show === '') {
            continue; // skip blank/malformed rows
        }

        $tour = $get($iTour);
        $date = $get($iDate);
        $priceCents = parse_price_cents($get($iPrice), $defaultPriceCents);

        $videos[] = [
            'id' => sheet_video_id($master, $show, $tour, $date),
            'master' => $master,
            'show_name' => $show,
            'tour' => $tour,
            'date_text' => $date,
            'language' => $get($iLanguage),
            'price_cents' => $priceCents,
            'screenshots_url' => $get($iScreenshots),
            'encora_url' => $get($iEncora),
            'notes' => $get($iNotes),
            'nft_status' => $get($iNftStatus),
            'cast_list' => $get($iCast),
        ];
    }

    fclose($tmp);
    return $videos;
}

function sheet_video_id(string $master, string $show, string $tour, string $date): string
{
    return sha1(strtolower("{$master}|{$show}|{$tour}|{$date}"));
}

function parse_price_cents(string $raw, int $defaultCents): int
{
    $raw = trim($raw);
    if ($raw === '') {
        return $defaultCents;
    }
    $numeric = preg_replace('/[^0-9.]/', '', $raw);
    if ($numeric === '' || $numeric === null) {
        return $defaultCents;
    }
    return (int) round(((float) $numeric) * 100);
}
