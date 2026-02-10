<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Client\HttpClient;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Contract\TransportInterface;
use Deeep\ServiceClient\Exception\ConfigurationException;
use Deeep\ServiceClient\Host\HostStrategyRegistry;
use GuzzleHttp\Promise\PromiseInterface;

final readonly class MultiHostMiddleware implements MiddlewareInterface
{
    public const int DEFAULT_PRIORITY = 10;

    public function __construct(
        private ConfigResolver $configResolver,
        private HostStrategyRegistry $strategyRegistry,
        private TransportInterface $transport,
        private int $priority = self::DEFAULT_PRIORITY,
    ) {}

    public function process(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface|PromiseInterface {
        if ($context->isAsync()) {
            return $next($request, $context);
        }

        $serviceConfig = $this->configResolver->getServiceConfig($request->getService());

        if (!$serviceConfig->isMultiHost()) {
            return $next($request, $context);
        }

        $hostsConfig = $serviceConfig->hosts;

        if ($hostsConfig === null) {
            return $next($request, $context);
        }

        $hosts = $hostsConfig->getHealthyHosts();

        if (empty($hosts)) {
            throw ConfigurationException::noHostConfigured($request->getService());
        }

        $strategy = $this->strategyRegistry->get($hostsConfig->strategy);

        $result = $strategy->execute(
            $request,
            $hosts,
            fn (RequestInterface $req, HostConfig $host): ResponseInterface => $this->sendToHost($req, $context, $host),
        );

        return $result->getResponse();
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    /**
     * @return ResponseInterface<mixed>
     */
    private function sendToHost(
        RequestInterface $request,
        RequestContext $context,
        HostConfig $host,
    ): ResponseInterface {
        $timeout = $this->configResolver->resolveTimeout($request);
        $url = HttpClient::buildUrl($host->getBaseUrl(), $request->getUri());

        $options = $context->getOptions();
        if ($host->proxy !== null) {
            $options['proxy'] = $host->proxy;
        }

        return $this->transport->send(
            method: $request->getMethod(),
            url: $url,
            headers: array_merge($request->getHeaders(), $context->getHeaders()),
            query: $request->getQuery(),
            body: $request->getBody(),
            timeout: $timeout,
            options: $options,
        );
    }
}
