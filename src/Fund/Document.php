<?php

declare(strict_types=1);

namespace App\Fund;

final readonly class Document
{
    public function __construct(
        public string $id,
        public string $type,
        public string $url,
    ) {
    }
}
