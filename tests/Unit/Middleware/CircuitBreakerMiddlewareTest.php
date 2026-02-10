<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\CircuitOpenException;
use Deeep\ServiceClient\Middleware\CircuitBreakerMiddleware;
use Deeep\ServiceClient\Middleware\CircuitState;
use Deeep\ServiceClient\Request\Request;
use Deeep\ServiceClient\Storage\InMemoryCircuitStateStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(CircuitBreakerMiddleware::class)]
#[CoversClass(CircuitState::class)]
final class CircuitBreakerMiddlewareTest extends TestCase
{
    public function testGetPriority(): void
    {
        $middleware = $this->createMiddleware(enabled: false);

        self::assertSame(60, $middleware->getPriority());
    }

    public function testSkipsWhenDisabled(): void
    {
        $middleware = $this->createMiddleware(enabled: false);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        $response = $middleware->process($request, $context, static fn () => $expectedResponse);

        self::assertSame($expectedResponse, $response);
    }

    public function testSuccessfulRequestPassesThrough(): void
    {
        $middleware = $this->createMiddleware(enabled: true);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $response = $middleware->process($request, $context, static fn () => $expectedResponse);

        self::assertSame($expectedResponse, $response);
    }

    public function testCircuitOpensAfterFailureThreshold(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 3, openTimeout: 60);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $serverErrorResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        for ($i = 0; $i < 3; $i++) {
            $middleware->process($request, $context, static fn () => $serverErrorResponse);
        }

        $this->expectException(CircuitOpenException::class);
        $middleware->process($request, $context, static fn () => $serverErrorResponse);
    }

    public function testCircuitOpensAfterExceptionThreshold(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 2, openTimeout: 60);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        for ($i = 0; $i < 2; $i++) {
            try {
                $middleware->process($request, $context, static function (): never {
                    throw new RuntimeException('Connection failed');
                });
            } catch (RuntimeException) {
            }
        }

        $this->expectException(CircuitOpenException::class);
        $middleware->process($request, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    public function testSuccessResetsFailureCount(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 3, openTimeout: 60);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $serverErrorResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');
        $successResponse = Response::fromRawResponse(200, [], '{}');

        $middleware->process($request, $context, static fn () => $serverErrorResponse);
        $middleware->process($request, $context, static fn () => $serverErrorResponse);

        $middleware->process($request, $context, static fn () => $successResponse);

        $middleware->process($request, $context, static fn () => $serverErrorResponse);
        $middleware->process($request, $context, static fn () => $serverErrorResponse);

        $response = $middleware->process($request, $context, static fn () => $successResponse);
        self::assertSame(200, $response->getStatusCode());
    }

    public function testClientErrorDoesNotTriggerCircuit(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 2, openTimeout: 60);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $clientErrorResponse = Response::fromRawResponse(404, [], '{"error": "Not Found"}');

        for ($i = 0; $i < 5; $i++) {
            $response = $middleware->process($request, $context, static fn () => $clientErrorResponse);
            self::assertSame(404, $response->getStatusCode());
        }
    }

    public function testResetClearsCircuitState(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 2, openTimeout: 60);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $serverErrorResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        for ($i = 0; $i < 2; $i++) {
            $middleware->process($request, $context, static fn () => $serverErrorResponse);
        }

        $middleware->reset('api');

        $response = $middleware->process($request, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
        self::assertSame(200, $response->getStatusCode());
    }

    public function testResetAllClearsAllCircuitStates(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 2, openTimeout: 60);

        $request1 = new Request('api', HttpMethod::GET, '/path');
        $request2 = new Request('other_api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $serverErrorResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        for ($i = 0; $i < 2; $i++) {
            $middleware->process($request1, $context, static fn () => $serverErrorResponse);
            $middleware->process($request2, $context, static fn () => $serverErrorResponse);
        }

        $middleware->resetAll();

        $response1 = $middleware->process($request1, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
        $response2 = $middleware->process($request2, $context, static fn () => Response::fromRawResponse(200, [], '{}'));

        self::assertSame(200, $response1->getStatusCode());
        self::assertSame(200, $response2->getStatusCode());
    }

    public function testDifferentServicesHaveIndependentCircuits(): void
    {
        $middleware = $this->createMiddleware(enabled: true, failureThreshold: 2, openTimeout: 60);

        $apiRequest = new Request('api', HttpMethod::GET, '/path');
        $otherRequest = new Request('other_api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $serverErrorResponse = Response::fromRawResponse(500, [], '{"error": "Server Error"}');

        for ($i = 0; $i < 2; $i++) {
            $middleware->process($apiRequest, $context, static fn () => $serverErrorResponse);
        }

        $response = $middleware->process(
            $otherRequest,
            $context,
            static fn () => Response::fromRawResponse(200, [], '{}'),
        );
        self::assertSame(200, $response->getStatusCode());

        $this->expectException(CircuitOpenException::class);
        $middleware->process($apiRequest, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    private function createMiddleware(
        bool $enabled,
        int $failureThreshold = 5,
        int $openTimeout = 30,
        int $halfOpenRequests = 1,
    ): CircuitBreakerMiddleware {
        return new CircuitBreakerMiddleware(
            $this->createConfigResolver($enabled, $failureThreshold, $openTimeout, $halfOpenRequests),
            new InMemoryCircuitStateStorage(),
        );
    }

    private function createConfigResolver(
        bool $enabled,
        int $failureThreshold = 5,
        int $openTimeout = 30,
        int $halfOpenRequests = 1,
    ): ConfigResolver {
        $clientConfig = ClientConfig::fromArray([
            'defaults' => [
                'circuit_breaker' => [
                    'enabled' => $enabled,
                    'failure_threshold' => $failureThreshold,
                    'open_timeout' => $openTimeout,
                    'half_open_requests' => $halfOpenRequests,
                ],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
                'other_api' => ['host' => 'https://other.example.com'],
            ],
        ]);

        return new ConfigResolver($clientConfig);
    }
}
