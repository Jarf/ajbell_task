<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;

/** The one way a successful JSON body is written. */
final class JsonResponse
{
    /** @param array<string, mixed> $body */
    public static function write(ResponseInterface $response, array $body): ResponseInterface
    {
        $response->getBody()->write(
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );

        return $response->withHeader('Content-Type', 'application/json');
    }
}
