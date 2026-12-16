<?php

declare(strict_types=1);

namespace App\Fund;

final readonly class FundPage
{
    /**
     * @param list<Fund> $funds
     * @param int        $total all matches, before paging
     */
    public function __construct(
        public array $funds,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }

    public function totalPages(): int
    {
        return (int) ceil($this->total / $this->perPage);
    }
}
