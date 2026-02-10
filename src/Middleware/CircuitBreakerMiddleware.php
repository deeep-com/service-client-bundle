<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Config\CircuitBreakerConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\CircuitStateStorageInterface;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Exception\CircuitOpenException;
use GuzzleHttp\Promise\PromiseInterface;
use Throwable;

final class CircuitBreakerMiddleware implements MiddlewareInterface
{
    public const int DEFAULT_PRIORITY = 60;

    public function __construct(
        private readonly ConfigResolver $configResolver,
        private readonly CircuitStateStorageInterface $storage,
        private readonly int $priority = self::DEFAULT_PRIORITY,
    ) {}

    public function process(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface|PromiseInterface {
        $config = $this->configResolver->getCircuitBreaker($request->getService());

        if (!$config->enabled) {
            return $next($request, $context);
        }

        $service = $request->getService();
        $state = $this->getState($service, $config);

        $this->checkCircuitState($state, $service);

        try {
            $result = $next($request, $context);
        } catch (Throwable $e) {
            $this->recordResult($state, $service, true);
            throw $e;
        }

        if ($result instanceof PromiseInterface) {
            return $result->then(
                function (ResponseInterface $response) use ($state, $service): ResponseInterface {
                    $this->recordResult($state, $service, $response->isServerError());
                    return $response;
                },
                function (Throwable $e) use ($state, $service): void {
                    $this->recordResult($state, $service, true);
                    throw $e;
                },
            );
        }

        $this->recordResult($state, $service, $result->isServerError());

        return $result;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function reset(string $service): void
    {
        $this->storage->delete($service);
    }

    public function resetAll(): void
    {
        $this->storage->clear();
    }

    private function checkCircuitState(CircuitState $state, string $service): void
    {
        if (!$state->isOpen()) {
            return;
        }

        $remaining = $state->getRemainingOpenTime();

        if ($remaining > 0) {
            throw new CircuitOpenException($service, $remaining);
        }

        $state->setHalfOpen();
        $this->storage->set($service, $state);
    }

    private function recordResult(CircuitState $state, string $service, bool $isFailure): void
    {
        if ($isFailure) {
            $state->recordFailure();
        } else {
            $state->recordSuccess();
        }

        $this->storage->set($service, $state);
    }

    private function getState(string $service, CircuitBreakerConfig $config): CircuitState
    {
        $state = $this->storage->get($service);

        if ($state === null) {
            $state = new CircuitState($config);
            $this->storage->set($service, $state);
        }

        return $state;
    }
}
