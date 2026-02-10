<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Config\HostConfig;
use Throwable;

interface HostResultInterface
{
    /**
     * @return ResponseInterface<mixed>
     */
    public function getResponse(): ResponseInterface;

    public function getHost(): HostConfig;

    /**
     * @return array<array{host: HostConfig, response?: ResponseInterface<mixed>, error?: Throwable}>
     */
    public function getAttempts(): array;
}
