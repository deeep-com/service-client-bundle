<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Integration;

use Deeep\ServiceClient\Auth\AuthenticatorRegistry;
use Deeep\ServiceClient\Client\HttpClient;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Contract\HttpClientInterface;
use Deeep\ServiceClient\Host\HostStrategyRegistry;
use Deeep\ServiceClient\Middleware\AuthMiddleware;
use Deeep\ServiceClient\Middleware\CircuitBreakerMiddleware;
use Deeep\ServiceClient\Middleware\LoggingMiddleware;
use Deeep\ServiceClient\Middleware\MiddlewareStack;
use Deeep\ServiceClient\Middleware\MultiHostMiddleware;
use Deeep\ServiceClient\Middleware\RetryMiddleware;
use Deeep\ServiceClient\ServiceClientBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

#[CoversClass(ServiceClientBundle::class)]
final class ServiceClientBundleTest extends TestCase
{
    private ServiceClientBundle $bundle;

    protected function setUp(): void
    {
        $this->bundle = new ServiceClientBundle();
    }

    public function testEmptyConfiguration(): void
    {
        $config = $this->processConfiguration([]);

        self::assertArrayHasKey('defaults', $config);
        self::assertArrayHasKey('services', $config);
        self::assertEmpty($config['services']);
    }

    public function testDefaultTimeoutValues(): void
    {
        $config = $this->processConfiguration([]);

        self::assertSame(5.0, $config['defaults']['timeout']['connect']);
        self::assertSame(30.0, $config['defaults']['timeout']['request']);
    }

    public function testDefaultRetryValues(): void
    {
        $config = $this->processConfiguration([]);

        self::assertTrue($config['defaults']['retry']['enabled']);
        self::assertSame(3, $config['defaults']['retry']['max_attempts']);
        self::assertSame(1000, $config['defaults']['retry']['delay']);
        self::assertSame(2.0, $config['defaults']['retry']['multiplier']);
        self::assertSame(30000, $config['defaults']['retry']['max_delay']);
        self::assertSame(0.1, $config['defaults']['retry']['jitter']);
        self::assertSame([429, 502, 503, 504], $config['defaults']['retry']['retry_on']);
        self::assertTrue($config['defaults']['retry']['respect_retry_after']);
    }

    public function testDefaultCircuitBreakerValues(): void
    {
        $config = $this->processConfiguration([]);

        self::assertFalse($config['defaults']['circuit_breaker']['enabled']);
        self::assertSame(5, $config['defaults']['circuit_breaker']['failure_threshold']);
        self::assertSame(30, $config['defaults']['circuit_breaker']['open_timeout']);
        self::assertSame(1, $config['defaults']['circuit_breaker']['half_open_requests']);
    }

