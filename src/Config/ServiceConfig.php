<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use Deeep\ServiceClient\Exception\ConfigurationException;

final readonly class ServiceConfig
{
    public function __construct(
        public string $name,
        public ?string $host = null,
        public ?string $proxy = null,
        public ?HostsConfig $hosts = null,
        public ?AuthConfig $auth = null,
        public ?TimeoutConfig $timeout = null,
        public ?RetryConfig $retry = null,
        public ?LoggingConfig $logging = null,
        public ?CircuitBreakerConfig $circuitBreaker = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(string $name, array $data): self
    {
        $host = $data[ServiceClientConfigKey::HOST] ?? null;
        $proxy = $data[ServiceClientConfigKey::PROXY] ?? null;

        $hostsData = self::getArrayOrNull($data, ServiceClientConfigKey::HOSTS);
        $authData = self::getArrayOrNull($data, ServiceClientConfigKey::AUTH);
        $timeoutData = self::getArrayOrNull($data, ServiceClientConfigKey::TIMEOUT);
        $retryData = self::getArrayOrNull($data, ServiceClientConfigKey::RETRY);
        $loggingData = self::getArrayOrNull($data, ServiceClientConfigKey::LOGGING);
        $circuitBreakerData = self::getArrayOrNull($data, ServiceClientConfigKey::CIRCUIT_BREAKER);

        return new self(
            name: $name,
            host: is_string($host) ? $host : null,
            proxy: is_string($proxy) ? $proxy : null,
            hosts: $hostsData !== null ? HostsConfig::fromArray($hostsData) : null,
            auth: $authData !== null ? AuthConfig::fromArray($authData) : null,
            timeout: $timeoutData !== null ? TimeoutConfig::fromArray($timeoutData) : null,
            retry: $retryData !== null ? RetryConfig::fromArray($retryData) : null,
            logging: $loggingData !== null ? LoggingConfig::fromArray($loggingData) : null,
            circuitBreaker: $circuitBreakerData !== null ? CircuitBreakerConfig::fromArray($circuitBreakerData) : null,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private static function getArrayOrNull(array $data, string $key): ?array
    {
        if (!isset($data[$key]) || !is_array($data[$key])) {
            return null;
        }
        /** @var array<string, mixed> */
        return $data[$key];
    }

    public function isSingleHost(): bool
    {
        return $this->host !== null && $this->hosts === null;
    }

    public function isMultiHost(): bool
    {
        return $this->hosts !== null;
    }

    public function getBaseUrl(): string
    {
        if ($this->host !== null) {
            return rtrim($this->host, '/');
        }

        if ($this->hosts !== null && count($this->hosts->hosts) > 0) {
            return $this->hosts->hosts[0]->getBaseUrl();
        }

        throw ConfigurationException::noHostConfigured($this->name);
    }

    /**
     * @return array<HostConfig>
     */
    public function getAllHosts(): array
    {
        if ($this->hosts !== null) {
            return $this->hosts->hosts;
        }

        if ($this->host !== null) {
            return [new HostConfig(url: $this->host, proxy: $this->proxy)];
        }

        return [];
    }
}
