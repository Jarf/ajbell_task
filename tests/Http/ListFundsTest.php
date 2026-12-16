<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Fund\AssetAllocation;
use App\Fund\Document;
use App\Fund\Holding;
use App\Http\AppFactory;
use App\Storage\InMemoryFundRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\FundFactory;

final class ListFundsTest extends TestCase
{
    use AssertsProblemDetails;

    private InMemoryFundRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryFundRepository();
    }

    public function testDefaultsSortByNameAndDescribeThePage(): void
    {
        $this->seed();

        $response = $this->request('GET', '/funds');
        $body = $this->decode($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(['BBB0002', 'CCC0003', 'AAA0001'], array_column($body['data'], 'sedol'));
        self::assertSame(
            [
                'page' => 1,
                'perPage' => 10,
                'total' => 3,
                'totalPages' => 1,
                'lastRefreshedAt' => '2026-03-01T00:00:00+00:00',
            ],
            $body['meta'],
        );
    }

    public function testQueryFiltersSortsAndPages(): void
    {
        $this->seed();

        $body = $this->decode($this->request(
            'GET',
            '/funds?sector=mixed+investment+0-35%25+shares&maxOngoingCharge=0.5&sort=ongoingCharge&order=desc'
            . '&perPage=1&page=2',
        ));

        self::assertSame(['AAA0001'], array_column($body['data'], 'sedol'));
        self::assertSame(2, $body['meta']['page']);
        self::assertSame(1, $body['meta']['perPage']);
        self::assertSame(2, $body['meta']['total']);
        self::assertSame(2, $body['meta']['totalPages']);
    }

    public function testEachItemIsTheSameAsTheDetailResponse(): void
    {
        $this->seed();

        $items = $this->decode($this->request('GET', '/funds'))['data'];

        self::assertCount(3, $items);
        foreach ($items as $item) {
            self::assertIsString($item['sedol']);
            $response = $this->request('GET', "/funds/{$item['sedol']}");
            $detail = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($detail);
            self::assertSame($detail['data'], $item);
        }
    }

    public function testNoMatchesIsAnEmptyListWithTheRefreshTime(): void
    {
        $this->seed();

        $body = $this->decode($this->request('GET', '/funds?srri=1'));

        self::assertSame([], $body['data']);
        self::assertSame(0, $body['meta']['total']);
        self::assertSame(0, $body['meta']['totalPages']);
        self::assertSame('2026-03-01T00:00:00+00:00', $body['meta']['lastRefreshedAt']);
    }

    public function testEmptyRepositoryIsStillOk(): void
    {
        $response = $this->request('GET', '/funds');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            '{"data":[],"meta":{"page":1,"perPage":10,"total":0,"totalPages":0,"lastRefreshedAt":null}}',
            (string) $response->getBody(),
        );
    }

    public function testPagePastTheEndIsEmptyButKeepsTheTotal(): void
    {
        $this->seed();

        $body = $this->decode($this->request('GET', '/funds?page=9'));

        self::assertSame([], $body['data']);
        self::assertSame(3, $body['meta']['total']);
    }

    public function testOnlyGetIsAllowed(): void
    {
        $response = $this->request('POST', '/funds');

        self::assertProblem($response, 405, 'Method Not Allowed', 'This resource does not support POST.');
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    private function seed(): void
    {
        $rows = [
            ['AAA0001', 'Charlie', 'Mixed Investment 0-35% Shares', 0.31, '2026-01-01'],
            ['BBB0002', 'Alpha', 'Mixed Investment 0-35% Shares', 0.45, '2026-03-01'],
            ['CCC0003', 'Bravo', 'Flexible Investment', 0.9, '2026-02-01'],
        ];

        foreach ($rows as [$sedol, $name, $sector, $charge, $fetched]) {
            $this->repository->save(FundFactory::make(
                sedol: $sedol,
                name: $name,
                sector: $sector,
                ongoingCharge: $charge,
                documents: [new Document('1', 'KIID', 'https://example.test/kiid')],
                assetAllocation: [new AssetAllocation('Stock', 50)],
                topHoldings: [new Holding('Holding £', 1.5)],
                fetchedAt: new DateTimeImmutable("{$fetched}T00:00:00Z"),
            ));
        }
    }

    private function request(string $method, string $uri): ResponseInterface
    {
        $app = AppFactory::create($this->repository, static function (string $message): void {
        });

        return $app->handle((new ServerRequestFactory())->createServerRequest($method, $uri));
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} a list response */
    private function decode(ResponseInterface $response): array
    {
        /** @var array{data: list<array<string, mixed>>, meta: array<string, mixed>} $body */
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        return $body;
    }
}
