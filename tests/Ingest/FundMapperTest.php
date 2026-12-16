<?php

declare(strict_types=1);

namespace Tests\Ingest;

use App\Fund\AssetAllocation;
use App\Fund\Currency;
use App\Fund\Document;
use App\Fund\Fund;
use App\Fund\Holding;
use App\Ingest\FundMapper;
use App\Ingest\InvalidFundPayload;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FundMapperTest extends TestCase
{
    private const string REMOVE = '__remove__';

    #[DataProvider('sedols')]
    public function testEveryRealFixtureMaps(string $sedol): void
    {
        self::assertSame($sedol, $this->map(self::fixture($sedol), $sedol)->sedol);
    }

    /** @return iterable<string, array{string}> */
    public static function sedols(): iterable
    {
        foreach (['BYW8RV9', 'BYW8RX1', 'BYW8VG2', 'BN0S2V9'] as $sedol) {
            yield $sedol => [$sedol];
        }
    }

    public function testEveryFieldIsMapped(): void
    {
        $fetchedAt = new DateTimeImmutable('2026-12-16T10:00:00+00:00');

        $fund = (new FundMapper())->map(self::fixture('BYW8RV9'), 'BYW8RV9', $fetchedAt);

        self::assertSame('BYW8RV9', $fund->sedol);
        self::assertSame('VT AJ Bell Cautious I Acc', $fund->name);
        self::assertSame('Mixed Investment 0-35% Shares', $fund->sector);
        self::assertSame(118.561, $fund->price->value);
        self::assertSame(Currency::GBX, $fund->price->currency);
        self::assertSame('2024-06-04', $fund->lastPriceDate);
        self::assertSame(0.31, $fund->ongoingCharge);
        self::assertSame(4, $fund->analystRating);
        self::assertSame('Neutral', $fund->analystRatingLabel);
        self::assertSame(4, $fund->srri);
        self::assertStringStartsWith('The investment objective of the fund', $fund->objective);
        self::assertEquals($fetchedAt, $fund->fetchedAt);
        self::assertSame(
            ['Factsheet', 'KIID', 'Prospectus'],
            array_map(static fn (Document $d): string => $d->type, $fund->documents),
        );
        self::assertSame('511596587', $fund->documents[0]->id);
        self::assertStringStartsWith('https://doc.morningstar.com/', $fund->documents[0]->url);
        self::assertSame(
            ['Stock' => 25.53738, 'Bond' => 54.25369, 'Cash' => 19.69435, 'Other' => 1.00772, 'Property' => 0.0],
            array_combine(
                array_map(static fn (AssetAllocation $a): string => $a->label, $fund->assetAllocation),
                array_map(static fn (AssetAllocation $a): float => $a->percentage, $fund->assetAllocation),
            ),
        );
        self::assertCount(10, $fund->topHoldings);
        self::assertEquals(new Holding('Vanguard UK Invm Grd Bd Idx Ins Pl £ Acc', 16.0041), $fund->topHoldings[0]);
        self::assertSame(2.76007, $fund->topHoldings[9]->weighting);
    }

    #[DataProvider('variedValues')]
    public function testOtherRatingsAndChargesAreMappedUnchanged(int $rating, string $label, float $charge): void
    {
        $payload = self::fixture('BYW8RV9');
        $payload = self::change($payload, 'data.ratings.analystRating', $rating);
        $payload = self::change($payload, 'data.ratings.analystRatingLabel', $label);
        $payload = self::change($payload, 'data.quote.ongoingCharge', $charge);

        $fund = $this->map($payload);

        self::assertSame($rating, $fund->analystRating);
        self::assertSame($label, $fund->analystRatingLabel);
        self::assertSame($charge, $fund->ongoingCharge);
    }

    /** @return iterable<string, array{int, string, float}> */
    public static function variedValues(): iterable
    {
        yield 'low rating, high charge' => [1, 'Gold', 1.75];
        yield 'high rating, small charge' => [5, 'Negative', 0.06];
    }

    public function testNullSrriIsKept(): void
    {
        self::assertNull($this->map(self::fixture('BYW8RX1'), 'BYW8RX1')->srri);
    }

    public function testPoundAndPencePricesAreNormalised(): void
    {
        $pounds = $this->map(self::fixture('BN0S2V9'), 'BN0S2V9')->price;
        $pence = $this->map(self::fixture('BYW8RX1'), 'BYW8RX1')->price;

        self::assertSame(Currency::GBP, $pounds->currency);
        self::assertSame(1.20138, $pounds->valueGbp);
        self::assertSame(1.46588, $pence->valueGbp);
    }

    public function testIntegerZeroIsAValidNumber(): void
    {
        $payload = self::fixture('BYW8RV9');
        $payload = self::change($payload, 'data.quote.ongoingCharge', 0);
        $payload = self::change($payload, 'data.quote.lastPrice', 0);
        $payload = self::change($payload, 'data.portfolio.asset.0.value', 0);

        $fund = $this->map($payload);

        self::assertSame(0.0, $fund->ongoingCharge);
        self::assertSame(0.0, $fund->price->value);
        self::assertSame(0.0, $fund->assetAllocation[0]->percentage);
    }

    public function testEmptyListsAreAccepted(): void
    {
        $payload = self::fixture('BYW8RV9');
        $payload = self::change($payload, 'data.documents', []);
        $payload = self::change($payload, 'data.portfolio.asset', []);
        $payload = self::change($payload, 'data.portfolio.top10Holdings', []);

        $fund = $this->map($payload);

        self::assertSame([], $fund->documents);
        self::assertSame([], $fund->assetAllocation);
        self::assertSame([], $fund->topHoldings);
    }

    public function testNegativeWeightingsAreAccepted(): void
    {
        $payload = self::fixture('BYW8RV9');
        $payload = self::change($payload, 'data.portfolio.asset.2.value', -3.5);
        $payload = self::change($payload, 'data.portfolio.top10Holdings.0.weighting', -1.25);

        $fund = $this->map($payload);

        self::assertSame(-3.5, $fund->assetAllocation[2]->percentage);
        self::assertSame(-1.25, $fund->topHoldings[0]->weighting);
    }

    #[DataProvider('nonObjects')]
    public function testPayloadThatIsNotAnObjectIsRejected(mixed $payload): void
    {
        $this->expectException(InvalidFundPayload::class);
        $this->expectExceptionMessage('BYW8RV9: ');

        $this->map($payload);
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonObjects(): iterable
    {
        yield 'null' => [null];
        yield 'string' => ['<Error/>'];
        yield 'empty' => [[]];
    }

    #[DataProvider('invalidChanges')]
    public function testInvalidFieldIsRejected(string $path, mixed $value, ?string $reported = null): void
    {
        $payload = self::change(self::fixture('BYW8RV9'), $path, $value);

        $this->expectException(InvalidFundPayload::class);
        $this->expectExceptionMessage('BYW8RV9: ' . ($reported ?? $path) . ' ');

        $this->map($payload);
    }

    /** @return iterable<string, array{0: string, 1: mixed, 2?: string}> */
    public static function invalidChanges(): iterable
    {
        foreach (['data', 'data.quote', 'data.profile', 'data.ratings', 'data.documents', 'data.portfolio'] as $path) {
            yield "missing {$path}" => [$path, self::REMOVE];
        }

        $required = [
            'data.quote.marketCode', 'data.quote.name', 'data.quote.sectorName', 'data.quote.lastPrice',
            'data.quote.currency', 'data.quote.lastPriceDate', 'data.quote.ongoingCharge',
            'data.ratings.analystRating', 'data.ratings.analystRatingLabel', 'data.ratings.SRRI',
            'data.profile.objective', 'data.documents.0.id', 'data.documents.0.type', 'data.documents.0.url',
            'data.portfolio.asset', 'data.portfolio.asset.0.label', 'data.portfolio.asset.0.value',
            'data.portfolio.top10Holdings', 'data.portfolio.top10Holdings.0.name',
            'data.portfolio.top10Holdings.0.weighting',
        ];
        foreach ($required as $path) {
            yield "missing {$path}" => [$path, self::REMOVE];
        }

        yield 'null name' => ['data.quote.name', null];
        yield 'numeric string' => ['data.quote.ongoingCharge', '0.31'];
        yield 'infinite number' => ['data.quote.lastPrice', INF];
        yield 'float rating' => ['data.ratings.analystRating', 4.0];
        yield 'string srri' => ['data.ratings.SRRI', '4'];
        yield 'list that is an object' => ['data.documents', ['first' => []], 'data.documents'];
        yield 'list entry that is not an object' => ['data.documents.0', 'Factsheet'];
        yield 'empty string' => ['data.quote.name', ''];
        yield 'negative price' => ['data.quote.lastPrice', -0.01];
        yield 'negative charge' => ['data.quote.ongoingCharge', -1];
        yield 'unknown currency' => ['data.quote.currency', 'USD'];
        yield 'impossible date' => ['data.quote.lastPriceDate', '2024-02-30'];
        yield 'wrong date format' => ['data.quote.lastPriceDate', '04/06/2024'];
        yield 'srri below range' => ['data.ratings.SRRI', 0];
        yield 'srri above range' => ['data.ratings.SRRI', 8];
        yield 'another fund' => ['data.quote.marketCode', 'FUND:BYW8RX1'];
    }

    private function map(mixed $payload, string $sedol = 'BYW8RV9'): Fund
    {
        return (new FundMapper())->map($payload, $sedol, new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
    }

    /** @return array<mixed> */
    private static function fixture(string $sedol): array
    {
        $json = file_get_contents(__DIR__ . "/../fixtures/{$sedol}.json");
        self::assertIsString($json);
        $payload = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }

    /**
     * Returns a copy with the value at a dot path replaced, or removed.
     *
     * @param array<mixed> $payload
     *
     * @return array<mixed>
     */
    private static function change(array $payload, string $path, mixed $value): array
    {
        [$key, $rest] = explode('.', $path, 2) + [1 => null];

        if ($rest !== null) {
            $child = $payload[$key];
            self::assertIsArray($child);
            $payload[$key] = self::change($child, $rest, $value);
        } elseif ($value === self::REMOVE) {
            unset($payload[$key]);
        } else {
            $payload[$key] = $value;
        }

        return $payload;
    }
}
