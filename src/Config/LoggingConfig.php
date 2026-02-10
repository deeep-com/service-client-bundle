<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use InvalidArgumentException;

final readonly class LoggingConfig
{
    public const bool DEFAULT_ENABLED = true;
    public const string DEFAULT_LEVEL = 'info';
    public const bool DEFAULT_LOG_BODY = false;
    public const int DEFAULT_MAX_BODY_LENGTH = 1000;
    public const array DEFAULT_SENSITIVE_HEADERS = [
        'authorization',
        'api-key',
        'x-api-key',
        'cookie',
        'set-cookie',
    ];

    /**
     * @param list<string> $sensitiveHeaders
     */
    public function __construct(
        public bool $enabled = self::DEFAULT_ENABLED,
        public string $level = self::DEFAULT_LEVEL,
        public bool $logBody = self::DEFAULT_LOG_BODY,
        public int $maxBodyLength = self::DEFAULT_MAX_BODY_LENGTH,
        public array $sensitiveHeaders = self::DEFAULT_SENSITIVE_HEADERS,
    ) {
        if ($maxBodyLength < 0) {
            throw new InvalidArgumentException(
                sprintf('Max body length must be non-negative, got %d', $maxBodyLength),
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
            level: ConfigHelper::extractString($data, ServiceClientConfigKey::LEVEL, self::DEFAULT_LEVEL),
            logBody: ConfigHelper::extractBool($data, ServiceClientConfigKey::LOG_BODY, self::DEFAULT_LOG_BODY),
            maxBodyLength: ConfigHelper::extractInt($data, ServiceClientConfigKey::MAX_BODY_LENGTH, self::DEFAULT_MAX_BODY_LENGTH),
            sensitiveHeaders: ConfigHelper::extractArray($data, ServiceClientConfigKey::SENSITIVE_HEADERS, self::DEFAULT_SENSITIVE_HEADERS),
        );
    }
}
