<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Config\CircuitBreakerConfig;
use Deeep\ServiceClient\Middleware\CircuitState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CircuitState::class)]
final class CircuitStateTest extends TestCase
{
    public function testInitialStateIsClosed(): void
    {
        $state = $this->createState();

        self::assertTrue($state->isClosed());
        self::assertFalse($state->isOpen());
        self::assertFalse($state->isHalfOpen());
    }

    public function testRecordFailureOpensCircuitAfterThreshold(): void
    {
        $state = $this->createState(failureThreshold: 3);

        $state->recordFailure();
        self::assertTrue($state->isClosed());

        $state->recordFailure();
        self::assertTrue($state->isClosed());

        $state->recordFailure();
        self::assertTrue($state->isOpen());
        self::assertFalse($state->isClosed());
        self::assertFalse($state->isHalfOpen());
    }

    public function testRecordSuccessResetsFailureCount(): void
    {
        $state = $this->createState(failureThreshold: 3);

        $state->recordFailure();
        $state->recordFailure();
        $state->recordSuccess();

        $state->recordFailure();
        $state->recordFailure();
        self::assertTrue($state->isClosed());

        $state->recordFailure();
        self::assertTrue($state->isOpen());
    }

    public function testSetHalfOpenTransitionsToHalfOpenState(): void
    {
        $state = $this->createState(failureThreshold: 1);

        $state->recordFailure();
        self::assertTrue($state->isOpen());

        $state->setHalfOpen();
        self::assertTrue($state->isHalfOpen());
        self::assertFalse($state->isOpen());
        self::assertFalse($state->isClosed());
    }

    public function testHalfOpenClosesAfterSuccessThreshold(): void
    {
        $state = $this->createState(failureThreshold: 1, halfOpenRequests: 2);

        $state->recordFailure();
        $state->setHalfOpen();

        $state->recordSuccess();
        self::assertTrue($state->isHalfOpen());

        $state->recordSuccess();
        self::assertTrue($state->isClosed());
    }

    public function testHalfOpenOpensOnFailure(): void
    {
        $state = $this->createState(failureThreshold: 1, halfOpenRequests: 2);

        $state->recordFailure();
        $state->setHalfOpen();

        $state->recordFailure();
        self::assertTrue($state->isOpen());
    }

    public function testGetRemainingOpenTimeReturnsZeroWhenClosed(): void
    {
        $state = $this->createState();

        self::assertSame(0, $state->getRemainingOpenTime());
    }

    public function testGetRemainingOpenTimeReturnsZeroWhenHalfOpen(): void
    {
        $state = $this->createState(failureThreshold: 1);

        $state->recordFailure();
        $state->setHalfOpen();

        self::assertSame(0, $state->getRemainingOpenTime());
    }

    public function testGetRemainingOpenTimeReturnsPositiveWhenOpen(): void
    {
        $state = $this->createState(failureThreshold: 1, openTimeout: 60);

        $state->recordFailure();
        self::assertTrue($state->isOpen());

        $remainingTime = $state->getRemainingOpenTime();
        self::assertGreaterThan(0, $remainingTime);
        self::assertLessThanOrEqual(60, $remainingTime);
    }

    public function testHalfOpenResetsSuccessCountOnTransition(): void
    {
        $state = $this->createState(failureThreshold: 1, halfOpenRequests: 2);

        $state->recordFailure();
        $state->setHalfOpen();
        $state->recordSuccess();

        $state->recordFailure();
        self::assertTrue($state->isOpen());

        $state->setHalfOpen();
        $state->recordSuccess();
        self::assertTrue($state->isHalfOpen());

        $state->recordSuccess();
        self::assertTrue($state->isClosed());
    }

    public function testSingleHalfOpenRequestClosesCircuit(): void
    {
        $state = $this->createState(failureThreshold: 1, halfOpenRequests: 1);

        $state->recordFailure();
        $state->setHalfOpen();

        $state->recordSuccess();
        self::assertTrue($state->isClosed());
    }

    private function createState(
        int $failureThreshold = 5,
        int $openTimeout = 30,
        int $halfOpenRequests = 1,
    ): CircuitState {
        $config = CircuitBreakerConfig::fromArray([
            'enabled' => true,
            'failure_threshold' => $failureThreshold,
            'open_timeout' => $openTimeout,
            'half_open_requests' => $halfOpenRequests,
        ]);

        return new CircuitState($config);
    }
}
