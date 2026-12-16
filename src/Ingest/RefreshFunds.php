<?php

declare(strict_types=1);

namespace App\Ingest;

use App\Clock\Clock;
use App\Fund\FundRepository;
use Exception;

/** Fetches, maps and stores every fund. One fund's failure never stops the rest. */
final class RefreshFunds
{
    public function __construct(
        private readonly FundSource $source,
        private readonly FundMapper $mapper,
        private readonly FundRepository $repository,
        private readonly Clock $clock,
    ) {
    }

    public function run(): RefreshReport
    {
        $results = $this->source->fetchAll();
        // Read once, so every fund in a run carries the same time.
        $fetchedAt = $this->clock->now();

        $updated = [];
        $failures = [];
        foreach ($results as $sedol => $result) {
            // PHP turns an all-digit array key into an int.
            $sedol = (string) $sedol;

            if ($result->failure !== null) {
                $failures[] = "{$sedol}: {$result->failure}";
                continue;
            }

            try {
                $this->repository->save($this->mapper->map($result->payload, $sedol, $fetchedAt));
                $updated[] = $sedol;
            } catch (InvalidFundPayload $e) {
                // Its message already starts with the SEDOL.
                $failures[] = $e->getMessage();
            } catch (Exception $e) {
                $failures[] = "{$sedol}: {$e->getMessage()}";
            }
        }

        return new RefreshReport($updated, $failures);
    }
}
