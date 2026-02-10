<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Host;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Host\HostResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(HostResult::class)]
final class HostResultTest extends TestCase
{
    public function testGetResponseReturnsResponse(): void
    {
        $response = Response::fromRawResponse(200, [], '{}');
        $host = new HostConfig(url: 'https://api.example.com');

        $result = new HostResult($response, $host);

        self::assertSame($response, $result->getResponse());
    }

    public function testGetHostReturnsHost(): void
    {
        $response = Response::fromRawResponse(200, [], '{}');
        $host = new HostConfig(url: 'https://api.example.com');

        $result = new HostResult($response, $host);

        self::assertSame($host, $result->getHost());
    }

    public function testGetAttemptsReturnsEmptyArrayByDefault(): void
    {
        $response = Response::fromRawResponse(200, [], '{}');
        $host = new HostConfig(url: 'https://api.example.com');

        $result = new HostResult($response, $host);

        self::assertSame([], $result->getAttempts());
    }

    public function testGetAttemptsReturnsAttempts(): void
    {
        $response = Response::fromRawResponse(200, [], '{}');
        $host = new HostConfig(url: 'https://api.example.com');
        $failedHost = new HostConfig(url: 'https://failed.example.com');
        $failedResponse = Response::fromRawResponse(500, [], '{"error": "Error"}');

        $attempts = [
            ['host' => $failedHost, 'response' => $failedResponse],
        ];

        $result = new HostResult($response, $host, $attempts);

        self::assertCount(1, $result->getAttempts());
        self::assertSame($failedHost, $result->getAttempts()[0]['host']);
        self::assertSame($failedResponse, $result->getAttempts()[0]['response']);
    }

    public function testGetAttemptsWithException(): void
    {
        $response = Response::fromRawResponse(200, [], '{}');
        $host = new HostConfig(url: 'https://api.example.com');
        $failedHost = new HostConfig(url: 'https://failed.example.com');
        $exception = new RuntimeException('Connection failed');

        $attempts = [
            ['host' => $failedHost, 'error' => $exception],
        ];

        $result = new HostResult($response, $host, $attempts);

        self::assertArrayHasKey('error', $result->getAttempts()[0]);
        self::assertSame($exception, $result->getAttempts()[0]['error']);
    }
}
