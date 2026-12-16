<?php

declare(strict_types=1);

namespace App\Ingest;

use App\Fund\AssetAllocation;
use App\Fund\Currency;
use App\Fund\Document;
use App\Fund\Fund;
use App\Fund\Holding;
use App\Fund\Price;
use DateTimeImmutable;

/**
 * Turns one decoded source payload into a Fund, rejecting anything incomplete
 * or wrongly typed. Each reader takes the parent object, the key to read and
 * the parent's path, so failures name the exact field.
 */
final class FundMapper
{
    /**
     * @param mixed $payload the decoded JSON
     *
     * @throws InvalidFundPayload
     */
    public function map(mixed $payload, string $sedol, DateTimeImmutable $fetchedAt): Fund
    {
        try {
            return $this->fund($payload, $sedol, $fetchedAt);
        } catch (InvalidFundPayload $e) {
            throw new InvalidFundPayload("{$sedol}: {$e->getMessage()}", previous: $e);
        }
    }

    private function fund(mixed $payload, string $sedol, DateTimeImmutable $fetchedAt): Fund
    {
        if (!is_array($payload)) {
            throw new InvalidFundPayload('payload must be an object');
        }

        $data = $this->object($payload, 'data', '');
        $quote = $this->object($data, 'quote', 'data');
        $profile = $this->object($data, 'profile', 'data');
        $ratings = $this->object($data, 'ratings', 'data');
        $portfolio = $this->object($data, 'portfolio', 'data');

        if ($this->string($quote, 'marketCode', 'data.quote') !== "FUND:{$sedol}") {
            throw new InvalidFundPayload("data.quote.marketCode must be FUND:{$sedol}");
        }

        $documents = [];
        foreach ($this->entries($data, 'documents', 'data') as $path => $document) {
            $documents[] = new Document(
                $this->string($document, 'id', $path),
                $this->string($document, 'type', $path),
                $this->string($document, 'url', $path),
            );
        }

        $assetAllocation = [];
        foreach ($this->entries($portfolio, 'asset', 'data.portfolio') as $path => $asset) {
            $assetAllocation[] = new AssetAllocation(
                $this->string($asset, 'label', $path),
                $this->number($asset, 'value', $path),
            );
        }

        $topHoldings = [];
        foreach ($this->entries($portfolio, 'top10Holdings', 'data.portfolio') as $path => $holding) {
            $topHoldings[] = new Holding(
                $this->string($holding, 'name', $path),
                $this->number($holding, 'weighting', $path),
            );
        }

        return new Fund(
            sedol: $sedol,
            name: $this->string($quote, 'name', 'data.quote'),
            sector: $this->string($quote, 'sectorName', 'data.quote'),
            price: new Price($this->amount($quote, 'lastPrice', 'data.quote'), $this->currency($quote)),
            lastPriceDate: $this->date($quote, 'lastPriceDate', 'data.quote'),
            ongoingCharge: $this->amount($quote, 'ongoingCharge', 'data.quote'),
            analystRating: $this->integer($ratings, 'analystRating', 'data.ratings'),
            analystRatingLabel: $this->string($ratings, 'analystRatingLabel', 'data.ratings'),
            srri: $this->srri($ratings),
            objective: $this->string($profile, 'objective', 'data.profile'),
            documents: $documents,
            assetAllocation: $assetAllocation,
            topHoldings: $topHoldings,
            fetchedAt: $fetchedAt,
        );
    }

    /**
     * @param array<mixed> $parent
     *
     * @return array<mixed>
     */
    private function object(array $parent, string $key, string $path): array
    {
        $value = $parent[$key] ?? null;
        $path = ltrim("{$path}.{$key}", '.');

        if (!is_array($value)) {
            throw new InvalidFundPayload("{$path} must be an object");
        }

        return $value;
    }

    /**
     * @param array<mixed> $parent
     *
     * @return array<string, array<mixed>> the list's entries, keyed by path
     */
    private function entries(array $parent, string $key, string $path): array
    {
        $list = $parent[$key] ?? null;

        if (!is_array($list) || !array_is_list($list)) {
            throw new InvalidFundPayload("{$path}.{$key} must be a list");
        }

        $entries = [];
        foreach ($list as $index => $entry) {
            if (!is_array($entry)) {
                throw new InvalidFundPayload("{$path}.{$key}.{$index} must be an object");
            }
            $entries["{$path}.{$key}.{$index}"] = $entry;
        }

        return $entries;
    }

    /** @param array<mixed> $parent */
    private function string(array $parent, string $key, string $path): string
    {
        $value = $parent[$key] ?? null;

        if (!is_string($value) || $value === '') {
            throw new InvalidFundPayload("{$path}.{$key} must be a non-empty string");
        }

        return $value;
    }

    /** @param array<mixed> $parent */
    private function number(array $parent, string $key, string $path): float
    {
        $value = $parent[$key] ?? null;

        if ((!is_int($value) && !is_float($value)) || !is_finite($value)) {
            throw new InvalidFundPayload("{$path}.{$key} must be a number");
        }

        return (float) $value;
    }

    /**
     * A number that cannot be negative.
     *
     * @param array<mixed> $parent
     */
    private function amount(array $parent, string $key, string $path): float
    {
        $value = $this->number($parent, $key, $path);

        if ($value < 0) {
            throw new InvalidFundPayload("{$path}.{$key} must not be negative");
        }

        return $value;
    }

    /** @param array<mixed> $parent */
    private function integer(array $parent, string $key, string $path): int
    {
        $value = $parent[$key] ?? null;

        if (!is_int($value)) {
            throw new InvalidFundPayload("{$path}.{$key} must be an integer");
        }

        return $value;
    }

    /** @param array<mixed> $quote */
    private function currency(array $quote): Currency
    {
        return Currency::tryFrom($this->string($quote, 'currency', 'data.quote'))
            ?? throw new InvalidFundPayload('data.quote.currency must be GBX or GBP');
    }

    /** @param array<mixed> $parent */
    private function date(array $parent, string $key, string $path): string
    {
        $value = $this->string($parent, $key, $path);

        if (
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw new InvalidFundPayload("{$path}.{$key} must be a YYYY-MM-DD date");
        }

        return $value;
    }

    /**
     * Only an explicit null means "no SRRI"; a missing key is an error.
     *
     * @param array<mixed> $ratings
     */
    private function srri(array $ratings): ?int
    {
        if (array_key_exists('SRRI', $ratings) && $ratings['SRRI'] === null) {
            return null;
        }

        $srri = $this->integer($ratings, 'SRRI', 'data.ratings');

        if ($srri < 1 || $srri > 7) {
            throw new InvalidFundPayload('data.ratings.SRRI must be between 1 and 7');
        }

        return $srri;
    }
}
