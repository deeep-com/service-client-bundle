<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Retry;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\RetryContextInterface;
use Deeep\ServiceClient\Contract\RetryStrategyInterface;
use Deeep\ServiceClient\Enum\RetryDecision;
use Deeep\ServiceClient\Exception\ConnectionException;
use Deeep\ServiceClient\Exception\TimeoutException;
use Throwable;

final readonly class ExponentialBackoffStrategy implements RetryStrategyInterface
{
    public function __construct(
        private RetryConfig $config,
    ) {}

    public function shouldRetry(
        RetryContextInterface $context,
        RequestInterface $request,
        ?ResponseInterface $response,
        ?Throwable $exception,
    ): RetryDecision {
        if (!$this->config->enabled) {
            return RetryDecision::PASS;
        }

        if ($context->getAttempt() >= $context->getMaxAttempts()) {
            return RetryDecision::ABORT;
        }

        if (!$this->config->shouldRetryMethod($request->getMethod())) {
            return RetryDecision::ABORT;
        }

        if ($this->isRetryableException($exception)) {
            return RetryDecision::RETRY;
        }

        if ($response !== null && $this->isRetryableResponse($response)) {
            return RetryDecision::RETRY;
        }

        return RetryDecision::ABORT;
    }

    public function getDelay(RetryContextInterface $context): int
    {
        if ($this->config->respectRetryAfter && $context->getRetryAfter() !== null) {
            return $context->getRetryAfter() * 1000;
        }

        $attempt = max(0, $context->getAttempt() - 1);
        $delay = $this->config->delay * pow($this->config->multiplier, $attempt);

        if ($this->config->jitter > 0) {
            $jitterRange = $delay * $this->config->jitter;
            $jitter = mt_rand() / mt_getrandmax() * $jitterRange;
            $delay += $jitter;
        }

        return (int) min($delay, $this->config->maxDelay);
    }

    private function isRetryableException(?Throwable $exception): bool
    {
        return $exception instanceof TimeoutException
            || $exception instanceof ConnectionException;
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    private function isRetryableResponse(ResponseInterface $response): bool
    {
        return $this->config->shouldRetryStatusCode($response->getStatusCode());
    }
}
