<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Transport;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\TransportInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\ConnectionException;
use Deeep\ServiceClient\Exception\TimeoutException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Throwable;

final class GuzzleTransport implements TransportInterface
{
    private Client $client;
    private TimeoutConfig $defaultTimeout;

    public function __construct(
        ?Client $client = null,
        ?TimeoutConfig $defaultTimeout = null,
    ) {
        $this->client = $client ?? new Client();
        $this->defaultTimeout = $defaultTimeout ?? new TimeoutConfig();
    }

    public function send(
        HttpMethod $method,
        string $url,
        array $headers = [],
        array $query = [],
        mixed $body = null,
        ?TimeoutConfig $timeout = null,
        array $options = [],
    ): ResponseInterface {
        $timeout ??= $this->defaultTimeout;
        $startTime = microtime(true);
        $guzzleOptions = $this->buildOptions($headers, $query, $body, $timeout, $options);

        try {
            $response = $this->client->request($method->value, $url, $guzzleOptions);

            return $this->createResponse($response, $this->elapsed($startTime));
        } catch (ConnectException $e) {
            throw $this->convertConnectException($e, $url, $timeout);
        } catch (RequestException $e) {
            if ($e->getResponse() !== null) {
                return $this->createResponse($e->getResponse(), $this->elapsed($startTime));
            }

            throw new ConnectionException(
                message: "Request failed: {$e->getMessage()}",
                host: $this->extractHost($url),
                previous: $e,
            );
        }
    }

    public function sendAsync(
        HttpMethod $method,
        string $url,
        array $headers = [],
        array $query = [],
        mixed $body = null,
        ?TimeoutConfig $timeout = null,
        array $options = [],
    ): PromiseInterface {
        $timeout ??= $this->defaultTimeout;
        $startTime = microtime(true);
        $guzzleOptions = $this->buildOptions($headers, $query, $body, $timeout, $options);
        $request = new Request($method->value, $url, $headers);

        return $this->client->sendAsync($request, $guzzleOptions)->then(
            fn (PsrResponseInterface $response): ResponseInterface => $this->createResponse($response, $this->elapsed($startTime)),
            function (Throwable $e) use ($url, $timeout, $startTime): ResponseInterface {
                if ($e instanceof RequestException && $e->getResponse() !== null) {
                    return $this->createResponse($e->getResponse(), $this->elapsed($startTime));
                }

                if ($e instanceof ConnectException) {
                    throw $this->convertConnectException($e, $url, $timeout);
                }

                throw $e;
            },
        );
    }

    /**
     * @param array<string, string|string[]> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function buildOptions(
        array $headers,
        array $query,
        mixed $body,
        TimeoutConfig $timeout,
        array $options,
    ): array {
        $guzzleOptions = [
            RequestOptions::CONNECT_TIMEOUT => $timeout->connect,
            RequestOptions::TIMEOUT => $timeout->request,
            RequestOptions::HTTP_ERRORS => false,
            RequestOptions::HEADERS => $headers,
        ];

        if (!empty($query)) {
            $guzzleOptions[RequestOptions::QUERY] = $query;
        }

        if ($body !== null) {
            $guzzleOptions += $this->resolveBody($body, $headers);
        }

        $optionsMap = [
            'proxy' => RequestOptions::PROXY,
            'verify' => RequestOptions::VERIFY,
            'cert' => RequestOptions::CERT,
            'ssl_key' => RequestOptions::SSL_KEY,
        ];

        foreach ($optionsMap as $key => $guzzleKey) {
            if (isset($options[$key])) {
                $guzzleOptions[$guzzleKey] = $options[$key];
            }
        }

        return $guzzleOptions;
    }

    /**
     * @param array<string, string|string[]> $headers
     * @return array<string, mixed>
     */
    private function resolveBody(mixed $body, array $headers): array
    {
        if (!is_array($body)) {
            return [RequestOptions::BODY => $body];
        }

        if (isset($body[RequestOptions::MULTIPART])) {
            return [RequestOptions::MULTIPART => $body[RequestOptions::MULTIPART]];
        }

        if (isset($body[RequestOptions::FORM_PARAMS])) {
            return [RequestOptions::FORM_PARAMS => $body[RequestOptions::FORM_PARAMS]];
        }

        $contentType = $headers['Content-Type'] ?? '';
        if ($contentType === 'application/x-www-form-urlencoded') {
            return [RequestOptions::FORM_PARAMS => $body];
        }

        return [RequestOptions::JSON => $body];
    }

    private function elapsed(float $startTime): float
    {
        return (microtime(true) - $startTime) * 1000;
    }

    private function extractHost(string $url): string
    {
        $parsed = parse_url($url, PHP_URL_HOST);

        return is_string($parsed) ? $parsed : $url;
    }

    private function convertConnectException(
        ConnectException $e,
        string $url,
        TimeoutConfig $timeout,
    ): ConnectionException|TimeoutException {
        $host = $this->extractHost($url);

        if (str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'timeout')) {
            return new TimeoutException($host, $timeout->request, [], $e);
        }

        return new ConnectionException(
            message: "Connection failed: {$e->getMessage()}",
            host: $host,
            previous: $e,
        );
    }

    /**
     * @return ResponseInterface<array<string, mixed>>
     */
    private function createResponse(PsrResponseInterface $response, float $elapsedMs): ResponseInterface
    {
        /** @var array<string, string[]> $headers */
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = $values;
        }

        return Response::fromRawResponse(
            statusCode: $response->getStatusCode(),
            headers: $headers,
            body: (string) $response->getBody(),
            info: [
                'elapsed_ms' => $elapsedMs,
                'http_version' => $response->getProtocolVersion(),
                'reason_phrase' => $response->getReasonPhrase(),
            ],
        );
    }
}
