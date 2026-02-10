<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

use Deeep\ServiceClient\Middleware\CircuitState;

/**
 * Storage for circuit breaker states.
 *
 * Implement this interface to persist circuit states across multiple
 * PHP processes (e.g., using Redis, Memcached, or database).
 */
interface CircuitStateStorageInterface
{
    /**
     * Get circuit state for a service.
     *
     * @param string $service Service identifier
     * @return CircuitState|null State or null if not found
     */
    public function get(string $service): ?CircuitState;

    /**
     * Store circuit state for a service.
     *
     * @param string $service Service identifier
     * @param CircuitState $state State to store
     */
    public function set(string $service, CircuitState $state): void;

    /**
     * Remove circuit state for a service.
     *
     * @param string $service Service identifier
     */
    public function delete(string $service): void;

    /**
     * Remove all circuit states.
     */
    public function clear(): void;
}
