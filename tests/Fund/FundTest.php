<?php

declare(strict_types=1);

namespace Tests\Fund;

use App\Fund\AssetAllocation;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\FundFactory;

final class FundTest extends TestCase
{
    public function testNullSrriStaysNull(): void
    {
        self::assertNull(FundFactory::make(srri: null)->srri);
    }

    public function testZeroChargeAndRatingAreKept(): void
    {
        $fund = FundFactory::make(ongoingCharge: 0, analystRating: 0);

        self::assertSame(0.0, $fund->ongoingCharge);
        self::assertSame(0, $fund->analystRating);
    }

    public function testIntegerZeroAllocationBecomesFloat(): void
    {
        self::assertSame(0.0, (new AssetAllocation('Property', 0))->percentage);
    }

    public function testFetchedAtIsUtcWithoutMicroseconds(): void
    {
        $fund = FundFactory::make(fetchedAt: new DateTimeImmutable('2026-01-01T10:30:45.123456+01:00'));

        self::assertSame('2026-01-01T09:30:45.000000+00:00', $fund->fetchedAt->format('Y-m-d\TH:i:s.uP'));
    }

    public function testEmptyCollectionsAreAllowed(): void
    {
        $fund = FundFactory::make(documents: [], assetAllocation: [], topHoldings: []);

        self::assertSame([], $fund->documents);
        self::assertSame([], $fund->assetAllocation);
        self::assertSame([], $fund->topHoldings);
    }
}
