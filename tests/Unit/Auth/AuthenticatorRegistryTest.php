<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Auth;

use Deeep\ServiceClient\Auth\ApiKeyAuthenticator;
use Deeep\ServiceClient\Auth\AuthenticatorRegistry;
use Deeep\ServiceClient\Auth\BasicAuthenticator;
use Deeep\ServiceClient\Auth\BearerAuthenticator;
use Deeep\ServiceClient\Contract\AuthenticatorInterface;
use Deeep\ServiceClient\Exception\ConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthenticatorRegistry::class)]
final class AuthenticatorRegistryTest extends TestCase
{
    public function testConstructorRegistersAuthenticators(): void
    {
        $authenticators = [
            new BearerAuthenticator(),
            new BasicAuthenticator(),
            new ApiKeyAuthenticator(),
        ];

        $registry = new AuthenticatorRegistry($authenticators);

        self::assertTrue($registry->has('bearer'));
        self::assertTrue($registry->has('basic'));
        self::assertTrue($registry->has('api_key'));
    }

    public function testRegisterAddsAuthenticator(): void
    {
        $registry = new AuthenticatorRegistry();

        $authenticator = $this->createStub(AuthenticatorInterface::class);
        $authenticator->method('getType')->willReturn('custom');

        $registry->register($authenticator);

        self::assertTrue($registry->has('custom'));
    }

    public function testGetReturnsAuthenticator(): void
    {
        $authenticator = new BearerAuthenticator();
        $registry = new AuthenticatorRegistry([$authenticator]);

        $result = $registry->get('bearer');

        self::assertSame($authenticator, $result);
    }

    public function testGetThrowsForUnknownType(): void
    {
        $registry = new AuthenticatorRegistry();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Unknown authenticator type "unknown"');

        $registry->get('unknown');
    }

    public function testHasReturnsTrueForRegisteredType(): void
    {
        $registry = new AuthenticatorRegistry([new BearerAuthenticator()]);

        self::assertTrue($registry->has('bearer'));
    }

    public function testHasReturnsFalseForUnregisteredType(): void
    {
        $registry = new AuthenticatorRegistry();

        self::assertFalse($registry->has('unknown'));
    }

    public function testRegisterOverwritesExistingAuthenticator(): void
    {
        $original = $this->createStub(AuthenticatorInterface::class);
        $original->method('getType')->willReturn('custom');

        $replacement = $this->createStub(AuthenticatorInterface::class);
        $replacement->method('getType')->willReturn('custom');

        $registry = new AuthenticatorRegistry([$original]);
        $registry->register($replacement);

        self::assertSame($replacement, $registry->get('custom'));
    }
}
