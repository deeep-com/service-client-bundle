<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Transport;

use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\ConnectionException;
use Deeep\ServiceClient\Exception\TimeoutException;
use Deeep\ServiceClient\Transport\GuzzleTransport;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GuzzleTransport::class)]
final class GuzzleTransportTest extends TestCase
{
    public function testSendSuccessfulRequest(): void
    {
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{"data": "test"}'),
        ]);

        $transport = new GuzzleTransport(
            new Client(['handler' => HandlerStack::create($mock)]),
        );

        $response = $transport->send(
            HttpMethod::GET,
            'https://api.example.com/users',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"data": "test"}', $response->getRawBody());
        self::assertArrayHasKey('elapsed_ms', $response->getInfo());
    }

    public function testSendWithHeaders(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::POST,
            'https://api.example.com/data',
            headers: ['Authorization' => 'Bearer token', 'X-Custom' => 'value'],
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        self::assertSame('Bearer token', $request->getHeaderLine('Authorization'));
        self::assertSame('value', $request->getHeaderLine('X-Custom'));
    }

    public function testSendWithQuery(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::GET,
            'https://api.example.com/search',
            query: ['q' => 'test', 'page' => 1],
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        self::assertSame('q=test&page=1', $request->getUri()->getQuery());
    }

    public function testSendWithJsonBody(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(201, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::POST,
            'https://api.example.com/users',
            body: ['name' => 'John', 'email' => 'john@example.com'],
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        $body = (string) $request->getBody();
        self::assertJson($body);
        $decoded = json_decode($body, true);
        self::assertSame('John', $decoded['name']);
        self::assertSame('john@example.com', $decoded['email']);
    }

    public function testSendWithTimeout(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));
        $timeout = new TimeoutConfig(10.0, 60.0);

        $transport->send(
            HttpMethod::GET,
            'https://api.example.com/slow',
            timeout: $timeout,
        );

        self::assertCount(1, $container);
        $options = $container[0]['options'];
        self::assertSame(10.0, $options['connect_timeout']);
        self::assertSame(60.0, $options['timeout']);
    }

    public function testSendThrowsTimeoutException(): void
    {
        $request = new Request('GET', 'https://api.example.com/slow');
        $mock = new MockHandler([
            new ConnectException('Connection timed out', $request),
        ]);

        $transport = new GuzzleTransport(
            new Client(['handler' => HandlerStack::create($mock)]),
        );

        $this->expectException(TimeoutException::class);

        $transport->send(HttpMethod::GET, 'https://api.example.com/slow');
    }

    public function testSendThrowsConnectionException(): void
    {
        $request = new Request('GET', 'https://api.example.com/unreachable');
        $mock = new MockHandler([
            new ConnectException('Could not resolve host', $request),
        ]);

        $transport = new GuzzleTransport(
            new Client(['handler' => HandlerStack::create($mock)]),
        );

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('Connection failed');

        $transport->send(HttpMethod::GET, 'https://api.example.com/unreachable');
    }

    public function testSendReturnsResponseOnRequestException(): void
    {
        $request = new Request('GET', 'https://api.example.com/error');
        $response = new Response(500, [], '{"error": "Internal Server Error"}');
        $mock = new MockHandler([
            new RequestException('Server Error', $request, $response),
        ]);

        $transport = new GuzzleTransport(
            new Client(['handler' => HandlerStack::create($mock)]),
        );

        $result = $transport->send(HttpMethod::GET, 'https://api.example.com/error');

        self::assertSame(500, $result->getStatusCode());
    }

    public function testSendThrowsConnectionExceptionOnRequestExceptionWithoutResponse(): void
    {
        $request = new Request('GET', 'https://api.example.com/error');
        $mock = new MockHandler([
            new RequestException('Request failed', $request),
        ]);

        $transport = new GuzzleTransport(
            new Client(['handler' => HandlerStack::create($mock)]),
        );

        $this->expectException(ConnectionException::class);

        $transport->send(HttpMethod::GET, 'https://api.example.com/error');
    }

    public function testSendWithFormParams(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::POST,
            'https://api.example.com/login',
            body: ['form_params' => ['username' => 'john', 'password' => 'secret']],
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        $body = (string) $request->getBody();
        self::assertStringContainsString('username=john', $body);
        self::assertStringContainsString('password=secret', $body);
    }

    public function testSendWithMultipart(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));
        $multipart = [
            ['name' => 'file', 'contents' => 'file content', 'filename' => 'test.txt'],
        ];

        $transport->send(
            HttpMethod::POST,
            'https://api.example.com/upload',
            body: ['multipart' => $multipart],
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        self::assertStringContainsString('multipart/form-data', $request->getHeaderLine('Content-Type'));
    }

    public function testSendWithProxy(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::GET,
            'https://api.example.com/path',
            options: ['proxy' => 'http://proxy.example.com:8080'],
        );

        self::assertCount(1, $container);
        $options = $container[0]['options'];
        self::assertSame('http://proxy.example.com:8080', $options['proxy']);
    }

    public function testSendWithStringBody(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::POST,
            'https://api.example.com/webhook',
            body: '<xml>data</xml>',
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        self::assertSame('<xml>data</xml>', (string) $request->getBody());
    }

    public function testResponseContainsInfo(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{}', '1.1', 'OK'),
        ]);

        $transport = new GuzzleTransport(
            new Client(['handler' => HandlerStack::create($mock)]),
        );

        $response = $transport->send(HttpMethod::GET, 'https://api.example.com/path');

        $info = $response->getInfo();
        self::assertArrayHasKey('elapsed_ms', $info);
        self::assertArrayHasKey('http_version', $info);
        self::assertArrayHasKey('reason_phrase', $info);
        self::assertSame('1.1', $info['http_version']);
        self::assertSame('OK', $info['reason_phrase']);
    }

    public function testSendWithFormUrlEncodedContentType(): void
    {
        $container = [];
        $history = Middleware::history($container);

        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($history);

        $transport = new GuzzleTransport(new Client(['handler' => $handlerStack]));

        $transport->send(
            HttpMethod::POST,
            'https://api.example.com/form',
            headers: ['Content-Type' => 'application/x-www-form-urlencoded'],
            body: ['key1' => 'value1', 'key2' => 'value2'],
        );

        self::assertCount(1, $container);
        $request = $container[0]['request'];
        $body = (string) $request->getBody();
        self::assertStringContainsString('key1=value1', $body);
    }
}
