<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Client;

use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Contract\AsyncResultInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Exception\ConnectionException;
use Deeep\ServiceClient\Exception\TimeoutException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Revolt\EventLoop;
use RuntimeException;
use Throwable;

/**
 * @implements AsyncResultInterface<array<string, mixed>>
 */
final class AsyncResult implements AsyncResultInterface
{
    /** @var ResponseInterface<array<string, mixed>>|null */
    private ?ResponseInterface $result = null;
    /** @var ResponseInterface<array<string, mixed>>|null */
    private ?ResponseInterface $errorResponse = null;
    private ?Throwable $error = null;
    private bool $cancelled = false;
    /** @var array<callable> */
    private array $successCallbacks = [];
    /** @var array<callable> */
    private array $errorResponseCallbacks = [];
    /** @var array<callable> */
    private array $errorCallbacks = [];

    /**
     * @param callable(PsrResponseInterface): ResponseInterface<array<string, mixed>> $responseMapper
     * @param (callable(PsrResponseInterface): ResponseInterface<array<string, mixed>>)|null $errorResponseMapper
     */
    public function __construct(
        private readonly PromiseInterface $promise,
        private readonly mixed $responseMapper,
        private readonly string $url,
        private readonly TimeoutConfig $timeout,
        private readonly mixed $errorResponseMapper = null,
    ) {
        $this->attachHandlers();
    }

    /**
     * @return ResponseInterface<array<string, mixed>>
     */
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
            $psrResponse = $this->promise->wait();
            if (!$psrResponse instanceof PsrResponseInterface) {
                throw new RuntimeException('Promise did not return a response');
            }
            $result = ($this->responseMapper)($psrResponse);
            $this->result = $result;
            $this->executeSuccessCallbacks();

            return $result;
        } catch (ConnectException $e) {
            $converted = $this->convertException($e);
            $this->error = $converted;
            $this->executeErrorCallbacks();
            throw $converted;
        } catch (RequestException $e) {
            $psrErrorResponse = $e->getResponse();
            if ($psrErrorResponse !== null) {
                $mapper = $this->errorResponseMapper ?? $this->responseMapper;
                $result = $mapper($psrErrorResponse);
                $this->errorResponse = $result;
                $this->executeErrorResponseCallbacks();

                return $result;
            }

            $converted = $this->convertException($e);
            $this->error = $converted;
            $this->executeErrorCallbacks();
            throw $converted;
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

    /**
     * @return ResponseInterface<array<string, mixed>>|null
     */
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

    /**
     * @param callable(ResponseInterface<array<string, mixed>>): void $onSuccess
     * @param (callable(Throwable): void)|null $onError
     */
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

    /**
     * @param callable(ResponseInterface<array<string, mixed>>): void $onErrorResponse
     */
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
            function (PsrResponseInterface $response): void {
                if ($this->cancelled) {
                    return;
                }
                $this->result = ($this->responseMapper)($response);
                $this->executeSuccessCallbacks();
            },
            function (Throwable $e): void {
                if ($this->cancelled) {
                    return;
                }

                if ($e instanceof RequestException && $e->getResponse() !== null) {
                    $mapper = $this->errorResponseMapper ?? $this->responseMapper;
                    $this->errorResponse = $mapper($e->getResponse());
                    $this->executeErrorResponseCallbacks();
                    return;
                }

                $this->error = $this->convertException($e);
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

    private function convertException(Throwable $e): Throwable
    {
        $parsed = parse_url($this->url, PHP_URL_HOST);
        $host = is_string($parsed) ? $parsed : $this->url;

        if ($e instanceof ConnectException) {
            if (str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'timeout')) {
                return new TimeoutException($host, $this->timeout->request, [], $e);
            }

            return new ConnectionException(
                message: "Connection failed: {$e->getMessage()}",
                host: $host,
                previous: $e,
            );
        }

        return $e;
    }
}
