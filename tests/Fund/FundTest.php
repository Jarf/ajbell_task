<?php

declare(strict_types=1);

namespace Tests\Fund;

use App\Fund\AssetAllocation;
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

    public function testEmptyCollectionsAreAllowed(): void
    {
        $fund = FundFactory::make(documents: [], assetAllocation: [], topHoldings: []);

        self::assertSame([], $fund->documents);
        self::assertSame([], $fund->assetAllocation);
        self::assertSame([], $fund->topHoldings);
    }
}
