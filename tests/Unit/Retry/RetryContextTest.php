<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Retry;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Retry\RetryContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RetryContext::class)]
final class RetryContextTest extends TestCase
{
    public function testInitialState(): void
    {
        $context = new RetryContext(maxAttempts: 3);

        self::assertSame(0, $context->getAttempt());
        self::assertSame(3, $context->getMaxAttempts());
        self::assertNull($context->getLastException());
        self::assertNull($context->getLastResponse());
        self::assertNull($context->getRetryAfter());
        self::assertTrue($context->hasMoreAttempts());
    }

    public function testIncrementAttempt(): void
    {
        $context = new RetryContext(maxAttempts: 3);

        self::assertSame(0, $context->getAttempt());

        $context->incrementAttempt();
        self::assertSame(1, $context->getAttempt());

        $context->incrementAttempt();
        self::assertSame(2, $context->getAttempt());

        $context->incrementAttempt();
        self::assertSame(3, $context->getAttempt());
    }

    public function testHasMoreAttempts(): void
    {
        $context = new RetryContext(maxAttempts: 2);

        self::assertTrue($context->hasMoreAttempts());

        $context->incrementAttempt();
        self::assertTrue($context->hasMoreAttempts());

        $context->incrementAttempt();
        self::assertFalse($context->hasMoreAttempts());
    }

    public function testSetLastException(): void
    {
        $context = new RetryContext(maxAttempts: 3);
        $exception = new RuntimeException('Test error');

        $context->setLastException($exception);

        self::assertSame($exception, $context->getLastException());

        $context->setLastException(null);

        self::assertNull($context->getLastException());
    }

    public function testSetLastResponseWithoutRetryAfter(): void
    {
        $context = new RetryContext(maxAttempts: 3);
        $response = new Response(
            statusCode: 500,
            headers: [],
            rawBody: '',
            data: [],
        );

        $context->setLastResponse($response);

        self::assertSame($response, $context->getLastResponse());
        self::assertNull($context->getRetryAfter());
    }

    public function testSetLastResponseWithNumericRetryAfter(): void
    {
        $context = new RetryContext(maxAttempts: 3);
        $response = new Response(
            statusCode: 429,
            headers: ['Retry-After' => ['120']],
            rawBody: '',
            data: [],
        );

        $context->setLastResponse($response);

        self::assertSame(120, $context->getRetryAfter());
    }

    public function testSetLastResponseWithDateRetryAfter(): void
    {
        $context = new RetryContext(maxAttempts: 3);
        $futureDate = gmdate('D, d M Y H:i:s', time() + 60) . ' GMT';
        $response = new Response(
            statusCode: 429,
            headers: ['Retry-After' => [$futureDate]],
            rawBody: '',
            data: [],
        );

        $context->setLastResponse($response);

        $retryAfter = $context->getRetryAfter();
        self::assertNotNull($retryAfter);
        self::assertGreaterThanOrEqual(55, $retryAfter);
        self::assertLessThanOrEqual(65, $retryAfter);
    }

    public function testSetLastResponseWithInvalidRetryAfter(): void
    {
        $context = new RetryContext(maxAttempts: 3);
        $response = new Response(
            statusCode: 429,
            headers: ['Retry-After' => ['invalid-date']],
            rawBody: '',
            data: [],
        );

        $context->setLastResponse($response);

        self::assertNull($context->getRetryAfter());
    }

    public function testReset(): void
    {
        $context = new RetryContext(maxAttempts: 3);
        $context->incrementAttempt();
        $context->incrementAttempt();
        $context->setLastException(new RuntimeException('Test'));
        $context->setLastResponse(new Response(500, [], '', []));

        $context->reset();

        self::assertSame(0, $context->getAttempt());
        self::assertNull($context->getLastException());
        self::assertNull($context->getLastResponse());
        self::assertNull($context->getRetryAfter());
    }

    public function testElapsedTime(): void
    {
        $context = new RetryContext(maxAttempts: 3);

        usleep(10000);

        $elapsed = $context->getElapsedTime();
        self::assertGreaterThanOrEqual(10, $elapsed);
    }
}
