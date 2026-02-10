<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ServiceConfig;
use Deeep\ServiceClient\Exception\ConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClientConfig::class)]
final class ClientConfigTest extends TestCase
{
    public function testFromArrayCreatesConfigWithDefaults(): void
    {
        $config = ClientConfig::fromArray([]);

        self::assertSame(5.0, $config->timeout->connect);
        self::assertSame(30.0, $config->timeout->request);
        self::assertTrue($config->retry->enabled);
        self::assertSame(3, $config->retry->maxAttempts);
    }

    public function testFromArrayCreatesConfigWithCustomDefaults(): void
    {
        $config = ClientConfig::fromArray([
            'defaults' => [
                'timeout' => [
                    'connect' => 10.0,
                    'request' => 60.0,
                ],
                'retry' => [
                    'enabled' => false,
                    'max_attempts' => 5,
                ],
                'logging' => [
                    'enabled' => true,
                    'level' => 'debug',
                ],
                'circuit_breaker' => [
                    'enabled' => true,
                    'failure_threshold' => 10,
                ],
            ],
        ]);

        self::assertSame(10.0, $config->timeout->connect);
        self::assertSame(60.0, $config->timeout->request);
        self::assertFalse($config->retry->enabled);
        self::assertSame(5, $config->retry->maxAttempts);
        self::assertTrue($config->logging->enabled);
        self::assertSame('debug', $config->logging->level);
        self::assertTrue($config->circuitBreaker->enabled);
        self::assertSame(10, $config->circuitBreaker->failureThreshold);
    }

    public function testFromArrayCreatesServicesFromArray(): void
    {
        $config = ClientConfig::fromArray([
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
                'other' => ['host' => 'https://other.example.com'],
            ],
        ]);

        self::assertCount(2, $config->services);
        self::assertArrayHasKey('api', $config->services);
        self::assertArrayHasKey('other', $config->services);
        self::assertInstanceOf(ServiceConfig::class, $config->services['api']);
    }

    public function testGetServiceReturnsServiceConfig(): void
    {
        $config = ClientConfig::fromArray([
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $service = $config->getService('api');

        self::assertSame('api', $service->name);
        self::assertSame('https://api.example.com', $service->host);
    }

    public function testGetServiceThrowsForUnknownService(): void
    {
        $config = ClientConfig::fromArray([]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Service "unknown" not configured');

        $config->getService('unknown');
    }

    public function testHasServiceReturnsTrueForExistingService(): void
    {
        $config = ClientConfig::fromArray([
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        self::assertTrue($config->hasService('api'));
    }

    public function testHasServiceReturnsFalseForMissingService(): void
    {
        $config = ClientConfig::fromArray([]);

        self::assertFalse($config->hasService('unknown'));
    }

    public function testGetTimeoutReturnsServiceTimeoutWhenConfigured(): void
    {
        $config = ClientConfig::fromArray([
            'defaults' => [
                'timeout' => ['connect' => 5.0, 'request' => 30.0],
            ],
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'timeout' => ['connect' => 10.0, 'request' => 60.0],
                ],
            ],
        ]);

        $timeout = $config->getTimeout('api');

        self::assertSame(10.0, $timeout->connect);
        self::assertSame(60.0, $timeout->request);
    }

    public function testGetTimeoutReturnsDefaultWhenServiceHasNoTimeout(): void
    {
        $config = ClientConfig::fromArray([
            'defaults' => [
                'timeout' => ['connect' => 5.0, 'request' => 30.0],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        $timeout = $config->getTimeout('api');

        self::assertSame(5.0, $timeout->connect);
        self::assertSame(30.0, $timeout->request);
    }

    public function testGetRetryReturnsServiceRetryWhenConfigured(): void
    {
        $config = ClientConfig::fromArray([
            'defaults' => [
                'retry' => ['max_attempts' => 3],
            ],
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'retry' => ['max_attempts' => 5],
                ],
            ],
        ]);

        $retry = $config->getRetry('api');

        self::assertSame(5, $retry->maxAttempts);
    }

    public function testGetLoggingReturnsServiceLoggingWhenConfigured(): void
    {
        $config = ClientConfig::fromArray([
            'defaults' => [
                'logging' => ['level' => 'info'],
            ],
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'logging' => ['level' => 'debug'],
                ],
            ],
        ]);

        $logging = $config->getLogging('api');

        self::assertSame('debug', $logging->level);
    }

    public function testGetCircuitBreakerReturnsServiceConfigWhenConfigured(): void
    {
        $config = ClientConfig::fromArray([
            'defaults' => [
                'circuit_breaker' => ['failure_threshold' => 5],
            ],
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'circuit_breaker' => ['failure_threshold' => 10],
                ],
            ],
        ]);

        $circuitBreaker = $config->getCircuitBreaker('api');

        self::assertSame(10, $circuitBreaker->failureThreshold);
    }

    public function testFromArrayIgnoresInvalidServiceData(): void
    {
        $config = ClientConfig::fromArray([
            'services' => [
                'valid' => ['host' => 'https://api.example.com'],
                0 => ['host' => 'https://invalid.example.com'],
            ],
        ]);

        self::assertCount(1, $config->services);
        self::assertArrayHasKey('valid', $config->services);
    }
}
