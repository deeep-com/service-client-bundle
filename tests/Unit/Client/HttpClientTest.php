<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Client;

use Deeep\ServiceClient\Client\HttpClient;
use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\AsyncResultInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\TransportInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Request\Request;
use GuzzleHttp\Promise\FulfilledPromise;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(HttpClient::class)]
final class HttpClientTest extends TestCase
{
    public function testSendSimpleRequest(): void
    {
        $expectedResponse = Response::fromRawResponse(200, [], '{"data": "test"}');

        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(
                HttpMethod::GET,
                'https://api.example.com/users',
                self::anything(),
                [],
                null,
                self::isInstanceOf(TimeoutConfig::class),
                [],
            )
            ->willReturn($expectedResponse);

        $client = new HttpClient($transport, $this->createConfigResolver());
        $request = new Request('api', HttpMethod::GET, '/users');

        $response = $client->send($request);

        self::assertSame($expectedResponse, $response);
    }

    public function testSendWithAbsoluteUrl(): void
    {
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(
                HttpMethod::GET,
                'https://other.example.com/path',
                self::anything(),
                [],
                null,
                self::anything(),
                [],
            )
            ->willReturn($expectedResponse);

        $client = new HttpClient($transport, $this->createConfigResolver());
        $request = new Request('api', HttpMethod::GET, 'https://other.example.com/path');

        $client->send($request);
    }

    public function testSendWithQueryAndBody(): void
    {
        $expectedResponse = Response::fromRawResponse(201, [], '{}');
        $body = ['name' => 'John'];
        $query = ['include' => 'profile'];

        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(
                HttpMethod::POST,
                'https://api.example.com/users',
                self::anything(),
                $query,
                $body,
                self::anything(),
                [],
            )
            ->willReturn($expectedResponse);

        $client = new HttpClient($transport, $this->createConfigResolver());
        $request = new Request('api', HttpMethod::POST, '/users', [], $query, $body);

        $response = $client->send($request);

        self::assertSame(201, $response->getStatusCode());
    }

    public function testSendCallsOnResponseCallback(): void
    {
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn($expectedResponse);

        $client = new HttpClient($transport, $this->createConfigResolver());
        $request = new Request('api', HttpMethod::GET, '/path');

        $callbackCalled = false;
        $callbackResponse = null;

        $client->send($request, static function (ResponseInterface $response) use (&$callbackCalled, &$callbackResponse) {
            $callbackCalled = true;
            $callbackResponse = $response;
        });

        self::assertTrue($callbackCalled);
        self::assertSame($expectedResponse, $callbackResponse);
    }

    public function testSendWithMiddleware(): void
    {
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn($expectedResponse);

        $middleware = $this->createMock(MiddlewareInterface::class);
        $middleware->method('getPriority')->willReturn(50);
        $middleware->expects(self::once())
            ->method('process')
            ->willReturnCallback(static fn (RequestInterface $req, RequestContext $ctx, callable $next) => $next($req, $ctx));

        $client = new HttpClient($transport, $this->createConfigResolver(), [$middleware]);
        $request = new Request('api', HttpMethod::GET, '/path');

        $response = $client->send($request);

        self::assertSame($expectedResponse, $response);
    }

    public function testSendWithMappableRequest(): void
    {
        $rawResponse = Response::fromRawResponse(200, [], '{"id": 1, "name": "John"}');

        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn($rawResponse);

        $mappedData = new stdClass();
        $mappedData->id = 1;
        $mappedData->name = 'John';

        $request = new class ($mappedData) implements RequestInterface, MappableRequestInterface {
            public function __construct(private stdClass $mappedData) {}

            public function getService(): string {
                return 'api'; }

            public function getMethod(): HttpMethod {
                return HttpMethod::GET; }

            public function getUri(): string {
                return '/users/1'; }

            public function getHeaders(): array {
                return []; }

            public function getQuery(): array {
                return []; }

            public function getBody(): mixed {
                return null; }

            public function mapResponse(ResponseInterface $response): stdClass
            {
                return $this->mappedData;
            }
        };

        $client = new HttpClient($transport, $this->createConfigResolver());
        $response = $client->send($request);

        self::assertSame($mappedData, $response->getData());
    }

    public function testSendBatchReturnsAsyncResults(): void
    {
        $response = Response::fromRawResponse(200, [], '{}');
        $promise = new FulfilledPromise($response);

        $transport = $this->createStub(TransportInterface::class);
        $transport->method('sendAsync')->willReturn($promise);

        $client = new HttpClient($transport, $this->createConfigResolver());

        $requests = [
            'req1' => new Request('api', HttpMethod::GET, '/users/1'),
            'req2' => new Request('api', HttpMethod::GET, '/users/2'),
        ];

        $results = $client->sendBatch($requests);

        self::assertCount(2, $results);
        self::assertArrayHasKey('req1', $results);
        self::assertArrayHasKey('req2', $results);
        self::assertInstanceOf(AsyncResultInterface::class, $results['req1']);
        self::assertInstanceOf(AsyncResultInterface::class, $results['req2']);
    }

    public function testAwaitCollectsResponses(): void
    {
        $response1 = Response::fromRawResponse(200, [], '{"id": 1}');
        $response2 = Response::fromRawResponse(200, [], '{"id": 2}');

        $asyncResult1 = $this->createStub(AsyncResultInterface::class);
        $asyncResult1->method('await')->willReturn($response1);

        $asyncResult2 = $this->createStub(AsyncResultInterface::class);
        $asyncResult2->method('await')->willReturn($response2);

        $transport = $this->createStub(TransportInterface::class);
        $client = new HttpClient($transport, $this->createConfigResolver());

        $responses = $client->await($asyncResult1, $asyncResult2);

        self::assertCount(2, $responses);
        self::assertSame($response1, $responses[0]);
        self::assertSame($response2, $responses[1]);
    }

    public function testBuildUrlConcatenatesCorrectly(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(
                self::anything(),
                'https://api.example.com/v1/users',
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
            )
            ->willReturn(Response::fromRawResponse(200, [], '{}'));

        $configResolver = $this->createConfigResolver('https://api.example.com/v1/');
        $client = new HttpClient($transport, $configResolver);

        $client->send(new Request('api', HttpMethod::GET, '/users'));
    }

    private function createConfigResolver(string $baseUrl = 'https://api.example.com'): ConfigResolver
    {
        $clientConfig = ClientConfig::fromArray([
            'defaults' => [],
            'services' => [
                'api' => ['host' => $baseUrl],
            ],
        ]);

        return new ConfigResolver($clientConfig);
    }
}
