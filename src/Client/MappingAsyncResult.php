<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Client;

use Deeep\ServiceClient\Contract\AsyncResultInterface;
use Deeep\ServiceClient\Contract\ErrorMappableRequestInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Throwable;

/**
 * @template TResponse
 * @implements AsyncResultInterface<TResponse>
 */
final class MappingAsyncResult implements AsyncResultInterface
{
    /**
     * @param AsyncResultInterface<array<string, mixed>> $inner
     */
    public function __construct(
        private readonly AsyncResultInterface $inner,
        private readonly RequestInterface $request,
    ) {}

    /**
     * @return ResponseInterface<TResponse>
     */
    public function await(): ResponseInterface
    {
        $response = $this->inner->await();

        if ($response->isSuccess()) {
            return $this->mapSuccessResponse($response);
        }

        return $this->mapErrorResponse($response);
    }

    public function isReady(): bool
    {
        return $this->inner->isReady();
    }

    /**
     * @return ResponseInterface<TResponse>|null
     */
    public function poll(): ?ResponseInterface
    {
        $response = $this->inner->poll();
        if ($response === null) {
            return null;
        }

        if ($response->isSuccess()) {
            return $this->mapSuccessResponse($response);
        }

        return $this->mapErrorResponse($response);
    }

    public function cancel(): void
    {
        $this->inner->cancel();
    }

    /**
     * @param callable(ResponseInterface<TResponse>): void $onSuccess
     * @param (callable(Throwable): void)|null $onError
     * @return self<TResponse>
     */
    public function then(callable $onSuccess, ?callable $onError = null): self
    {
        $this->inner->then(
            fn (ResponseInterface $response) => $onSuccess($this->mapSuccessResponse($response)),
            $onError,
        );

        return $this;
    }

    /**
     * @param callable(ResponseInterface<TResponse>): void $onErrorResponse
     * @return self<TResponse>
     */
    public function onErrorResponse(callable $onErrorResponse): self
    {
        $this->inner->onErrorResponse(
            fn (ResponseInterface $response) => $onErrorResponse($this->mapErrorResponse($response)),
        );

        return $this;
    }

    /**
     * @param ResponseInterface<array<string, mixed>> $response
     * @return ResponseInterface<TResponse>
     */
    private function mapSuccessResponse(ResponseInterface $response): ResponseInterface
    {
        if (!$this->request instanceof MappableRequestInterface) {
            /** @var ResponseInterface<TResponse> $response */
            return $response;
        }

        /** @var TResponse $mappedData */
        $mappedData = $this->request->mapResponse($response);

        return $response->withData($mappedData);
    }

    /**
     * @param ResponseInterface<array<string, mixed>> $response
     * @return ResponseInterface<TResponse>
     */
    private function mapErrorResponse(ResponseInterface $response): ResponseInterface
    {
        if (!$this->request instanceof ErrorMappableRequestInterface) {
            /** @var ResponseInterface<TResponse> $response */
            return $response;
        }

        /** @var TResponse $mappedData */
        $mappedData = $this->request->mapErrorResponse($response);

        return $response->withData($mappedData);
    }
}
