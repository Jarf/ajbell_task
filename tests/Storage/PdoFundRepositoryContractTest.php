<?php

declare(strict_types=1);

namespace Tests\Storage;

use App\Fund\AssetAllocation;
use App\Fund\FundFilter;
use App\Fund\FundRepository;
use App\Fund\Holding;
use App\Storage\Migrator;
use App\Storage\PdoFundRepository;
use App\Storage\SqliteConnection;
use DateTimeImmutable;
use PDO;
use PDOException;
use Tests\FundFactory;

/** The shared contract on real SQLite, plus what only this implementation can get wrong. */
final class PdoFundRepositoryContractTest extends FundRepositoryContractTestCase
{
    private PDO $pdo;

    protected function createRepository(): FundRepository
    {
        $this->pdo = SqliteConnection::open(':memory:');
        (new Migrator($this->pdo, dirname(__DIR__, 2) . '/migrations'))->migrate();

        return new PdoFundRepository($this->pdo);
    }

    public function testFailedSaveLeavesThePreviousRecordUntouched(): void
    {
        $repository = $this->createRepository();
        $original = FundFactory::make(name: 'Original', topHoldings: [new Holding('A', 1)]);
        $repository->save($original);
        // Fails on the last table written, after everything else has changed.
        $this->pdo->exec(
            "CREATE TRIGGER fail BEFORE INSERT ON fund_holdings WHEN NEW.name = 'boom'
             BEGIN SELECT RAISE(ABORT, 'boom'); END",
        );

        try {
            $repository->save(FundFactory::make(name: 'Replacement', topHoldings: [new Holding('boom', 1)]));
            self::fail('The save should throw.');
        } catch (PDOException) {
        }

        self::assertEquals($original, $repository->findBySedol('BYW8RV9'));
    }

    public function testFloatsKeepMoreThanFourteenDigits(): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(
            ongoingCharge: 0.1 + 0.2,
            assetAllocation: [new AssetAllocation('Stock', 0.1 + 0.2)],
        ));

        $found = $repository->findBySedol('BYW8RV9');

        self::assertSame(0.30000000000000004, $found?->ongoingCharge);
        self::assertSame(0.30000000000000004, $found->assetAllocation[0]->percentage);
    }

    public function testFetchedAtIsStoredInOneUtcFormat(): void
    {
        $repository = $this->createRepository();
        $repository->save(FundFactory::make(fetchedAt: new DateTimeImmutable('2026-01-01T10:30:45.5+01:00')));

        $statement = $this->pdo->query('SELECT fetched_at FROM funds');

        self::assertNotFalse($statement);
        self::assertSame('2026-01-01T09:30:45+00:00', $statement->fetchColumn());
    }

    public function testNoChildQueriesWhenThereAreNoFunds(): void
    {
        $repository = $this->createRepository();
        // Any query against these would now throw.
        foreach (['fund_documents', 'fund_asset_allocations', 'fund_holdings'] as $table) {
            $this->pdo->exec("DROP TABLE {$table}");
        }

        self::assertSame([], $repository->search(new FundFilter())->funds);
        self::assertNull($repository->findBySedol('NOPE000'));
    }
}
