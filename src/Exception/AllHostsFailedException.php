<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

use Deeep\ServiceClient\Config\HostConfig;
use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Throwable;

class AllHostsFailedException extends HttpClientException
{
    /**
     * @param array<array{host: HostConfig, error?: Throwable, response?: ResponseInterface<mixed>}> $failures
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly array $failures,
    ) {
        $hostUrls = array_map(
            static fn (array $f): string => $f['host']->url,
            $failures,
        );

        parent::__construct(
            sprintf(
                'All %d hosts failed for %s %s: %s',
                count($failures),
                $request->getMethod()->value,
                $request->getUri(),
                implode(', ', $hostUrls),
            ),
            [
                'hosts' => $hostUrls,
                'uri' => $request->getUri(),
                'method' => $request->getMethod()->value,
            ],
        );
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }

    /**
     * @return array<array{host: HostConfig, error?: Throwable, response?: ResponseInterface<mixed>}>
     */
    public function getFailures(): array
    {
        return $this->failures;
    }

    public function getLastError(): ?Throwable
    {
        if (empty($this->failures)) {
            return null;
        }

        $failures = $this->failures;
        $last = end($failures);
        return $last['error'] ?? null;
    }
}
