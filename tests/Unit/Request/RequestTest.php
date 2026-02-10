<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Request;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Contract\ConfigurableRequestInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Request::class)]
final class RequestTest extends TestCase
{
    public function testImplementsInterfaces(): void
    {
        $request = new Request('service', HttpMethod::GET, '/path');

        self::assertInstanceOf(RequestInterface::class, $request);
        self::assertInstanceOf(ConfigurableRequestInterface::class, $request);
    }

    public function testGettersWithMinimalParams(): void
    {
        $request = new Request('my-service', HttpMethod::POST, '/api/users');

        self::assertSame('my-service', $request->getService());
        self::assertSame(HttpMethod::POST, $request->getMethod());
        self::assertSame('/api/users', $request->getUri());
        self::assertSame([], $request->getHeaders());
        self::assertSame([], $request->getQuery());
        self::assertNull($request->getBody());
        self::assertNull($request->getTimeout());
        self::assertNull($request->getRetry());
    }

    public function testGettersWithAllParams(): void
    {
        $headers = ['Content-Type' => 'application/json'];
        $query = ['page' => 1, 'limit' => 10];
        $body = ['name' => 'John'];
        $timeout = new TimeoutConfig(5.0, 30.0);
        $retry = new RetryConfig(enabled: true, maxAttempts: 5);

        $request = new Request(
            service: 'api',
            method: HttpMethod::PUT,
            uri: '/users/123',
            headers: $headers,
            query: $query,
            body: $body,
            timeout: $timeout,
            retry: $retry,
        );

        self::assertSame('api', $request->getService());
        self::assertSame(HttpMethod::PUT, $request->getMethod());
        self::assertSame('/users/123', $request->getUri());
        self::assertSame($headers, $request->getHeaders());
        self::assertSame($query, $request->getQuery());
        self::assertSame($body, $request->getBody());
        self::assertSame($timeout, $request->getTimeout());
        self::assertSame($retry, $request->getRetry());
    }

    public function testBodyCanBeString(): void
    {
        $request = new Request(
            service: 'api',
            method: HttpMethod::POST,
            uri: '/webhook',
            body: '<xml>data</xml>',
        );

        self::assertSame('<xml>data</xml>', $request->getBody());
    }

    public function testHeadersCanHaveArrayValues(): void
    {
        $request = new Request(
            service: 'api',
            method: HttpMethod::GET,
            uri: '/path',
            headers: ['Accept' => ['application/json', 'text/plain']],
        );

        self::assertSame(['Accept' => ['application/json', 'text/plain']], $request->getHeaders());
    }
}
