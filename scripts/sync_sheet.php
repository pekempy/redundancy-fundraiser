<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/sheet.php';

$csvUrl = env('SHEET_CSV_URL');
if (!$csvUrl) {
    fwrite(STDERR, "SHEET_CSV_URL is not set.\n");
    exit(1);
}

$defaultPriceCents = (int) env('DEFAULT_PRICE_CENTS', '1000');

try {
    $videos = fetch_sheet_videos($csvUrl, $defaultPriceCents);
} catch (Throwable $e) {
    fwrite(STDERR, 'Sync failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$pdo = db();
$pdo->beginTransaction();

$pdo->exec('UPDATE videos SET active = 0');

$stmt = $pdo->prepare('
    INSERT INTO videos (id, master, show_name, tour, date_text, language, price_cents, screenshots_url, encora_url, notes, nft_status, cast_list, active, first_seen_at, updated_at)
    VALUES (:id, :master, :show, :tour, :date, :language, :price, :screenshots, :encora, :notes, :nft_status, :cast_list, 1, :updated, :updated)
    ON CONFLICT(id) DO UPDATE SET
        master = excluded.master,
        show_name = excluded.show_name,
        tour = excluded.tour,
        language = excluded.language,
        date_text = excluded.date_text,
        price_cents = excluded.price_cents,
        screenshots_url = excluded.screenshots_url,
        encora_url = excluded.encora_url,
        notes = excluded.notes,
        nft_status = excluded.nft_status,
        cast_list = excluded.cast_list,
        active = 1,
        updated_at = excluded.updated_at
');

$now = gmdate('Y-m-d H:i:s');
foreach ($videos as $v) {
    $stmt->execute([
        'id' => $v['id'],
        'master' => $v['master'],
        'show' => $v['show_name'],
        'tour' => $v['tour'],
        'date' => $v['date_text'],
        'language' => $v['language'],
        'price' => $v['price_cents'],
        'screenshots' => $v['screenshots_url'],
        'encora' => $v['encora_url'],
        'notes' => $v['notes'],
        'nft_status' => $v['nft_status'],
        'cast_list' => $v['cast_list'],
        'updated' => $now,
    ]);
}

$pdo->commit();

printf("Synced %d videos at %s\n", count($videos), $now);
