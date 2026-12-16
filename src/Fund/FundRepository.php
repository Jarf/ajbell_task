<?php

declare(strict_types=1);

namespace App\Fund;

use DateTimeImmutable;

interface FundRepository
{
    /** Inserts, or wholly replaces the fund with the same SEDOL. */
    public function save(Fund $fund): void;

    /** Exact match on the stored upper-case SEDOL; null when unknown. */
    public function findBySedol(string $sedol): ?Fund;

    /** The newest fetchedAt across all funds; null when there are none. */
    public function lastRefreshedAt(): ?DateTimeImmutable;
}
