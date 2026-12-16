<?php

declare(strict_types=1);

namespace App\Ingest;

final readonly class RefreshReport
{
    /**
     * @param list<string> $updated  SEDOLs saved
     * @param list<string> $failures one "SEDOL: reason" per failed fund
     */
    public function __construct(
        public array $updated,
        public array $failures,
    ) {
    }

    public function exitCode(): int
    {
        return $this->failures === [] ? 0 : 1;
    }
}
