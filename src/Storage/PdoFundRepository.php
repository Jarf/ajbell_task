<?php

declare(strict_types=1);

namespace App\Storage;

use App\Fund\AssetAllocation;
use App\Fund\Currency;
use App\Fund\Document;
use App\Fund\Fund;
use App\Fund\FundFilter;
use App\Fund\FundPage;
use App\Fund\FundRepository;
use App\Fund\FundSort;
use App\Fund\Holding;
use App\Fund\Price;
use App\Fund\SortOrder;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use Throwable;

/**
 * SQLite storage. Needs SQLite 3.30.0 or later (UPSERT and NULLS LAST).
 *
 * @phpstan-type FundRow array{sedol: string, name: string, sector: string, currency: string,
 *     last_price: float, last_price_date: string, ongoing_charge: float, analyst_rating: int,
 *     analyst_rating_label: string, srri: int|null, objective: string, fetched_at: string}
 */
final class PdoFundRepository implements FundRepository
{
    /** Always written in UTC, so the stored text sorts in time order. */
    private const string FETCHED_AT_FORMAT = 'Y-m-d\TH:i:sP';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Fund $fund): void
    {
        $this->transaction(function () use ($fund): void {
            $this->upsert($fund);

            $this->replace('fund_documents', $fund->sedol, array_map(
                static fn (Document $d): array => ['source_id' => $d->id, 'type' => $d->type, 'url' => $d->url],
                $fund->documents,
            ));
            $this->replace('fund_asset_allocations', $fund->sedol, array_map(
                fn (AssetAllocation $a): array => ['label' => $a->label, 'percentage' => $this->real($a->percentage)],
                $fund->assetAllocation,
            ));
            $this->replace('fund_holdings', $fund->sedol, array_map(
                fn (Holding $h): array => ['name' => $h->name, 'weighting' => $this->real($h->weighting)],
                $fund->topHoldings,
            ));
        });
    }

    public function findBySedol(string $sedol): ?Fund
    {
        return $this->transaction(function () use ($sedol): ?Fund {
            $statement = $this->pdo->prepare('SELECT * FROM funds WHERE sedol = ?');
            $statement->execute([$sedol]);

            return $this->hydrate($this->fundRows($statement))[0] ?? null;
        });
    }

    public function search(FundFilter $filter): FundPage
    {
        [$where, $parameters] = $this->where($filter);
        $orderBy = $this->orderBy($filter);

        // One transaction, so a concurrent refresh cannot mix old and new rows.
        return $this->transaction(function () use ($filter, $where, $parameters, $orderBy): FundPage {
            $count = $this->pdo->prepare("SELECT COUNT(*) FROM funds {$where}");
            $count->execute($parameters);
            /** @var int $total */
            $total = $count->fetchColumn();

            $statement = $this->pdo->prepare(
                "SELECT * FROM funds {$where} ORDER BY {$orderBy} LIMIT :limit OFFSET :offset",
            );
            foreach ($parameters as $name => $value) {
                $statement->bindValue($name, $value);
            }
            $statement->bindValue('limit', $filter->perPage, PDO::PARAM_INT);
            $statement->bindValue('offset', $filter->offset(), PDO::PARAM_INT);
            $statement->execute();

            return new FundPage(
                $this->hydrate($this->fundRows($statement)),
                $total,
                $filter->page,
                $filter->perPage,
            );
        });
    }

    public function lastRefreshedAt(): ?DateTimeImmutable
    {
        $statement = $this->pdo->prepare('SELECT MAX(fetched_at) FROM funds');
        $statement->execute();
        /** @var string|null $newest */
        $newest = $statement->fetchColumn();

        return $newest === null ? null : new DateTimeImmutable($newest)->setTimezone(new DateTimeZone('UTC'));
    }

    private function upsert(Fund $fund): void
    {
        $values = [
            'sedol' => $fund->sedol,
            'name' => $fund->name,
            'sector' => $fund->sector,
            'currency' => $fund->price->currency->value,
            'last_price' => $this->real($fund->price->value),
            'last_price_gbp' => $this->real($fund->price->valueGbp),
            'last_price_date' => $fund->lastPriceDate,
            'ongoing_charge' => $this->real($fund->ongoingCharge),
            'analyst_rating' => $fund->analystRating,
            'analyst_rating_label' => $fund->analystRatingLabel,
            'srri' => $fund->srri,
            'objective' => $fund->objective,
            'fetched_at' => $fund->fetchedAt->format(self::FETCHED_AT_FORMAT),
        ];
        $columns = array_keys($values);
        $updates = array_map(
            static fn (string $column): string => "{$column} = excluded.{$column}",
            array_diff($columns, ['sedol']),
        );

        $this->pdo->prepare(sprintf(
            'INSERT INTO funds (%s) VALUES (:%s) ON CONFLICT (sedol) DO UPDATE SET %s',
            implode(', ', $columns),
            implode(', :', $columns),
            implode(', ', $updates),
        ))->execute($values);
    }

    /**
     * Swaps a fund's rows in one child table; position records list order.
     * Table and column names are only ever the literals used in save().
     *
     * @param list<array<string, string>> $rows
     */
    private function replace(string $table, string $sedol, array $rows): void
    {
        $this->pdo->prepare("DELETE FROM {$table} WHERE sedol = ?")->execute([$sedol]);

        foreach ($rows as $index => $row) {
            $values = ['sedol' => $sedol, 'position' => $index + 1] + $row;
            $columns = array_keys($values);

            $this->pdo->prepare(sprintf(
                'INSERT INTO %s (%s) VALUES (:%s)',
                $table,
                implode(', ', $columns),
                implode(', :', $columns),
            ))->execute($values);
        }
    }

    /** @return array{string, array<string, string|int>} the WHERE clause and its parameters */
    private function where(FundFilter $filter): array
    {
        $conditions = [];
        $parameters = [];

        if ($filter->maxOngoingCharge !== null) {
            $conditions[] = 'ongoing_charge <= :max_ongoing_charge';
            $parameters['max_ongoing_charge'] = $this->real($filter->maxOngoingCharge);
        }
        if ($filter->analystRating !== null) {
            $conditions[] = 'analyst_rating = :analyst_rating';
            $parameters['analyst_rating'] = $filter->analystRating;
        }
        if ($filter->srri !== null) {
            $conditions[] = 'srri = :srri';
            $parameters['srri'] = $filter->srri;
        }
        if ($filter->sector !== null) {
            $conditions[] = 'sector = :sector COLLATE NOCASE';
            $parameters['sector'] = $filter->sector;
        }

        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    /** Built only from enum cases, never from request text. */
    private function orderBy(FundFilter $filter): string
    {
        $direction = match ($filter->order) {
            SortOrder::Asc => 'ASC',
            SortOrder::Desc => 'DESC',
        };

        $sort = match ($filter->sort) {
            FundSort::Name => "name COLLATE NOCASE {$direction}",
            FundSort::Sector => "sector COLLATE NOCASE {$direction}",
            FundSort::OngoingCharge => "ongoing_charge {$direction}",
            FundSort::AnalystRating => "analyst_rating {$direction}",
            FundSort::Srri => "srri {$direction} NULLS LAST",
            FundSort::Price => "last_price_gbp {$direction}",
        };

        return "{$sort}, sedol ASC";
    }

    /** @return list<FundRow> */
    private function fundRows(PDOStatement $statement): array
    {
        /** @var list<FundRow> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * Loads the lists for all the rows at once: three queries, not three per fund.
     *
     * @param list<FundRow> $rows
     *
     * @return list<Fund>
     */
    private function hydrate(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $sedols = array_column($rows, 'sedol');
        /** @var array<string, list<array{source_id: string, type: string, url: string}>> $documents */
        $documents = $this->children('fund_documents', $sedols);
        /** @var array<string, list<array{label: string, percentage: float}>> $assets */
        $assets = $this->children('fund_asset_allocations', $sedols);
        /** @var array<string, list<array{name: string, weighting: float}>> $holdings */
        $holdings = $this->children('fund_holdings', $sedols);

        return array_map(
            static fn (array $row): Fund => new Fund(
                sedol: $row['sedol'],
                name: $row['name'],
                sector: $row['sector'],
                price: new Price($row['last_price'], Currency::from($row['currency'])),
                lastPriceDate: $row['last_price_date'],
                ongoingCharge: $row['ongoing_charge'],
                analystRating: $row['analyst_rating'],
                analystRatingLabel: $row['analyst_rating_label'],
                srri: $row['srri'],
                objective: $row['objective'],
                documents: array_map(
                    static fn (array $d): Document => new Document($d['source_id'], $d['type'], $d['url']),
                    $documents[$row['sedol']] ?? [],
                ),
                assetAllocation: array_map(
                    static fn (array $a): AssetAllocation => new AssetAllocation($a['label'], $a['percentage']),
                    $assets[$row['sedol']] ?? [],
                ),
                topHoldings: array_map(
                    static fn (array $h): Holding => new Holding($h['name'], $h['weighting']),
                    $holdings[$row['sedol']] ?? [],
                ),
                fetchedAt: new DateTimeImmutable($row['fetched_at']),
            ),
            $rows,
        );
    }

    /**
     * @param non-empty-list<string> $sedols
     *
     * @return array<mixed> rows grouped by SEDOL, each group in list order
     */
    private function children(string $table, array $sedols): array
    {
        $placeholders = implode(', ', array_fill(0, count($sedols), '?'));
        $statement = $this->pdo->prepare(
            "SELECT * FROM {$table} WHERE sedol IN ({$placeholders}) ORDER BY sedol, position",
        );
        $statement->execute($sedols);

        $grouped = [];
        /** @var array{sedol: string} $row */
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grouped[$row['sedol']][] = $row;
        }

        return $grouped;
    }

    /**
     * PDO has no float type and casts to 14 significant digits, so send the
     * full-precision text and let the REAL column convert it.
     */
    private function real(float $value): string
    {
        return var_export($value, true);
    }

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function transaction(Closure $work): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $work();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return $result;
    }
}
