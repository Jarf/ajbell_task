<?php

declare(strict_types=1);

namespace App\Clock;

use DateTimeImmutable;

/** Always the same instant, for tests. */
final readonly class FixedClock implements Clock
{
    public function __construct(private DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
