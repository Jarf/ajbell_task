<?php

declare(strict_types=1);

namespace Tests\Ingest;

use App\Ingest\FundSource;
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class FundSourceTest extends TestCase
{
    private const array SEDOLS = ['BYW8RV9', 'BYW8RX1', 'BYW8VG2', 'BN0S2V9'];

    /** @var list<array{RequestInterface, array<mixed>}> */
    private array $sent = [];

    public function testFetchesEveryFundDecodedAndKeyedBySedol(): void
    {
        $results = $this->source()->fetchAll();

        self::assertSame(self::SEDOLS, array_keys($results));
        foreach (self::SEDOLS as $sedol) {
            self::assertNull($results[$sedol]->failure);
            self::assertSame(json_decode(self::file("{$sedol}.json"), true), $results[$sedol]->payload);
        }
    }

    /**
     * @param Closure(RequestInterface): (ResponseInterface|Throwable) $reply
     * @param non-empty-string                                         $reason
     */
    #[DataProvider('failures')]
    public function testFailedFetchCarriesAReasonAndLeavesTheOthers(Closure $reply, string $reason): void
    {
        $results = $this->source(['BYW8RX1' => $reply])->fetchAll();

        self::assertNotNull($results['BYW8RX1']->failure);
        self::assertStringStartsWith($reason, $results['BYW8RX1']->failure);
        self::assertNull($results['BYW8RX1']->payload);
        foreach (['BYW8RV9', 'BYW8VG2', 'BN0S2V9'] as $sedol) {
            self::assertNull($results[$sedol]->failure);
        }
    }

    /** @return iterable<string, array{Closure(RequestInterface): (ResponseInterface|Throwable), string}> */
    public static function failures(): iterable
    {
        $xml = self::file('non-json-body.xml');

        yield '403 with XML' => [self::respond(403, $xml), 'HTTP 403'];
        yield '404' => [self::respond(404), 'HTTP 404'];
        yield '500' => [self::respond(500), 'HTTP 500'];
        yield 'redirect is not followed' => [
            self::respond(302, '', ['Location' => 'https://example.test/moved']), 'HTTP 302',
        ];
        yield 'other 2xx' => [self::respond(204), 'HTTP 204'];
        yield '200 with XML' => [self::respond(200, $xml), 'invalid JSON'];
        yield '200 with truncated JSON' => [self::respond(200, '{"data":'), 'invalid JSON'];
        yield '200 with empty body' => [self::respond(200), 'invalid JSON'];
        yield 'connection error' => [
            static fn (RequestInterface $request) => new ConnectException('Could not connect', $request),
            'request failed: Could not connect',
        ];
        yield 'timeout error' => [
            static fn (RequestInterface $request) => new ConnectTimeoutException('Timed out', $request),
            'request failed: Timed out',
        ];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return Closure(): Response
     */
    private static function respond(int $status, string $body = '', array $headers = []): Closure
    {
        return static fn (): Response => new Response($status, $headers, $body);
    }

    public function testRequestsUseTheConfiguredUrlsAndLimits(): void
    {
        $this->source()->fetchAll();

        self::assertCount(4, $this->sent);
        foreach ($this->sent as $index => [$request, $options]) {
            self::assertSame('GET', $request->getMethod());
            self::assertSame('https://example.test/' . self::SEDOLS[$index] . '.json', (string) $request->getUri());
            self::assertSame(7.0, $options['timeout']);
            self::assertSame(3.0, $options['connect_timeout']);
            self::assertFalse($options['allow_redirects']);
        }
    }

    #[DataProvider('nonObjects')]
    public function testValidJsonThatIsNotAnObjectIsFetched(string $body, mixed $payload): void
    {
        $results = $this->source(['BYW8RV9' => static fn (): Response => new Response(200, [], $body)])->fetchAll();

        self::assertNull($results['BYW8RV9']->failure);
        self::assertSame($payload, $results['BYW8RV9']->payload);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function nonObjects(): iterable
    {
        yield 'null' => ['null', null];
        yield 'empty list' => ['[]', []];
    }

    /**
     * A source whose replies are chosen by URL, so they do not depend on the
     * order of requests. Funds not overridden return their real fixture.
     *
     * @param array<string, Closure(RequestInterface): (ResponseInterface|Throwable)> $replies keyed by SEDOL
     */
    private function source(array $replies = []): FundSource
    {
        $router = function (RequestInterface $request, array $options) use ($replies): ResponseInterface|Throwable {
            $this->sent[] = [$request, $options];
            $sedol = basename($request->getUri()->getPath(), '.json');

            return isset($replies[$sedol])
                ? $replies[$sedol]($request)
                : new Response(200, [], self::file("{$sedol}.json"));
        };
        $urls = [];
        foreach (self::SEDOLS as $sedol) {
            $urls[$sedol] = "https://example.test/{$sedol}.json";
        }

        return new FundSource(
            new Client(['handler' => HandlerStack::create(new MockHandler(array_fill(0, 4, $router)))]),
            $urls,
            7.0,
            3.0,
        );
    }

    private static function file(string $name): string
    {
        $contents = file_get_contents(__DIR__ . "/../fixtures/{$name}");
        self::assertIsString($contents);

        return $contents;
    }
}
