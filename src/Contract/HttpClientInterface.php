<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Throwable;

interface HttpClientInterface
{
    /**
     * @param (callable(ResponseInterface<mixed>): void)|null $onResponse
     * @return ResponseInterface<mixed>
     */
    public function send(RequestInterface $request, ?callable $onResponse = null): ResponseInterface;

    /**
     * @param (callable(ResponseInterface<mixed>): void)|null $onResponse
     * @param (callable(Throwable): void)|null $onError
     * @return AsyncResultInterface<mixed>
     */
    public function sendAsync(
        RequestInterface $request,
        ?callable $onResponse = null,
        ?callable $onError = null,
    ): AsyncResultInterface;

    /**
     * @param iterable<RequestInterface> $requests
     * @return iterable<AsyncResultInterface<mixed>>
     */
    public function sendBatch(iterable $requests): iterable;

    /**
     * @param AsyncResultInterface<mixed> ...$results
     * @return array<ResponseInterface<mixed>>
     */
    public function await(AsyncResultInterface ...$results): array;
}
