<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\DependencyInjection;

use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Contract\CircuitStateStorageInterface;
use Deeep\ServiceClient\Middleware\AuthMiddleware;
use Deeep\ServiceClient\Middleware\CircuitBreakerMiddleware;
use Deeep\ServiceClient\Middleware\LoggingMiddleware;
use Deeep\ServiceClient\Middleware\MultiHostMiddleware;
use Deeep\ServiceClient\Middleware\RetryMiddleware;
use Deeep\ServiceClient\Storage\InMemoryCircuitStateStorage;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class DeeepServiceClientExtension extends Extension
{
    public function getAlias(): string
    {
        return 'deeep_service_client';
    }

    /**
     * @param array<int, array<string, mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        /** @var array<string, mixed> $config */
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new PhpFileLoader(
            $container,
            new FileLocator(__DIR__ . '/../../config'),
        );
        $loader->load('services.php');

        $container->setParameter('deeep_service_client.config', $config);

        $container->register(ClientConfig::class)
            ->setFactory([ClientConfig::class, 'fromArray'])
            ->addArgument($config);

        $this->configureCircuitStateStorage($container);
        $this->configureMiddlewarePriorities($config, $container);
    }

    private function configureCircuitStateStorage(ContainerBuilder $container): void
    {
        if (!$container->has(CircuitStateStorageInterface::class)) {
            $container->register(InMemoryCircuitStateStorage::class)
                ->setAutowired(true);

            $container->setAlias(CircuitStateStorageInterface::class, InMemoryCircuitStateStorage::class);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configureMiddlewarePriorities(array $config, ContainerBuilder $container): void
    {
        /** @var array<string, int> $priorities */
        $priorities = $config['middleware_priorities'] ?? [];

        if (isset($priorities['auth']) && $container->hasDefinition(AuthMiddleware::class)) {
            $container->getDefinition(AuthMiddleware::class)
                ->setArgument('$priority', $priorities['auth']);
        }

        if (isset($priorities['retry']) && $container->hasDefinition(RetryMiddleware::class)) {
            $container->getDefinition(RetryMiddleware::class)
                ->setArgument('$priority', $priorities['retry']);
        }

        if (isset($priorities['logging']) && $container->hasDefinition(LoggingMiddleware::class)) {
            $container->getDefinition(LoggingMiddleware::class)
                ->setArgument('$priority', $priorities['logging']);
        }

        if (isset($priorities['circuit_breaker']) && $container->hasDefinition(CircuitBreakerMiddleware::class)) {
            $container->getDefinition(CircuitBreakerMiddleware::class)
                ->setArgument('$priority', $priorities['circuit_breaker']);
        }

        if (isset($priorities['multi_host']) && $container->hasDefinition(MultiHostMiddleware::class)) {
            $container->getDefinition(MultiHostMiddleware::class)
                ->setArgument('$priority', $priorities['multi_host']);
        }
    }
}
