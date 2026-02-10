<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use Deeep\ServiceClient\Contract\ConfigurableRequestInterface;
use Deeep\ServiceClient\Contract\RequestInterface;

final readonly class ConfigResolver
{
    public function __construct(
        private ClientConfig $config,
    ) {}

    public function resolveTimeout(RequestInterface $request): TimeoutConfig
    {
        if ($request instanceof ConfigurableRequestInterface) {
            $requestTimeout = $request->getTimeout();
            if ($requestTimeout !== null) {
                return $requestTimeout;
            }
        }

        return $this->config->getTimeout($request->getService());
    }

    public function resolveRetry(RequestInterface $request): RetryConfig
    {
        if ($request instanceof ConfigurableRequestInterface) {
            $requestRetry = $request->getRetry();
            if ($requestRetry !== null) {
                return $requestRetry;
            }
        }

        return $this->config->getRetry($request->getService());
    }

    public function getServiceConfig(string $service): ServiceConfig
    {
        return $this->config->getService($service);
    }

    public function getClientConfig(): ClientConfig
    {
        return $this->config;
    }

    public function getCircuitBreaker(string $service): CircuitBreakerConfig
    {
        return $this->config->getCircuitBreaker($service);
    }

    public function getLogging(string $service): LoggingConfig
    {
        return $this->config->getLogging($service);
    }
}
