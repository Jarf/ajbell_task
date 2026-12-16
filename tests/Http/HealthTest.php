<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Fund\Fund;
use App\Fund\FundFilter;
use App\Fund\FundPage;
use App\Fund\FundRepository;
use App\Http\AppFactory;
use App\Storage\InMemoryFundRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\FundFactory;

final class HealthTest extends TestCase
{
    use AssertsProblemDetails;

    /** @var list<string> */
    private array $logged = [];

    public function testReportsOkWithTheNewestFetchTime(): void
    {
        $repository = new InMemoryFundRepository();
        $repository->save(FundFactory::make(sedol: 'AAA', fetchedAt: new DateTimeImmutable('2026-01-01T00:00:00Z')));
        $repository->save(FundFactory::make(sedol: 'BBB', fetchedAt: new DateTimeImmutable('2026-02-01T00:00:00Z')));

        $response = $this->health($repository);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            '{"status":"ok","lastRefreshedAt":"2026-02-01T00:00:00+00:00"}',
            (string) $response->getBody(),
        );
    }

    public function testNoFundDataIsUnavailable(): void
    {
        self::assertProblem(
            $this->health(new InMemoryFundRepository()),
            503,
            'Service Unavailable',
            'No fund data yet: run php bin/refresh.',
        );
    }

    public function testBrokenDatabaseIsUnavailableAndLogged(): void
    {
        $repository = new class () implements FundRepository {
            public function save(Fund $fund): void
            {
                throw new RuntimeException('no such table: funds');
            }

            public function findBySedol(string $sedol): ?Fund
            {
                throw new RuntimeException('no such table: funds');
            }

            public function search(FundFilter $filter): FundPage
            {
                throw new RuntimeException('no such table: funds');
            }

            public function lastRefreshedAt(): ?DateTimeImmutable
            {
                throw new RuntimeException('no such table: funds');
            }
        };

        $response = $this->health($repository);

        self::assertProblem($response, 503, 'Service Unavailable', 'The database is unavailable.');
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('no such table', $this->logged[0]);
    }

    private function health(FundRepository $repository): ResponseInterface
    {
        $app = AppFactory::create($repository, function (string $message): void {
            $this->logged[] = $message;
        });

        return $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/health'));
    }
}
