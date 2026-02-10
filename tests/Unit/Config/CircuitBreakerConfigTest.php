<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\CircuitBreakerConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CircuitBreakerConfig::class)]
final class CircuitBreakerConfigTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = new CircuitBreakerConfig();

        self::assertFalse($config->enabled);
        self::assertSame(5, $config->failureThreshold);
        self::assertSame(30, $config->openTimeout);
        self::assertSame(1, $config->halfOpenRequests);
    }

    public function testCustomValues(): void
    {
        $config = new CircuitBreakerConfig(
            enabled: true,
            failureThreshold: 10,
            openTimeout: 60,
            halfOpenRequests: 3,
        );

        self::assertTrue($config->enabled);
        self::assertSame(10, $config->failureThreshold);
        self::assertSame(60, $config->openTimeout);
        self::assertSame(3, $config->halfOpenRequests);
    }

    public function testFromArrayWithDefaults(): void
    {
        $config = CircuitBreakerConfig::fromArray([]);

        self::assertFalse($config->enabled);
        self::assertSame(5, $config->failureThreshold);
        self::assertSame(30, $config->openTimeout);
        self::assertSame(1, $config->halfOpenRequests);
    }

    public function testFromArrayWithCustomValues(): void
    {
        $config = CircuitBreakerConfig::fromArray([
            'enabled' => true,
            'failure_threshold' => 10,
            'open_timeout' => 60,
            'half_open_requests' => 3,
        ]);

        self::assertTrue($config->enabled);
        self::assertSame(10, $config->failureThreshold);
        self::assertSame(60, $config->openTimeout);
        self::assertSame(3, $config->halfOpenRequests);
    }

    public function testThrowsOnInvalidFailureThreshold(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Failure threshold must be at least 1');

        new CircuitBreakerConfig(failureThreshold: 0);
    }

    public function testThrowsOnInvalidOpenTimeout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Open timeout must be at least 1');

        new CircuitBreakerConfig(openTimeout: 0);
    }

    public function testThrowsOnInvalidHalfOpenRequests(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Half-open requests must be at least 1');

        new CircuitBreakerConfig(halfOpenRequests: 0);
    }

    public function testMinimumValidValues(): void
    {
        $config = new CircuitBreakerConfig(
            failureThreshold: 1,
            openTimeout: 1,
            halfOpenRequests: 1,
        );

        self::assertSame(1, $config->failureThreshold);
        self::assertSame(1, $config->openTimeout);
        self::assertSame(1, $config->halfOpenRequests);
    }
}
