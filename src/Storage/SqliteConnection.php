<?php

declare(strict_types=1);

namespace App\Storage;

use PDO;

/** The one place a database connection is opened, so every caller gets the same settings. */
final class SqliteConnection
{
    public static function open(string $path): PDO
    {
        $pdo = new PDO("sqlite:{$path}", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        // Lets the API keep reading while a refresh writes.
        $pdo->exec('PRAGMA journal_mode = WAL');

        return $pdo;
    }
}
