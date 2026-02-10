<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use InvalidArgumentException;

final readonly class CircuitBreakerConfig
{
    public const bool DEFAULT_ENABLED = false;
    public const int DEFAULT_FAILURE_THRESHOLD = 5;
    public const int DEFAULT_OPEN_TIMEOUT = 30;
    public const int DEFAULT_HALF_OPEN_REQUESTS = 1;

    public function __construct(
        public bool $enabled = self::DEFAULT_ENABLED,
        public int $failureThreshold = self::DEFAULT_FAILURE_THRESHOLD,
        public int $openTimeout = self::DEFAULT_OPEN_TIMEOUT,
        public int $halfOpenRequests = self::DEFAULT_HALF_OPEN_REQUESTS,
    ) {
        if ($failureThreshold < 1) {
            throw new InvalidArgumentException(
                sprintf('Failure threshold must be at least 1, got %d', $failureThreshold),
            );
        }
        if ($openTimeout < 1) {
            throw new InvalidArgumentException(
                sprintf('Open timeout must be at least 1, got %d', $openTimeout),
            );
        }
        if ($halfOpenRequests < 1) {
            throw new InvalidArgumentException(
                sprintf('Half-open requests must be at least 1, got %d', $halfOpenRequests),
            );
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            enabled: ConfigHelper::extractBool($data, ServiceClientConfigKey::ENABLED, self::DEFAULT_ENABLED),
            failureThreshold: ConfigHelper::extractInt($data, ServiceClientConfigKey::FAILURE_THRESHOLD, self::DEFAULT_FAILURE_THRESHOLD),
            openTimeout: ConfigHelper::extractInt($data, ServiceClientConfigKey::OPEN_TIMEOUT, self::DEFAULT_OPEN_TIMEOUT),
            halfOpenRequests: ConfigHelper::extractInt($data, ServiceClientConfigKey::HALF_OPEN_REQUESTS, self::DEFAULT_HALF_OPEN_REQUESTS),
        );
    }
}
