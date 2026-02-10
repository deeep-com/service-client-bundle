<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Throwable;

interface RetryContextInterface
{
    public function getAttempt(): int;

    public function getMaxAttempts(): int;

    public function getElapsedTime(): int;

    public function getLastException(): ?Throwable;

    /**
     * @return ResponseInterface<mixed>|null
     */
    public function getLastResponse(): ?ResponseInterface;

    public function getRetryAfter(): ?int;
}
