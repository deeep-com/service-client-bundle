<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use Deeep\ServiceClient\Exception\ConfigurationException;

final readonly class ClientConfig
{
    /**
     * @param array<string, ServiceConfig> $services
     */
    public function __construct(
        public TimeoutConfig $timeout,
        public RetryConfig $retry,
        public LoggingConfig $logging,
        public CircuitBreakerConfig $circuitBreaker,
        public array $services = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        /** @var array<string, mixed> $defaults */
        $defaults = isset($data[ServiceClientConfigKey::DEFAULTS]) && is_array($data[ServiceClientConfigKey::DEFAULTS])
            ? $data[ServiceClientConfigKey::DEFAULTS]
            : [];
        $servicesData = isset($data[ServiceClientConfigKey::SERVICES]) && is_array($data[ServiceClientConfigKey::SERVICES])
            ? $data[ServiceClientConfigKey::SERVICES]
            : [];

        /** @var array<string, ServiceConfig> $services */
        $services = [];
        foreach ($servicesData as $name => $serviceData) {
            if (is_string($name) && is_array($serviceData)) {
                /** @var array<string, mixed> $serviceData */
                $services[$name] = ServiceConfig::fromArray($name, $serviceData);
            }
        }

        $timeoutData = self::getArrayValue($defaults, ServiceClientConfigKey::TIMEOUT);
        $retryData = self::getArrayValue($defaults, ServiceClientConfigKey::RETRY);
        $loggingData = self::getArrayValue($defaults, ServiceClientConfigKey::LOGGING);
        $circuitBreakerData = self::getArrayValue($defaults, ServiceClientConfigKey::CIRCUIT_BREAKER);

        return new self(
            timeout: TimeoutConfig::fromArray($timeoutData),
            retry: RetryConfig::fromArray($retryData),
            logging: LoggingConfig::fromArray($loggingData),
            circuitBreaker: CircuitBreakerConfig::fromArray($circuitBreakerData),
            services: $services,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function getArrayValue(array $data, string $key): array
    {
        /** @var array<string, mixed> $value */
        $value = $data[$key] ?? [];
        return is_array($value) ? $value : [];
    }

    public function getService(string $name): ServiceConfig
    {
        if (!isset($this->services[$name])) {
            throw ConfigurationException::serviceNotFound($name);
        }

        return $this->services[$name];
    }

    public function hasService(string $name): bool
    {
        return isset($this->services[$name]);
    }

    public function getTimeout(string $serviceName): TimeoutConfig
    {
        $service = $this->getService($serviceName);
        return $service->timeout ?? $this->timeout;
    }

    public function getRetry(string $serviceName): RetryConfig
    {
        $service = $this->getService($serviceName);
        return $service->retry ?? $this->retry;
    }

    public function getLogging(string $serviceName): LoggingConfig
    {
        $service = $this->getService($serviceName);
        return $service->logging ?? $this->logging;
    }

    public function getCircuitBreaker(string $serviceName): CircuitBreakerConfig
    {
        $service = $this->getService($serviceName);
        return $service->circuitBreaker ?? $this->circuitBreaker;
    }
}
