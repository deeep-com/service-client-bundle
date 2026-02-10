<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Host\Strategy;

use Deeep\ServiceClient\Contract\HostResultInterface;
use Deeep\ServiceClient\Contract\HostStrategyInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Exception\AllHostsFailedException;
use Deeep\ServiceClient\Host\HostResult;
use Throwable;

final class RoundRobinStrategy implements HostStrategyInterface
{
    private int $currentIndex = 0;

    public function getName(): string
    {
        return 'round_robin';
    }

    public function execute(
        RequestInterface $request,
        array $hosts,
        callable $sender,
    ): HostResultInterface {
        $hostCount = count($hosts);
        $failures = [];
        $attempted = 0;

        while ($attempted < $hostCount) {
            $index = $this->currentIndex % $hostCount;
            $this->currentIndex++;

            $host = $hosts[$index];
            $attempted++;

            try {
                $response = $sender($request, $host);

                if ($response->isSuccess() || $response->isClientError()) {
                    return new HostResult($response, $host, $failures);
                }

                $failures[] = ['host' => $host, 'response' => $response];
            } catch (Throwable $e) {
                $failures[] = ['host' => $host, 'error' => $e];
            }
        }

        throw new AllHostsFailedException($request, $failures);
    }

    public function reset(): void
    {
        $this->currentIndex = 0;
    }
}
