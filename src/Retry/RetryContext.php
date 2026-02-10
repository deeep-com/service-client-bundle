<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Retry;

use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\RetryContextInterface;
use Throwable;

final class RetryContext implements RetryContextInterface
{
    private int $attempt = 0;
    private int $startTime;
    private ?Throwable $lastException = null;
    /** @var ResponseInterface<mixed>|null */
    private ?ResponseInterface $lastResponse = null;
    private ?int $retryAfter = null;

    public function __construct(
        private readonly int $maxAttempts,
    ) {
        $this->startTime = (int) (microtime(true) * 1000);
    }

    public function getAttempt(): int
    {
        return $this->attempt;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getElapsedTime(): int
    {
        return (int) (microtime(true) * 1000) - $this->startTime;
    }

    public function getLastException(): ?Throwable
    {
        return $this->lastException;
    }

    /**
     * @return ResponseInterface<mixed>|null
     */
    public function getLastResponse(): ?ResponseInterface
    {
        return $this->lastResponse;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function incrementAttempt(): void
    {
        $this->attempt++;
    }

    public function setLastException(?Throwable $exception): void
    {
        $this->lastException = $exception;
    }

    /**
     * @param ResponseInterface<mixed>|null $response
     */
    public function setLastResponse(?ResponseInterface $response): void
    {
        $this->lastResponse = $response;
        $this->parseRetryAfter($response);
    }

    public function hasMoreAttempts(): bool
    {
        return $this->attempt < $this->maxAttempts;
    }

    public function reset(): void
    {
        $this->attempt = 0;
        $this->startTime = (int) (microtime(true) * 1000);
        $this->lastException = null;
        $this->lastResponse = null;
        $this->retryAfter = null;
    }

    /**
     * @param ResponseInterface<mixed>|null $response
     */
    private function parseRetryAfter(?ResponseInterface $response): void
    {
        if ($response === null) {
            $this->retryAfter = null;
            return;
        }

        $header = $response->getHeader('Retry-After');
        if ($header === null) {
            $this->retryAfter = null;
            return;
        }

        if (is_numeric($header)) {
            $this->retryAfter = (int) $header;
            return;
        }

        $timestamp = strtotime($header);
        if ($timestamp !== false) {
            $this->retryAfter = max(0, $timestamp - time());
            return;
        }

        $this->retryAfter = null;
    }
}
