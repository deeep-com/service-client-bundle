<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

class CircuitOpenException extends HttpClientException
{
    public function __construct(
        private readonly string $service,
        private readonly int $remainingTime,
    ) {
        parent::__construct(
            sprintf(
                'Circuit breaker open for service "%s", retry in %d seconds',
                $service,
                $remainingTime,
            ),
            [
                'service' => $service,
                'remaining_time' => $remainingTime,
            ],
        );
    }

    public function getService(): string
    {
        return $this->service;
    }

    public function getRemainingTime(): int
    {
        return $this->remainingTime;
    }
}
