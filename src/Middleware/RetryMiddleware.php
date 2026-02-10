<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\RetryStrategyInterface;
use Deeep\ServiceClient\Enum\RetryDecision;
use Deeep\ServiceClient\Exception\RetryExhaustedException;
use Deeep\ServiceClient\Retry\ExponentialBackoffStrategy;
use Deeep\ServiceClient\Retry\RetryContext;
use GuzzleHttp\Promise\PromiseInterface;
use Throwable;

final readonly class RetryMiddleware implements MiddlewareInterface
{
    public const int DEFAULT_PRIORITY = 90;

    public function __construct(
        private ConfigResolver $configResolver,
        private ?RetryStrategyInterface $customStrategy = null,
        private int $priority = self::DEFAULT_PRIORITY,
    ) {}

    public function process(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface|PromiseInterface {
        $retryConfig = $this->configResolver->resolveRetry($request);

        if (!$retryConfig->enabled) {
            return $next($request, $context);
        }

        if ($context->isAsync()) {
            return $next($request, $context);
        }

        return $this->executeWithRetry($request, $context, $next);
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    /**
     * @param callable(RequestInterface, RequestContext): (ResponseInterface<mixed>|PromiseInterface) $next
     * @return ResponseInterface<mixed>
     */
    private function executeWithRetry(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface {
        $retryConfig = $this->configResolver->resolveRetry($request);
        $strategy = $this->customStrategy ?? new ExponentialBackoffStrategy($retryConfig);
        $retryContext = new RetryContext($retryConfig->maxAttempts);
        $attempts = [];

        while (true) {
            $retryContext->incrementAttempt();

            try {
                $response = $this->getResponse($next($request, $context));
                $retryContext->setLastResponse($response);

                if ($response->isSuccess() || $response->isClientError()) {
                    return $response;
                }

                $decision = $strategy->shouldRetry($retryContext, $request, $response, null);

                if ($decision === RetryDecision::ABORT || $decision === RetryDecision::PASS) {
                    return $response;
                }

                if (!$retryContext->hasMoreAttempts()) {
                    return $response;
                }

                $this->wait($strategy->getDelay($retryContext));
            } catch (Throwable $e) {
                $attempts[] = $e;
                $retryContext->setLastException($e);

                $decision = $strategy->shouldRetry($retryContext, $request, null, $e);

                if ($decision === RetryDecision::ABORT || $decision === RetryDecision::PASS) {
                    throw $e;
                }

                if (!$retryContext->hasMoreAttempts()) {
                    throw new RetryExhaustedException(
                        $request,
                        $retryContext->getAttempt(),
                        $attempts,
                        $e,
                    );
                }

                $this->wait($strategy->getDelay($retryContext));
            }
        }
    }

    /**
     * @param ResponseInterface<mixed>|PromiseInterface $result
     * @return ResponseInterface<mixed>
     */
    private function getResponse(ResponseInterface|PromiseInterface $result): ResponseInterface
    {
        if ($result instanceof PromiseInterface) {
            /** @var ResponseInterface<mixed> $response */
            $response = $result->wait();

            return $response;
        }

        return $result;
    }

    private function wait(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
