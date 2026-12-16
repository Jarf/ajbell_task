<?php

declare(strict_types=1);

namespace App\Fund;

enum SortOrder: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
