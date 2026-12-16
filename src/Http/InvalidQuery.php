<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/** The query string is unusable; carries every offending parameter. */
final class InvalidQuery extends RuntimeException
{
    /** @param non-empty-list<array{name: string, reason: string}> $invalidParams */
    public function __construct(public readonly array $invalidParams)
    {
        parent::__construct('The query parameters are invalid.');
    }
}
