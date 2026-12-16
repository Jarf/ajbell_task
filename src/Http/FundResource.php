<?php

declare(strict_types=1);

namespace App\Http;

use App\Fund\AssetAllocation;
use App\Fund\Document;
use App\Fund\Fund;
use App\Fund\Holding;

/** How a fund looks in the API. Spelled out, so renaming a property cannot change the contract. */
final class FundResource
{
    /** @return array<string, mixed> */
    public static function toArray(Fund $fund): array
    {
        return [
            'sedol' => $fund->sedol,
            'name' => $fund->name,
            'sector' => $fund->sector,
            'price' => [
                'value' => $fund->price->value,
                'currency' => $fund->price->currency->value,
                'valueGbp' => $fund->price->valueGbp,
            ],
            'lastPriceDate' => $fund->lastPriceDate,
            'ongoingCharge' => $fund->ongoingCharge,
            'analystRating' => $fund->analystRating,
            'analystRatingLabel' => $fund->analystRatingLabel,
            'srri' => $fund->srri,
            'objective' => $fund->objective,
            'documents' => array_map(
                static fn (Document $d): array => ['id' => $d->id, 'type' => $d->type, 'url' => $d->url],
                $fund->documents,
            ),
            'assetAllocation' => array_map(
                static fn (AssetAllocation $a): array => ['label' => $a->label, 'percentage' => $a->percentage],
                $fund->assetAllocation,
            ),
            'topHoldings' => array_map(
                static fn (Holding $h): array => ['name' => $h->name, 'weighting' => $h->weighting],
                $fund->topHoldings,
            ),
            'fetchedAt' => $fund->fetchedAt->format(DATE_ATOM),
        ];
    }
}
