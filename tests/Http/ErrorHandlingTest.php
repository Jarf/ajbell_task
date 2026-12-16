<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Http\AppFactory;
use App\Storage\InMemoryFundRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Throwable;
use TypeError;

final class ErrorHandlingTest extends TestCase
{
    use AssertsProblemDetails;

    /** @var list<string> */
    private array $logged = [];

    public function testUnknownRoute(): void
    {
        self::assertProblem($this->request('GET', '/nope'), 404, 'Not Found', 'No resource matches this URL.');
        self::assertSame([], $this->logged);
    }

    public function testWrongMethodListsTheAllowedOnes(): void
    {
        $response = $this->request('POST', '/health');

        self::assertProblem($response, 405, 'Method Not Allowed', 'This resource does not support POST.');
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    #[DataProvider('failures')]
    public function testUnexpectedFailureIsLoggedAndNotLeaked(Throwable $failure): void
    {
        $response = $this->request('GET', '/boom', $failure);

        // The exact detail below is fixed, so nothing from the error is in it.
        self::assertProblem($response, 500, 'Internal Server Error', 'The server could not complete the request.');
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('secret', $this->logged[0]);
    }

    /** @return iterable<string, array{Throwable}> */
    public static function failures(): iterable
    {
        yield 'exception' => [new RuntimeException('secret /var/funds.sqlite')];
        yield 'PHP error' => [new TypeError('secret internal type')];
    }

    private function request(string $method, string $path, ?Throwable $failure = null): ResponseInterface
    {
        $app = AppFactory::create(new InMemoryFundRepository(), function (string $message): void {
            $this->logged[] = $message;
        });
        if ($failure !== null) {
            $app->get('/boom', static fn () => throw $failure);
        }

        return $app->handle((new ServerRequestFactory())->createServerRequest($method, $path));
    }
}
