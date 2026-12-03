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
