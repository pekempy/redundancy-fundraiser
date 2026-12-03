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

    if ($rate <= 0.0) {
        return [
            'rate' => 0.0,
            'subtotal_cents' => $subtotalCents,
            'discount_cents' => 0,
            'total_cents' => $subtotalCents,
        ];
    }

    $rawTotalCents = $subtotalCents * (1 - $rate);
    // Round the discounted total up to the nearest whole dollar.
    $totalCents = (int) (ceil($rawTotalCents / 100) * 100);
    $discountCents = $subtotalCents - $totalCents;

    return [
        'rate' => $rate,
        'subtotal_cents' => $subtotalCents,
        'discount_cents' => $discountCents,
        'total_cents' => $totalCents,
    ];
}
