<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Config\TimeoutConfig;

interface ConfigurableRequestInterface
{
    public function getTimeout(): ?TimeoutConfig;

    public function getRetry(): ?RetryConfig;
}
