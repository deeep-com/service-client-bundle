<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Host;

use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Contract\HostResultInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Throwable;

final readonly class HostResult implements HostResultInterface
{
    /**
     * @param ResponseInterface<mixed> $response
     * @param array<array{host: HostConfig, response?: ResponseInterface<mixed>, error?: Throwable}> $attempts
     */
    public function __construct(
        private ResponseInterface $response,
        private HostConfig $host,
        private array $attempts = [],
    ) {}

    /**
     * @return ResponseInterface<mixed>
     */
    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }

    public function getHost(): HostConfig
    {
        return $this->host;
    }

    /**
     * @return array<array{host: HostConfig, response?: ResponseInterface<mixed>, error?: Throwable}>
     */
    public function getAttempts(): array
    {
        return $this->attempts;
    }
}
