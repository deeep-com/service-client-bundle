<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Exception;

use Throwable;

class ConnectionException extends HttpClientException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        private readonly string $host,
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, array_merge($context, ['host' => $host]), $code, $previous);
    }

    public function getHost(): string
    {
        return $this->host;
    }
}
