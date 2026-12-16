<?php

declare(strict_types=1);

namespace Tests\Storage;

use App\Storage\Migrator;
use App\Storage\SqliteConnection;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/migrations-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob("{$this->directory}/*") ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testAppliesFilesInNameOrderAndRecordsThem(): void
    {
        // Written out of order: 002 only works after 001.
        $this->write('002_insert.sql', "INSERT INTO a VALUES ('x');");
        $this->write('001_create.sql', 'CREATE TABLE a (v TEXT); CREATE TABLE b (v TEXT);');
        $pdo = SqliteConnection::open(':memory:');

        $applied = (new Migrator($pdo, $this->directory))->migrate();

        self::assertSame(['001_create.sql', '002_insert.sql'], $applied);
        self::assertSame($applied, $this->column($pdo, 'SELECT version FROM schema_migrations ORDER BY version'));
        self::assertSame(['x'], $this->column($pdo, 'SELECT v FROM a'));
    }

    public function testRunningAgainAppliesOnlyNewFiles(): void
    {
        $this->write('001_create.sql', 'CREATE TABLE a (v TEXT);');
        $migrator = new Migrator(SqliteConnection::open(':memory:'), $this->directory);
        $migrator->migrate();

        self::assertSame([], $migrator->migrate());

        $this->write('002_create.sql', 'CREATE TABLE b (v TEXT);');
        self::assertSame(['002_create.sql'], $migrator->migrate());
    }

    public function testPendingListsUnappliedFilesWithoutChangingTheDatabase(): void
    {
        $this->write('001_create.sql', 'CREATE TABLE a (v TEXT);');
        $pdo = SqliteConnection::open(':memory:');
        $migrator = new Migrator($pdo, $this->directory);

        self::assertSame(['001_create.sql'], $migrator->pending());
        self::assertSame([], $this->column($pdo, 'SELECT name FROM sqlite_master'));

        $migrator->migrate();
        self::assertSame([], $migrator->pending());
    }

    public function testFailedMigrationLeavesNothingBehind(): void
    {
        $this->write('001_good.sql', 'CREATE TABLE a (v TEXT);');
        $this->write('002_broken.sql', 'CREATE TABLE b (v TEXT); NOT SQL;');
        $pdo = SqliteConnection::open(':memory:');

        try {
            (new Migrator($pdo, $this->directory))->migrate();
            self::fail('The broken migration should throw.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('002_broken.sql', $e->getMessage());
        }

        self::assertSame(['001_good.sql'], $this->column($pdo, 'SELECT version FROM schema_migrations'));
        self::assertSame([], $this->column($pdo, "SELECT name FROM sqlite_master WHERE name = 'b'"));
    }

    public function testMissingDirectoryIsAnError(): void
    {
        $this->expectException(RuntimeException::class);

        (new Migrator(SqliteConnection::open(':memory:'), "{$this->directory}/nope"))->migrate();
    }

    public function testRealMigrationsCreateTheSchema(): void
    {
        $pdo = SqliteConnection::open(':memory:');

        (new Migrator($pdo, dirname(__DIR__, 2) . '/migrations'))->migrate();

        self::assertSame(
            ['fund_asset_allocations', 'fund_documents', 'fund_holdings', 'funds', 'schema_migrations'],
            $this->column($pdo, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"),
        );
        self::assertSame(
            ['funds_analyst_rating', 'funds_ongoing_charge', 'funds_sector', 'funds_srri'],
            $this->column($pdo, "SELECT name FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL ORDER BY name"),
        );
    }

    private function write(string $name, string $sql): void
    {
        file_put_contents("{$this->directory}/{$name}", $sql);
    }

    /** @return list<mixed> */
    private function column(PDO $pdo, string $sql): array
    {
        $statement = $pdo->query($sql);
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
