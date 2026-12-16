<?php

declare(strict_types=1);

namespace App\Fund;

/**
 * What to search for. Input is validated before one of these is built.
 * A null filter is not applied.
 */
final readonly class FundFilter
{
    public function __construct(
        public ?float $maxOngoingCharge = null,
        public ?int $analystRating = null,
        public ?int $srri = null,
        public ?string $sector = null,
        public FundSort $sort = FundSort::Name,
        public SortOrder $order = SortOrder::Asc,
        public int $page = 1,
        public int $perPage = 10,
    ) {
    }

    /** Number of matches to skip, capped so a huge page cannot overflow. */
    public function offset(): int
    {
        return $this->page - 1 > intdiv(PHP_INT_MAX, $this->perPage)
            ? PHP_INT_MAX
            : ($this->page - 1) * $this->perPage;
    }
}
