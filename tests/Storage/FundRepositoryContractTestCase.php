<?php

declare(strict_types=1);

namespace Tests\Storage;

use App\Fund\AssetAllocation;
use App\Fund\Currency;
use App\Fund\Document;
use App\Fund\Fund;
use App\Fund\FundFilter;
use App\Fund\FundPage;
use App\Fund\FundRepository;
use App\Fund\FundSort;
use App\Fund\Holding;
use App\Fund\Price;
use App\Fund\SortOrder;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testNoFiltersReturnsEveryFundByName(): void
    {
        $page = $this->seeded()->search(new FundFilter());

        self::assertSame(['BBB0002', 'DDD0004', 'CCC0003', 'AAA0001'], $this->sedols($page));
        self::assertSame(4, $page->total);
    }

    /** @param list<string> $expected */
    #[DataProvider('filters')]
    public function testFilter(FundFilter $filter, array $expected): void
    {
        $page = $this->seeded()->search($filter);

        self::assertSame($expected, $this->sedols($page));
        self::assertSame(count($expected), $page->total);
    }

    /** @return iterable<string, array{FundFilter, list<string>}> */
    public static function filters(): iterable
    {
        yield 'charge includes the boundary' => [
            new FundFilter(maxOngoingCharge: 0.31), ['BBB0002', 'CCC0003'],
        ];
        yield 'zero charge' => [new FundFilter(maxOngoingCharge: 0), ['CCC0003']];
        yield 'rating' => [new FundFilter(analystRating: 4), ['BBB0002']];
        yield 'zero rating' => [new FundFilter(analystRating: 0), ['CCC0003']];
        yield 'srri' => [new FundFilter(srri: 5), ['AAA0001']];
        yield 'srri with no match, null not included' => [new FundFilter(srri: 1), []];
        yield 'sector ignores case' => [new FundFilter(sector: 'flexible investment'), ['AAA0001']];
        yield 'partial sector' => [new FundFilter(sector: 'Flexible'), []];
        yield 'wildcard sector' => [new FundFilter(sector: '%'), []];
        yield 'combined, all match' => [new FundFilter(maxOngoingCharge: 0.5, srri: 3), ['BBB0002']];
        yield 'combined, one fails' => [new FundFilter(maxOngoingCharge: 0.1, srri: 3), []];
    }

    /** @param list<string> $ascending
     *  @param list<string> $descending */
    #[DataProvider('sorts')]
    public function testSort(FundSort $sort, array $ascending, array $descending): void
    {
        $repository = $this->seeded();

        self::assertSame($ascending, $this->sedols($repository->search(new FundFilter(sort: $sort))));
        self::assertSame(
            $descending,
            $this->sedols($repository->search(new FundFilter(sort: $sort, order: SortOrder::Desc))),
        );
    }

    /** @return iterable<string, array{FundSort, list<string>, list<string>}> */
    public static function sorts(): iterable
    {
        $rows = [
            [FundSort::Name, ['BBB0002', 'DDD0004', 'CCC0003', 'AAA0001'], ['AAA0001', 'CCC0003', 'DDD0004', 'BBB0002']],
            [FundSort::OngoingCharge, ['CCC0003', 'BBB0002', 'AAA0001', 'DDD0004'], ['DDD0004', 'AAA0001', 'BBB0002', 'CCC0003']],
            [FundSort::AnalystRating, ['CCC0003', 'AAA0001', 'BBB0002', 'DDD0004'], ['DDD0004', 'BBB0002', 'AAA0001', 'CCC0003']],
            // CCC0003 has no SRRI: last in both directions.
            [FundSort::Srri, ['BBB0002', 'AAA0001', 'DDD0004', 'CCC0003'], ['DDD0004', 'AAA0001', 'BBB0002', 'CCC0003']],
            [FundSort::Price, ['DDD0004', 'BBB0002', 'AAA0001', 'CCC0003'], ['CCC0003', 'AAA0001', 'BBB0002', 'DDD0004']],
            [FundSort::Sector, ['CCC0003', 'AAA0001', 'DDD0004', 'BBB0002'], ['BBB0002', 'DDD0004', 'AAA0001', 'CCC0003']],
        ];

        foreach ($rows as $row) {
            yield $row[0]->value => $row;
        }
    }

    #[DataProvider('orders')]
    public function testNullSrriSortsLast(SortOrder $order): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(sedol: 'AAA0001', srri: null));
        $repository->save(FundFactory::make(sedol: 'BBB0002', srri: 1));
        $repository->save(FundFactory::make(sedol: 'CCC0003', srri: 7));

        $sedols = $this->sedols($repository->search(new FundFilter(sort: FundSort::Srri, order: $order)));

        self::assertSame('AAA0001', $sedols[2]);
    }

    #[DataProvider('orders')]
    public function testTiesAreBrokenBySedolAscending(SortOrder $order): void
    {
        $repository = $this->createRepository();
        foreach (['B000002', '0000003', 'B000001'] as $sedol) {
            $repository->save(FundFactory::make(sedol: $sedol, srri: null));
        }

        foreach (FundSort::cases() as $sort) {
            self::assertSame(
                ['0000003', 'B000001', 'B000002'],
                $this->sedols($repository->search(new FundFilter(sort: $sort, order: $order))),
                $sort->value,
            );
        }
    }

    /** @return iterable<string, array{SortOrder}> */
    public static function orders(): iterable
    {
        yield 'asc' => [SortOrder::Asc];
        yield 'desc' => [SortOrder::Desc];
    }

    public function testNameSortIgnoresCase(): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(sedol: 'AAA0001', name: 'Banana'));
        $repository->save(FundFactory::make(sedol: 'BBB0002', name: 'apple'));

        self::assertSame(['BBB0002', 'AAA0001'], $this->sedols($repository->search(new FundFilter())));
    }

    public function testPagesSplitTheSortedResults(): void
    {
        $repository = $this->seeded();

        $first = $repository->search(new FundFilter(perPage: 3));
        $second = $repository->search(new FundFilter(page: 2, perPage: 3));

        self::assertSame(['BBB0002', 'DDD0004', 'CCC0003'], $this->sedols($first));
        self::assertSame(['AAA0001'], $this->sedols($second));
        self::assertSame(4, $second->total);
        self::assertSame(2, $second->totalPages());
        self::assertSame(2, $second->page);
        self::assertSame(3, $second->perPage);
    }

    public function testPagePastTheEndIsEmptyButKeepsTheTotal(): void
    {
        $repository = $this->seeded();

        foreach ([2, PHP_INT_MAX] as $number) {
            $page = $repository->search(new FundFilter(page: $number));

            self::assertSame([], $page->funds);
            self::assertSame(4, $page->total);
        }
    }

    public function testNoMatchesHasNoPages(): void
    {
        $page = $this->createRepository()->search(new FundFilter());

        self::assertSame([], $page->funds);
        self::assertSame(0, $page->total);
        self::assertSame(0, $page->totalPages());
    }

    public function testSearchReturnsWholeFunds(): void
    {
        $repository = $this->createRepository();
        $fund = FundFactory::make(
            documents: [new Document('1', 'KIID', 'u1')],
            assetAllocation: [new AssetAllocation('Stock', 1)],
            topHoldings: [new Holding('A', 1), new Holding('B', 2)],
        );
        $repository->save($fund);

        self::assertEquals([$fund], $repository->search(new FundFilter())->funds);
    }

    private function seeded(): FundRepository
    {
        $repository = $this->createRepository();
        $rows = [
            ['AAA0001', 'delta', 'Flexible Investment', 0.45, 2, 5, new Price(1.20, Currency::GBP)],
            ['BBB0002', 'Alpha', 'mixed investment 0-35% Shares', 0.31, 4, 3, new Price(118, Currency::GBX)],
            ['CCC0003', 'charlie', 'Asia', 0.0, 0, null, new Price(300, Currency::GBX)],
            ['DDD0004', 'Bravo', 'Global', 0.9, 5, 7, new Price(50, Currency::GBX)],
        ];

        foreach ($rows as [$sedol, $name, $sector, $charge, $rating, $srri, $price]) {
            $repository->save(FundFactory::make(
                sedol: $sedol,
                name: $name,
                sector: $sector,
                price: $price,
                ongoingCharge: $charge,
                analystRating: $rating,
                srri: $srri,
            ));
        }

        return $repository;
    }

    /** @return list<string> */
    private function sedols(FundPage $page): array
    {
        return array_map(static fn (Fund $fund): string => $fund->sedol, $page->funds);
    }
}
