<?php

declare(strict_types=1);

namespace Tests\Storage;

use App\Storage\SqliteConnection;
use PHPUnit\Framework\TestCase;

final class SqliteConnectionTest extends TestCase
{
    public function testForeignKeysAreEnforcedAndJournalIsWal(): void
    {
        $path = sys_get_temp_dir() . '/connection-' . bin2hex(random_bytes(8)) . '.sqlite';

        try {
            $pdo = SqliteConnection::open($path);
            $foreignKeys = $pdo->query('PRAGMA foreign_keys');
            $journal = $pdo->query('PRAGMA journal_mode');

            self::assertNotFalse($foreignKeys);
            self::assertNotFalse($journal);
            self::assertSame(1, $foreignKeys->fetchColumn());
            self::assertSame('wal', $journal->fetchColumn());
        } finally {
            unset($pdo, $foreignKeys, $journal);
            foreach (glob("{$path}*") ?: [] as $file) {
                unlink($file);
            }
        }
    }
}
