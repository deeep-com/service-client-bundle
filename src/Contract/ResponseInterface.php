<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Contract;

/**
 * @template-covariant TResponse
 */
interface ResponseInterface
{
    public function getStatusCode(): int;

    /**
     * @return array<string, string[]>
     */
    public function getHeaders(): array;

    public function getHeader(string $name): ?string;

    /**
     * @return TResponse
     */
    public function getData(): mixed;

    public function getRawBody(): string;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;

    public function isSuccess(): bool;

    public function isClientError(): bool;

    public function isServerError(): bool;

    /**
     * @return array<string, mixed>
     */
    public function getInfo(): array;

    /**
     * @template T
     * @param T $data
     * @return self<T>
     */
    public function withData(mixed $data): self;
}
