<?php

declare(strict_types=1);

namespace App\Http;

use App\Fund\FundRepository;
use Closure;
use Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Healthy means the database answers and holds fund data. */
final class HealthHandler
{
    /** @param Closure(string): void $log */
    public function __construct(
        private readonly FundRepository $repository,
        private readonly Closure $log,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $lastRefreshedAt = $this->repository->lastRefreshedAt();
        } catch (Exception $e) {
            ($this->log)((string) $e);

            return ProblemDetails::response(503, 'The database is unavailable.');
        }

        if ($lastRefreshedAt === null) {
            return ProblemDetails::response(503, 'No fund data yet: run php bin/refresh.');
        }

        $response->getBody()->write(json_encode(
            ['status' => 'ok', 'lastRefreshedAt' => $lastRefreshedAt->format(DATE_ATOM)],
            JSON_THROW_ON_ERROR,
        ));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
