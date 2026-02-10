<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Contract\ConfigurableRequestInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigResolver::class)]
final class ConfigResolverTest extends TestCase
{
    public function testResolveTimeoutReturnsRequestTimeoutWhenConfigured(): void
    {
        $resolver = $this->createResolver();

        $requestTimeout = TimeoutConfig::fromArray(['connect' => 15.0, 'request' => 90.0]);
        $request = $this->createConfigurableRequest(timeout: $requestTimeout);

        $timeout = $resolver->resolveTimeout($request);

        self::assertSame(15.0, $timeout->connect);
        self::assertSame(90.0, $timeout->request);
    }

    public function testResolveTimeoutReturnsServiceTimeoutWhenRequestHasNoTimeout(): void
    {
        $resolver = $this->createResolver([
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'timeout' => ['connect' => 10.0, 'request' => 60.0],
                ],
            ],
        ]);

        $request = $this->createConfigurableRequest();

        $timeout = $resolver->resolveTimeout($request);

        self::assertSame(10.0, $timeout->connect);
        self::assertSame(60.0, $timeout->request);
    }

    public function testResolveTimeoutReturnsDefaultForNonConfigurableRequest(): void
    {
        $resolver = $this->createResolver([
            'defaults' => [
                'timeout' => ['connect' => 5.0, 'request' => 30.0],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $request = new Request('api', HttpMethod::GET, '/path');

        $timeout = $resolver->resolveTimeout($request);

        self::assertSame(5.0, $timeout->connect);
        self::assertSame(30.0, $timeout->request);
    }

    public function testResolveRetryReturnsRequestRetryWhenConfigured(): void
    {
        $resolver = $this->createResolver();

        $requestRetry = RetryConfig::fromArray(['max_attempts' => 10]);
        $request = $this->createConfigurableRequest(retry: $requestRetry);

        $retry = $resolver->resolveRetry($request);

        self::assertSame(10, $retry->maxAttempts);
    }

    public function testResolveRetryReturnsServiceRetryWhenRequestHasNoRetry(): void
    {
        $resolver = $this->createResolver([
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'retry' => ['max_attempts' => 7],
                ],
            ],
        ]);

        $request = $this->createConfigurableRequest();

        $retry = $resolver->resolveRetry($request);

        self::assertSame(7, $retry->maxAttempts);
    }

    public function testResolveRetryReturnsDefaultForNonConfigurableRequest(): void
    {
        $resolver = $this->createResolver([
            'defaults' => [
                'retry' => ['max_attempts' => 3],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $request = new Request('api', HttpMethod::GET, '/path');

        $retry = $resolver->resolveRetry($request);

        self::assertSame(3, $retry->maxAttempts);
    }

    public function testGetServiceConfigReturnsConfig(): void
    {
        $resolver = $this->createResolver([
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $serviceConfig = $resolver->getServiceConfig('api');

        self::assertSame('api', $serviceConfig->name);
    }

    public function testGetClientConfigReturnsConfig(): void
    {
        $resolver = $this->createResolver();

        self::assertInstanceOf(ClientConfig::class, $resolver->getClientConfig());
    }

    public function testGetCircuitBreakerReturnsConfig(): void
    {
        $resolver = $this->createResolver([
            'defaults' => [
                'circuit_breaker' => ['failure_threshold' => 5],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $circuitBreaker = $resolver->getCircuitBreaker('api');

        self::assertSame(5, $circuitBreaker->failureThreshold);
    }

    public function testGetLoggingReturnsConfig(): void
    {
        $resolver = $this->createResolver([
            'defaults' => [
                'logging' => ['level' => 'debug'],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $logging = $resolver->getLogging('api');

        self::assertSame('debug', $logging->level);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createResolver(array $config = []): ConfigResolver
    {
        $defaultConfig = [
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ];

        return new ConfigResolver(
            ClientConfig::fromArray(array_merge_recursive($defaultConfig, $config)),
        );
    }

    private function createConfigurableRequest(
        ?TimeoutConfig $timeout = null,
        ?RetryConfig $retry = null,
    ): ConfigurableRequestInterface&RequestInterface {
        return new readonly class ($timeout, $retry) implements RequestInterface, ConfigurableRequestInterface {
            public function __construct(
                private ?TimeoutConfig $timeout,
                private ?RetryConfig $retry,
            ) {}

            public function getService(): string
            {
                return 'api';
            }

            public function getMethod(): HttpMethod
            {
                return HttpMethod::GET;
            }

            public function getUri(): string
            {
                return '/path';
            }

            public function getHeaders(): array
            {
                return [];
            }

            public function getQuery(): array
            {
                return [];
            }

            public function getBody(): null
            {
                return null;
            }

            public function getTimeout(): ?TimeoutConfig
            {
                return $this->timeout;
            }

            public function getRetry(): ?RetryConfig
            {
                return $this->retry;
            }
        };
    }
}
