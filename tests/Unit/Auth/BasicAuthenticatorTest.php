<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Auth;

use Deeep\ServiceClient\Auth\BasicAuthenticator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BasicAuthenticator::class)]
final class BasicAuthenticatorTest extends TestCase
{
    private BasicAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->authenticator = new BasicAuthenticator();
    }

    public function testGetType(): void
    {
        self::assertSame('basic', $this->authenticator->getType());
    }

    public function testAuthenticateWithCredentials(): void
    {
        $result = $this->authenticator->authenticate([
            'username' => 'user',
            'password' => 'pass',
        ]);

        $expected = 'Basic ' . base64_encode('user:pass');
        self::assertSame(['Authorization' => $expected], $result);
    }

    public function testAuthenticateWithEmptyCredentials(): void
    {
        $result = $this->authenticator->authenticate([
            'username' => '',
            'password' => '',
        ]);

        self::assertSame([], $result);
    }

    public function testAuthenticateWithOnlyUsername(): void
    {
        $result = $this->authenticator->authenticate([
            'username' => 'user',
            'password' => '',
        ]);

        $expected = 'Basic ' . base64_encode('user:');
        self::assertSame(['Authorization' => $expected], $result);
    }

    public function testAuthenticateWithOnlyPassword(): void
    {
        $result = $this->authenticator->authenticate([
            'username' => '',
            'password' => 'pass',
        ]);

        $expected = 'Basic ' . base64_encode(':pass');
        self::assertSame(['Authorization' => $expected], $result);
    }

    public function testAuthenticateWithCustomHeader(): void
    {
        $result = $this->authenticator->authenticate([
            'username' => 'user',
            'password' => 'pass',
            'header' => 'X-Authorization',
        ]);

        $expected = 'Basic ' . base64_encode('user:pass');
        self::assertSame(['X-Authorization' => $expected], $result);
    }

    public function testAuthenticateWithCustomPrefix(): void
    {
        $result = $this->authenticator->authenticate([
            'username' => 'user',
            'password' => 'pass',
            'prefix' => 'Auth',
        ]);

        $expected = 'Auth ' . base64_encode('user:pass');
        self::assertSame(['Authorization' => $expected], $result);
    }
}
