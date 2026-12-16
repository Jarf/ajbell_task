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
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)',
        );

        $applied = $this->pending();
        foreach ($applied as $version) {
            $this->apply("{$this->directory}/{$version}", $version);
        }

        return $applied;
    }

    /** @return list<string> the files not yet applied; changes nothing */
    public function pending(): array
    {
        $files = is_dir($this->directory) ? glob("{$this->directory}/*.sql") : false;

        if ($files === false) {
            throw new RuntimeException("Cannot read migrations from {$this->directory}");
        }

        return array_values(array_diff(array_map(basename(...), $files), $this->applied()));
    }

    /** @return list<string> */
    private function applied(): array
    {
        $table = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'schema_migrations'");

        if ($table === false || $table->fetchColumn() === false) {
            return [];
        }

        $versions = $this->pdo->query('SELECT version FROM schema_migrations');

        return $versions === false ? [] : array_values(array_filter($versions->fetchAll(PDO::FETCH_COLUMN), is_string(...)));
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
