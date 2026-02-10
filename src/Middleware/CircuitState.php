<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Config\CircuitBreakerConfig;

final class CircuitState
{
    private const string CLOSED = 'closed';
    private const string OPEN = 'open';
    private const string HALF_OPEN = 'half_open';

    private string $state = self::CLOSED;
    private int $failures = 0;
    private int $successes = 0;
    private int $openedAt = 0;

    public function __construct(
        private readonly CircuitBreakerConfig $config,
    ) {}

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function isClosed(): bool
    {
        return $this->state === self::CLOSED;
    }

    public function isHalfOpen(): bool
    {
        return $this->state === self::HALF_OPEN;
    }

    public function getRemainingOpenTime(): int
    {
        if ($this->state !== self::OPEN) {
            return 0;
        }

        $elapsed = time() - $this->openedAt;
        return max(0, $this->config->openTimeout - $elapsed);
    }

    public function setHalfOpen(): void
    {
        $this->state = self::HALF_OPEN;
        $this->successes = 0;
    }

    public function recordSuccess(): void
    {
        if ($this->state === self::HALF_OPEN) {
            $this->successes++;
            if ($this->successes >= $this->config->halfOpenRequests) {
                $this->close();
            }
        } else {
            $this->failures = 0;
        }
    }

    public function recordFailure(): void
    {
        $this->failures++;

        if ($this->state === self::HALF_OPEN) {
            $this->open();
        } elseif ($this->failures >= $this->config->failureThreshold) {
            $this->open();
        }
    }

    private function open(): void
    {
        $this->state = self::OPEN;
        $this->openedAt = time();
    }

    private function close(): void
    {
        $this->state = self::CLOSED;
        $this->failures = 0;
        $this->successes = 0;
        $this->openedAt = 0;
    }
}
