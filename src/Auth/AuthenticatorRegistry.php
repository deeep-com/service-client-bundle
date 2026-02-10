<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Auth;

use Deeep\ServiceClient\Contract\AuthenticatorInterface;
use Deeep\ServiceClient\Exception\ConfigurationException;

final class AuthenticatorRegistry
{
    /** @var array<string, AuthenticatorInterface> */
    private array $authenticators = [];

    /**
     * @param iterable<AuthenticatorInterface> $authenticators
     */
    public function __construct(iterable $authenticators = [])
    {
        foreach ($authenticators as $authenticator) {
            $this->register($authenticator);
        }
    }

    public function register(AuthenticatorInterface $authenticator): void
    {
        $this->authenticators[$authenticator->getType()] = $authenticator;
    }

    public function get(string $type): AuthenticatorInterface
    {
        if (!isset($this->authenticators[$type])) {
            throw ConfigurationException::invalidAuthType($type);
        }

        return $this->authenticators[$type];
    }

    public function has(string $type): bool
    {
        return isset($this->authenticators[$type]);
    }
}
