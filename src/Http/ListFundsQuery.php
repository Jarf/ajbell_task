<?php

declare(strict_types=1);

namespace App\Http;

use App\Fund\FundFilter;
use App\Fund\FundSort;
use App\Fund\SortOrder;
use Closure;

/**
 * Turns the query string of GET /funds into a FundFilter, or reports every
 * problem with it at once. It reads the raw string because PHP's parsed query
 * silently keeps only the last of a repeated name.
 */
final class ListFundsQuery
{
    private const int MAX_PER_PAGE = 100;

    /** @var array<array-key, list<string>> every value given, by name, in the order given */
    private array $given = [];

    /** @var array<array-key, true> names that are parameters of this endpoint */
    private array $known = [];

    /** @var array<array-key, string> reason by name */
    private array $errors = [];

    private function __construct(string $queryString)
    {
        foreach (explode('&', $queryString) as $pair) {
            if ($pair !== '') {
                [$name, $value] = explode('=', $pair, 2) + [1 => ''];
                $this->given[urldecode($name)][] = urldecode($value);
            }
        }
    }

    /** @throws InvalidQuery */
    public static function parse(string $queryString): FundFilter
    {
        $query = new self($queryString);
        $default = new FundFilter();
        $sorts = implode(', ', array_column(FundSort::cases(), 'value'));

        $filter = new FundFilter(
            maxOngoingCharge: $query->read(
                'maxOngoingCharge',
                self::decimal(...),
                'must be a number of 0 or more',
            ),
            analystRating: $query->read(
                'analystRating',
                static fn (string $v): ?int => self::integer($v, 0),
                'must be a whole number of 0 or more',
            ),
            srri: $query->read(
                'srri',
                static fn (string $v): ?int => self::integer($v, 1, 7),
                'must be a whole number from 1 to 7',
            ),
            sector: $query->read('sector', self::text(...), 'must be non-empty text'),
            sort: $query->read('sort', FundSort::tryFrom(...), "must be one of: {$sorts}") ?? $default->sort,
            order: $query->read('order', SortOrder::tryFrom(...), 'must be one of: asc, desc') ?? $default->order,
            page: $query->read(
                'page',
                static fn (string $v): ?int => self::integer($v, 1),
                'must be a whole number of 1 or more',
            ) ?? $default->page,
            perPage: $query->read(
                'perPage',
                static fn (string $v): ?int => self::integer($v, 1, self::MAX_PER_PAGE),
                'must be a whole number from 1 to ' . self::MAX_PER_PAGE,
            ) ?? $default->perPage,
        );

        $query->assertValid();

        return $filter;
    }

    /**
     * @template T
     *
     * @param Closure(string): (T|null) $parse null means the value is not acceptable
     *
     * @return T|null null when omitted or rejected
     */
    private function read(string $name, Closure $parse, string $reason): mixed
    {
        $this->known[$name] = true;
        $values = $this->given[$name] ?? [];

        if ($values === []) {
            return null;
        }

        if (count($values) > 1) {
            $this->errors[$name] = 'must be given only once';

            return null;
        }

        $parsed = $parse($values[0]);

        if ($parsed === null) {
            $this->errors[$name] = $reason;
        }

        return $parsed;
    }

    private function assertValid(): void
    {
        $invalid = [];
        foreach (array_keys($this->given) as $name) {
            $reason = isset($this->known[$name]) ? $this->errors[$name] ?? null : 'is not a recognised parameter';

            if ($reason !== null) {
                // PHP turns an all-digit array key into an int.
                $invalid[] = ['name' => (string) $name, 'reason' => $reason];
            }
        }

        if ($invalid !== []) {
            throw new InvalidQuery($invalid);
        }
    }

    /** At most nine digits with no leading zero, so it cannot overflow. */
    private static function integer(string $value, int $min, int $max = PHP_INT_MAX): ?int
    {
        if (preg_match('/^(0|[1-9]\d{0,8})$/D', $value) !== 1) {
            return null;
        }

        $number = (int) $value;

        return $number >= $min && $number <= $max ? $number : null;
    }

    private static function decimal(string $value): ?float
    {
        if (preg_match('/^\d+(\.\d+)?$/D', $value) !== 1) {
            return null;
        }

        $number = (float) $value;

        return is_finite($number) ? $number : null;
    }

    private static function text(string $value): ?string
    {
        // The u flag makes the match fail on invalid UTF-8.
        return $value !== '' && preg_match('//u', $value) === 1 ? $value : null;
    }
}
