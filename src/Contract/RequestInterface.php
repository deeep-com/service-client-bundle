<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Enum\HttpMethod;

interface RequestInterface
{
    public function getService(): string;

    public function getMethod(): HttpMethod;

    public function getUri(): string;

    /**
     * @return array<string, string|string[]>
     */
    public function getHeaders(): array;

    /**
     * @return array<string, mixed>
     */
    public function getQuery(): array;

    public function getBody(): mixed;
}
