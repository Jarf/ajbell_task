<?php

declare(strict_types=1);

namespace App\Fund;

enum FundSort: string
{
    case Name = 'name';
    case OngoingCharge = 'ongoingCharge';
    case AnalystRating = 'analystRating';
    case Srri = 'srri';
    case Price = 'price';
    case Sector = 'sector';
}
