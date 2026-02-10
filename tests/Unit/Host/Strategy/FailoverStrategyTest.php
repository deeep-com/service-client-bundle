<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Host\Strategy;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\AllHostsFailedException;
use Deeep\ServiceClient\Host\Strategy\FailoverStrategy;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(FailoverStrategy::class)]
final class FailoverStrategyTest extends TestCase
{
    private FailoverStrategy $strategy;

    protected function setUp(): void
    {
        $this->strategy = new FailoverStrategy();
    }

    public function testGetName(): void
    {
        self::assertSame('failover', $this->strategy->getName());
    }

    public function testExecuteWithSuccessfulFirstHost(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://primary.example.com'),
            new HostConfig('https://backup.example.com'),
        ];
        $response = $this->createSuccessResponse();

        $sender = static fn () => $response;

        $result = $this->strategy->execute($request, $hosts, $sender);

        self::assertSame($response, $result->getResponse());
        self::assertSame($hosts[0], $result->getHost());
        self::assertEmpty($result->getAttempts());
    }

    public function testExecuteFailsOverToSecondHost(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://primary.example.com'),
            new HostConfig('https://backup.example.com'),
        ];
        $errorResponse = $this->createErrorResponse(500);
        $successResponse = $this->createSuccessResponse();

        $callCount = 0;
        $sender = static function () use (&$callCount, $errorResponse, $successResponse) {
            $callCount++;
            return $callCount === 1 ? $errorResponse : $successResponse;
        };

        $result = $this->strategy->execute($request, $hosts, $sender);

        self::assertSame($successResponse, $result->getResponse());
        self::assertSame($hosts[1], $result->getHost());
        self::assertCount(1, $result->getAttempts());
    }

    public function testExecuteFailsOverOnException(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://primary.example.com'),
            new HostConfig('https://backup.example.com'),
        ];
        $successResponse = $this->createSuccessResponse();

        $callCount = 0;
        $sender = static function () use (&$callCount, $successResponse) {
            $callCount++;
            if ($callCount === 1) {
                throw new RuntimeException('Connection failed');
            }
            return $successResponse;
        };

        $result = $this->strategy->execute($request, $hosts, $sender);

        self::assertSame($successResponse, $result->getResponse());
        self::assertSame($hosts[1], $result->getHost());
        self::assertCount(1, $result->getAttempts());
    }

    public function testExecuteReturnsClientErrorWithoutFailover(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://primary.example.com'),
            new HostConfig('https://backup.example.com'),
        ];
        $clientErrorResponse = $this->createErrorResponse(404);

        $sender = static fn () => $clientErrorResponse;

        $result = $this->strategy->execute($request, $hosts, $sender);

        self::assertSame($clientErrorResponse, $result->getResponse());
        self::assertSame($hosts[0], $result->getHost());
        self::assertEmpty($result->getAttempts());
    }

    public function testExecuteThrowsWhenAllHostsFail(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://primary.example.com'),
            new HostConfig('https://backup.example.com'),
        ];
        $errorResponse = $this->createErrorResponse(500);

        $sender = static fn () => $errorResponse;

        $this->expectException(AllHostsFailedException::class);

        $this->strategy->execute($request, $hosts, $sender);
    }

    private function createRequest(): Request
    {
        return new Request(
            service: 'test',
            method: HttpMethod::GET,
            uri: '/test',
        );
    }

    private function createSuccessResponse(): Response
    {
        /** @var array<string, mixed> $data */
        $data = ['status' => 'ok'];
        return new Response(
            statusCode: 200,
            headers: [],
            rawBody: '{"status":"ok"}',
            data: $data,
        );
    }

    private function createErrorResponse(int $statusCode): Response
    {
        /** @var array<string, mixed> $data */
        $data = ['error' => 'error'];
        return new Response(
            statusCode: $statusCode,
            headers: [],
            rawBody: '{"error":"error"}',
            data: $data,
        );
    }
}
