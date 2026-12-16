<?php

declare(strict_types=1);

namespace App\Http;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Throwable;

/** Turns anything thrown while handling a request into a problem response. */
final class ErrorHandler
{
    /** @param Closure(string): void $log */
    public function __construct(private readonly Closure $log)
    {
    }

    public function __invoke(ServerRequestInterface $request, Throwable $error): ResponseInterface
    {
        if ($error instanceof InvalidQuery) {
            return ProblemDetails::response(400, $error->getMessage(), ['invalidParams' => $error->invalidParams]);
        }

        if ($error instanceof HttpNotFoundException) {
            return ProblemDetails::response(404, 'No resource matches this URL.');
        }

        if ($error instanceof HttpMethodNotAllowedException) {
            return ProblemDetails::response(405, "This resource does not support {$request->getMethod()}.")
                ->withHeader('Allow', implode(', ', $error->getAllowedMethods()));
        }

        if ($error instanceof HttpException) {
            return ProblemDetails::response($error->getCode(), $error->getMessage());
        }

        // The cause is for the log only, never for the client.
        ($this->log)((string) $error);

        return ProblemDetails::response(500, 'The server could not complete the request.');
    }
}
