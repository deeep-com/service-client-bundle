<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Host\Strategy;

use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Throwable;

/**
 * @internal
 */
final class ParallelExecutionState
{
    /** @var ResponseInterface<mixed>|null */
    private ?ResponseInterface $result = null;
    private ?HostConfig $winningHost = null;
    /** @var array<array{host: HostConfig, response?: ResponseInterface<mixed>, error?: Throwable}> */
    private array $attempts = [];
    private int $pending;
    private bool $completed = false;

    public function __construct(int $hostCount)
    {
        $this->pending = $hostCount;
    }

    public function isCompleted(): bool
    {
        return $this->completed;
    }

    /**
     * @return ResponseInterface<mixed>|null
     */
    public function getResult(): ?ResponseInterface
    {
        return $this->result;
    }

    public function getWinningHost(): ?HostConfig
    {
        return $this->winningHost;
    }

    public function hasPending(): bool
    {
        return $this->pending > 0;
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function markCompleted(ResponseInterface $response, HostConfig $host): void
    {
        $this->result = $response;
        $this->winningHost = $host;
        $this->completed = true;
    }

    public function decrementPending(): void
    {
        $this->pending--;
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function recordFailedResponse(HostConfig $host, ResponseInterface $response): void
    {
        $this->attempts[] = ['host' => $host, 'response' => $response];
    }

    public function recordError(HostConfig $host, Throwable $error): void
    {
        $this->attempts[] = ['host' => $host, 'error' => $error];
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function recordSuccess(HostConfig $host, ResponseInterface $response): void
    {
        $this->attempts[] = ['host' => $host, 'response' => $response];
    }

    /**
     * @return array<array{host: HostConfig, response?: ResponseInterface<mixed>, error?: Throwable}>
     */
    public function getAttempts(): array
    {
        return $this->attempts;
    }

    /**
     * @return array<array{host: HostConfig, response: ResponseInterface<mixed>}>
     */
    public function getSuccessfulAttempts(): array
    {
        return array_filter(
            $this->attempts,
            static fn (array $a): bool => isset($a['response']) && $a['response']->isSuccess(),
        );
    }

    /**
     * @return array<array{host: HostConfig, response: ResponseInterface<mixed>}>
     */
    public function getResponseAttempts(): array
    {
        return array_filter(
            $this->attempts,
            static fn (array $a): bool => isset($a['response']),
        );
    }
}
