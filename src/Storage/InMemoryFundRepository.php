<?php

declare(strict_types=1);

namespace App\Storage;

use App\Fund\Fund;
use App\Fund\FundRepository;
use DateTimeImmutable;

final class InMemoryFundRepository implements FundRepository
{
    /** @var array<string, Fund> keyed by SEDOL */
    private array $funds = [];

    public function save(Fund $fund): void
    {
        $this->funds[$fund->sedol] = $fund;
    }

    public function findBySedol(string $sedol): ?Fund
    {
        return $this->funds[$sedol] ?? null;
    }

    public function lastRefreshedAt(): ?DateTimeImmutable
    {
        $times = array_map(
            static fn (Fund $fund): DateTimeImmutable => $fund->fetchedAt,
            array_values($this->funds),
        );

        return $times === [] ? null : max($times);
    }
}
