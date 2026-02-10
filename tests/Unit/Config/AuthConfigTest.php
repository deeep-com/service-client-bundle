<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\AuthConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(AuthConfig::class)]
final class AuthConfigTest extends TestCase
{
    public function testFromArrayCreatesConfigWithDefaults(): void
    {
        $config = AuthConfig::fromArray([]);

        self::assertSame('bearer', $config->type);
        self::assertSame([], $config->credentials);
    }

    public function testFromArrayCreatesConfigWithType(): void
    {
        $config = AuthConfig::fromArray([
            'type' => 'api_key',
        ]);

        self::assertSame('api_key', $config->type);
    }

    public function testFromArrayCreatesConfigWithCredentials(): void
    {
        $config = AuthConfig::fromArray([
            'type' => 'bearer',
            'credentials' => [
                'token' => 'secret-token',
            ],
        ]);

        self::assertSame(['token' => 'secret-token'], $config->credentials);
    }

    public function testFromArrayNormalizesCredentialKeys(): void
    {
        $config = AuthConfig::fromArray([
            'credentials' => [
                123 => 'value',
            ],
        ]);

        self::assertArrayHasKey('123', $config->credentials);
        self::assertSame('value', $config->credentials['123']);
    }

    public function testFromArrayConvertsCredentialValuesToStrings(): void
    {
        $config = AuthConfig::fromArray([
            'credentials' => [
                'number' => 123,
                'float' => 45.67,
                'bool' => true,
            ],
        ]);

        self::assertSame('123', $config->credentials['number']);
        self::assertSame('45.67', $config->credentials['float']);
        self::assertSame('1', $config->credentials['bool']);
    }

    public function testFromArrayIgnoresNonScalarCredentialValues(): void
    {
        $config = AuthConfig::fromArray([
            'credentials' => [
                'valid' => 'value',
                'invalid_array' => ['nested'],
                'invalid_object' => new stdClass(),
            ],
        ]);

        self::assertSame(['valid' => 'value'], $config->credentials);
    }

    public function testFromArrayHandlesNonArrayCredentials(): void
    {
        $config = AuthConfig::fromArray([
            'credentials' => 'invalid',
        ]);

        self::assertSame([], $config->credentials);
    }

    public function testFromArrayHandlesNonScalarType(): void
    {
        $config = AuthConfig::fromArray([
            'type' => ['invalid'],
        ]);

        self::assertSame('bearer', $config->type);
    }

    public function testConstructorWithParameters(): void
    {
        $config = new AuthConfig(
            type: 'basic',
            credentials: ['username' => 'user', 'password' => 'pass'],
        );

        self::assertSame('basic', $config->type);
        self::assertSame(['username' => 'user', 'password' => 'pass'], $config->credentials);
    }
}
