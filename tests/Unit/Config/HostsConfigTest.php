<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Config\HostsConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostsConfig::class)]
final class HostsConfigTest extends TestCase
{
    public function testFromArrayCreatesConfigWithDefaults(): void
    {
        $config = HostsConfig::fromArray([]);

        self::assertSame('failover', $config->strategy);
        self::assertSame([], $config->hosts);
        self::assertNull($config->healthCheck);
        self::assertSame('first', $config->mode);
        self::assertNull($config->timeout);
    }

    public function testFromArrayCreatesConfigWithStrategy(): void
    {
        $config = HostsConfig::fromArray([
            'strategy' => 'round_robin',
        ]);

        self::assertSame('round_robin', $config->strategy);
    }

    public function testFromArrayCreatesConfigWithHosts(): void
    {
        $config = HostsConfig::fromArray([
            'list' => [
                ['url' => 'https://host1.example.com'],
                ['url' => 'https://host2.example.com'],
            ],
        ]);

        self::assertCount(2, $config->hosts);
        self::assertInstanceOf(HostConfig::class, $config->hosts[0]);
        self::assertSame('https://host1.example.com', $config->hosts[0]->url);
    }

    public function testFromArrayCreatesConfigWithHealthCheck(): void
    {
        $config = HostsConfig::fromArray([
            'health_check' => [
                'enabled' => true,
                'interval' => 60,
                'path' => '/health',
            ],
        ]);

        self::assertNotNull($config->healthCheck);
        self::assertTrue($config->healthCheck->enabled);
        self::assertSame(60, $config->healthCheck->interval);
        self::assertSame('/health', $config->healthCheck->path);
    }

    public function testFromArrayCreatesConfigWithMode(): void
    {
        $config = HostsConfig::fromArray([
            'mode' => 'all',
        ]);

        self::assertSame('all', $config->mode);
    }

    public function testFromArrayCreatesConfigWithTimeout(): void
    {
        $config = HostsConfig::fromArray([
            'timeout' => 5.5,
        ]);

        self::assertSame(5.5, $config->timeout);
    }

    public function testFromArrayIgnoresInvalidHostData(): void
    {
        $config = HostsConfig::fromArray([
            'list' => [
                ['url' => 'https://valid.example.com'],
                'invalid',
                123,
            ],
        ]);

        self::assertCount(1, $config->hosts);
    }

    public function testFromArrayHandlesNonArrayList(): void
    {
        $config = HostsConfig::fromArray([
            'list' => 'invalid',
        ]);

        self::assertSame([], $config->hosts);
    }

    public function testFromArrayHandlesNonScalarStrategy(): void
    {
        $config = HostsConfig::fromArray([
            'strategy' => ['invalid'],
        ]);

        self::assertSame('failover', $config->strategy);
    }

    public function testFromArrayHandlesNonScalarMode(): void
    {
        $config = HostsConfig::fromArray([
            'mode' => ['invalid'],
        ]);

        self::assertSame('first', $config->mode);
    }

    public function testFromArrayHandlesNonNumericTimeout(): void
    {
        $config = HostsConfig::fromArray([
            'timeout' => 'invalid',
        ]);

        self::assertNull($config->timeout);
    }

    public function testGetHealthyHostsReturnsOnlyHealthyHosts(): void
    {
        $healthy = new HostConfig(url: 'https://healthy.example.com', healthy: true);
        $unhealthy = new HostConfig(url: 'https://unhealthy.example.com', healthy: false);

        $config = new HostsConfig(hosts: [$healthy, $unhealthy]);

        $healthyHosts = $config->getHealthyHosts();

        self::assertCount(1, $healthyHosts);
        self::assertSame($healthy, array_values($healthyHosts)[0]);
    }

    public function testGetHealthyHostsReturnsAllWhenAllHealthy(): void
    {
        $host1 = new HostConfig(url: 'https://host1.example.com', healthy: true);
        $host2 = new HostConfig(url: 'https://host2.example.com', healthy: true);

        $config = new HostsConfig(hosts: [$host1, $host2]);

        $healthyHosts = $config->getHealthyHosts();

        self::assertCount(2, $healthyHosts);
    }

    public function testGetHealthyHostsReturnsEmptyWhenNoneHealthy(): void
    {
        $host = new HostConfig(url: 'https://host.example.com', healthy: false);

        $config = new HostsConfig(hosts: [$host]);

        $healthyHosts = $config->getHealthyHosts();

        self::assertSame([], $healthyHosts);
    }
}