    public function testServiceConfiguration(): void
    {
        $config = $this->processConfiguration([
            'services' => [
                'my_api' => [
                    'host' => 'https://api.example.com',
                    'auth' => [
                        'type' => 'bearer',
                        'credentials' => [
                            'token' => 'my-token',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertArrayHasKey('my_api', $config['services']);
        self::assertSame('https://api.example.com', $config['services']['my_api']['host']);
        self::assertSame('bearer', $config['services']['my_api']['auth']['type']);
        self::assertSame('my-token', $config['services']['my_api']['auth']['credentials']['token']);
    }

    public function testMultiHostConfiguration(): void
    {
        $config = $this->processConfiguration([
            'services' => [
                'my_api' => [
                    'hosts' => [
                        'strategy' => 'round_robin',
                        'list' => [
                            ['url' => 'https://api1.example.com', 'weight' => 1],
                            ['url' => 'https://api2.example.com', 'weight' => 2],
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame('round_robin', $config['services']['my_api']['hosts']['strategy']);
        self::assertCount(2, $config['services']['my_api']['hosts']['list']);
        self::assertSame('https://api1.example.com', $config['services']['my_api']['hosts']['list'][0]['url']);
        self::assertSame(2, $config['services']['my_api']['hosts']['list'][1]['weight']);
    }

    #[DataProvider('invalidConfigurationProvider')]
    public function testInvalidConfiguration(array $config, string $expectedMessage): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches($expectedMessage);

        $this->processConfiguration($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurationProvider(): iterable
    {
        yield 'invalid retry max_attempts' => [
            ['defaults' => ['retry' => ['max_attempts' => 0]]],
            '/too small.*greater than or equal to 1/i',
        ];

        yield 'invalid retry multiplier' => [
            ['defaults' => ['retry' => ['multiplier' => 0.5]]],
            '/too small.*greater than or equal to 1/i',
        ];

        yield 'invalid retry jitter too high' => [
            ['defaults' => ['retry' => ['jitter' => 1.5]]],
            '/too big.*less than or equal to 1/i',
        ];

        yield 'invalid retry jitter negative' => [
            ['defaults' => ['retry' => ['jitter' => -0.1]]],
            '/too small.*greater than or equal to 0/i',
        ];

        yield 'invalid circuit_breaker failure_threshold' => [
            ['defaults' => ['circuit_breaker' => ['failure_threshold' => 0]]],
            '/too small.*greater than or equal to 1/i',
        ];

        yield 'invalid timeout connect' => [
            ['defaults' => ['timeout' => ['connect' => 0.05]]],
            '/too small.*greater than or equal to 0\.1/i',
        ];

        yield 'invalid hosts strategy' => [
            ['services' => ['api' => ['hosts' => ['strategy' => 'invalid']]]],
            '/Permissible values/i',
        ];
    }

    public function testHostsStrategyEnum(): void
    {
        $validStrategies = ['failover', 'round_robin', 'random', 'weighted', 'parallel'];

        foreach ($validStrategies as $strategy) {
            $config = $this->processConfiguration([
                'services' => [
                    'api' => [
                        'hosts' => [
                            'strategy' => $strategy,
                            'list' => [
                                ['url' => 'https://api.example.com'],
                            ],
                        ],
                    ],
                ],
            ]);

            self::assertSame($strategy, $config['services']['api']['hosts']['strategy']);
        }
    }

    public function testLoadExtensionRegistersClientConfig(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(ClientConfig::class));
    }

    public function testLoadExtensionRegistersConfigResolver(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(ConfigResolver::class));
    }

    public function testLoadExtensionRegistersHttpClient(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(HttpClient::class));
        self::assertTrue($container->hasAlias(HttpClientInterface::class));
    }

    public function testLoadExtensionRegistersMiddlewareStack(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(MiddlewareStack::class));
    }

    public function testLoadExtensionRegistersMiddlewares(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(AuthMiddleware::class));
        self::assertTrue($container->hasDefinition(RetryMiddleware::class));
        self::assertTrue($container->hasDefinition(LoggingMiddleware::class));
        self::assertTrue($container->hasDefinition(CircuitBreakerMiddleware::class));
        self::assertTrue($container->hasDefinition(MultiHostMiddleware::class));
    }

    public function testLoadExtensionRegistersAuthenticatorRegistry(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(AuthenticatorRegistry::class));
    }

    public function testLoadExtensionRegistersHostStrategyRegistry(): void
    {
        $container = $this->createContainer([]);

        self::assertTrue($container->hasDefinition(HostStrategyRegistry::class));
    }

    public function testLoadExtensionSetsConfigParameter(): void
    {
        $config = [
            'defaults' => [
                'timeout' => [
                    'connect' => 10.0,
                    'request' => 60.0,
                ],
            ],
            'services' => [
                'my_api' => [
                    'host' => 'https://api.example.com',
                ],
            ],
        ];

        $container = $this->createContainer($config);

        self::assertTrue($container->hasParameter('deeep_service_client.config'));
        $parameter = $container->getParameter('deeep_service_client.config');
        self::assertIsArray($parameter);
        self::assertSame(10.0, $parameter['defaults']['timeout']['connect']);
        self::assertSame('https://api.example.com', $parameter['services']['my_api']['host']);
    }

    public function testRegistriesHaveTaggedIteratorBindings(): void
    {
        $container = $this->createContainer([]);

        $authenticatorRegistry = $container->getDefinition(AuthenticatorRegistry::class);
        $bindings = $authenticatorRegistry->getBindings();
        self::assertArrayHasKey('$authenticators', $bindings);

        $hostStrategyRegistry = $container->getDefinition(HostStrategyRegistry::class);
        $bindings = $hostStrategyRegistry->getBindings();
        self::assertArrayHasKey('$strategies', $bindings);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function processConfiguration(array $config): array
    {
        $treeBuilder = $this->bundle->getContainerExtension()->getConfiguration([], new ContainerBuilder());
        $processor = new Processor();

        return $processor->processConfiguration($treeBuilder, [$config]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createContainer(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.debug' => true,
            'kernel.project_dir' => __DIR__ . '/../..',
            'kernel.build_dir' => sys_get_temp_dir(),
        ]));

        $extension = $this->bundle->getContainerExtension();
        $container->registerExtension($extension);

        $extension->load([$config], $container);

        return $container;
    }
}
