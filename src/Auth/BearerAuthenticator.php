<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Auth;

use Deeep\ServiceClient\Contract\AuthenticatorInterface;

final class BearerAuthenticator implements AuthenticatorInterface
{
    private const string DEFAULT_HEADER = 'Authorization';
    private const string DEFAULT_PREFIX = 'Bearer';

    public function getType(): string
    {
        return 'bearer';
    }

    /**
     * @param array<string, string> $credentials
     * @return array<string, string>
     */
    public function authenticate(array $credentials): array
    {
        $token = $credentials['token'] ?? '';

        if ($token === '') {
            return [];
        }

        $header = $credentials['header'] ?? self::DEFAULT_HEADER;
        $prefix = $credentials['prefix'] ?? self::DEFAULT_PREFIX;

        return [
            $header => "{$prefix} {$token}",
        ];
    }
}
