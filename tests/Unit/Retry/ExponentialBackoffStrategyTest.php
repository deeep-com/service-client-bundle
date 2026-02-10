<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Retry;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Enum\RetryDecision;
use Deeep\ServiceClient\Exception\ConnectionException;
use Deeep\ServiceClient\Exception\TimeoutException;
use Deeep\ServiceClient\Request\Request;
use Deeep\ServiceClient\Retry\ExponentialBackoffStrategy;
use Deeep\ServiceClient\Retry\RetryContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ExponentialBackoffStrategy::class)]
final class ExponentialBackoffStrategyTest extends TestCase
{
    public function testShouldRetryWhenDisabled(): void
    {
        $config = RetryConfig::disabled();
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $request = $this->createRequest();

        $decision = $strategy->shouldRetry($context, $request, null, null);

        self::assertSame(RetryDecision::PASS, $decision);
    }

    public function testShouldRetryWhenMaxAttemptsReached(): void
    {
        $config = new RetryConfig(maxAttempts: 2);
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 2);
        $context->incrementAttempt();
        $context->incrementAttempt();
        $request = $this->createRequest();

        $decision = $strategy->shouldRetry($context, $request, null, new TimeoutException('example.com', 30.0));

        self::assertSame(RetryDecision::ABORT, $decision);
    }

    public function testShouldRetryWithNonRetryableMethod(): void
    {
        $config = new RetryConfig();
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $request = $this->createRequest(HttpMethod::POST);

        $decision = $strategy->shouldRetry($context, $request, null, new TimeoutException('example.com', 30.0));

        self::assertSame(RetryDecision::ABORT, $decision);
    }

    public function testShouldRetryOnTimeout(): void
    {
        $config = new RetryConfig();
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $request = $this->createRequest();

        $decision = $strategy->shouldRetry($context, $request, null, new TimeoutException('example.com', 30.0));

        self::assertSame(RetryDecision::RETRY, $decision);
    }

    public function testShouldRetryOnConnectionException(): void
    {
        $config = new RetryConfig();
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $request = $this->createRequest();

        $decision = $strategy->shouldRetry($context, $request, null, new ConnectionException('connection failed', 'example.com'));

        self::assertSame(RetryDecision::RETRY, $decision);
    }

    public function testShouldNotRetryOnOtherException(): void
    {
        $config = new RetryConfig();
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $request = $this->createRequest();

        $decision = $strategy->shouldRetry($context, $request, null, new RuntimeException('other error'));

        self::assertSame(RetryDecision::ABORT, $decision);
    }

    #[DataProvider('retryableStatusCodeProvider')]
    public function testShouldRetryOnRetryableStatusCode(int $statusCode, RetryDecision $expected): void
    {
        $config = new RetryConfig();
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $request = $this->createRequest();
        $response = $this->createResponse($statusCode);

        $decision = $strategy->shouldRetry($context, $request, $response, null);

        self::assertSame($expected, $decision);
    }

    /**
     * @return iterable<string, array{int, RetryDecision}>
     */
    public static function retryableStatusCodeProvider(): iterable
    {
        yield '429 is retryable' => [429, RetryDecision::RETRY];
        yield '502 is retryable' => [502, RetryDecision::RETRY];
        yield '503 is retryable' => [503, RetryDecision::RETRY];
        yield '504 is retryable' => [504, RetryDecision::RETRY];
        yield '500 is not retryable' => [500, RetryDecision::ABORT];
        yield '400 is not retryable' => [400, RetryDecision::ABORT];
        yield '200 is not retryable' => [200, RetryDecision::ABORT];
    }

    public function testGetDelayWithRetryAfterHeader(): void
    {
        $config = new RetryConfig(respectRetryAfter: true);
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 3);
        $response = new Response(429, ['Retry-After' => ['5']], '', []);
        $context->setLastResponse($response);

        $delay = $strategy->getDelay($context);

        self::assertSame(5000, $delay);
    }

    public function testGetDelayWithExponentialBackoff(): void
    {
        $config = new RetryConfig(
            delay: 1000,
            multiplier: 2.0,
            jitter: 0.0,
            maxDelay: 30000,
        );
        $strategy = new ExponentialBackoffStrategy($config);

        $context1 = new RetryContext(maxAttempts: 5);
        $context1->incrementAttempt();
        self::assertSame(1000, $strategy->getDelay($context1));

        $context2 = new RetryContext(maxAttempts: 5);
        $context2->incrementAttempt();
        $context2->incrementAttempt();
        self::assertSame(2000, $strategy->getDelay($context2));

        $context3 = new RetryContext(maxAttempts: 5);
        $context3->incrementAttempt();
        $context3->incrementAttempt();
        $context3->incrementAttempt();
        self::assertSame(4000, $strategy->getDelay($context3));
    }

    public function testGetDelayRespectsMaxDelay(): void
    {
        $config = new RetryConfig(
            delay: 10000,
            multiplier: 10.0,
            jitter: 0.0,
            maxDelay: 5000,
        );
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 5);
        $context->incrementAttempt();
        $context->incrementAttempt();
        $context->incrementAttempt();

        $delay = $strategy->getDelay($context);

        self::assertSame(5000, $delay);
    }

    public function testGetDelayWithJitter(): void
    {
        $config = new RetryConfig(
            delay: 1000,
            multiplier: 1.0,
            jitter: 0.5,
            maxDelay: 30000,
        );
        $strategy = new ExponentialBackoffStrategy($config);
        $context = new RetryContext(maxAttempts: 5);
        $context->incrementAttempt();

        $delays = [];
        for ($i = 0; $i < 10; $i++) {
            $delays[] = $strategy->getDelay($context);
        }

        self::assertGreaterThanOrEqual(1000, min($delays));
        self::assertLessThanOrEqual(1500, max($delays));
    }

    private function createRequest(HttpMethod $method = HttpMethod::GET): Request
    {
        return new Request(
            service: 'test',
            method: $method,
            uri: '/test',
        );
    }

    private function createResponse(int $statusCode): Response
    {
        /** @var array<string, mixed> $data */
        $data = [];
        return new Response($statusCode, [], '', $data);
    }
}
