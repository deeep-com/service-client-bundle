<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\DependencyInjection;

use Deeep\ServiceClient\Config\CircuitBreakerConfig;
use Deeep\ServiceClient\Config\LoggingConfig;
use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Middleware\AuthMiddleware;
use Deeep\ServiceClient\Middleware\CircuitBreakerMiddleware;
use Deeep\ServiceClient\Middleware\LoggingMiddleware;
use Deeep\ServiceClient\Middleware\MultiHostMiddleware;
use Deeep\ServiceClient\Middleware\RetryMiddleware;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('deeep_service_client');

        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->arrayNode('defaults')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->append($this->getTimeoutNode())
                        ->append($this->getRetryNode())
                        ->append($this->getLoggingNode())
                        ->append($this->getCircuitBreakerNode())
                    ->end()
                ->end()
                ->arrayNode('middleware_priorities')
                    ->addDefaultsIfNotSet()
                    ->info('Configure middleware execution priorities (higher = earlier)')
                    ->children()
                        ->integerNode('auth')
                            ->defaultValue(AuthMiddleware::DEFAULT_PRIORITY)
                            ->info('Auth middleware priority')
                        ->end()
                        ->integerNode('retry')
                            ->defaultValue(RetryMiddleware::DEFAULT_PRIORITY)
                            ->info('Retry middleware priority')
                        ->end()
                        ->integerNode('logging')
                            ->defaultValue(LoggingMiddleware::DEFAULT_PRIORITY)
                            ->info('Logging middleware priority')
                        ->end()
                        ->integerNode('circuit_breaker')
                            ->defaultValue(CircuitBreakerMiddleware::DEFAULT_PRIORITY)
                            ->info('Circuit breaker middleware priority')
                        ->end()
                        ->integerNode('multi_host')
                            ->defaultValue(MultiHostMiddleware::DEFAULT_PRIORITY)
                            ->info('Multi-host middleware priority')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('services')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->validate()
                            ->ifTrue(static function (array $v): bool {
                                $host = $v['host'] ?? null;
                                $hasHost = is_string($host) && $host !== '';
                                $hosts = $v['hosts'] ?? [];
                                $hostsList = is_array($hosts) ? ($hosts['list'] ?? []) : [];
                                $hasHostsList = is_array($hostsList) && $hostsList !== [];
                                return $hasHost && $hasHostsList;
                            })
                            ->thenInvalid('Cannot specify both "host" and "hosts.list" for a service. Use either single host or multi-host configuration.')
                        ->end()
                        ->children()
                            ->scalarNode('host')->defaultNull()->end()
                            ->scalarNode('proxy')->defaultNull()->end()
                            ->arrayNode('hosts')
                                ->info('Multi-host configuration for failover/load balancing')
                                ->children()
                                    ->enumNode('strategy')
                                        ->values(['failover', 'round_robin', 'random', 'weighted', 'parallel'])
                                        ->defaultValue('failover')
                                        ->info('Host selection strategy')
                                    ->end()
                                    ->enumNode('mode')
                                        ->values(['first', 'all'])
                                        ->defaultValue('first')
                                        ->info('Response mode for parallel strategy')
                                    ->end()
                                    ->floatNode('timeout')
                                        ->defaultNull()
                                        ->min(0.1)
                                        ->info('Timeout for parallel strategy')
                                    ->end()
                                    ->arrayNode('health_check')
                                        ->info('Health check configuration')
                                        ->children()
                                            ->booleanNode('enabled')->defaultFalse()->end()
                                            ->integerNode('interval')->defaultValue(30)->min(1)->end()
                                            ->scalarNode('path')->defaultValue('/health')->end()
                                            ->integerNode('timeout')->defaultValue(5)->min(1)->end()
                                        ->end()
                                    ->end()
                                    ->arrayNode('list')
                                        ->info('List of hosts')
                                        ->arrayPrototype()
                                            ->children()
                                                ->scalarNode('url')->isRequired()->end()
                                                ->scalarNode('proxy')->defaultNull()->end()
                                                ->integerNode('weight')->defaultValue(1)->min(1)->end()
                                            ->end()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                            ->arrayNode('auth')
                                ->children()
                                    ->scalarNode('type')->isRequired()->end()
                                    ->arrayNode('credentials')
                                        ->useAttributeAsKey('key')
                                        ->scalarPrototype()->end()
                                    ->end()
                                ->end()
                            ->end()
                            ->arrayNode('timeout')
                                ->children()
                                    ->floatNode('connect')->min(0.1)->end()
                                    ->floatNode('request')->min(0.1)->end()
                                ->end()
                            ->end()
                            ->arrayNode('retry')
                                ->children()
                                    ->booleanNode('enabled')->end()
                                    ->integerNode('max_attempts')->min(1)->end()
                                    ->integerNode('delay')->min(0)->end()
                                    ->floatNode('multiplier')->min(1.0)->end()
                                    ->integerNode('max_delay')->min(0)->end()
                                    ->floatNode('jitter')->min(0.0)->max(1.0)->end()
                                    ->arrayNode('retry_on')
                                        ->integerPrototype()->end()
                                    ->end()
                                    ->arrayNode('retry_on_methods')
                                        ->scalarPrototype()->end()
                                    ->end()
                                    ->booleanNode('respect_retry_after')->end()
                                ->end()
                            ->end()
                            ->arrayNode('logging')
                                ->children()
                                    ->booleanNode('enabled')->end()
                                    ->scalarNode('level')->end()
                                    ->booleanNode('log_body')->end()
                                    ->integerNode('max_body_length')->min(0)->end()
                                ->end()
                            ->end()
                            ->arrayNode('circuit_breaker')
                                ->children()
                                    ->booleanNode('enabled')->end()
                                    ->integerNode('failure_threshold')->min(1)->end()
                                    ->integerNode('open_timeout')->min(1)->end()
                                    ->integerNode('half_open_requests')->min(1)->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }

    private function getTimeoutNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('timeout');

        $node
            ->addDefaultsIfNotSet()
            ->info('Default timeout settings for all services')
            ->children()
                ->floatNode('connect')
                    ->defaultValue(TimeoutConfig::DEFAULT_CONNECT)
                    ->min(0.1)
                    ->info('Connection timeout in seconds')
                ->end()
                ->floatNode('request')
                    ->defaultValue(TimeoutConfig::DEFAULT_REQUEST)
                    ->min(0.1)
                    ->info('Request timeout in seconds')
                ->end()
            ->end();

        return $node;
    }

    private function getRetryNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('retry');

        $node
            ->addDefaultsIfNotSet()
            ->info('Default retry settings for all services')
            ->children()
                ->booleanNode('enabled')
                    ->defaultTrue()
                    ->info('Enable retry mechanism')
                ->end()
                ->integerNode('max_attempts')
                    ->defaultValue(RetryConfig::DEFAULT_MAX_ATTEMPTS)
                    ->min(1)
                    ->info('Maximum number of attempts (initial + retries)')
                ->end()
                ->integerNode('delay')
                    ->defaultValue(RetryConfig::DEFAULT_DELAY)
                    ->min(0)
                    ->info('Initial delay between retries in milliseconds')
                ->end()
                ->floatNode('multiplier')
                    ->defaultValue(RetryConfig::DEFAULT_MULTIPLIER)
                    ->min(1.0)
                    ->info('Exponential backoff multiplier')
                ->end()
                ->integerNode('max_delay')
                    ->defaultValue(RetryConfig::DEFAULT_MAX_DELAY)
                    ->min(0)
                    ->info('Maximum delay between retries in milliseconds')
                ->end()
                ->floatNode('jitter')
                    ->defaultValue(RetryConfig::DEFAULT_JITTER)
                    ->min(0.0)
                    ->max(1.0)
                    ->info('Random jitter factor (0.0 to 1.0)')
                ->end()
                ->arrayNode('retry_on')
                    ->defaultValue(RetryConfig::DEFAULT_RETRY_ON)
                    ->integerPrototype()->end()
                    ->info('HTTP status codes to retry on')
                ->end()
                ->arrayNode('retry_on_methods')
                    ->defaultValue(RetryConfig::DEFAULT_RETRY_METHODS)
                    ->scalarPrototype()->end()
                    ->info('HTTP methods to retry')
                ->end()
                ->booleanNode('respect_retry_after')
                    ->defaultTrue()
                    ->info('Respect Retry-After header from server')
                ->end()
            ->end();

        return $node;
    }

    private function getLoggingNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('logging');

        $node
            ->addDefaultsIfNotSet()
            ->info('Default logging settings for all services')
            ->children()
                ->booleanNode('enabled')
                    ->defaultValue(LoggingConfig::DEFAULT_ENABLED)
                    ->info('Enable request/response logging')
                ->end()
                ->scalarNode('level')
                    ->defaultValue(LoggingConfig::DEFAULT_LEVEL)
                    ->info('Log level (debug, info, warning, error)')
                ->end()
                ->booleanNode('log_body')
                    ->defaultValue(LoggingConfig::DEFAULT_LOG_BODY)
                    ->info('Include request/response body in logs')
                ->end()
                ->integerNode('max_body_length')
                    ->defaultValue(LoggingConfig::DEFAULT_MAX_BODY_LENGTH)
                    ->min(0)
                    ->info('Maximum body length to log (0 for unlimited)')
                ->end()
            ->end();

        return $node;
    }

    private function getCircuitBreakerNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('circuit_breaker');

        $node
            ->addDefaultsIfNotSet()
            ->info('Default circuit breaker settings for all services')
            ->children()
                ->booleanNode('enabled')
                    ->defaultValue(CircuitBreakerConfig::DEFAULT_ENABLED)
                    ->info('Enable circuit breaker pattern')
                ->end()
                ->integerNode('failure_threshold')
                    ->defaultValue(CircuitBreakerConfig::DEFAULT_FAILURE_THRESHOLD)
                    ->min(1)
                    ->info('Number of failures before opening the circuit')
                ->end()
                ->integerNode('open_timeout')
                    ->defaultValue(CircuitBreakerConfig::DEFAULT_OPEN_TIMEOUT)
                    ->min(1)
                    ->info('Seconds to wait before attempting to close the circuit')
                ->end()
                ->integerNode('half_open_requests')
                    ->defaultValue(CircuitBreakerConfig::DEFAULT_HALF_OPEN_REQUESTS)
                    ->min(1)
                    ->info('Number of test requests in half-open state')
                ->end()
            ->end();

        return $node;
    }
}
