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

    /**
     * Funds matching every given filter. Text compares ignoring ASCII case,
     * a null SRRI sorts last in both directions, and ties are always broken by
     * SEDOL ascending.
     */
    public function search(FundFilter $filter): FundPage;

    /** The newest fetchedAt across all funds; null when there are none. */
    public function lastRefreshedAt(): ?DateTimeImmutable;
}
