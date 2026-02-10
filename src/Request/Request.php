<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Request;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Contract\ConfigurableRequestInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Enum\HttpMethod;

readonly class Request implements RequestInterface, ConfigurableRequestInterface
{
    /**
     * @param array<string, string|string[]> $headers
     * @param array<string, mixed> $query
     */
    public function __construct(
        private string $service,
        private HttpMethod $method,
        private string $uri,
        private array $headers = [],
        private array $query = [],
        private mixed $body = null,
        private ?TimeoutConfig $timeout = null,
        private ?RetryConfig $retry = null,
    ) {}

    public function getService(): string
    {
        return $this->service;
    }

    public function getMethod(): HttpMethod
    {
        return $this->method;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    /**
     * @return array<string, string|string[]>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * @return array<string, mixed>
     */
    public function getQuery(): array
    {
        return $this->query;
    }

    public function getBody(): mixed
    {
        return $this->body;
    }

    public function getTimeout(): ?TimeoutConfig
    {
        return $this->timeout;
    }

    public function getRetry(): ?RetryConfig
    {
        return $this->retry;
    }
}
