<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Auth;

use Deeep\ServiceClient\Contract\AuthenticatorInterface;

final class ApiKeyAuthenticator implements AuthenticatorInterface
{
    private const string DEFAULT_HEADER = 'Api-Key';

    public function getType(): string
    {
        return 'api_key';
    }

    /**
     * @param array<string, string> $credentials
     * @return array<string, string>
     */
    public function authenticate(array $credentials): array
    {
        $token = $credentials['token'] ?? null;

        if (empty($token)) {
            return [];
        }

        $header = $credentials['header'] ?? self::DEFAULT_HEADER;

        return [$header => $token];
    }
}
