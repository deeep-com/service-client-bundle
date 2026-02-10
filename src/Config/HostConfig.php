<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

final readonly class HostConfig
{
    public function __construct(
        public string $url,
        public ?string $proxy = null,
        public int $weight = 1,
        public bool $healthy = true,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $url = $data[ServiceClientConfigKey::URL] ?? '';
        $proxy = $data[ServiceClientConfigKey::PROXY] ?? null;
        $weight = $data[ServiceClientConfigKey::WEIGHT] ?? 1;

        return new self(
            url: is_scalar($url) ? (string) $url : '',
            proxy: is_scalar($proxy) ? (string) $proxy : null,
            weight: is_numeric($weight) ? (int) $weight : 1,
            healthy: ($data[ServiceClientConfigKey::HEALTHY] ?? true) !== false,
        );
    }

    public function getBaseUrl(): string
    {
        return rtrim($this->url, '/');
    }
}
