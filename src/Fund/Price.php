<?php

declare(strict_types=1);

namespace App\Fund;

final readonly class Price
{
    public float $valueGbp;

    public function __construct(
        public float $value,
        public Currency $currency,
    ) {
        $this->valueGbp = match ($currency) {
            // Rounded to drop float noise: 146.588 / 100 = 1.4658799999999998.
            Currency::GBX => round($value / 100, 8),
            Currency::GBP => $value,
        };
    }
}
