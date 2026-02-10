<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

final readonly class HostsConfig
{
    /**
     * @param array<HostConfig> $hosts
     */
    public function __construct(
        public string $strategy = ServiceClientConfigKey::HOST_STRATEGY_FAILOVER,
        public array $hosts = [],
        public ?HealthCheckConfig $healthCheck = null,
        public string $mode = ServiceClientConfigKey::MODE_FIRST,
        public ?float $timeout = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $hosts = [];
        $list = $data[ServiceClientConfigKey::LIST] ?? [];
        if (is_array($list)) {
            foreach ($list as $hostData) {
                if (is_array($hostData)) {
                    /** @var array<string, mixed> $hostData */
                    $hosts[] = HostConfig::fromArray($hostData);
                }
            }
        }

        $healthCheck = null;
        if (isset($data[ServiceClientConfigKey::HEALTH_CHECK]) && is_array($data[ServiceClientConfigKey::HEALTH_CHECK])) {
            /** @var array<string, mixed> $healthCheckData */
            $healthCheckData = $data[ServiceClientConfigKey::HEALTH_CHECK];
            $healthCheck = HealthCheckConfig::fromArray($healthCheckData);
        }

        $strategy = $data[ServiceClientConfigKey::STRATEGY] ?? ServiceClientConfigKey::HOST_STRATEGY_FAILOVER;
        $mode = $data[ServiceClientConfigKey::MODE] ?? ServiceClientConfigKey::MODE_FIRST;
        $timeout = $data[ServiceClientConfigKey::TIMEOUT] ?? null;

        return new self(
            strategy: is_scalar($strategy) ? (string) $strategy : ServiceClientConfigKey::HOST_STRATEGY_FAILOVER,
            hosts: $hosts,
            healthCheck: $healthCheck,
            mode: is_scalar($mode) ? (string) $mode : ServiceClientConfigKey::MODE_FIRST,
            timeout: is_numeric($timeout) ? (float) $timeout : null,
        );
    }

    /**
     * @return array<HostConfig>
     */
    public function getHealthyHosts(): array
    {
        return array_filter(
            $this->hosts,
            static fn (HostConfig $h): bool => $h->healthy,
        );
    }
}
