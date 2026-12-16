<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Fund\Currency;
use App\Fund\Price;
use App\Http\AppFactory;
use App\Ingest\FundMapper;
use App\Storage\InMemoryFundRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\FundFactory;

final class ShowFundTest extends TestCase
{
    use AssertsProblemDetails;

    private InMemoryFundRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryFundRepository();
    }

    public function testReturnsEveryFieldOfARealFund(): void
    {
        $json = file_get_contents(__DIR__ . '/../fixtures/BYW8RV9.json');
        self::assertIsString($json);
        /**
         * @var array{data: array{
         *     quote: array<string, mixed>,
         *     profile: array<string, mixed>,
         *     documents: list<array<string, string>>,
         *     portfolio: array{
         *         asset: list<array{label: string, value: float|int}>,
         *         top10Holdings: list<array<string, mixed>>
         *     }
         * }} $source
         */
        $source = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->repository->save((new FundMapper())->map(
            $source,
            'BYW8RV9',
            new DateTimeImmutable('2026-12-16T13:33:09+00:00'),
        ));

        $response = $this->request('GET', '/funds/BYW8RV9');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('£', (string) $response->getBody());
        $data = $source['data'];
        self::assertSame(['data' => [
            'sedol' => 'BYW8RV9',
            'name' => 'VT AJ Bell Cautious I Acc',
            'sector' => 'Mixed Investment 0-35% Shares',
            'price' => ['value' => 118.561, 'currency' => 'GBX', 'valueGbp' => 1.18561],
            'lastPriceDate' => '2024-06-04',
            'ongoingCharge' => 0.31,
            'analystRating' => 4,
            'analystRatingLabel' => 'Neutral',
            'srri' => 4,
            'objective' => $data['profile']['objective'],
            'documents' => $data['documents'],
            'assetAllocation' => array_map(
                static fn (array $a): array => ['label' => $a['label'], 'percentage' => $a['value']],
                $data['portfolio']['asset'],
            ),
            'topHoldings' => $data['portfolio']['top10Holdings'],
            'fetchedAt' => '2026-12-16T13:33:09+00:00',
        ]], $this->decode($response));
    }

    public function testNullSrriIsPresentAsNull(): void
    {
        $this->repository->save(FundFactory::make(srri: null));

        self::assertStringContainsString('"srri":null', (string) $this->request('GET', '/funds/BYW8RV9')->getBody());
    }

    public function testPoundPriceIsUnchanged(): void
    {
        $this->repository->save(FundFactory::make(price: new Price(1.20138, Currency::GBP)));

        self::assertStringContainsString(
            '"price":{"value":1.20138,"currency":"GBP","valueGbp":1.20138}',
            (string) $this->request('GET', '/funds/BYW8RV9')->getBody(),
        );
    }

    public function testZerosStayNumbersAndEmptyListsStayLists(): void
    {
        $this->repository->save(FundFactory::make(ongoingCharge: 0, analystRating: 0));

        $body = (string) $this->request('GET', '/funds/BYW8RV9')->getBody();

        self::assertStringContainsString('"ongoingCharge":0,"analystRating":0,', $body);
        self::assertStringContainsString('"documents":[],"assetAllocation":[],"topHoldings":[],', $body);
    }

    public function testSedolIsNotCaseSensitive(): void
    {
        $this->repository->save(FundFactory::make());

        self::assertSame(200, $this->request('GET', '/funds/byw8rv9')->getStatusCode());
    }

    #[DataProvider('unknownPaths')]
    public function testUnknownSedolIsNotFound(string $path): void
    {
        $this->repository->save(FundFactory::make());

        self::assertProblem($this->request('GET', $path), 404, 'Not Found', 'No fund has that SEDOL.');
    }

    /** @return iterable<string, array{string}> */
    public static function unknownPaths(): iterable
    {
        yield 'unknown' => ['/funds/NOPE000'];
        yield 'invalid UTF-8' => ['/funds/%FF'];
        yield 'very long' => ['/funds/' . str_repeat('A', 5000)];
    }

    public function testOnlyGetIsAllowed(): void
    {
        $response = $this->request('POST', '/funds/BYW8RV9');

        self::assertProblem($response, 405, 'Method Not Allowed', 'This resource does not support POST.');
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    private function request(string $method, string $path): ResponseInterface
    {
        $app = AppFactory::create($this->repository, static function (string $message): void {
        });

        return $app->handle((new ServerRequestFactory())->createServerRequest($method, $path));
    }

    /** @return array<mixed> */
    private function decode(ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }
}
