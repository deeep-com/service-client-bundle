<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Config\HostConfig;

interface HostStrategyInterface
{
    public function getName(): string;

    /**
     * @param array<HostConfig> $hosts
     * @param callable(RequestInterface, HostConfig): ResponseInterface<mixed> $sender
     */
    public function execute(
        RequestInterface $request,
        array $hosts,
        callable $sender,
    ): HostResultInterface;
}
