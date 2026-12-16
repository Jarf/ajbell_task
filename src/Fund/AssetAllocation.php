<?php

declare(strict_types=1);

namespace App\Fund;

final readonly class AssetAllocation
{
    public function __construct(
        public string $label,
        public float $percentage,
    ) {
    }
}
