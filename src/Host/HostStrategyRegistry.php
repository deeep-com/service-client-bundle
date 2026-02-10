<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Host;

use Deeep\ServiceClient\Contract\HostStrategyInterface;
use Deeep\ServiceClient\Exception\ConfigurationException;

final class HostStrategyRegistry
{
    /** @var array<string, HostStrategyInterface> */
    private array $strategies = [];

    /**
     * @param iterable<HostStrategyInterface> $strategies
     */
    public function __construct(iterable $strategies = [])
    {
        foreach ($strategies as $strategy) {
            $this->register($strategy);
        }
    }

    public function register(HostStrategyInterface $strategy): void
    {
        $this->strategies[$strategy->getName()] = $strategy;
    }

    public function get(string $name): HostStrategyInterface
    {
        if (!isset($this->strategies[$name])) {
            throw ConfigurationException::invalidHostStrategy($name);
        }

        return $this->strategies[$name];
    }

    public function has(string $name): bool
    {
        return isset($this->strategies[$name]);
    }

    /**
     * @return array<string>
     */
    public function getAvailableStrategies(): array
    {
        return array_keys($this->strategies);
    }
}
