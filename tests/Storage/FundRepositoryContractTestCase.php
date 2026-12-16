<?php

declare(strict_types=1);

namespace Tests\Storage;

use App\Fund\AssetAllocation;
use App\Fund\Currency;
use App\Fund\Document;
use App\Fund\FundRepository;
use App\Fund\Holding;
use App\Fund\Price;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\FundFactory;

/** Behaviour every FundRepository must share. */
abstract class FundRepositoryContractTestCase extends TestCase
{
    abstract protected function createRepository(): FundRepository;

    public function testSavedFundIsFoundWithEveryFieldAndListsInOrder(): void
    {
        $repository = $this->createRepository();
        $fund = FundFactory::make(
            sedol: 'BN0S2V9',
            price: new Price(1.20138, Currency::GBP),
            srri: 5,
            documents: [
                new Document('2', 'KIID', 'https://example.test/kiid'),
                new Document('1', 'Factsheet', 'https://example.test/factsheet'),
            ],
            assetAllocation: [new AssetAllocation('Stock', 85.27585), new AssetAllocation('Bond', 10.89832)],
            topHoldings: [new Holding('Zeta £ Acc', 16.0041), new Holding('Alpha', 7.98883)],
        );

        $repository->save($fund);

        self::assertEquals($fund, $repository->findBySedol('BN0S2V9'));
    }

    public function testNullSrriAndZerosKeepTheirTypes(): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(
            price: new Price(0, Currency::GBX),
            ongoingCharge: 0,
            analystRating: 0,
            srri: null,
            assetAllocation: [new AssetAllocation('Property', 0)],
        ));

        $found = $repository->findBySedol('BYW8RV9');

        self::assertNotNull($found);
        self::assertNull($found->srri);
        self::assertSame(0.0, $found->price->value);
        self::assertSame(0.0, $found->ongoingCharge);
        self::assertSame(0, $found->analystRating);
        self::assertSame(0.0, $found->assetAllocation[0]->percentage);
    }

    public function testUnknownSedolReturnsNull(): void
    {
        $repository = $this->createRepository();
        self::assertNull($repository->findBySedol('NOPE000'));

        $repository->save(FundFactory::make());

        self::assertNull($repository->findBySedol('NOPE000'));
    }

    public function testSavingTheSameSedolReplacesTheWholeRecord(): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(
            name: 'Old',
            documents: [new Document('1', 'KIID', 'u1'), new Document('2', 'Factsheet', 'u2')],
            assetAllocation: [new AssetAllocation('Stock', 1), new AssetAllocation('Bond', 2)],
            topHoldings: [new Holding('A', 1), new Holding('B', 2)],
        ));
        $replacement = FundFactory::make(
            name: 'New',
            srri: null,
            documents: [new Document('3', 'Prospectus', 'u3')],
        );

        $repository->save($replacement);

        self::assertEquals($replacement, $repository->findBySedol('BYW8RV9'));
    }

    public function testSavingOneFundLeavesOthersUnchanged(): void
    {
        $repository = $this->createRepository();
        $first = FundFactory::make(sedol: 'BYW8RV9', documents: [new Document('1', 'KIID', 'u1')]);
        $repository->save($first);

        $repository->save(FundFactory::make(sedol: 'BYW8RX1', name: 'Other'));

        self::assertEquals($first, $repository->findBySedol('BYW8RV9'));
    }

    public function testLastRefreshedAtIsNullWhenEmpty(): void
    {
        self::assertNull($this->createRepository()->lastRefreshedAt());
    }

    public function testLastRefreshedAtIsTheNewestWhateverTheSaveOrder(): void
    {
        $repository = $this->createRepository();
        $newest = new DateTimeImmutable('2026-03-01T00:00:00+00:00');
        $repository->save(FundFactory::make(sedol: 'AAA', fetchedAt: new DateTimeImmutable('2026-02-01T00:00:00+00:00')));
        $repository->save(FundFactory::make(sedol: 'BBB', fetchedAt: $newest));
        $repository->save(FundFactory::make(sedol: 'CCC', fetchedAt: new DateTimeImmutable('2026-01-01T00:00:00+00:00')));

        self::assertEquals($newest, $repository->lastRefreshedAt());
    }

    public function testLastRefreshedAtComparesInstantsNotLocalTimes(): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(sedol: 'AAA', fetchedAt: new DateTimeImmutable('2026-01-01T10:30:00+01:00')));
        $repository->save(FundFactory::make(sedol: 'BBB', fetchedAt: new DateTimeImmutable('2026-01-01T10:00:00+00:00')));

        self::assertSame(
            '2026-01-01T10:00:00+00:00',
            $repository->lastRefreshedAt()?->format(DATE_ATOM),
        );
    }
}
