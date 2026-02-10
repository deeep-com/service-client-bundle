<?php
declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Deeep\ServiceClient\Auth\AuthenticatorRegistry;
use Deeep\ServiceClient\Client\HttpClient;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Contract\AuthenticatorInterface;
use Deeep\ServiceClient\Contract\HostStrategyInterface;
use Deeep\ServiceClient\Contract\HttpClientInterface;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\TransportInterface;
use Deeep\ServiceClient\Host\HostStrategyRegistry;
use Deeep\ServiceClient\Transport\GuzzleTransport;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure();

    $services
        ->instanceof(AuthenticatorInterface::class)
        ->tag('deeep_service_client.authenticator');

    $services
        ->instanceof(HostStrategyInterface::class)
        ->tag('deeep_service_client.host_strategy');

    $services
        ->instanceof(MiddlewareInterface::class)
        ->tag('deeep_service_client.middleware');

    $services
        ->load('Deeep\\ServiceClient\\Auth\\', '../src/Auth/')
        ->load('Deeep\\ServiceClient\\Client\\', '../src/Client/')
        ->load('Deeep\\ServiceClient\\Host\\', '../src/Host/')
        ->load('Deeep\\ServiceClient\\Middleware\\', '../src/Middleware/')
        ->load('Deeep\\ServiceClient\\Retry\\', '../src/Retry/')
        ->load('Deeep\\ServiceClient\\Transport\\', '../src/Transport/')
        ->load('Deeep\\ServiceClient\\Request\\', '../src/Request/')
        ->load('Deeep\\ServiceClient\\Storage\\', '../src/Storage/');

    $services->set(ConfigResolver::class);

    $services->alias(TransportInterface::class, GuzzleTransport::class);
    $services->alias(HttpClientInterface::class, HttpClient::class);

    $services->set(AuthenticatorRegistry::class)
        ->bind('$authenticators', tagged_iterator('deeep_service_client.authenticator'));

    $services->set(HostStrategyRegistry::class)
        ->bind('$strategies', tagged_iterator('deeep_service_client.host_strategy'));

    $services->set(HttpClient::class)
        ->bind('$middlewares', tagged_iterator('deeep_service_client.middleware'));
};
