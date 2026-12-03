<?php
declare(strict_types=1);

/** 5+ videos: 10% off the subtotal. 10+ videos: 20% off. */
function bulk_discount_rate(int $itemCount): float
{
    if ($itemCount >= 10) {
        return 0.20;
    }
    if ($itemCount >= 5) {
        return 0.10;
    }
    return 0.0;
}

/** @return array{rate: float, subtotal_cents: int, discount_cents: int, total_cents: int} */
function apply_bulk_discount(int $itemCount, int $subtotalCents): array
{
    $rate = bulk_discount_rate($itemCount);
    $discountCents = (int) round($subtotalCents * $rate);

    return [
        'rate' => $rate,
        'subtotal_cents' => $subtotalCents,
        'discount_cents' => $discountCents,
        'total_cents' => $subtotalCents - $discountCents,
    ];
}
