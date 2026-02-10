<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Host;

use Deeep\ServiceClient\Contract\HostStrategyInterface;
use Deeep\ServiceClient\Exception\ConfigurationException;
use Deeep\ServiceClient\Host\HostStrategyRegistry;
use Deeep\ServiceClient\Host\Strategy\FailoverStrategy;
use Deeep\ServiceClient\Host\Strategy\ParallelStrategy;
use Deeep\ServiceClient\Host\Strategy\RoundRobinStrategy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostStrategyRegistry::class)]
final class HostStrategyRegistryTest extends TestCase
{
    public function testConstructorRegistersStrategies(): void
    {
        $strategies = [
            new FailoverStrategy(),
            new RoundRobinStrategy(),
            new ParallelStrategy(),
        ];

        $registry = new HostStrategyRegistry($strategies);

        self::assertTrue($registry->has('failover'));
        self::assertTrue($registry->has('round_robin'));
        self::assertTrue($registry->has('parallel'));
    }

    public function testRegisterAddsStrategy(): void
    {
        $registry = new HostStrategyRegistry();

        $strategy = $this->createStub(HostStrategyInterface::class);
        $strategy->method('getName')->willReturn('custom');

        $registry->register($strategy);

        self::assertTrue($registry->has('custom'));
    }

    public function testGetReturnsStrategy(): void
    {
        $strategy = new FailoverStrategy();
        $registry = new HostStrategyRegistry([$strategy]);

        $result = $registry->get('failover');

        self::assertSame($strategy, $result);
    }

    public function testGetThrowsForUnknownStrategy(): void
    {
        $registry = new HostStrategyRegistry();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Unknown host strategy "unknown"');

        $registry->get('unknown');
    }

    public function testHasReturnsTrueForRegisteredStrategy(): void
    {
        $registry = new HostStrategyRegistry([new FailoverStrategy()]);

        self::assertTrue($registry->has('failover'));
    }

    public function testHasReturnsFalseForUnregisteredStrategy(): void
    {
        $registry = new HostStrategyRegistry();

        self::assertFalse($registry->has('unknown'));
    }

    public function testGetAvailableStrategiesReturnsAllNames(): void
    {
        $strategies = [
            new FailoverStrategy(),
            new RoundRobinStrategy(),
            new ParallelStrategy(),
        ];

        $registry = new HostStrategyRegistry($strategies);

        $available = $registry->getAvailableStrategies();

        self::assertContains('failover', $available);
        self::assertContains('round_robin', $available);
        self::assertContains('parallel', $available);
        self::assertCount(3, $available);
    }

    public function testGetAvailableStrategiesReturnsEmptyForEmptyRegistry(): void
    {
        $registry = new HostStrategyRegistry();

        $available = $registry->getAvailableStrategies();

        self::assertSame([], $available);
    }

    public function testRegisterOverwritesExistingStrategy(): void
    {
        $original = $this->createStub(HostStrategyInterface::class);
        $original->method('getName')->willReturn('custom');

        $replacement = $this->createStub(HostStrategyInterface::class);
        $replacement->method('getName')->willReturn('custom');

        $registry = new HostStrategyRegistry([$original]);
        $registry->register($replacement);

        self::assertSame($replacement, $registry->get('custom'));
    }
}
