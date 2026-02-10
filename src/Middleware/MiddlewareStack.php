<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use GuzzleHttp\Promise\PromiseInterface;

final class MiddlewareStack
{
    /** @var array<MiddlewareInterface> */
    private array $middlewares = [];
    private bool $sorted = false;

    /**
     * @param iterable<MiddlewareInterface> $middlewares
     */
    public function __construct(iterable $middlewares = [])
    {
        foreach ($middlewares as $middleware) {
            $this->add($middleware);
        }
    }

    public function add(MiddlewareInterface $middleware): void
    {
        $this->middlewares[] = $middleware;
        $this->sorted = false;
    }

    /**
     * @param callable(RequestInterface, RequestContext): (ResponseInterface<mixed>|PromiseInterface) $handler
     * @return ResponseInterface<mixed>|PromiseInterface
     */
    public function handle(
        RequestInterface $request,
        RequestContext $context,
        callable $handler,
    ): ResponseInterface|PromiseInterface {
        $this->sort();

        $next = $handler;
        foreach (array_reverse($this->middlewares) as $middleware) {
            $next = $this->wrap($middleware, $next);
        }

        return $next($request, $context);
    }

    /**
     * @return array<MiddlewareInterface>
     */
    public function getMiddlewares(): array
    {
        $this->sort();

        return $this->middlewares;
    }

    private function sort(): void
    {
        if ($this->sorted) {
            return;
        }

        usort(
            $this->middlewares,
            static fn (MiddlewareInterface $a, MiddlewareInterface $b): int => $b->getPriority() <=> $a->getPriority(),
        );

        $this->sorted = true;
    }

    /**
     * @param callable(RequestInterface, RequestContext): (ResponseInterface<mixed>|PromiseInterface) $next
     * @return callable(RequestInterface, RequestContext): (ResponseInterface<mixed>|PromiseInterface)
     */
    private function wrap(MiddlewareInterface $middleware, callable $next): callable
    {
        return static fn (RequestInterface $request, RequestContext $context): ResponseInterface|PromiseInterface => $middleware->process($request, $context, $next);
    }
}
