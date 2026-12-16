<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\TestCase;

/** Runs public/index.php from the command line, in a copy that cannot start. */
final class FrontControllerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        $this->directory = sys_get_temp_dir() . '/front-' . bin2hex(random_bytes(8));
        mkdir("{$this->directory}/public", recursive: true);
        mkdir("{$this->directory}/config");
        copy("{$root}/public/index.php", "{$this->directory}/public/index.php");
        copy("{$root}/bootstrap.php", "{$this->directory}/bootstrap.php");
        symlink("{$root}/vendor", "{$this->directory}/vendor");
        // The database folder does not exist, so it cannot be opened.
        file_put_contents("{$this->directory}/config/funds.php", <<<'PHP'
            <?php

            return [
                'database' => dirname(__DIR__) . '/missing/funds.sqlite',
                'sources' => [],
                'timeout' => 1.0,
                'connect_timeout' => 1.0,
            ];
            PHP);
    }

    protected function tearDown(): void
    {
        unlink("{$this->directory}/vendor");
        unlink("{$this->directory}/public/index.php");
        unlink("{$this->directory}/config/funds.php");
        unlink("{$this->directory}/bootstrap.php");
        rmdir("{$this->directory}/public");
        rmdir("{$this->directory}/config");
        rmdir($this->directory);
    }

    public function testStartupFailureIsStillAProblemAndLeaksNothing(): void
    {
        $process = proc_open(
            [PHP_BINARY, "{$this->directory}/public/index.php"],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $body = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame(
            '{"type":"about:blank","title":"Internal Server Error","status":500,'
            . '"detail":"The server could not start."}',
            $body,
        );
    }
}
