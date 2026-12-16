<?php

declare(strict_types=1);

namespace Tests\Storage;

use App\Fund\FundRepository;
use App\Storage\InMemoryFundRepository;

final class InMemoryFundRepositoryContractTest extends FundRepositoryContractTestCase
{
    protected function createRepository(): FundRepository
    {
        return new InMemoryFundRepository();
    }
}
