<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

use Throwable;

class TimeoutException extends ConnectionException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $host,
        private readonly float $timeout,
        array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            "Request to {$host} timed out after {$timeout}s",
            $host,
            array_merge($context, ['timeout' => $timeout]),
            0,
            $previous,
        );
    }

    public function getTimeout(): float
    {
        return $this->timeout;
    }
}
