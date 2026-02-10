<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Auth;

use Deeep\ServiceClient\Auth\BearerAuthenticator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BearerAuthenticator::class)]
final class BearerAuthenticatorTest extends TestCase
{
    private BearerAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->authenticator = new BearerAuthenticator();
    }

    public function testGetType(): void
    {
        self::assertSame('bearer', $this->authenticator->getType());
    }

    public function testAuthenticateWithToken(): void
    {
        $result = $this->authenticator->authenticate(['token' => 'my-secret-token']);

        self::assertSame(['Authorization' => 'Bearer my-secret-token'], $result);
    }

    public function testAuthenticateWithEmptyToken(): void
    {
        $result = $this->authenticator->authenticate(['token' => '']);

        self::assertSame([], $result);
    }

    public function testAuthenticateWithoutToken(): void
    {
        $result = $this->authenticator->authenticate([]);

        self::assertSame([], $result);
    }

    public function testAuthenticateWithCustomHeader(): void
    {
        $result = $this->authenticator->authenticate([
            'token' => 'my-token',
            'header' => 'X-API-Key',
        ]);

        self::assertSame(['X-API-Key' => 'Bearer my-token'], $result);
    }

    public function testAuthenticateWithCustomPrefix(): void
    {
        $result = $this->authenticator->authenticate([
            'token' => 'my-token',
            'prefix' => 'Token',
        ]);

        self::assertSame(['Authorization' => 'Token my-token'], $result);
    }

    public function testAuthenticateWithCustomHeaderAndPrefix(): void
    {
        $result = $this->authenticator->authenticate([
            'token' => 'my-token',
            'header' => 'X-Auth',
            'prefix' => 'JWT',
        ]);

        self::assertSame(['X-Auth' => 'JWT my-token'], $result);
    }
}
