<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Context\RequestContext;
use GuzzleHttp\Promise\PromiseInterface;

interface MiddlewareInterface
{
    /**
     * @param callable(RequestInterface, RequestContext): (ResponseInterface<mixed>|PromiseInterface) $next
     * @return ResponseInterface<mixed>|PromiseInterface
     */
    public function process(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface|PromiseInterface;

    public function getPriority(): int;
}
