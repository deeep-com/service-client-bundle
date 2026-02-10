<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Middleware\LoggingMiddleware;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;

#[CoversClass(LoggingMiddleware::class)]
final class LoggingMiddlewareTest extends TestCase
{
    public function testGetPriority(): void
    {
        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(),
            $this->createStub(LoggerInterface::class),
        );

        self::assertSame(80, $middleware->getPriority());
    }

    public function testSkipsLoggingWhenDisabled(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('log');

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(enabled: false),
            $logger,
        );

        $request = new Request('api', HttpMethod::GET, '/path');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $response = $middleware->process($request, $context, static fn () => $expectedResponse);

        self::assertSame($expectedResponse, $response);
    }

    public function testLogsRequestAndResponse(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))
            ->method('log')
            ->with(
                self::callback(static fn ($level) => $level === LogLevel::INFO),
                self::isString(),
                self::isArray(),
            );

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(enabled: true, level: LogLevel::INFO),
            $logger,
        );

        $request = new Request('api', HttpMethod::GET, '/users');
        $context = new RequestContext();
        $response = Response::fromRawResponse(200, [], '{"data": []}');

        $middleware->process($request, $context, static fn () => $response);
    }

    public function testLogsErrorOnException(): void
    {
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::once())
            ->method('error')
            ->with(
                self::stringContains('HTTP Error'),
                self::callback(static fn ($ctx) => $ctx['exception'] === RuntimeException::class),
            );

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(),
            $logger,
        );

        $request = new Request('api', HttpMethod::POST, '/fail');
        $context = new RequestContext();

        $this->expectException(RuntimeException::class);

        $middleware->process($request, $context, static function () {
            throw new RuntimeException('Connection failed');
        });
    }

    public function testLogsServerErrorWithErrorLevel(): void
    {
        $logger = $this->createStub(LoggerInterface::class);

        $responseLogs = [];
        $logger->method('log')
            ->willReturnCallback(static function ($level, $message, $context) use (&$responseLogs) {
                if (str_contains($message, 'Response')) {
                    $responseLogs[] = ['level' => $level];
                }
            });

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(enabled: true, level: LogLevel::INFO),
            $logger,
        );

        $request = new Request('api', HttpMethod::GET, '/error');
        $context = new RequestContext();
        $response = Response::fromRawResponse(500, [], '{"error": "Internal Server Error"}');

        $middleware->process($request, $context, static fn () => $response);

        self::assertNotEmpty($responseLogs);
        self::assertSame(LogLevel::ERROR, $responseLogs[0]['level']);
    }

    public function testSanitizesSensitiveHeaders(): void
    {
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = null;
        $logger->method('log')
            ->willReturnCallback(static function ($level, $message, $context) use (&$capturedContext) {
                if (str_contains($message, 'Request')) {
                    $capturedContext = $context;
                }
            });

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(),
            $logger,
        );

        $request = new Request(
            service: 'api',
            method: HttpMethod::GET,
            uri: '/secure',
            headers: [
                'Authorization' => 'Bearer secret',
                'X-Api-Key' => 'key123',
                'Content-Type' => 'application/json',
            ],
        );
        $context = new RequestContext();
        $response = Response::fromRawResponse(200, [], '{}');

        $middleware->process($request, $context, static fn () => $response);

        self::assertNotNull($capturedContext);
        self::assertSame('[REDACTED]', $capturedContext['headers']['Authorization']);
        self::assertSame('[REDACTED]', $capturedContext['headers']['X-Api-Key']);
        self::assertSame('application/json', $capturedContext['headers']['Content-Type']);
    }

    public function testLogsBodyWhenEnabled(): void
    {
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = null;
        $logger->method('log')
            ->willReturnCallback(static function ($level, $message, $context) use (&$capturedContext) {
                if (str_contains($message, 'Request')) {
                    $capturedContext = $context;
                }
            });

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(enabled: true, logBody: true),
            $logger,
        );

        $request = new Request(
            service: 'api',
            method: HttpMethod::POST,
            uri: '/data',
            body: ['name' => 'John'],
        );
        $context = new RequestContext();
        $response = Response::fromRawResponse(200, [], '{}');

        $middleware->process($request, $context, static fn () => $response);

        self::assertNotNull($capturedContext);
        self::assertArrayHasKey('body', $capturedContext);
    }

    public function testTruncatesLongBody(): void
    {
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = null;
        $logger->method('log')
            ->willReturnCallback(static function ($level, $message, $context) use (&$capturedContext) {
                if (str_contains($message, 'Request')) {
                    $capturedContext = $context;
                }
            });

        $middleware = new LoggingMiddleware(
            $this->createConfigResolver(enabled: true, logBody: true, maxBodyLength: 20),
            $logger,
        );

        $request = new Request(
            service: 'api',
            method: HttpMethod::POST,
            uri: '/data',
            body: 'This is a very long body that should be truncated',
        );
        $context = new RequestContext();
        $response = Response::fromRawResponse(200, [], '{}');

        $middleware->process($request, $context, static fn () => $response);

        self::assertNotNull($capturedContext);
        self::assertStringContainsString('[truncated]', $capturedContext['body']);
        self::assertStringStartsWith('This is a very long ', $capturedContext['body']);
    }

    private function createConfigResolver(
        bool $enabled = true,
        string $level = LogLevel::INFO,
        bool $logBody = false,
        int $maxBodyLength = 1000,
    ): ConfigResolver {
        $clientConfig = ClientConfig::fromArray([
            'defaults' => [
                'logging' => [
                    'enabled' => $enabled,
                    'level' => $level,
                    'log_body' => $logBody,
                    'max_body_length' => $maxBodyLength,
                ],
            ],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        return new ConfigResolver($clientConfig);
    }
}
