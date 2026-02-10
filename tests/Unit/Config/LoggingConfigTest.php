<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\LoggingConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LoggingConfig::class)]
final class LoggingConfigTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = new LoggingConfig();

        self::assertTrue($config->enabled);
        self::assertSame('info', $config->level);
        self::assertFalse($config->logBody);
        self::assertSame(1000, $config->maxBodyLength);
    }

    public function testCustomValues(): void
    {
        $config = new LoggingConfig(
            enabled: false,
            level: 'debug',
            logBody: true,
            maxBodyLength: 5000,
        );

        self::assertFalse($config->enabled);
        self::assertSame('debug', $config->level);
        self::assertTrue($config->logBody);
        self::assertSame(5000, $config->maxBodyLength);
    }

    public function testFromArrayWithDefaults(): void
    {
        $config = LoggingConfig::fromArray([]);

        self::assertTrue($config->enabled);
        self::assertSame('info', $config->level);
        self::assertFalse($config->logBody);
        self::assertSame(1000, $config->maxBodyLength);
    }

    public function testFromArrayWithCustomValues(): void
    {
        $config = LoggingConfig::fromArray([
            'enabled' => false,
            'level' => 'debug',
            'log_body' => true,
            'max_body_length' => 5000,
        ]);

        self::assertFalse($config->enabled);
        self::assertSame('debug', $config->level);
        self::assertTrue($config->logBody);
        self::assertSame(5000, $config->maxBodyLength);
    }

    public function testThrowsOnNegativeMaxBodyLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Max body length must be non-negative');

        new LoggingConfig(maxBodyLength: -1);
    }

    public function testZeroMaxBodyLengthIsValid(): void
    {
        $config = new LoggingConfig(maxBodyLength: 0);

        self::assertSame(0, $config->maxBodyLength);
    }
}
