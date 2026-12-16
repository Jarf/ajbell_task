<?php

declare(strict_types=1);

namespace App\Fund;

use DateTimeImmutable;
use DateTimeZone;

final readonly class Fund
{
    /** UTC, whole seconds. */
    public DateTimeImmutable $fetchedAt;

    /**
     * @param string                $lastPriceDate YYYY-MM-DD
     * @param list<Document>        $documents
     * @param list<AssetAllocation> $assetAllocation
     * @param list<Holding>         $topHoldings     in rank order
     */
    public function __construct(
        public string $sedol,
        public string $name,
        public string $sector,
        public Price $price,
        public string $lastPriceDate,
        public float $ongoingCharge,
        public int $analystRating,
        public string $analystRatingLabel,
        public ?int $srri,
        public string $objective,
        public array $documents,
        public array $assetAllocation,
        public array $topHoldings,
        DateTimeImmutable $fetchedAt,
    ) {
        // Normalised here so every repository stores and compares the same value.
        $utc = $fetchedAt->setTimezone(new DateTimeZone('UTC'));
        $this->fetchedAt = $utc->setTime((int) $utc->format('H'), (int) $utc->format('i'), (int) $utc->format('s'));
    }
}
