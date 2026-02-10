<?php
declare(strict_types=1);

namespace Deeep\ServiceClient;

use Deeep\ServiceClient\DependencyInjection\DeeepServiceClientExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class ServiceClientBundle extends Bundle
{
    public function getContainerExtension(): ExtensionInterface
    {
        return new DeeepServiceClientExtension();
    }
}
