<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Middleware;

use Deeep\ServiceClient\Config\ConfigResolver;
use Deeep\ServiceClient\Config\LoggingConfig;
use Deeep\ServiceClient\Context\RequestContext;
use Deeep\ServiceClient\Contract\MiddlewareInterface;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Throwable;

final readonly class LoggingMiddleware implements MiddlewareInterface
{
    public const int DEFAULT_PRIORITY = 80;

    public function __construct(
        private ConfigResolver $configResolver,
        private LoggerInterface $logger,
        private int $priority = self::DEFAULT_PRIORITY,
    ) {}

    public function process(
        RequestInterface $request,
        RequestContext $context,
        callable $next,
    ): ResponseInterface|PromiseInterface {
        $config = $this->configResolver->getClientConfig()->logging;

        if (!$config->enabled) {
            return $next($request, $context);
        }

        $startTime = microtime(true);
        $this->logRequest($request, $config);

        try {
            $result = $next($request, $context);
        } catch (Throwable $e) {
            $this->logError($request, $e, $this->elapsed($startTime));
            throw $e;
        }

        if ($result instanceof PromiseInterface) {
            return $result->then(
                function (ResponseInterface $response) use ($request, $startTime, $config): ResponseInterface {
                    $this->logResponse($request, $response, $this->elapsed($startTime), $config);
                    return $response;
                },
                function (Throwable $e) use ($request, $startTime): void {
                    $this->logError($request, $e, $this->elapsed($startTime));
                    throw $e;
                },
            );
        }

        $this->logResponse($request, $result, $this->elapsed($startTime), $config);

        return $result;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    private function elapsed(float $startTime): float
    {
        return (microtime(true) - $startTime) * 1000;
    }

    private function logRequest(RequestInterface $request, LoggingConfig $config): void
    {
        $logContext = [
            'service' => $request->getService(),
            'method' => $request->getMethod()->value,
            'uri' => $request->getUri(),
            'headers' => $this->sanitizeHeaders($request->getHeaders(), $config->sensitiveHeaders),
        ];

        if ($config->logBody && $request->getBody() !== null) {
            $logContext['body'] = $this->truncateBody($request->getBody(), $config->maxBodyLength);
        }

        $this->logger->log(
            $config->level,
            sprintf('HTTP Request: %s %s', $request->getMethod()->value, $request->getUri()),
            $logContext,
        );
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    private function logResponse(
        RequestInterface $request,
        ResponseInterface $response,
        float $elapsed,
        LoggingConfig $config,
    ): void {
        $logContext = [
            'service' => $request->getService(),
            'method' => $request->getMethod()->value,
            'uri' => $request->getUri(),
            'status_code' => $response->getStatusCode(),
            'elapsed_ms' => round($elapsed, 2),
        ];

        if ($config->logBody) {
            $logContext['body'] = $this->truncateBody($response->getRawBody(), $config->maxBodyLength);
        }

        $level = $response->isServerError() ? LogLevel::ERROR : $config->level;

        $this->logger->log(
            $level,
            sprintf(
                'HTTP Response: %s %s [%d] in %.2fms',
                $request->getMethod()->value,
                $request->getUri(),
                $response->getStatusCode(),
                $elapsed,
            ),
            $logContext,
        );
    }

    private function logError(RequestInterface $request, Throwable $e, float $elapsed): void
    {
        $this->logger->error(
            sprintf(
                'HTTP Error: %s %s failed after %.2fms - %s',
                $request->getMethod()->value,
                $request->getUri(),
                $elapsed,
                $e->getMessage(),
            ),
            [
                'service' => $request->getService(),
                'method' => $request->getMethod()->value,
                'uri' => $request->getUri(),
                'elapsed_ms' => round($elapsed, 2),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ],
        );
    }

    /**
     * @param array<string, string|string[]> $headers
     * @param list<string> $sensitiveHeaders
     * @return array<string, string|string[]>
     */
    private function sanitizeHeaders(array $headers, array $sensitiveHeaders): array
    {
        if (empty($sensitiveHeaders)) {
            return $headers;
        }

        $sanitized = [];

        foreach ($headers as $name => $value) {
            $sanitized[$name] = in_array(strtolower($name), $sensitiveHeaders, true) ? '[REDACTED]' : $value;
        }

        return $sanitized;
    }

    private function truncateBody(mixed $body, int $maxLength): string
    {
        if ($body === null) {
            return '';
        }

        $str = is_string($body) ? $body : (json_encode($body, JSON_UNESCAPED_UNICODE) ?: '');

        if (strlen($str) <= $maxLength) {
            return $str;
        }

        return substr($str, 0, $maxLength) . '... [truncated]';
    }
}
