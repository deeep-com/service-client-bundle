<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetryConfig::class)]
final class RetryConfigTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = new RetryConfig();

        self::assertTrue($config->enabled);
        self::assertSame(3, $config->maxAttempts);
        self::assertSame(1000, $config->delay);
        self::assertSame(2.0, $config->multiplier);
        self::assertSame(30000, $config->maxDelay);
        self::assertSame(0.1, $config->jitter);
        self::assertSame([429, 502, 503, 504], $config->retryOn);
        self::assertSame(['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'], $config->retryMethods);
        self::assertTrue($config->respectRetryAfter);
    }

    public function testDisabled(): void
    {
        $config = RetryConfig::disabled();

        self::assertFalse($config->enabled);
        self::assertSame(3, $config->maxAttempts);
    }

    public function testFromArrayWithDefaults(): void
    {
        $config = RetryConfig::fromArray([]);

        self::assertTrue($config->enabled);
        self::assertSame(3, $config->maxAttempts);
        self::assertSame(1000, $config->delay);
    }

    public function testFromArrayWithCustomValues(): void
    {
        $config = RetryConfig::fromArray([
            'enabled' => false,
            'max_attempts' => 5,
            'delay' => 2000,
            'multiplier' => 3.0,
            'max_delay' => 60000,
            'jitter' => 0.2,
            'retry_on' => [500, 502],
            'retry_on_methods' => ['GET', 'POST'],
            'respect_retry_after' => false,
        ]);

        self::assertFalse($config->enabled);
        self::assertSame(5, $config->maxAttempts);
        self::assertSame(2000, $config->delay);
        self::assertSame(3.0, $config->multiplier);
        self::assertSame(60000, $config->maxDelay);
        self::assertSame(0.2, $config->jitter);
        self::assertSame([500, 502], $config->retryOn);
        self::assertSame(['GET', 'POST'], $config->retryMethods);
        self::assertFalse($config->respectRetryAfter);
    }

    public function testFromArrayWithInvalidNumericValues(): void
    {
        $config = RetryConfig::fromArray([
            'max_attempts' => 'invalid',
            'delay' => 'invalid',
            'multiplier' => 'invalid',
        ]);

        self::assertSame(3, $config->maxAttempts);
        self::assertSame(1000, $config->delay);
        self::assertSame(2.0, $config->multiplier);
    }

    public function testFromArrayFiltersInvalidRetryOnValues(): void
    {
        $config = RetryConfig::fromArray([
            'retry_on' => [500, 'invalid', 502, null],
        ]);

        self::assertSame([500, 502], $config->retryOn);
    }

    public function testFromArrayFiltersInvalidRetryMethodsValues(): void
    {
        $config = RetryConfig::fromArray([
            'retry_on_methods' => ['GET', null, 'POST', []],
        ]);

        self::assertSame(['GET', 'POST'], $config->retryMethods);
    }

    #[DataProvider('retryMethodProvider')]
    public function testShouldRetryMethod(HttpMethod $method, bool $expected): void
    {
        $config = new RetryConfig();

        self::assertSame($expected, $config->shouldRetryMethod($method));
    }

    /**
     * @return iterable<string, array{HttpMethod, bool}>
     */
    public static function retryMethodProvider(): iterable
    {
        yield 'GET is retryable' => [HttpMethod::GET, true];
        yield 'HEAD is retryable' => [HttpMethod::HEAD, true];
        yield 'PUT is retryable' => [HttpMethod::PUT, true];
        yield 'DELETE is retryable' => [HttpMethod::DELETE, true];
        yield 'OPTIONS is retryable' => [HttpMethod::OPTIONS, true];
        yield 'POST is not retryable' => [HttpMethod::POST, false];
        yield 'PATCH is not retryable' => [HttpMethod::PATCH, false];
    }

    #[DataProvider('retryStatusCodeProvider')]
    public function testShouldRetryStatusCode(int $code, bool $expected): void
    {
        $config = new RetryConfig();

        self::assertSame($expected, $config->shouldRetryStatusCode($code));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function retryStatusCodeProvider(): iterable
    {
        yield '429 is retryable' => [429, true];
        yield '502 is retryable' => [502, true];
        yield '503 is retryable' => [503, true];
        yield '504 is retryable' => [504, true];
        yield '200 is not retryable' => [200, false];
        yield '400 is not retryable' => [400, false];
        yield '500 is not retryable' => [500, false];
        yield '501 is not retryable' => [501, false];
    }

    public function testThrowsOnInvalidMaxAttempts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Max attempts must be at least 1');

        new RetryConfig(maxAttempts: 0);
    }

    public function testThrowsOnNegativeDelay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Delay must be non-negative');

        new RetryConfig(delay: -1);
    }

    public function testThrowsOnInvalidMultiplier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Multiplier must be at least 1.0');

        new RetryConfig(multiplier: 0.5);
    }

    public function testThrowsOnNegativeMaxDelay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Max delay must be non-negative');

        new RetryConfig(maxDelay: -1);
    }

    public function testThrowsOnNegativeJitter(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Jitter must be between 0.0 and 1.0');

        new RetryConfig(jitter: -0.1);
    }

    public function testThrowsOnJitterGreaterThanOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Jitter must be between 0.0 and 1.0');

        new RetryConfig(jitter: 1.5);
    }
}
