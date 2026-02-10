<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Auth;

use Deeep\ServiceClient\Contract\AuthenticatorInterface;

final class BasicAuthenticator implements AuthenticatorInterface
{
    private const string DEFAULT_HEADER = 'Authorization';
    private const string DEFAULT_PREFIX = 'Basic';

    public function getType(): string
    {
        return 'basic';
    }

    /**
     * @param array<string, string> $credentials
     * @return array<string, string>
     */
    public function authenticate(array $credentials): array
    {
        $username = $credentials['username'] ?? '';
        $password = $credentials['password'] ?? '';

        if ($username === '' && $password === '') {
            return [];
        }

        $header = $credentials['header'] ?? self::DEFAULT_HEADER;
        $prefix = $credentials['prefix'] ?? self::DEFAULT_PREFIX;
        $encoded = base64_encode("{$username}:{$password}");

        return [$header => "{$prefix} {$encoded}"];
    }
}
