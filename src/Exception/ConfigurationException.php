<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

class ConfigurationException extends HttpClientException
{
    public static function serviceNotFound(string $service): self
    {
        return new self(
            sprintf('Service "%s" not configured', $service),
            ['service' => $service],
        );
    }

    public static function noHostConfigured(string $service): self
    {
        return new self(
            sprintf('No host configured for service "%s"', $service),
            ['service' => $service],
        );
    }

    public static function invalidAuthType(string $type): self
    {
        return new self(
            sprintf('Unknown authenticator type "%s"', $type),
            ['type' => $type],
        );
    }

    public static function invalidHostStrategy(string $strategy): self
    {
        return new self(
            sprintf('Unknown host strategy "%s"', $strategy),
            ['strategy' => $strategy],
        );
    }
}
