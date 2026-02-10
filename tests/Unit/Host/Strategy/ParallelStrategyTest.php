<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Host\Strategy;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Exception\AllHostsFailedException;
use Deeep\ServiceClient\Host\Strategy\ParallelStrategy;
use Deeep\ServiceClient\Request\Request;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ParallelStrategy::class)]
final class ParallelStrategyTest extends TestCase
{
    public function testGetName(): void
    {
        $strategy = new ParallelStrategy();

        self::assertSame('parallel', $strategy->getName());
    }

    public function testFirstModeReturnsFirstSuccessfulResponse(): void
    {
        $strategy = new ParallelStrategy('first');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host1.example.com'),
            new HostConfig(url: 'https://host2.example.com'),
        ];

        $response1 = Response::fromRawResponse(200, [], '{"host": 1}');
        $response2 = Response::fromRawResponse(200, [], '{"host": 2}');

        $sender = static function (RequestInterface $req, HostConfig $host) use ($response1, $response2) {
            return $host->url === 'https://host1.example.com' ? $response1 : $response2;
        };

        $result = $strategy->execute($request, $hosts, $sender);

        self::assertTrue($result->getResponse()->isSuccess());
    }

    public function testFirstModeSkipsFailedHosts(): void
    {
        $strategy = new ParallelStrategy('first');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://failing.example.com'),
            new HostConfig(url: 'https://working.example.com'),
        ];

        $successResponse = Response::fromRawResponse(200, [], '{"success": true}');

        $sender = static function (RequestInterface $req, HostConfig $host) use ($successResponse) {
            if ($host->url === 'https://failing.example.com') {
                throw new RuntimeException('Connection failed');
            }
            return $successResponse;
        };

        $result = $strategy->execute($request, $hosts, $sender);

        self::assertTrue($result->getResponse()->isSuccess());
        self::assertSame('https://working.example.com', $result->getHost()->url);
    }

    public function testFirstModeThrowsWhenAllHostsFail(): void
    {
        $strategy = new ParallelStrategy('first');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host1.example.com'),
            new HostConfig(url: 'https://host2.example.com'),
        ];

        $sender = static function (): never {
            throw new RuntimeException('Connection failed');
        };

        $this->expectException(AllHostsFailedException::class);

        $strategy->execute($request, $hosts, $sender);
    }

    public function testFirstModeCollectsFailures(): void
    {
        $strategy = new ParallelStrategy('first');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://failing1.example.com'),
            new HostConfig(url: 'https://failing2.example.com'),
            new HostConfig(url: 'https://working.example.com'),
        ];

        $callOrder = [];

        $sender = static function (RequestInterface $req, HostConfig $host) use (&$callOrder) {
            $callOrder[] = $host->url;
            if (str_contains($host->url, 'failing')) {
                return Response::fromRawResponse(500, [], '{"error": "Server Error"}');
            }
            return Response::fromRawResponse(200, [], '{}');
        };

        $result = $strategy->execute($request, $hosts, $sender);

        self::assertTrue($result->getResponse()->isSuccess());
        self::assertNotEmpty($result->getAttempts());
    }

    public function testAllModeExecutesAllHosts(): void
    {
        $strategy = new ParallelStrategy('all');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host1.example.com'),
            new HostConfig(url: 'https://host2.example.com'),
            new HostConfig(url: 'https://host3.example.com'),
        ];

        $executedHosts = [];

        $sender = static function (RequestInterface $req, HostConfig $host) use (&$executedHosts) {
            $executedHosts[] = $host->url;
            return Response::fromRawResponse(200, [], '{}');
        };

        $strategy->execute($request, $hosts, $sender);

        self::assertCount(3, $executedHosts);
    }

    public function testAllModeReturnsFirstSuccessfulResponse(): void
    {
        $strategy = new ParallelStrategy('all');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host1.example.com'),
            new HostConfig(url: 'https://host2.example.com'),
        ];

        $sender = static fn () => Response::fromRawResponse(200, [], '{"result": "ok"}');

        $result = $strategy->execute($request, $hosts, $sender);

        self::assertTrue($result->getResponse()->isSuccess());
    }

    public function testAllModeReturnsBestAvailableResponse(): void
    {
        $strategy = new ParallelStrategy('all');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host1.example.com'),
            new HostConfig(url: 'https://host2.example.com'),
        ];

        $sender = static function (RequestInterface $req, HostConfig $host) {
            if ($host->url === 'https://host1.example.com') {
                return Response::fromRawResponse(500, [], '{"error": "Error"}');
            }
            return Response::fromRawResponse(500, [], '{"error": "Also error"}');
        };

        $result = $strategy->execute($request, $hosts, $sender);

        self::assertTrue($result->getResponse()->isServerError());
    }

    public function testAllModeThrowsWhenAllHostsFail(): void
    {
        $strategy = new ParallelStrategy('all');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host1.example.com'),
            new HostConfig(url: 'https://host2.example.com'),
        ];

        $sender = static function (): never {
            throw new RuntimeException('Connection failed');
        };

        $this->expectException(AllHostsFailedException::class);

        $strategy->execute($request, $hosts, $sender);
    }

    public function testInvalidModeThrowsException(): void
    {
        $strategy = new ParallelStrategy('invalid');
        $request = new Request('api', HttpMethod::GET, '/path');
        $hosts = [new HostConfig(url: 'https://host.example.com')];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown parallel mode: invalid');

        $strategy->execute($request, $hosts, static fn () => Response::fromRawResponse(200, [], '{}'));
    }

    public function testClientErrorIsConsideredSuccess(): void
    {
        $strategy = new ParallelStrategy('first');
        $request = new Request('api', HttpMethod::GET, '/path');

        $hosts = [
            new HostConfig(url: 'https://host.example.com'),
        ];

        $response = Response::fromRawResponse(404, [], '{"error": "Not Found"}');
        $sender = static fn () => $response;

        $result = $strategy->execute($request, $hosts, $sender);

        self::assertSame($response, $result->getResponse());
    }
}
