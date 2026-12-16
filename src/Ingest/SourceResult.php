<?php

declare(strict_types=1);

namespace App\Ingest;

/** The outcome of fetching one fund: a decoded payload, or why there is none. */
final readonly class SourceResult
{
    private function __construct(
        public mixed $payload,
        public ?string $failure,
    ) {
    }

    public static function fetched(mixed $payload): self
    {
        return new self($payload, null);
    }

    public static function failed(string $reason): self
    {
        return new self(null, $reason);
    }
}
