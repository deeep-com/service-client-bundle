<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\TimeoutConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeoutConfig::class)]
final class TimeoutConfigTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = new TimeoutConfig();

        self::assertSame(5.0, $config->connect);
        self::assertSame(30.0, $config->request);
    }

    public function testCustomValues(): void
    {
        $config = new TimeoutConfig(connect: 10.0, request: 60.0);

        self::assertSame(10.0, $config->connect);
        self::assertSame(60.0, $config->request);
    }

    public function testFromArrayWithDefaults(): void
    {
        $config = TimeoutConfig::fromArray([]);

        self::assertSame(5.0, $config->connect);
        self::assertSame(30.0, $config->request);
    }

    public function testFromArrayWithCustomValues(): void
    {
        $config = TimeoutConfig::fromArray([
            'connect' => 10.0,
            'request' => 120.0,
        ]);

        self::assertSame(10.0, $config->connect);
        self::assertSame(120.0, $config->request);
    }

    public function testThrowsOnConnectTimeoutTooSmall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Connect timeout must be at least 0.1');

        new TimeoutConfig(connect: 0.05);
    }

    public function testThrowsOnRequestTimeoutTooSmall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Request timeout must be at least 0.1');

        new TimeoutConfig(request: 0.05);
    }

    public function testMinimumValidTimeouts(): void
    {
        $config = new TimeoutConfig(connect: 0.1, request: 0.1);

        self::assertSame(0.1, $config->connect);
        self::assertSame(0.1, $config->request);
    }
}
