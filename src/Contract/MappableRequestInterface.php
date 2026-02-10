<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

/**
 * @template-covariant TResponse
 */
interface MappableRequestInterface
{
    /**
     * @param ResponseInterface<mixed> $response
     * @return TResponse
     */
    public function mapResponse(ResponseInterface $response): mixed;
}
