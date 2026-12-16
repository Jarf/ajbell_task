<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testRuntimeMeetsRequirements(): void
    {
        self::assertTrue(version_compare(PHP_VERSION, '8.4.0', '>='), 'PHP 8.4 or later is required.');
        self::assertTrue(extension_loaded('pdo_sqlite'), 'The pdo_sqlite extension is required.');
    }
}
