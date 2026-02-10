<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

/**
 * @template-covariant TError
 */
interface ErrorMappableRequestInterface
{
    /**
     * @param ResponseInterface<mixed> $response
     * @return TError
     */
    public function mapErrorResponse(ResponseInterface $response): mixed;
}
