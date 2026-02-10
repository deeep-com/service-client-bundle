<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Client;

use Deeep\ServiceClient\Contract\AsyncResultInterface;
use Deeep\ServiceClient\Contract\ErrorMappableRequestInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use GuzzleHttp\Promise\PromiseInterface;
use Revolt\EventLoop;
use RuntimeException;
use Throwable;

/**
 * @implements AsyncResultInterface<mixed>
 */
final class PromiseAsyncResult implements AsyncResultInterface
{
    /** @var ResponseInterface<mixed>|null */
    private ?ResponseInterface $result = null;
    /** @var ResponseInterface<mixed>|null */
    private ?ResponseInterface $errorResponse = null;
    private ?Throwable $error = null;
    private bool $cancelled = false;
    /** @var array<callable> */
    private array $successCallbacks = [];
    /** @var array<callable> */
    private array $errorResponseCallbacks = [];
    /** @var array<callable> */
    private array $errorCallbacks = [];

    public function __construct(
        private readonly PromiseInterface $promise,
        private readonly RequestInterface $request,
    ) {
        $this->attachHandlers();
    }

    public function await(): ResponseInterface
    {
        if ($this->result !== null) {
            return $this->result;
        }

        if ($this->errorResponse !== null) {
            return $this->errorResponse;
        }

        if ($this->error !== null) {
            throw $this->error;
        }

        if ($this->cancelled) {
            throw new RuntimeException('Request was cancelled');
        }

        try {
            /** @var ResponseInterface<mixed> $response */
            $response = $this->promise->wait();

            if ($response->isSuccess()) {
                $mapped = $this->mapSuccessResponse($response);
                $this->result = $mapped;
                $this->executeSuccessCallbacks();
            } else {
                $mapped = $this->mapErrorResponse($response);
                $this->errorResponse = $mapped;
                $this->executeErrorResponseCallbacks();
            }

            return $mapped;
        } catch (Throwable $e) {
            $this->error = $e;
            $this->executeErrorCallbacks();
            throw $e;
        }
    }

    public function isReady(): bool
    {
        return $this->result !== null
            || $this->errorResponse !== null
            || $this->error !== null
            || $this->cancelled;
    }

    public function poll(): ?ResponseInterface
    {
        if ($this->result !== null) {
            return $this->result;
        }

        if ($this->errorResponse !== null) {
            return $this->errorResponse;
        }

        if ($this->error !== null) {
            throw $this->error;
        }

        EventLoop::run();

        return $this->result ?? $this->errorResponse;
    }

    public function cancel(): void
    {
        if (!$this->isReady()) {
            $this->cancelled = true;
            $this->promise->cancel();
        }
    }

    public function then(callable $onSuccess, ?callable $onError = null): self
    {
        if ($this->result !== null) {
            $onSuccess($this->result);
        } elseif ($this->error !== null && $onError !== null) {
            $onError($this->error);
        } else {
            $this->successCallbacks[] = $onSuccess;
            if ($onError !== null) {
                $this->errorCallbacks[] = $onError;
            }
        }

        return $this;
    }

    public function onErrorResponse(callable $onErrorResponse): self
    {
        if ($this->errorResponse !== null) {
            $onErrorResponse($this->errorResponse);
        } else {
            $this->errorResponseCallbacks[] = $onErrorResponse;
        }

        return $this;
    }

    private function attachHandlers(): void
    {
        $this->promise->then(
            function (ResponseInterface $response): void {
                if ($this->cancelled) {
                    return;
                }

                if ($response->isSuccess()) {
                    $this->result = $this->mapSuccessResponse($response);
                    $this->executeSuccessCallbacks();
                } else {
                    $this->errorResponse = $this->mapErrorResponse($response);
                    $this->executeErrorResponseCallbacks();
                }
            },
            function (Throwable $e): void {
                if ($this->cancelled) {
                    return;
                }
                $this->error = $e;
                $this->executeErrorCallbacks();
            },
        );
    }

    private function executeSuccessCallbacks(): void
    {
        foreach ($this->successCallbacks as $callback) {
            $callback($this->result);
        }
        $this->successCallbacks = [];
    }

    private function executeErrorResponseCallbacks(): void
    {
        foreach ($this->errorResponseCallbacks as $callback) {
            $callback($this->errorResponse);
        }
        $this->errorResponseCallbacks = [];
    }

    private function executeErrorCallbacks(): void
    {
        foreach ($this->errorCallbacks as $callback) {
            $callback($this->error);
        }
        $this->errorCallbacks = [];
    }

    /**
     * @param ResponseInterface<mixed> $response
     * @return ResponseInterface<mixed>
     */
    private function mapSuccessResponse(ResponseInterface $response): ResponseInterface
    {
        if (!$this->request instanceof MappableRequestInterface) {
            return $response;
        }

        return $response->withData($this->request->mapResponse($response));
    }

    /**
     * @param ResponseInterface<mixed> $response
     * @return ResponseInterface<mixed>
     */
    private function mapErrorResponse(ResponseInterface $response): ResponseInterface
    {
        if (!$this->request instanceof ErrorMappableRequestInterface) {
            return $response;
        }

        return $response->withData($this->request->mapErrorResponse($response));
    }
}
