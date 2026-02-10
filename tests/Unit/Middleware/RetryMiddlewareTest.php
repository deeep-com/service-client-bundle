<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\RetryStrategyInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Enum\RetryDecision;
use Deeep\ServiceClient\Exception\RetryExhaustedException;
use Deeep\ServiceClient\Middleware\RetryMiddleware;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RetryMiddleware::class)]
final class RetryMiddlewareTest extends TestCase
{
    public function testGetPriority(): void
    {
        $middleware = new RetryMiddleware($this->createConfigResolver(enabled: false));

        self::assertSame(90, $middleware->getPriority());
    }

    public function testSkipsRetryWhenDisabled(): void
    {
        $middleware = new RetryMiddleware($this->createConfigResolver(enabled: false));

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        $callCount = 0;
        $next = static function () use ($expectedResponse, &$callCount) {
            $callCount++;
            return $expectedResponse;
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertSame(1, $callCount);
    }

    public function testSuccessfulRequestDoesNotRetry(): void
    {
        $middleware = new RetryMiddleware($this->createConfigResolver(enabled: true, maxAttempts: 3));

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $callCount = 0;
        $next = static function () use ($expectedResponse, &$callCount) {
            $callCount++;
            return $expectedResponse;
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertSame(1, $callCount);
    }

    public function testClientErrorDoesNotRetry(): void
    {
        $middleware = new RetryMiddleware($this->createConfigResolver(enabled: true, maxAttempts: 3));

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(404, [], '{"error": "Not Found"}');

        $callCount = 0;
        $next = static function () use ($expectedResponse, &$callCount) {
            $callCount++;
            return $expectedResponse;
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertSame(1, $callCount);
    }

    public function testRetriesOnServerError(): void
    {
        $strategy = $this->createStub(RetryStrategyInterface::class);
        $strategy->method('shouldRetry')->willReturn(RetryDecision::RETRY);
        $strategy->method('getDelay')->willReturn(0);

        $middleware = new RetryMiddleware(
            $this->createConfigResolver(enabled: true, maxAttempts: 3),
            $strategy,
        );

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $callCount = 0;
        $next = static function () use (&$callCount): ResponseInterface {
            $callCount++;
            if ($callCount < 3) {
                return Response::fromRawResponse(503, [], '{"error": "Service Unavailable"}');
            }
            return Response::fromRawResponse(200, [], '{}');
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(3, $callCount);
    }

    public function testRetriesOnException(): void
    {
        $strategy = $this->createStub(RetryStrategyInterface::class);
        $strategy->method('shouldRetry')->willReturn(RetryDecision::RETRY);
        $strategy->method('getDelay')->willReturn(0);

        $middleware = new RetryMiddleware(
            $this->createConfigResolver(enabled: true, maxAttempts: 3),
            $strategy,
        );

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $callCount = 0;
        $next = static function () use (&$callCount): ResponseInterface {
            $callCount++;
            if ($callCount < 3) {
                throw new RuntimeException('Connection failed');
            }
            return Response::fromRawResponse(200, [], '{}');
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(3, $callCount);
    }

    public function testThrowsRetryExhaustedExceptionWhenMaxAttemptsReached(): void
    {
        $strategy = $this->createStub(RetryStrategyInterface::class);
        $strategy->method('shouldRetry')->willReturn(RetryDecision::RETRY);
        $strategy->method('getDelay')->willReturn(0);

        $middleware = new RetryMiddleware(
            $this->createConfigResolver(enabled: true, maxAttempts: 2),
            $strategy,
        );

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $next = static function (): never {
            throw new RuntimeException('Always fails');
        };

        $this->expectException(RetryExhaustedException::class);

        $middleware->process($request, $context, $next);
    }

    public function testAbortsRetryWhenStrategyReturnsAbort(): void
    {
        $strategy = $this->createStub(RetryStrategyInterface::class);
        $strategy->method('shouldRetry')->willReturn(RetryDecision::ABORT);
        $strategy->method('getDelay')->willReturn(0);

        $middleware = new RetryMiddleware(
            $this->createConfigResolver(enabled: true, maxAttempts: 5),
            $strategy,
        );

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        $callCount = 0;
        $next = static function () use ($expectedResponse, &$callCount) {
            $callCount++;
            return $expectedResponse;
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertSame(1, $callCount);
    }

    public function testPassesRetryDecisionReturnsResponse(): void
    {
        $strategy = $this->createStub(RetryStrategyInterface::class);
        $strategy->method('shouldRetry')->willReturn(RetryDecision::PASS);
        $strategy->method('getDelay')->willReturn(0);

        $middleware = new RetryMiddleware(
            $this->createConfigResolver(enabled: true, maxAttempts: 5),
            $strategy,
        );

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        $response = $middleware->process($request, $context, static fn () => $expectedResponse);

        self::assertSame($expectedResponse, $response);
    }

    private function createConfigResolver(bool $enabled, int $maxAttempts = 3): ConfigResolver
    {
        $clientConfig = ClientConfig::fromArray([
            'defaults' => [
                'retry' => [
                    'enabled' => $enabled,
                    'max_attempts' => $maxAttempts,
                    'delay' => 0,
                ],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        return new ConfigResolver($clientConfig);
    }
}
