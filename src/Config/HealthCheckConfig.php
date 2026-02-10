<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

final readonly class HealthCheckConfig
{
    public const int DEFAULT_INTERVAL = 30;
    public const string DEFAULT_PATH = '/health';
    public const int DEFAULT_TIMEOUT = 5;

    public function __construct(
        public bool $enabled = false,
        public int $interval = self::DEFAULT_INTERVAL,
        public string $path = self::DEFAULT_PATH,
        public int $timeout = self::DEFAULT_TIMEOUT,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $interval = $data[ServiceClientConfigKey::INTERVAL] ?? self::DEFAULT_INTERVAL;
        $path = $data[ServiceClientConfigKey::PATH] ?? self::DEFAULT_PATH;
        $timeout = $data[ServiceClientConfigKey::TIMEOUT] ?? self::DEFAULT_TIMEOUT;

        return new self(
            enabled: !empty($data[ServiceClientConfigKey::ENABLED]),
            interval: is_numeric($interval) ? (int) $interval : self::DEFAULT_INTERVAL,
            path: is_scalar($path) ? (string) $path : self::DEFAULT_PATH,
            timeout: is_numeric($timeout) ? (int) $timeout : self::DEFAULT_TIMEOUT,
        );
    }
}
