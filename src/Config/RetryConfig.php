<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

use Deeep\ServiceClient\Enum\HttpMethod;
use InvalidArgumentException;

final readonly class RetryConfig
{
    public const int DEFAULT_MAX_ATTEMPTS = 3;
    public const int DEFAULT_DELAY = 1000;
    public const float DEFAULT_MULTIPLIER = 2.0;
    public const int DEFAULT_MAX_DELAY = 30000;
    public const float DEFAULT_JITTER = 0.1;
    /** @var array<int> */
    public const array DEFAULT_RETRY_ON = [429, 502, 503, 504];
    /** @var array<string> */
    public const array DEFAULT_RETRY_METHODS = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'];

    /**
     * @param array<int> $retryOn
     * @param array<string> $retryMethods
     */
    public function __construct(
        public bool $enabled = true,
        public int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS,
        public int $delay = self::DEFAULT_DELAY,
        public float $multiplier = self::DEFAULT_MULTIPLIER,
        public int $maxDelay = self::DEFAULT_MAX_DELAY,
        public float $jitter = self::DEFAULT_JITTER,
        public array $retryOn = self::DEFAULT_RETRY_ON,
        public array $retryMethods = self::DEFAULT_RETRY_METHODS,
        public bool $respectRetryAfter = true,
    ) {
        if ($maxAttempts < 1) {
            throw new InvalidArgumentException(
                sprintf('Max attempts must be at least 1, got %d', $maxAttempts),
            );
        }
        if ($delay < 0) {
            throw new InvalidArgumentException(
                sprintf('Delay must be non-negative, got %d', $delay),
            );
        }
        if ($multiplier < 1.0) {
            throw new InvalidArgumentException(
                sprintf('Multiplier must be at least 1.0, got %s', $multiplier),
            );
        }
        if ($maxDelay < 0) {
            throw new InvalidArgumentException(
                sprintf('Max delay must be non-negative, got %d', $maxDelay),
            );
        }
        if ($jitter < 0.0 || $jitter > 1.0) {
            throw new InvalidArgumentException(
                sprintf('Jitter must be between 0.0 and 1.0, got %s', $jitter),
            );
        }
    }

    public static function disabled(): self
    {
        return new self(enabled: false);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $retryOn = $data[ServiceClientConfigKey::RETRY_ON] ?? null;
        $retryMethods = $data[ServiceClientConfigKey::RETRY_ON_METHODS] ?? null;

        return new self(
            enabled: ConfigHelper::extractBool($data, ServiceClientConfigKey::ENABLED, true),
            maxAttempts: ConfigHelper::extractInt($data, ServiceClientConfigKey::MAX_ATTEMPTS, self::DEFAULT_MAX_ATTEMPTS),
            delay: ConfigHelper::extractInt($data, ServiceClientConfigKey::DELAY, self::DEFAULT_DELAY),
            multiplier: ConfigHelper::extractFloat($data, ServiceClientConfigKey::MULTIPLIER, self::DEFAULT_MULTIPLIER),
            maxDelay: ConfigHelper::extractInt($data, ServiceClientConfigKey::MAX_DELAY, self::DEFAULT_MAX_DELAY),
            jitter: ConfigHelper::extractFloat($data, ServiceClientConfigKey::JITTER, self::DEFAULT_JITTER),
            retryOn: is_array($retryOn) ? ConfigHelper::toIntArray($retryOn) : self::DEFAULT_RETRY_ON,
            retryMethods: is_array($retryMethods) ? ConfigHelper::toStringArray($retryMethods) : self::DEFAULT_RETRY_METHODS,
            respectRetryAfter: ConfigHelper::extractBool($data, ServiceClientConfigKey::RESPECT_RETRY_AFTER, true),
        );
    }

    public function shouldRetryMethod(HttpMethod $method): bool
    {
        return in_array($method->value, $this->retryMethods, true);
    }

    public function shouldRetryStatusCode(int $code): bool
    {
        return in_array($code, $this->retryOn, true);
    }
}
