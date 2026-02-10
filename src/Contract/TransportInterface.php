<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use GuzzleHttp\Promise\PromiseInterface;

interface TransportInterface
{
    /**
     * @param array<string, string|string[]> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return ResponseInterface<array<string, mixed>>
     */
    public function send(
        HttpMethod $method,
        string $url,
        array $headers = [],
        array $query = [],
        mixed $body = null,
        ?TimeoutConfig $timeout = null,
        array $options = [],
    ): ResponseInterface;

    /**
     * @param array<string, string|string[]> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     */
    public function sendAsync(
        HttpMethod $method,
        string $url,
        array $headers = [],
        array $query = [],
        mixed $body = null,
        ?TimeoutConfig $timeout = null,
        array $options = [],
    ): PromiseInterface;
}
