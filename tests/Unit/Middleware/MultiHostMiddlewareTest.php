<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\TransportInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\ConfigurationException;
use Deeep\ServiceClient\Host\HostStrategyRegistry;
use Deeep\ServiceClient\Host\Strategy\FailoverStrategy;
use Deeep\ServiceClient\Middleware\MultiHostMiddleware;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MultiHostMiddleware::class)]
final class MultiHostMiddlewareTest extends TestCase
{
    public function testGetPriority(): void
    {
        $middleware = $this->createMiddleware([]);

        self::assertSame(10, $middleware->getPriority());
    }

    public function testSkipsForSingleHostService(): void
    {
        $middleware = $this->createMiddleware([
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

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

    public function testUsesMultiHostStrategyForConfiguredService(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn(Response::fromRawResponse(200, [], '{}'));

        $middleware = $this->createMiddlewareWithTransport([
            'services' => [
                'api' => [
                    'hosts' => [
                        'strategy' => 'failover',
                        'list' => [
                            ['url' => 'https://api1.example.com'],
                            ['url' => 'https://api2.example.com'],
                        ],
                    ],
                ],
            ],
        ], $transport);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $nextCalled = false;
        $next = static function () use (&$nextCalled): ResponseInterface {
            $nextCalled = true;
            return Response::fromRawResponse(200, [], '{}');
        };

        $response = $middleware->process($request, $context, $next);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($nextCalled);
    }

    public function testThrowsWhenNoHostsConfigured(): void
    {
        $transport = $this->createStub(TransportInterface::class);

        $middleware = $this->createMiddlewareWithTransport([
            'services' => [
                'api' => [
                    'hosts' => [
                        'strategy' => 'failover',
                        'list' => [],
                    ],
                ],
            ],
        ], $transport);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $this->expectException(ConfigurationException::class);

        $middleware->process($request, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    public function testThrowsWhenAllHostsUnhealthy(): void
    {
        $transport = $this->createStub(TransportInterface::class);

        $clientConfig = ClientConfig::fromArray([
            'defaults' => [],
            'services' => [
                'api' => [
                    'hosts' => [
                        'strategy' => 'failover',
                        'list' => [
                            ['url' => 'https://api1.example.com', 'healthy' => false],
                            ['url' => 'https://api2.example.com', 'healthy' => false],
                        ],
                    ],
                ],
            ],
        ]);

        $configResolver = new ConfigResolver($clientConfig);
        $strategyRegistry = new HostStrategyRegistry([new FailoverStrategy()]);

        $middleware = new MultiHostMiddleware($configResolver, $strategyRegistry, $transport);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $this->expectException(ConfigurationException::class);

        $middleware->process($request, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    public function testPassesProxyFromHostConfig(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::callback(static fn (array $options): bool => ($options['proxy'] ?? null) === 'http://proxy.example.com'),
            )
            ->willReturn(Response::fromRawResponse(200, [], '{}'));

        $middleware = $this->createMiddlewareWithTransport([
            'services' => [
                'api' => [
                    'hosts' => [
                        'strategy' => 'failover',
                        'list' => [
                            ['url' => 'https://api.example.com', 'proxy' => 'http://proxy.example.com'],
                        ],
                    ],
                ],
            ],
        ], $transport);

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();

        $middleware->process($request, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    public function testMergesContextHeaders(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())
            ->method('send')
            ->with(
                self::anything(),
                self::anything(),
                self::callback(static fn (array $headers): bool => ($headers['X-Context-Header'] ?? null) === 'context-value'
                    && ($headers['X-Request-Header'] ?? null) === 'request-value'),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
            )
            ->willReturn(Response::fromRawResponse(200, [], '{}'));

        $middleware = $this->createMiddlewareWithTransport([
            'services' => [
                'api' => [
                    'hosts' => [
                        'strategy' => 'failover',
                        'list' => [
                            ['url' => 'https://api.example.com'],
                        ],
                    ],
                ],
            ],
        ], $transport);

        $request = new Request('api', HttpMethod::GET, '/path', ['X-Request-Header' => 'request-value']);
        $context = new RequestContext();
        $context->addHeader('X-Context-Header', 'context-value');

        $middleware->process($request, $context, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createMiddleware(array $config): MultiHostMiddleware
    {
        return $this->createMiddlewareWithTransport($config, $this->createStub(TransportInterface::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createMiddlewareWithTransport(array $config, TransportInterface $transport): MultiHostMiddleware
    {
        $clientConfig = ClientConfig::fromArray(array_merge([
            'defaults' => [],
            'services' => [],
        ], $config));

        $configResolver = new ConfigResolver($clientConfig);
        $strategyRegistry = new HostStrategyRegistry([new FailoverStrategy()]);

        return new MultiHostMiddleware($configResolver, $strategyRegistry, $transport);
    }
}
