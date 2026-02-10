<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Request;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use GuzzleHttp\RequestOptions;
use RuntimeException;

final class RequestBuilder
{
    private ?string $service = null;
    private HttpMethod $method = HttpMethod::GET;
    private string $uri = '/';
    /** @var array<string, string|string[]> */
    private array $headers = [];
    /** @var array<string, mixed> */
    private array $query = [];
    private mixed $body = null;
    private ?TimeoutConfig $timeout = null;
    private ?RetryConfig $retry = null;
    private bool $requiresAuth = true;

    public function service(string $service): self
    {
        $new = clone $this;
        $new->service = $service;
        return $new;
    }

    public function get(string $uri): self
    {
        return $this->request(HttpMethod::GET, $uri);
    }

    public function post(string $uri): self
    {
        return $this->request(HttpMethod::POST, $uri);
    }

    public function put(string $uri): self
    {
        return $this->request(HttpMethod::PUT, $uri);
    }

    public function patch(string $uri): self
    {
        return $this->request(HttpMethod::PATCH, $uri);
    }

    public function delete(string $uri): self
    {
        return $this->request(HttpMethod::DELETE, $uri);
    }

    public function head(string $uri): self
    {
        return $this->request(HttpMethod::HEAD, $uri);
    }

    public function options(string $uri): self
    {
        return $this->request(HttpMethod::OPTIONS, $uri);
    }

    public function request(HttpMethod $method, string $uri): self
    {
        $new = clone $this;
        $new->method = $method;
        $new->uri = $uri;
        return $new;
    }

    /**
     * @param string|string[] $value
     */
    public function header(string $name, string|array $value): self
    {
        $new = clone $this;
        $new->headers[$name] = $value;
        return $new;
    }

    /**
     * @param array<string, string|string[]> $headers
     */
    public function headers(array $headers): self
    {
        $new = clone $this;
        $new->headers = array_merge($this->headers, $headers);
        return $new;
    }

    public function queryParam(string $name, mixed $value): self
    {
        $new = clone $this;
        $new->query[$name] = $value;
        return $new;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function query(array $query): self
    {
        $new = clone $this;
        $new->query = array_merge($this->query, $query);
        return $new;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function json(array $data): self
    {
        $new = clone $this;
        $new->body = $data;
        return $new;
    }

    public function body(string $body, string $contentType = 'application/json'): self
    {
        $new = clone $this;
        $new->body = $body;
        $new->headers['Content-Type'] = $contentType;
        return $new;
    }

    /**
     * @param array<string, string> $data
     */
    public function form(array $data): self
    {
        $new = clone $this;
        $new->body = [RequestOptions::FORM_PARAMS => $data];
        return $new;
    }

    /**
     * @param array<array{
     *     name: string,
     *     contents: string|resource,
     *     filename?: string,
     *     headers?: array<string, string>
     * }> $parts
     */
    public function multipart(array $parts): self
    {
        $new = clone $this;
        $new->body = [RequestOptions::MULTIPART => $parts];
        return $new;
    }

    public function timeout(float $connect, float $request): self
    {
        $new = clone $this;
        $new->timeout = new TimeoutConfig($connect, $request);
        return $new;
    }

    public function retry(RetryConfig $config): self
    {
        $new = clone $this;
        $new->retry = $config;
        return $new;
    }

    public function noRetry(): self
    {
        $new = clone $this;
        $new->retry = RetryConfig::disabled();
        return $new;
    }

    public function withAuth(): self
    {
        $new = clone $this;
        $new->requiresAuth = true;
        return $new;
    }

    public function withoutAuth(): self
    {
        $new = clone $this;
        $new->requiresAuth = false;
        return $new;
    }

    public function build(): Request
    {
        if ($this->service === null) {
            throw new RuntimeException('Service must be set before building request');
        }

        if ($this->uri === '') {
            throw new RuntimeException('URI must be set before building request');
        }

        if ($this->requiresAuth) {
            return new AuthenticatedRequest(
                service: $this->service,
                method: $this->method,
                uri: $this->uri,
                headers: $this->headers,
                query: $this->query,
                body: $this->body,
                timeout: $this->timeout,
                retry: $this->retry,
            );
        }

        return new Request(
            service: $this->service,
            method: $this->method,
            uri: $this->uri,
            headers: $this->headers,
            query: $this->query,
            body: $this->body,
            timeout: $this->timeout,
            retry: $this->retry,
        );
    }
}
