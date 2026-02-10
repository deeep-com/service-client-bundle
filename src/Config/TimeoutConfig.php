<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use InvalidArgumentException;

final readonly class TimeoutConfig
{
    public const float DEFAULT_CONNECT = 5.0;
    public const float DEFAULT_REQUEST = 30.0;
    private const float MIN_TIMEOUT = 0.1;

    public function __construct(
        public float $connect = self::DEFAULT_CONNECT,
        public float $request = self::DEFAULT_REQUEST,
    ) {
        if ($connect < self::MIN_TIMEOUT) {
            throw new InvalidArgumentException(
                sprintf('Connect timeout must be at least %s, got %s', self::MIN_TIMEOUT, $connect),
            );
        }
        if ($request < self::MIN_TIMEOUT) {
            throw new InvalidArgumentException(
                sprintf('Request timeout must be at least %s, got %s', self::MIN_TIMEOUT, $request),
            );
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            connect: ConfigHelper::extractFloat($data, ServiceClientConfigKey::CONNECT, self::DEFAULT_CONNECT),
            request: ConfigHelper::extractFloat($data, ServiceClientConfigKey::REQUEST, self::DEFAULT_REQUEST),
        );
    }
}
