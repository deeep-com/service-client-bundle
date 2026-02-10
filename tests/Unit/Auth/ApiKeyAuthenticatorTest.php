<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Auth;

use Deeep\ServiceClient\Auth\ApiKeyAuthenticator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiKeyAuthenticator::class)]
final class ApiKeyAuthenticatorTest extends TestCase
{
    private ApiKeyAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->authenticator = new ApiKeyAuthenticator();
    }

    public function testGetType(): void
    {
        self::assertSame('api_key', $this->authenticator->getType());
    }

    public function testAuthenticateWithToken(): void
    {
        $result = $this->authenticator->authenticate(['token' => 'my-api-key']);

        self::assertSame(['Api-Key' => 'my-api-key'], $result);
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
            'token' => 'my-api-key',
            'header' => 'X-API-Token',
        ]);

        self::assertSame(['X-API-Token' => 'my-api-key'], $result);
    }
}
