<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

use Deeep\ServiceClient\Contract\RequestInterface;
use Throwable;

class RetryExhaustedException extends HttpClientException
{
    /**
     * @param array<Throwable> $attempts
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly int $attemptCount,
        private readonly array $attempts = [],
        ?Throwable $lastException = null,
    ) {
        parent::__construct(
            sprintf(
                'All %d retry attempts exhausted for %s %s',
                $attemptCount,
                $request->getMethod()->value,
                $request->getUri(),
            ),
            [
                'attempts' => $attemptCount,
                'uri' => $request->getUri(),
                'method' => $request->getMethod()->value,
            ],
            0,
            $lastException,
        );
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }

    public function getAttemptCount(): int
    {
        return $this->attemptCount;
    }

    /**
     * @return array<Throwable>
     */
    public function getAttempts(): array
    {
        return $this->attempts;
    }
}
