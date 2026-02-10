<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

interface AuthenticatorInterface
{
    public function getType(): string;

    /**
     * @param array<string, mixed> $credentials
     * @return array<string, string>
     */
    public function authenticate(array $credentials): array;
}
