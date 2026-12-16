<?php

declare(strict_types=1);

namespace Tests\Bin;

use PHPUnit\Framework\TestCase;

/** Runs bin/refresh in a throwaway copy of the project, with its own database. */
final class RefreshCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        $this->directory = sys_get_temp_dir() . '/refresh-' . bin2hex(random_bytes(8));
        foreach (['bin', 'config', 'var'] as $folder) {
            mkdir("{$this->directory}/{$folder}", recursive: true);
        }
        copy("{$root}/bin/refresh", "{$this->directory}/bin/refresh");
        copy("{$root}/bootstrap.php", "{$this->directory}/bootstrap.php");
        symlink("{$root}/vendor", "{$this->directory}/vendor");
        symlink("{$root}/migrations", "{$this->directory}/migrations");
        // Nothing listens here, so no test can reach the live URLs.
        file_put_contents("{$this->directory}/config/funds.php", <<<'PHP'
            <?php

            return [
                'database' => dirname(__DIR__) . '/var/funds.sqlite',
                'sources' => ['BYW8RV9' => 'http://127.0.0.1:1/'],
                'timeout' => 1.0,
                'connect_timeout' => 1.0,
            ];
            PHP);
    }

    protected function tearDown(): void
    {
        unlink("{$this->directory}/vendor");
        unlink("{$this->directory}/migrations");
        foreach (['bin', 'config', 'var', ''] as $folder) {
            foreach (glob("{$this->directory}/{$folder}/*") ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if ($folder !== '') {
                rmdir("{$this->directory}/{$folder}");
            }
        }
        rmdir($this->directory);
    }

    public function testBeforeMigratingItExitsNonZeroWithAMessage(): void
    {
        $process = proc_open(
            [PHP_BINARY, "{$this->directory}/bin/refresh"],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(1, $exitCode);
        self::assertSame('', $output);
        self::assertSame('The database is not up to date: run php bin/migrate first.' . PHP_EOL, $errors);
    }
}
