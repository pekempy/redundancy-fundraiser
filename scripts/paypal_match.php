<?php
declare(strict_types=1);

/**
 * Matches PayPal's own exported CSV (Activity -> All Transactions -> Download,
 * personal account, no API needed) against a plain list of "email<TAB>amount"
 * lines (e.g. pasted from the Orders sheet) by amount, to find the PayPal
 * display name + email behind each site order.
 *
 * Usage:
 *   php scripts/paypal_match.php paypal_export.csv orders.tsv
 *
 * orders.tsv: one order per line, "email<TAB>amount" (amount like 10 or 8.50).
 * PayPal's CSV column names vary slightly by export settings/locale, so this
 * matches loosely on any column containing "Name", "From Email", "Gross".
 */

[$csvPath, $ordersPath] = [$argv[1] ?? null, $argv[2] ?? null];
if (!$csvPath || !$ordersPath) {
    fwrite(STDERR, "Usage: php scripts/paypal_match.php paypal_export.csv orders.tsv\n");
    exit(1);
}

function find_col(array $header, string $needle): ?int
{
    foreach ($header as $i => $name) {
        if (stripos((string) $name, $needle) !== false) {
            return $i;
        }
    }
    return null;
}

$fh = fopen($csvPath, 'r');
if ($fh === false) {
    fwrite(STDERR, "Could not open {$csvPath}\n");
    exit(1);
}
$header = fgetcsv($fh);
$iName = find_col($header, 'Name');
$iEmail = find_col($header, 'From Email');
$iGross = find_col($header, 'Gross');
$iDate = find_col($header, 'Date');
if ($iName === null || $iEmail === null || $iGross === null) {
    fwrite(STDERR, "Couldn't find Name/From Email/Gross columns. Header was:\n" . implode(' | ', $header) . "\n");
    exit(1);
}

$payments = [];
while (($row = fgetcsv($fh)) !== false) {
    $gross = (float) str_replace(['$', ','], '', (string) ($row[$iGross] ?? '0'));
    if ($gross <= 0) {
        continue; // skip refunds/fees/negative rows
    }
    $payments[] = [
        'date' => $iDate !== null ? ($row[$iDate] ?? '') : '',
        'name' => $row[$iName] ?? '',
        'email' => $row[$iEmail] ?? '',
        'amount' => round($gross, 2),
    ];
}
fclose($fh);

$orders = [];
foreach (file($ordersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$email, $amount] = array_pad(explode("\t", trim($line)), 2, null);
    if ($email === null || $amount === null) {
        continue;
    }
    $orders[] = ['email' => trim($email), 'amount' => round((float) trim($amount), 2)];
}

printf("%-30s %8s  %-25s %-30s %s\n", 'Order email', 'Amount', 'PayPal name', 'PayPal email', 'Note');
foreach ($orders as $o) {
    $candidates = array_values(array_filter($payments, static fn($p) => abs($p['amount'] - $o['amount']) < 0.005));
    if (!$candidates) {
        printf("%-30s %8.2f  %-25s %-30s %s\n", $o['email'], $o['amount'], '-', '-', 'NO MATCHING PAYMENT AMOUNT');
        continue;
    }
    foreach ($candidates as $c) {
        $note = strcasecmp($c['email'], $o['email']) === 0 ? 'email matches' : '';
        printf("%-30s %8.2f  %-25s %-30s %s\n", $o['email'], $o['amount'], $c['name'], $c['email'], $note);
    }
}
