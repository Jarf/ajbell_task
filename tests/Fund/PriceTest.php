<?php

declare(strict_types=1);

namespace Tests\Fund;

use App\Fund\Currency;
use App\Fund\Price;
use PHPUnit\Framework\TestCase;

final class PriceTest extends TestCase
{
    public function testPencePriceIsConvertedToPounds(): void
    {
        self::assertSame(1.18561, (new Price(118.561, Currency::GBX))->valueGbp);
    }

    public function testConversionHasNoFloatNoise(): void
    {
        self::assertSame(1.46588, (new Price(146.588, Currency::GBX))->valueGbp);
    }

    public function testPoundPriceIsUnchanged(): void
    {
        self::assertSame(1.20138, (new Price(1.20138, Currency::GBP))->valueGbp);
    }

    public function testOriginalValueAndCurrencyAreKept(): void
    {
        $price = new Price(118.561, Currency::GBX);

        self::assertSame(118.561, $price->value);
        self::assertSame(Currency::GBX, $price->currency);
    }

    public function testZeroPriceStaysZeroInBothCurrencies(): void
    {
        self::assertSame(0.0, (new Price(0, Currency::GBX))->valueGbp);
        self::assertSame(0.0, (new Price(0, Currency::GBP))->valueGbp);
    }
}
