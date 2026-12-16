<?php

declare(strict_types=1);

namespace Tests;

use App\Fund\AssetAllocation;
use App\Fund\Currency;
use App\Fund\Document;
use App\Fund\Fund;
use App\Fund\Holding;
use App\Fund\Price;
use DateTimeImmutable;

/** Builds a valid Fund; tests override only the fields they care about. */
final class FundFactory
{
    /**
     * @param list<Document>        $documents
     * @param list<AssetAllocation> $assetAllocation
     * @param list<Holding>         $topHoldings
     */
    public static function make(
        string $sedol = 'BYW8RV9',
        string $name = 'Test Fund',
        string $sector = 'Flexible Investment',
        ?Price $price = null,
        string $lastPriceDate = '2024-06-04',
        float $ongoingCharge = 0.31,
        int $analystRating = 4,
        string $analystRatingLabel = 'Neutral',
        ?int $srri = 4,
        string $objective = 'Long-term capital growth.',
        array $documents = [],
        array $assetAllocation = [],
        array $topHoldings = [],
        ?DateTimeImmutable $fetchedAt = null,
    ): Fund {
        return new Fund(
            $sedol,
            $name,
            $sector,
            $price ?? new Price(118.561, Currency::GBX),
            $lastPriceDate,
            $ongoingCharge,
            $analystRating,
            $analystRatingLabel,
            $srri,
            $objective,
            $documents,
            $assetAllocation,
            $topHoldings,
            $fetchedAt ?? new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
        );
    }
}
