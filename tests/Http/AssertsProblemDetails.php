<?php

declare(strict_types=1);

namespace Tests\Http;

use Psr\Http\Message\ResponseInterface;

trait AssertsProblemDetails
{
    private static function assertProblem(ResponseInterface $response, int $status, string $title, string $detail): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail],
            json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
    }
}
