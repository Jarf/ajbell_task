<?php

declare(strict_types=1);

namespace App\Storage;

use App\Fund\Fund;
use App\Fund\FundFilter;
use App\Fund\FundPage;
use App\Fund\FundRepository;
use App\Fund\FundSort;
use App\Fund\SortOrder;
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

    public function search(FundFilter $filter): FundPage
    {
        $matches = array_values(array_filter(
            $this->funds,
            fn (Fund $fund): bool => $this->matches($fund, $filter),
        ));
        usort($matches, fn (Fund $a, Fund $b): int => $this->compare($a, $b, $filter));

        return new FundPage(
            array_slice($matches, $filter->offset(), $filter->perPage),
            count($matches),
            $filter->page,
            $filter->perPage,
        );
    }

    public function lastRefreshedAt(): ?DateTimeImmutable
    {
        $times = array_map(
            static fn (Fund $fund): DateTimeImmutable => $fund->fetchedAt,
            array_values($this->funds),
        );

        return $times === [] ? null : max($times);
    }

    private function matches(Fund $fund, FundFilter $filter): bool
    {
        return ($filter->maxOngoingCharge === null || $fund->ongoingCharge <= $filter->maxOngoingCharge)
            && ($filter->analystRating === null || $fund->analystRating === $filter->analystRating)
            && ($filter->srri === null || $fund->srri === $filter->srri)
            && ($filter->sector === null || strcasecmp($fund->sector, $filter->sector) === 0);
    }

    private function compare(Fund $a, Fund $b, FundFilter $filter): int
    {
        $x = $this->sortValue($a, $filter->sort);
        $y = $this->sortValue($b, $filter->sort);

        if ($x === null || $y === null) {
            // Nulls go last whatever the direction.
            $result = ($x === null) <=> ($y === null);
        } else {
            $result = is_string($x) && is_string($y) ? strcasecmp($x, $y) : $x <=> $y;
            $result = $filter->order === SortOrder::Desc ? -$result : $result;
        }

        return $result !== 0 ? $result : strcmp($a->sedol, $b->sedol);
    }

    private function sortValue(Fund $fund, FundSort $sort): string|float|int|null
    {
        return match ($sort) {
            FundSort::Name => $fund->name,
            FundSort::OngoingCharge => $fund->ongoingCharge,
            FundSort::AnalystRating => $fund->analystRating,
            FundSort::Srri => $fund->srri,
            FundSort::Price => $fund->price->valueGbp,
            FundSort::Sector => $fund->sector,
        };
    }
}
