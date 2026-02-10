<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

class AuthenticationException extends HttpClientException
{
    public static function invalidCredentials(string $type): self
    {
        return new self(
            sprintf('Invalid credentials for authenticator "%s"', $type),
            ['type' => $type],
        );
    }

    public static function tokenExpired(string $service): self
    {
        return new self(
            sprintf('Token expired for service "%s"', $service),
            ['service' => $service],
        );
    }
}
