<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Config;

use Deeep\ServiceClient\Config\HostConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostConfig::class)]
final class HostConfigTest extends TestCase
{
    public function testFromArrayCreatesConfigWithUrl(): void
    {
        $config = HostConfig::fromArray([
            'url' => 'https://api.example.com',
        ]);

        self::assertSame('https://api.example.com', $config->url);
        self::assertNull($config->proxy);
        self::assertSame(1, $config->weight);
    }

    public function testFromArrayCreatesConfigWithProxy(): void
    {
        $config = HostConfig::fromArray([
            'url' => 'https://api.example.com',
            'proxy' => 'http://proxy.example.com:8080',
        ]);

        self::assertSame('http://proxy.example.com:8080', $config->proxy);
    }

    public function testFromArrayCreatesConfigWithWeight(): void
    {
        $config = HostConfig::fromArray([
            'url' => 'https://api.example.com',
            'weight' => 5,
        ]);

        self::assertSame(5, $config->weight);
    }

    public function testGetBaseUrlReturnsUrlWithoutTrailingSlash(): void
    {
        $config = HostConfig::fromArray([
            'url' => 'https://api.example.com/',
        ]);

        self::assertSame('https://api.example.com', $config->getBaseUrl());
    }

    public function testGetBaseUrlReturnsUrlUnchangedWithoutTrailingSlash(): void
    {
        $config = HostConfig::fromArray([
            'url' => 'https://api.example.com',
        ]);

        self::assertSame('https://api.example.com', $config->getBaseUrl());
    }

    public function testConstructorWithDefaults(): void
    {
        $config = new HostConfig(url: 'https://api.example.com');

        self::assertSame('https://api.example.com', $config->url);
        self::assertNull($config->proxy);
        self::assertSame(1, $config->weight);
    }

    public function testConstructorWithAllParameters(): void
    {
        $config = new HostConfig(
            url: 'https://api.example.com',
            proxy: 'http://proxy.example.com',
            weight: 10,
        );

        self::assertSame('https://api.example.com', $config->url);
        self::assertSame('http://proxy.example.com', $config->proxy);
        self::assertSame(10, $config->weight);
    }
}
