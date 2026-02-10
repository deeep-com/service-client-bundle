<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Enum\RetryDecision;
use Throwable;

interface RetryStrategyInterface
{
    /**
     * @param ResponseInterface<mixed>|null $response
     */
    public function shouldRetry(
        RetryContextInterface $context,
        RequestInterface $request,
        ?ResponseInterface $response,
        ?Throwable $exception,
    ): RetryDecision;

    public function getDelay(RetryContextInterface $context): int;
}
