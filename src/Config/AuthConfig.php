<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

final readonly class AuthConfig
{
    /**
     * @param array<string, string> $credentials
     */
    public function __construct(
        public string $type,
        public array $credentials = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $type = $data[ServiceClientConfigKey::TYPE] ?? ServiceClientConfigKey::AUTH_TYPE_BEARER;
        $credentials = $data[ServiceClientConfigKey::CREDENTIALS] ?? [];

        return new self(
            type: is_scalar($type) ? (string) $type : ServiceClientConfigKey::AUTH_TYPE_BEARER,
            credentials: is_array($credentials) ? self::normalizeCredentials($credentials) : [],
        );
    }

    /**
     * @param array<mixed> $credentials
     * @return array<string, string>
     */
    private static function normalizeCredentials(array $credentials): array
    {
        $result = [];
        foreach ($credentials as $key => $value) {
            if (is_scalar($value)) {
                $result[(string) $key] = (string) $value;
            }
        }
        return $result;
    }
}
