<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Middleware;

use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Middleware\MiddlewareStack;
use Deeep\ServiceClient\Request\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MiddlewareStack::class)]
final class MiddlewareStackTest extends TestCase
{
    public function testEmptyStackCallsHandler(): void
    {
        $stack = new MiddlewareStack();
        $request = $this->createRequest();
        $context = new RequestContext();
        $expectedResponse = $this->createResponse();

        $handler = static fn () => $expectedResponse;

        $response = $stack->handle($request, $context, $handler);

        self::assertSame($expectedResponse, $response);
    }

    public function testMiddlewareIsExecuted(): void
    {
        $executed = false;
        $middleware = $this->createMiddleware(
            priority: 100,
            process: static function ($request, $context, $next) use (&$executed) {
                $executed = true;
                return $next($request, $context);
            },
        );

        $stack = new MiddlewareStack([$middleware]);
        $request = $this->createRequest();
        $context = new RequestContext();
        $handler = fn () => $this->createResponse();

        $stack->handle($request, $context, $handler);

        self::assertTrue($executed);
    }

    public function testMiddlewaresAreExecutedInPriorityOrder(): void
    {
        $executionOrder = [];

        $middleware1 = $this->createMiddleware(
            priority: 50,
            process: static function ($request, $context, $next) use (&$executionOrder) {
                $executionOrder[] = 'priority-50';
                return $next($request, $context);
            },
        );

        $middleware2 = $this->createMiddleware(
            priority: 100,
            process: static function ($request, $context, $next) use (&$executionOrder) {
                $executionOrder[] = 'priority-100';
                return $next($request, $context);
            },
        );

        $middleware3 = $this->createMiddleware(
            priority: 75,
            process: static function ($request, $context, $next) use (&$executionOrder) {
                $executionOrder[] = 'priority-75';
                return $next($request, $context);
            },
        );

        $stack = new MiddlewareStack([$middleware1, $middleware2, $middleware3]);
        $request = $this->createRequest();
        $context = new RequestContext();
        $handler = fn () => $this->createResponse();

        $stack->handle($request, $context, $handler);

        self::assertSame(['priority-100', 'priority-75', 'priority-50'], $executionOrder);
    }

    public function testMiddlewareCanModifyContext(): void
    {
        $middleware = $this->createMiddleware(
            priority: 100,
            process: static function ($request, RequestContext $context, $next) {
                $context->addHeaders(['X-Custom-Header' => 'value']);
                return $next($request, $context);
            },
        );

        $stack = new MiddlewareStack([$middleware]);
        $request = $this->createRequest();
        $context = new RequestContext();

        $capturedContext = null;
        $handler = function ($req, $ctx) use (&$capturedContext) {
            $capturedContext = $ctx;
            return $this->createResponse();
        };

        $stack->handle($request, $context, $handler);

        self::assertNotNull($capturedContext);
        self::assertSame(['X-Custom-Header' => 'value'], $capturedContext->getHeaders());
    }

    public function testMiddlewareCanShortCircuit(): void
    {
        $shortCircuitResponse = $this->createResponse(statusCode: 403);
        $handlerCalled = false;

        $middleware = $this->createMiddleware(
            priority: 100,
            process: static fn () => $shortCircuitResponse,
        );

        $stack = new MiddlewareStack([$middleware]);
        $request = $this->createRequest();
        $context = new RequestContext();
        $handler = function () use (&$handlerCalled) {
            $handlerCalled = true;
            return $this->createResponse();
        };

        $response = $stack->handle($request, $context, $handler);

        self::assertSame($shortCircuitResponse, $response);
        self::assertFalse($handlerCalled);
    }

    public function testAddMiddleware(): void
    {
        $executionOrder = [];

        $middleware1 = $this->createMiddleware(
            priority: 100,
            process: static function ($request, $context, $next) use (&$executionOrder) {
                $executionOrder[] = 'first';
                return $next($request, $context);
            },
        );

        $middleware2 = $this->createMiddleware(
            priority: 50,
            process: static function ($request, $context, $next) use (&$executionOrder) {
                $executionOrder[] = 'second';
                return $next($request, $context);
            },
        );

        $stack = new MiddlewareStack();
        $stack->add($middleware2);
        $stack->add($middleware1);

        $request = $this->createRequest();
        $context = new RequestContext();
        $handler = fn () => $this->createResponse();

        $stack->handle($request, $context, $handler);

        self::assertSame(['first', 'second'], $executionOrder);
    }

    public function testGetMiddlewares(): void
    {
        $middleware1 = $this->createMiddleware(priority: 100);
        $middleware2 = $this->createMiddleware(priority: 50);

        $stack = new MiddlewareStack([$middleware1, $middleware2]);

        $middlewares = $stack->getMiddlewares();

        self::assertCount(2, $middlewares);
        self::assertSame($middleware1, $middlewares[0]);
        self::assertSame($middleware2, $middlewares[1]);
    }

    private function createRequest(): Request
    {
        return new Request(
            service: 'test',
            method: HttpMethod::GET,
            uri: '/test',
        );
    }

    private function createResponse(int $statusCode = 200): Response
    {
        /** @var array<string, mixed> $data */
        $data = [];
        return new Response($statusCode, [], '', $data);
    }

    /**
     * @param callable(RequestInterface, RequestContext, callable): ResponseInterface|null $process
     */
    private function createMiddleware(int $priority, ?callable $process = null): MiddlewareInterface
    {
        $process ??= static fn ($request, $context, $next) => $next($request, $context);

        return new class ($priority, $process) implements MiddlewareInterface {
            /**
             * @param callable(RequestInterface, RequestContext, callable): ResponseInterface $process
             */
            public function __construct(
                private readonly int $priority,
                private $process,
            ) {}

            public function process(
                RequestInterface $request,
                RequestContext $context,
                callable $next,
            ): ResponseInterface {
                return ($this->process)($request, $context, $next);
            }

            public function getPriority(): int
            {
                return $this->priority;
            }
        };
    }
}
