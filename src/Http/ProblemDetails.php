<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Response;

/** The only error shape the API returns (RFC 9457). */
final class ProblemDetails
{
    /** @param array<string, mixed> $extensions extra members; they cannot replace the standard four */
    public static function response(int $status, string $detail, array $extensions = []): ResponseInterface
    {
        $response = new Response($status);
        $problem = [
            'type' => 'about:blank',
            // With about:blank the title is the status phrase.
            'title' => $response->getReasonPhrase(),
            'status' => $status,
            'detail' => $detail,
        ] + $extensions;

        // Substitution: a client's parameter name may not be valid UTF-8.
        $response->getBody()->write(json_encode(
            $problem,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        ));

        return $response->withHeader('Content-Type', 'application/problem+json');
    }
}
