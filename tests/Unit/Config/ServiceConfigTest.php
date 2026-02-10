<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Config\ServiceConfig;
use Deeep\ServiceClient\Exception\ConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ServiceConfig::class)]
final class ServiceConfigTest extends TestCase
{
    public function testFromArrayCreatesConfigWithHost(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
        ]);

        self::assertSame('api', $config->name);
        self::assertSame('https://api.example.com', $config->host);
        self::assertNull($config->proxy);
        self::assertNull($config->hosts);
    }

    public function testFromArrayCreatesConfigWithProxy(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'proxy' => 'http://proxy.example.com:8080',
        ]);

        self::assertSame('http://proxy.example.com:8080', $config->proxy);
    }

    public function testFromArrayCreatesConfigWithMultiHost(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'hosts' => [
                'strategy' => 'failover',
                'list' => [
                    ['url' => 'https://host1.example.com'],
                    ['url' => 'https://host2.example.com'],
                ],
            ],
        ]);

        self::assertNull($config->host);
        self::assertNotNull($config->hosts);
        self::assertSame('failover', $config->hosts->strategy);
        self::assertCount(2, $config->hosts->hosts);
    }

    public function testFromArrayCreatesConfigWithAuth(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'auth' => [
                'type' => 'bearer',
                'credentials' => ['token' => 'secret'],
            ],
        ]);

        self::assertNotNull($config->auth);
        self::assertSame('bearer', $config->auth->type);
        self::assertSame(['token' => 'secret'], $config->auth->credentials);
    }

    public function testFromArrayCreatesConfigWithTimeout(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'timeout' => [
                'connect' => 10.0,
                'request' => 60.0,
            ],
        ]);

        self::assertNotNull($config->timeout);
        self::assertSame(10.0, $config->timeout->connect);
        self::assertSame(60.0, $config->timeout->request);
    }

    public function testFromArrayCreatesConfigWithRetry(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'retry' => [
                'enabled' => true,
                'max_attempts' => 5,
            ],
        ]);

        self::assertNotNull($config->retry);
        self::assertTrue($config->retry->enabled);
        self::assertSame(5, $config->retry->maxAttempts);
    }

    public function testFromArrayCreatesConfigWithLogging(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'logging' => [
                'enabled' => true,
                'level' => 'debug',
            ],
        ]);

        self::assertNotNull($config->logging);
        self::assertTrue($config->logging->enabled);
        self::assertSame('debug', $config->logging->level);
    }

    public function testFromArrayCreatesConfigWithCircuitBreaker(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'circuit_breaker' => [
                'enabled' => true,
                'failure_threshold' => 10,
            ],
        ]);

        self::assertNotNull($config->circuitBreaker);
        self::assertTrue($config->circuitBreaker->enabled);
        self::assertSame(10, $config->circuitBreaker->failureThreshold);
    }

    public function testIsSingleHostReturnsTrueWhenOnlyHostConfigured(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
        ]);

        self::assertTrue($config->isSingleHost());
        self::assertFalse($config->isMultiHost());
    }

    public function testIsMultiHostReturnsTrueWhenHostsConfigured(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'hosts' => [
                'strategy' => 'failover',
                'list' => [
                    ['url' => 'https://host1.example.com'],
                ],
            ],
        ]);

        self::assertFalse($config->isSingleHost());
        self::assertTrue($config->isMultiHost());
    }

    public function testGetBaseUrlReturnsSingleHost(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com/',
        ]);

        self::assertSame('https://api.example.com', $config->getBaseUrl());
    }

    public function testGetBaseUrlReturnsFirstMultiHost(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'hosts' => [
                'strategy' => 'failover',
                'list' => [
                    ['url' => 'https://host1.example.com/'],
                    ['url' => 'https://host2.example.com/'],
                ],
            ],
        ]);

        self::assertSame('https://host1.example.com', $config->getBaseUrl());
    }

    public function testGetBaseUrlThrowsWhenNoHostConfigured(): void
    {
        $config = ServiceConfig::fromArray('api', []);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('No host configured for service "api"');

        $config->getBaseUrl();
    }

    public function testGetAllHostsReturnsSingleHostAsArray(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'proxy' => 'http://proxy.example.com',
        ]);

        $hosts = $config->getAllHosts();

        self::assertCount(1, $hosts);
        self::assertInstanceOf(HostConfig::class, $hosts[0]);
        self::assertSame('https://api.example.com', $hosts[0]->url);
        self::assertSame('http://proxy.example.com', $hosts[0]->proxy);
    }

    public function testGetAllHostsReturnsMultipleHosts(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'hosts' => [
                'strategy' => 'failover',
                'list' => [
                    ['url' => 'https://host1.example.com'],
                    ['url' => 'https://host2.example.com'],
                ],
            ],
        ]);

        $hosts = $config->getAllHosts();

        self::assertCount(2, $hosts);
    }

    public function testGetAllHostsReturnsEmptyArrayWhenNoHostConfigured(): void
    {
        $config = ServiceConfig::fromArray('api', []);

        $hosts = $config->getAllHosts();

        self::assertSame([], $hosts);
    }

    public function testFromArrayIgnoresNonArrayValues(): void
    {
        $config = ServiceConfig::fromArray('api', [
            'host' => 'https://api.example.com',
            'timeout' => 'invalid',
            'retry' => 123,
        ]);

        self::assertNull($config->timeout);
        self::assertNull($config->retry);
    }
}
