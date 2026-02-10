<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Host\Strategy;

use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Contract\HostResultInterface;
use Deeep\ServiceClient\Contract\HostStrategyInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Exception\AllHostsFailedException;
use Deeep\ServiceClient\Host\HostResult;
use InvalidArgumentException;
use Revolt\EventLoop;
use Throwable;

final class ParallelStrategy implements HostStrategyInterface
{
    public function __construct(
        private readonly string $mode = 'first',
    ) {}

    public function getName(): string
    {
        return 'parallel';
    }

    /**
     * @param array<HostConfig> $hosts
     * @param callable(RequestInterface, HostConfig): ResponseInterface<mixed> $sender
     */
    public function execute(
        RequestInterface $request,
        array $hosts,
        callable $sender,
    ): HostResultInterface {
        return match ($this->mode) {
            'first' => $this->executeFirst($request, $hosts, $sender),
            'all' => $this->executeAll($request, $hosts, $sender),
            default => throw new InvalidArgumentException("Unknown parallel mode: {$this->mode}"),
        };
    }

    /**
     * @param array<HostConfig> $hosts
     * @param callable(RequestInterface, HostConfig): ResponseInterface<mixed> $sender
     */
    private function executeFirst(
        RequestInterface $request,
        array $hosts,
        callable $sender,
    ): HostResultInterface {
        $state = new ParallelExecutionState(count($hosts));

        $this->scheduleRequests($hosts, $request, $sender, $state, stopOnSuccess: true);
        $this->awaitCompletion($state, stopOnSuccess: true);

        return $this->buildResult($request, $state);
    }

    /**
     * @param array<HostConfig> $hosts
     * @param callable(RequestInterface, HostConfig): ResponseInterface<mixed> $sender
     */
    private function executeAll(
        RequestInterface $request,
        array $hosts,
        callable $sender,
    ): HostResultInterface {
        $state = new ParallelExecutionState(count($hosts));

        $this->scheduleRequests($hosts, $request, $sender, $state, stopOnSuccess: false);
        $this->awaitCompletion($state, stopOnSuccess: false);

        return $this->buildResultFromAll($request, $state);
    }

    /**
     * @param array<HostConfig> $hosts
     * @param callable(RequestInterface, HostConfig): ResponseInterface<mixed> $sender
     */
    private function scheduleRequests(
        array $hosts,
        RequestInterface $request,
        callable $sender,
        ParallelExecutionState $state,
        bool $stopOnSuccess,
    ): void {
        foreach ($hosts as $host) {
            EventLoop::defer(
                static fn () => self::processHost($request, $host, $sender, $state, $stopOnSuccess),
            );
        }
    }

    /**
     * @param callable(RequestInterface, HostConfig): ResponseInterface<mixed> $sender
     */
    private static function processHost(
        RequestInterface $request,
        HostConfig $host,
        callable $sender,
        ParallelExecutionState $state,
        bool $stopOnSuccess,
    ): void {
        try {
            if ($stopOnSuccess && $state->isCompleted()) {
                return;
            }

            $response = $sender($request, $host);

            if ($stopOnSuccess && $state->isCompleted()) {
                return;
            }

            self::handleResponse($response, $host, $state, $stopOnSuccess);
        } catch (Throwable $e) {
            if (!$state->isCompleted()) {
                $state->recordError($host, $e);
            }
        } finally {
            $state->decrementPending();
        }
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    private static function handleResponse(
        ResponseInterface $response,
        HostConfig $host,
        ParallelExecutionState $state,
        bool $stopOnSuccess,
    ): void {
        $isAcceptable = $response->isSuccess() || $response->isClientError();

        if ($stopOnSuccess && $isAcceptable) {
            $state->markCompleted($response, $host);
        } elseif ($isAcceptable) {
            $state->recordSuccess($host, $response);
        } else {
            $state->recordFailedResponse($host, $response);
        }
    }

    private function awaitCompletion(ParallelExecutionState $state, bool $stopOnSuccess): void
    {
        while ($state->hasPending() && (!$stopOnSuccess || !$state->isCompleted())) {
            EventLoop::run();
        }
    }

    private function buildResult(RequestInterface $request, ParallelExecutionState $state): HostResultInterface
    {
        $result = $state->getResult();
        $winningHost = $state->getWinningHost();

        if ($result !== null && $winningHost !== null) {
            return new HostResult($result, $winningHost, $state->getAttempts());
        }

        throw new AllHostsFailedException($request, $state->getAttempts());
    }

    private function buildResultFromAll(RequestInterface $request, ParallelExecutionState $state): HostResultInterface
    {
        $successful = $state->getSuccessfulAttempts();
        if ($successful !== []) {
            $first = reset($successful);

            return new HostResult($first['response'], $first['host'], $state->getAttempts());
        }

        $responses = $state->getResponseAttempts();
        if ($responses !== []) {
            $first = reset($responses);

            return new HostResult($first['response'], $first['host'], $state->getAttempts());
        }

        throw new AllHostsFailedException($request, $state->getAttempts());
    }
}
