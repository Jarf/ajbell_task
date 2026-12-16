<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Fund\FundFilter;
use App\Fund\FundSort;
use App\Fund\SortOrder;
use App\Http\AppFactory;
use App\Http\InvalidQuery;
use App\Http\ListFundsQuery;
use App\Storage\InMemoryFundRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ListFundsQueryTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    public function testEmptyQueryGivesTheDefaults(): void
    {
        self::assertEquals(new FundFilter(), ListFundsQuery::parse(''));
        self::assertEquals(new FundFilter(), ListFundsQuery::parse('&&'));
    }

    public function testEveryParameterFillsTheFilter(): void
    {
        $filter = ListFundsQuery::parse(
            'maxOngoingCharge=0.31&analystRating=4&srri=5&sector=Mixed+Investment%200-35%25+Shares'
            . '&sort=ongoingCharge&order=desc&page=2&perPage=100',
        );

        self::assertEquals(
            new FundFilter(
                0.31,
                4,
                5,
                'Mixed Investment 0-35% Shares',
                FundSort::OngoingCharge,
                SortOrder::Desc,
                2,
                100,
            ),
            $filter,
        );
    }

    public function testZeroIsAccepted(): void
    {
        $filter = ListFundsQuery::parse('maxOngoingCharge=0&analystRating=0');

        self::assertSame(0.0, $filter->maxOngoingCharge);
        self::assertSame(0, $filter->analystRating);
    }

    #[DataProvider('badValues')]
    public function testBadValueIsRejected(string $name, string $value, string $reason): void
    {
        self::assertSame([['name' => $name, 'reason' => $reason]], $this->errorsFor("{$name}={$value}"));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function badValues(): iterable
    {
        $rules = [
            'maxOngoingCharge' => [
                ['', 'abc', '-1', '1e3', '.5', '%2B1', str_repeat('9', 400)],
                'must be a number of 0 or more',
            ],
            'analystRating' => [['', '-1', '4.0', '04', '1234567890'], 'must be a whole number of 0 or more'],
            'srri' => [['', '0', '8', 'x', '5%0A'], 'must be a whole number from 1 to 7'],
            'sector' => [['', '%FF'], 'must be non-empty text'],
            'sort' => [
                ['', 'colour', 'Name'],
                'must be one of: name, ongoingCharge, analystRating, srri, price, sector',
            ],
            'order' => [['', 'up', 'ASC'], 'must be one of: asc, desc'],
            'page' => [['', '0', '-1', '1.5'], 'must be a whole number of 1 or more'],
            'perPage' => [['', '0', '101', 'abc'], 'must be a whole number from 1 to 100'],
        ];

        foreach ($rules as $name => [$values, $reason]) {
            foreach ($values as $value) {
                yield "{$name}=" . substr($value, 0, 20) => [$name, $value, $reason];
            }
        }
    }

    #[DataProvider('badNames')]
    public function testBadNameIsRejected(string $query, string $name, string $reason): void
    {
        self::assertSame([['name' => $name, 'reason' => $reason]], $this->errorsFor($query));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function badNames(): iterable
    {
        $unknown = 'is not a recognised parameter';
        $twice = 'must be given only once';

        yield 'unknown' => ['colour=red', 'colour', $unknown];
        yield 'wrong case' => ['SRRI=4', 'SRRI', $unknown];
        yield 'array style' => ['srri%5B%5D=4', 'srri[]', $unknown];
        yield 'all digits' => ['5=1', '5', $unknown];
        yield 'no value' => ['colour', 'colour', $unknown];
        yield 'repeated' => ['srri=4&srri=5', 'srri', $twice];
        yield 'repeated, same value' => ['page=1&page=1', 'page', $twice];
    }

    public function testEveryErrorIsListedInTheOrderGiven(): void
    {
        self::assertSame(
            ['perPage', 'colour', 'srri'],
            array_column($this->errorsFor('perPage=abc&colour=red&sort=name&srri=9'), 'name'),
        );
    }

    public function testRejectionIsA400ProblemAndIsNotLogged(): void
    {
        $response = $this->request('/query?perPage=abc&colour=red');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            [
                'type' => 'about:blank',
                'title' => 'Bad Request',
                'status' => 400,
                'detail' => 'The query parameters are invalid.',
                'invalidParams' => [
                    ['name' => 'perPage', 'reason' => 'must be a whole number from 1 to 100'],
                    ['name' => 'colour', 'reason' => 'is not a recognised parameter'],
                ],
            ],
            json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
        self::assertSame([], $this->logged);
    }

    public function testNameWithInvalidBytesIsStillA400(): void
    {
        $response = $this->request('/query?%FF=1');

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString("\"name\":\"\u{FFFD}\"", (string) $response->getBody());
    }

    /** @return list<array{name: string, reason: string}> */
    private function errorsFor(string $query): array
    {
        try {
            ListFundsQuery::parse($query);
        } catch (InvalidQuery $e) {
            return $e->invalidParams;
        }

        self::fail("Expected {$query} to be rejected.");
    }

    /** Through a test-only route: GET /funds arrives in step 15. */
    private function request(string $uri): ResponseInterface
    {
        $app = AppFactory::create(new InMemoryFundRepository(), function (string $message): void {
            $this->logged[] = $message;
        });
        $app->get('/query', static function (ServerRequestInterface $request, ResponseInterface $response) {
            ListFundsQuery::parse($request->getUri()->getQuery());

            return $response;
        });

        return $app->handle((new ServerRequestFactory())->createServerRequest('GET', $uri));
    }
}
