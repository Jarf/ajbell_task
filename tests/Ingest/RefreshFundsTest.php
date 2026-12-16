<?php

declare(strict_types=1);

namespace Tests\Ingest;

use App\Clock\FixedClock;
use App\Fund\Fund;
use App\Fund\FundFilter;
use App\Fund\FundPage;
use App\Fund\FundRepository;
use App\Ingest\FundMapper;
use App\Ingest\FundSource;
use App\Ingest\RefreshFunds;
use App\Storage\InMemoryFundRepository;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Tests\FundFactory;
use TypeError;

final class RefreshFundsTest extends TestCase
{
    private const array SEDOLS = ['BYW8RV9', 'BYW8RX1', 'BYW8VG2', 'BN0S2V9'];
    private const string NOW = '2026-02-01T09:00:00+00:00';

    public function testEveryFundIsSavedWithTheClockTime(): void
    {
        $repository = new InMemoryFundRepository();

        $report = $this->refresh($repository)->run();

        self::assertSame(self::SEDOLS, $report->updated);
        self::assertSame([], $report->failures);
        self::assertSame(0, $report->exitCode());
        foreach (self::SEDOLS as $sedol) {
            self::assertSame(self::NOW, $repository->findBySedol($sedol)?->fetchedAt->format(DATE_ATOM));
        }
    }

    public function testFailedFetchKeepsTheLastGoodRecord(): void
    {
        $repository = new InMemoryFundRepository();
        $previous = $this->previousRecord($repository);

        $report = $this->refresh($repository, ['BYW8RX1' => new Response(500)])->run();

        self::assertSame(['BYW8RV9', 'BYW8VG2', 'BN0S2V9'], $report->updated);
        self::assertSame(['BYW8RX1: HTTP 500'], $report->failures);
        self::assertSame(1, $report->exitCode());
        self::assertSame($previous, $repository->findBySedol('BYW8RX1'));
    }

    public function testInvalidPayloadKeepsTheLastGoodRecordAndNamesTheField(): void
    {
        $repository = new InMemoryFundRepository();
        $previous = $this->previousRecord($repository);
        $body = str_replace('"currency":', '"ignored":', self::fixture('BYW8RX1'));

        $report = $this->refresh($repository, ['BYW8RX1' => new Response(200, [], $body)])->run();

        self::assertSame(['BYW8RX1: data.quote.currency must be a non-empty string'], $report->failures);
        self::assertSame(1, $report->exitCode());
        self::assertSame($previous, $repository->findBySedol('BYW8RX1'));
        self::assertCount(3, $report->updated);
    }

    public function testFailedSaveDoesNotStopTheOthers(): void
    {
        $repository = $this->repositoryThatThrows(new RuntimeException('disk full'));

        $report = $this->refresh($repository)->run();

        self::assertSame(['BYW8RV9', 'BYW8VG2', 'BN0S2V9'], $report->updated);
        self::assertSame(['BYW8RX1: disk full'], $report->failures);
        self::assertSame(1, $report->exitCode());
    }

    public function testProgrammingErrorStopsTheRun(): void
    {
        $this->expectException(TypeError::class);

        $this->refresh($this->repositoryThatThrows(new TypeError('bug')))->run();
    }

    public function testWhenEveryFetchFailsNothingChanges(): void
    {
        $repository = new InMemoryFundRepository();
        $previous = $this->previousRecord($repository);

        $report = $this->refresh($repository, array_fill_keys(self::SEDOLS, new Response(403)))->run();

        self::assertSame([], $report->updated);
        self::assertCount(4, $report->failures);
        self::assertSame(1, $report->exitCode());
        self::assertSame($previous, $repository->findBySedol('BYW8RX1'));
        self::assertEquals($previous->fetchedAt, $repository->lastRefreshedAt());
    }

    public function testFundThatNeverFetchedIsNotStored(): void
    {
        $repository = new InMemoryFundRepository();

        $this->refresh($repository, ['BYW8RX1' => new Response(404)])->run();

        self::assertNull($repository->findBySedol('BYW8RX1'));
    }

    public function testAllDigitSedolIsRefreshed(): void
    {
        $repository = new InMemoryFundRepository();
        $body = str_replace('FUND:BYW8RV9', 'FUND:1234567', self::fixture('BYW8RV9'));

        $report = $this->refresh($repository, ['1234567' => new Response(200, [], $body)], ['1234567'])->run();

        self::assertSame(['1234567'], $report->updated);
        self::assertSame('1234567', $repository->findBySedol('1234567')?->sedol);
    }

    /**
     * @param array<array-key, Response> $replies keyed by SEDOL; others get their fixture
     * @param list<string>               $sedols
     */
    private function refresh(
        FundRepository $repository,
        array $replies = [],
        array $sedols = self::SEDOLS,
    ): RefreshFunds {
        $router = static function (RequestInterface $request) use ($replies): Response {
            $sedol = basename($request->getUri()->getPath(), '.json');

            return $replies[$sedol] ?? new Response(200, [], self::fixture($sedol));
        };
        $urls = [];
        foreach ($sedols as $sedol) {
            $urls[$sedol] = "https://example.test/{$sedol}.json";
        }
        $client = new Client(['handler' => HandlerStack::create(new MockHandler(array_fill(0, 4, $router)))]);

        return new RefreshFunds(
            new FundSource($client, $urls, 1.0, 1.0),
            new FundMapper(),
            $repository,
            new FixedClock(new DateTimeImmutable(self::NOW)),
        );
    }

    private function previousRecord(FundRepository $repository): Fund
    {
        $fund = FundFactory::make(
            sedol: 'BYW8RX1',
            name: 'Last good',
            fetchedAt: new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
        );
        $repository->save($fund);

        return $fund;
    }

    /** Saves everything except BYW8RX1, for which it throws. */
    private function repositoryThatThrows(\Throwable $error): FundRepository
    {
        return new class ($error) implements FundRepository {
            private InMemoryFundRepository $inner;

            public function __construct(private readonly \Throwable $error)
            {
                $this->inner = new InMemoryFundRepository();
            }

            public function save(Fund $fund): void
            {
                if ($fund->sedol === 'BYW8RX1') {
                    throw $this->error;
                }
                $this->inner->save($fund);
            }

            public function findBySedol(string $sedol): ?Fund
            {
                return $this->inner->findBySedol($sedol);
            }

            public function search(FundFilter $filter): FundPage
            {
                return $this->inner->search($filter);
            }

            public function lastRefreshedAt(): ?DateTimeImmutable
            {
                return $this->inner->lastRefreshedAt();
            }
        };
    }

    private static function fixture(string $sedol): string
    {
        $contents = file_get_contents(__DIR__ . "/../fixtures/{$sedol}.json");
        self::assertIsString($contents);

        return $contents;
    }
}
