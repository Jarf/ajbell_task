<?php

declare(strict_types=1);

namespace App\Storage;

use PDO;
use RuntimeException;
use Throwable;

/** Applies the .sql files in a directory once each, in file name order. */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /** @return list<string> the files applied by this run */
    public function migrate(): array
    {
        $files = is_dir($this->directory) ? glob("{$this->directory}/*.sql") : false;

        if ($files === false) {
            throw new RuntimeException("Cannot read migrations from {$this->directory}");
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)',
        );
        $done = $this->pdo->query('SELECT version FROM schema_migrations');
        $done = $done === false ? [] : $done->fetchAll(PDO::FETCH_COLUMN);

        $applied = [];
        foreach ($files as $file) {
            $version = basename($file);

            if (!in_array($version, $done, true)) {
                $this->apply($file, $version);
                $applied[] = $version;
            }
        }

        return $applied;
    }

    /** The file and its record commit together, or not at all. */
    private function apply(string $file, string $version): void
    {
        $sql = file_get_contents($file);

        if ($sql === false) {
            throw new RuntimeException("Cannot read migration {$version}");
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec($sql);
            $this->pdo
                ->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)')
                ->execute([$version, gmdate(DATE_ATOM)]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw new RuntimeException("Migration {$version} failed: {$e->getMessage()}", previous: $e);
        }
    }
}
