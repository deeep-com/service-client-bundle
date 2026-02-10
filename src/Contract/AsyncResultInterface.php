<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Throwable;

/**
 * @template-covariant TResponse
 */
interface AsyncResultInterface
{
    /**
     * @return ResponseInterface<TResponse>
     */
    public function await(): ResponseInterface;

    public function isReady(): bool;

    /**
     * @return ResponseInterface<TResponse>|null
     */
    public function poll(): ?ResponseInterface;

    public function cancel(): void;

    /**
     * @param callable(ResponseInterface<TResponse>): void $onSuccess
     * @param (callable(Throwable): void)|null $onError
     * @return self<TResponse>
     */
    public function then(callable $onSuccess, ?callable $onError = null): self;

    /**
     * @param callable(ResponseInterface<TResponse>): void $onErrorResponse
     * @return self<TResponse>
     */
    public function onErrorResponse(callable $onErrorResponse): self;
}
