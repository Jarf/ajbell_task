<?php

declare(strict_types=1);

namespace App\Fund;

final readonly class Holding
{
    public function __construct(
        public string $name,
        public float $weighting,
    ) {
    }
}
