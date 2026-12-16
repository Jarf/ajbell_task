<?php

declare(strict_types=1);

namespace App\Ingest;

use Generator;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Pool;
use GuzzleHttp\Promise\PromiseInterface;
use JsonException;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/** Fetches every configured fund at once. Only a 200 with a JSON body counts. */
final class FundSource
{
    private const int CONCURRENCY = 4;

    /** @param array<string, string> $urls SEDOL => URL */
    public function __construct(
        private readonly ClientInterface $client,
        private readonly array $urls,
        private readonly float $timeout,
        private readonly float $connectTimeout,
    ) {
    }

    /**
     * A failed fetch is a result, not an exception, so it cannot affect the
     * other funds. PHP turns an all-digit SEDOL key into an int.
     *
     * @return array<string, SourceResult> one per SEDOL, in configured order
     */
    public function fetchAll(): array
    {
        $results = [];

        $pool = new Pool($this->client, $this->requests(), [
            'concurrency' => self::CONCURRENCY,
            'fulfilled' => function (ResponseInterface $response, string|int $sedol) use (&$results): void {
                $results[$sedol] = $this->read($response);
            },
            'rejected' => function (mixed $reason, string|int $sedol) use (&$results): void {
                // Anything that is not a transfer error is a bug: let it surface.
                if (!$reason instanceof GuzzleException) {
                    throw $reason instanceof Throwable ? $reason : new LogicException('Unknown fetch rejection');
                }
                $results[$sedol] = SourceResult::failed("request failed: {$reason->getMessage()}");
            },
        ]);
        $pool->promise()->wait();

        // Responses arrive in any order.
        $ordered = [];
        foreach (array_keys($this->urls) as $sedol) {
            $ordered[$sedol] = $results[$sedol];
        }

        return $ordered;
    }

    /** @return Generator<string, callable(): PromiseInterface> */
    private function requests(): Generator
    {
        foreach ($this->urls as $sedol => $url) {
            yield $sedol => fn (): PromiseInterface => $this->client->requestAsync('GET', $url, [
                'timeout' => $this->timeout,
                'connect_timeout' => $this->connectTimeout,
                'allow_redirects' => false,
                // Statuses are checked in read().
                'http_errors' => false,
            ]);
        }
    }

    private function read(ResponseInterface $response): SourceResult
    {
        if ($response->getStatusCode() !== 200) {
            return SourceResult::failed("HTTP {$response->getStatusCode()}");
        }

        try {
            return SourceResult::fetched(
                json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
            );
        } catch (JsonException $e) {
            return SourceResult::failed("invalid JSON: {$e->getMessage()}");
        }
    }
}
