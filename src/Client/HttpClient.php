<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Client;

use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Config\ServiceConfig;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\AsyncResultInterface;
use Deeep\ServiceClient\Contract\HttpClientInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\TransportInterface;
use Deeep\ServiceClient\Middleware\MiddlewareStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\RequestOptions;
use Throwable;

final class HttpClient implements HttpClientInterface
{
    private MiddlewareStack $middlewareStack;

    /**
     * @param iterable<MiddlewareInterface> $middlewares
     */
    public function __construct(
        private readonly TransportInterface $transport,
        private readonly ConfigResolver $configResolver,
        iterable $middlewares = [],
    ) {
        $this->middlewareStack = new MiddlewareStack($middlewares);
    }

    /**
     * @param (callable(ResponseInterface<mixed>): void)|null $onResponse
     * @return ResponseInterface<mixed>
     */
    public function send(RequestInterface $request, ?callable $onResponse = null): ResponseInterface
    {
        $context = new RequestContext();
        $result = $this->middlewareStack->handle($request, $context, $this->createHandler());

        if ($result instanceof PromiseInterface) {
            $result = $result->wait();
        }

        /** @var ResponseInterface<mixed> $result */
        $mapped = $this->mapResponse($request, $result);

        if ($onResponse !== null) {
            $onResponse($mapped);
        }

        return $mapped;
    }

    /**
     * @param (callable(ResponseInterface<mixed>): void)|null $onResponse
     * @param (callable(Throwable): void)|null $onError
     * @return AsyncResultInterface<mixed>
     */
    public function sendAsync(
        RequestInterface $request,
        ?callable $onResponse = null,
        ?callable $onError = null,
    ): AsyncResultInterface {
        $context = new RequestContext();
        $context->setAsync(true);

        $result = $this->middlewareStack->handle($request, $context, $this->createHandler());

        if (!$result instanceof PromiseInterface) {
            $result = Create::promiseFor($result);
        }

        $asyncResult = new PromiseAsyncResult($result, $request);

        if ($onResponse !== null || $onError !== null) {
            $asyncResult->then($onResponse ?? static fn () => null, $onError);
        }

        return $asyncResult;
    }

    /**
     * @param iterable<int|string, RequestInterface> $requests
     * @return array<int|string, AsyncResultInterface<mixed>>
     */
    public function sendBatch(iterable $requests): array
    {
        $results = [];

        foreach ($requests as $key => $request) {
            $results[$key] = $this->sendAsync($request);
        }

        return $results;
    }

    /**
     * @param AsyncResultInterface<mixed> ...$results
     * @return array<ResponseInterface<mixed>>
     */
    public function await(AsyncResultInterface ...$results): array
    {
        $responses = [];

        foreach ($results as $key => $result) {
            $responses[$key] = $result->await();
        }

        return $responses;
    }

    public static function buildUrl(string $baseUrl, string $uri): string
    {
        if (parse_url($uri, PHP_URL_SCHEME) !== null) {
            return $uri;
        }

        return rtrim($baseUrl, '/') . '/' . ltrim($uri, '/');
    }

    /**
     * @return callable(RequestInterface, RequestContext): (ResponseInterface<mixed>|PromiseInterface)
     */
    private function createHandler(): callable
    {
        return function (RequestInterface $request, RequestContext $context): ResponseInterface|PromiseInterface {
            $serviceConfig = $this->configResolver->getServiceConfig($request->getService());
            $timeout = $this->configResolver->resolveTimeout($request);
            $url = self::buildUrl($serviceConfig->getBaseUrl(), $request->getUri());
            $headers = array_merge($request->getHeaders(), $context->getHeaders());
            $options = array_merge($this->buildOptions($serviceConfig), $context->getOptions());

            if ($context->isAsync()) {
                return $this->transport->sendAsync(
                    method: $request->getMethod(),
                    url: $url,
                    headers: $headers,
                    query: $request->getQuery(),
                    body: $request->getBody(),
                    timeout: $timeout,
                    options: $options,
                );
            }

            return $this->transport->send(
                method: $request->getMethod(),
                url: $url,
                headers: $headers,
                query: $request->getQuery(),
                body: $request->getBody(),
                timeout: $timeout,
                options: $options,
            );
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOptions(ServiceConfig $config): array
    {
        $options = [];

        if ($config->proxy !== null) {
            $options[RequestOptions::PROXY] = $config->proxy;
        }

        return $options;
    }

    /**
     * @param ResponseInterface<mixed> $response
     * @return ResponseInterface<mixed>
     */
    private function mapResponse(RequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!$request instanceof MappableRequestInterface) {
            return $response;
        }

        return $response->withData($request->mapResponse($response));
    }
}
