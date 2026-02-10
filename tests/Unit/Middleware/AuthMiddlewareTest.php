<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Auth\AuthenticatorRegistry;
use Deeep\ServiceClient\Auth\BearerAuthenticator;
use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\ClientConfig;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Middleware\AuthMiddleware;
use Deeep\ServiceClient\Request\AuthenticatedRequest;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthMiddleware::class)]
final class AuthMiddlewareTest extends TestCase
{
    public function testGetPriority(): void
    {
        $middleware = new AuthMiddleware(
            $this->createConfigResolver(),
            new AuthenticatorRegistry([]),
        );

        self::assertSame(100, $middleware->getPriority());
    }

    public function testSkipsNonAuthRequiredRequest(): void
    {
        $request = new Request('api', HttpMethod::GET, '/public');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $middleware = new AuthMiddleware(
            $this->createConfigResolver(),
            new AuthenticatorRegistry([]),
        );

        $next = static fn () => $expectedResponse;
        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertEmpty($context->getHeaders());
    }

    public function testSkipsWhenNoAuthConfigured(): void
    {
        $request = new AuthenticatedRequest('api', HttpMethod::GET, '/private');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $middleware = new AuthMiddleware(
            $this->createConfigResolver(),
            new AuthenticatorRegistry([]),
        );

        $next = static fn () => $expectedResponse;
        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertEmpty($context->getHeaders());
    }

    public function testAddsAuthHeadersForAuthRequiredRequest(): void
    {
        $request = new AuthenticatedRequest('api', HttpMethod::GET, '/private');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(200, [], '{}');

        $authenticatorRegistry = new AuthenticatorRegistry([new BearerAuthenticator()]);

        $middleware = new AuthMiddleware(
            $this->createConfigResolverWithAuth('bearer', ['token' => 'secret-token']),
            $authenticatorRegistry,
        );

        $next = static fn () => $expectedResponse;
        $response = $middleware->process($request, $context, $next);

        self::assertSame($expectedResponse, $response);
        self::assertSame('Bearer secret-token', $context->getHeaders()['Authorization']);
    }

    public function testRequestIsPassedToNextMiddleware(): void
    {
        $request = new AuthenticatedRequest('api', HttpMethod::POST, '/data');
        $context = new RequestContext();
        $expectedResponse = Response::fromRawResponse(201, [], '{}');

        $middleware = new AuthMiddleware(
            $this->createConfigResolverWithAuth('bearer', ['token' => 'token']),
            new AuthenticatorRegistry([new BearerAuthenticator()]),
        );

        $passedRequest = null;
        $passedContext = null;

        $next = static function (RequestInterface $req, RequestContext $ctx) use ($expectedResponse, &$passedRequest, &$passedContext) {
            $passedRequest = $req;
            $passedContext = $ctx;
            return $expectedResponse;
        };

        $middleware->process($request, $context, $next);

        self::assertSame($request, $passedRequest);
        self::assertSame($context, $passedContext);
    }

    private function createConfigResolver(): ConfigResolver
    {
        $clientConfig = ClientConfig::fromArray([
            'defaults' => [],
            'services' => [
                'api' => ['host' => 'https://api.example.com'],
            ],
        ]);

        return new ConfigResolver($clientConfig);
    }

    private function createConfigResolverWithAuth(string $type, array $credentials): ConfigResolver
    {
        $clientConfig = ClientConfig::fromArray([
            'defaults' => [],
            'services' => [
                'api' => [
                    'host' => 'https://api.example.com',
                    'auth' => [
                        'type' => $type,
                        'credentials' => $credentials,
                    ],
                ],
            ],
        ]);

        return new ConfigResolver($clientConfig);
    }
}
