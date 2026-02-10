<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Auth\AuthenticatorRegistry;
use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\AuthRequiredInterface;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use GuzzleHttp\Promise\PromiseInterface;

final readonly class AuthMiddleware implements MiddlewareInterface
{
    public const int DEFAULT_PRIORITY = 100;

    public function __construct(
        private ConfigResolver $configResolver,
        private AuthenticatorRegistry $authenticatorRegistry,
        private int $priority = self::DEFAULT_PRIORITY,
    ) {}

    public function process(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface|PromiseInterface {
        if ($request instanceof AuthRequiredInterface) {
            $this->applyAuth($request, $context);
        }

        return $next($request, $context);
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    private function applyAuth(AuthRequiredInterface $request, RequestContext $context): void
    {
        $serviceConfig = $this->configResolver->getServiceConfig($request->getService());

        if ($auth = $serviceConfig->auth) {
            $authenticator = $this->authenticatorRegistry->get($auth->type);
            $context->addHeaders($authenticator->authenticate($auth->credentials));
        }
    }
}
