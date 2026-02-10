<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Host\Strategy;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\AllHostsFailedException;
use Deeep\ServiceClient\Host\Strategy\RoundRobinStrategy;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RoundRobinStrategy::class)]
final class RoundRobinStrategyTest extends TestCase
{
    private RoundRobinStrategy $strategy;

    protected function setUp(): void
    {
        $this->strategy = new RoundRobinStrategy();
    }

    public function testGetName(): void
    {
        self::assertSame('round_robin', $this->strategy->getName());
    }

    public function testExecuteRotatesHosts(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://host1.example.com'),
            new HostConfig('https://host2.example.com'),
            new HostConfig('https://host3.example.com'),
        ];
        $response = $this->createSuccessResponse();

        $usedHosts = [];
        $sender = static function ($req, $host) use ($response, &$usedHosts) {
            $usedHosts[] = $host;
            return $response;
        };

        $result1 = $this->strategy->execute($request, $hosts, $sender);
        $result2 = $this->strategy->execute($request, $hosts, $sender);
        $result3 = $this->strategy->execute($request, $hosts, $sender);
        $result4 = $this->strategy->execute($request, $hosts, $sender);

        self::assertSame($hosts[0], $result1->getHost());
        self::assertSame($hosts[1], $result2->getHost());
        self::assertSame($hosts[2], $result3->getHost());
        self::assertSame($hosts[0], $result4->getHost());
    }

    public function testExecuteFailsOverToNextHost(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://host1.example.com'),
            new HostConfig('https://host2.example.com'),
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

    public function testExecuteThrowsWhenAllHostsFail(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://host1.example.com'),
            new HostConfig('https://host2.example.com'),
        ];
        $errorResponse = $this->createErrorResponse(500);

        $sender = static fn () => $errorResponse;

        $this->expectException(AllHostsFailedException::class);

        $this->strategy->execute($request, $hosts, $sender);
    }

    public function testReset(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://host1.example.com'),
            new HostConfig('https://host2.example.com'),
        ];
        $response = $this->createSuccessResponse();
        $sender = static fn () => $response;

        $this->strategy->execute($request, $hosts, $sender);
        $result2 = $this->strategy->execute($request, $hosts, $sender);
        self::assertSame($hosts[1], $result2->getHost());

        $this->strategy->reset();

        $result3 = $this->strategy->execute($request, $hosts, $sender);
        self::assertSame($hosts[0], $result3->getHost());
    }

    public function testExecuteFailsOverOnException(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://host1.example.com'),
            new HostConfig('https://host2.example.com'),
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
        self::assertArrayHasKey('error', $result->getAttempts()[0]);
    }

    public function testExecuteThrowsWhenAllHostsThrowExceptions(): void
    {
        $request = $this->createRequest();
        $hosts = [
            new HostConfig('https://host1.example.com'),
            new HostConfig('https://host2.example.com'),
        ];

        $sender = static function (): never {
            throw new RuntimeException('Connection failed');
        };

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
