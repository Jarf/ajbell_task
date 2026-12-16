<?php

declare(strict_types=1);

namespace Tests;

use PDO;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testRuntimeMeetsRequirements(): void
    {
        self::assertTrue(version_compare(PHP_VERSION, '8.4.0', '>='), 'PHP 8.4 or later is required.');
        self::assertTrue(extension_loaded('pdo_sqlite'), 'The pdo_sqlite extension is required.');
    }

    public function testSqliteSupportsTheSqlWeUse(): void
    {
        $statement = (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()');
        self::assertNotFalse($statement);
        $version = $statement->fetchColumn();
        self::assertIsString($version);

        // UPSERT needs 3.24.0 and NULLS LAST needs 3.30.0.
        self::assertTrue(version_compare($version, '3.30.0', '>='), "SQLite 3.30.0 or later is required, got {$version}.");
    }
}
