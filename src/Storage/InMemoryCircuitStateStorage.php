<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Storage;

use Deeep\ServiceClient\Contract\CircuitStateStorageInterface;
use Deeep\ServiceClient\Middleware\CircuitState;

final class InMemoryCircuitStateStorage implements CircuitStateStorageInterface
{
    /** @var array<string, CircuitState> */
    private array $states = [];

    public function get(string $service): ?CircuitState
    {
        return $this->states[$service] ?? null;
    }

    public function set(string $service, CircuitState $state): void
    {
        $this->states[$service] = $state;
    }

    public function delete(string $service): void
    {
        unset($this->states[$service]);
    }

    public function clear(): void
    {
        $this->states = [];
    }
}
