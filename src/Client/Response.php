<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Client;

use Deeep\ServiceClient\Contract\ResponseInterface;
use JsonException;

/**
 * @template TResponse
 * @implements ResponseInterface<TResponse>
 */
final readonly class Response implements ResponseInterface
{
    /**
     * @param TResponse $data
     * @param array<string, string[]> $headers
     * @param array<string, mixed> $info
     */
    public function __construct(
        private int $statusCode,
        private array $headers,
        private string $rawBody,
        private mixed $data,
        private array $info = [],
    ) {}

    /**
     * @template T
     * @param T $data
     * @return self<T>
     */
    public function withData(mixed $data): self
    {
        return new self(
            statusCode: $this->statusCode,
            headers: $this->headers,
            rawBody: $this->rawBody,
            data: $data,
            info: $this->info,
        );
    }

    /**
     * @param array<string, string[]> $headers
     * @param array<string, mixed> $info
     * @return self<array<string, mixed>>
     */
    public static function fromRawResponse(
        int $statusCode,
        array $headers,
        string $body,
        array $info = [],
    ): self {
        return new self(
            statusCode: $statusCode,
            headers: $headers,
            rawBody: $body,
            data: self::tryDecodeJsonAsArray($body),
            info: $info,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function tryDecodeJsonAsArray(string $body): array
    {
        try {
            return self::decodeJsonAsArray($body);
        } catch (JsonException) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     * @throws JsonException
     */
    private static function decodeJsonAsArray(string $body): array
    {
        if ($body === '') {
            return [];
        }

        try {
            /** @var array<string, mixed>|scalar|null $decoded */
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new JsonException(
                sprintf('Failed to decode response body as JSON: %s', $e->getMessage()),
                $e->getCode(),
                $e,
            );
        }

        if (!is_array($decoded)) {
            throw new JsonException('Response body is not a JSON object or array');
        }

        return $decoded;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string[]>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getHeader(string $name): ?string
    {
        $normalizedName = mb_strtolower($name);
        foreach ($this->headers as $headerName => $values) {
            if (mb_strtolower($headerName) === $normalizedName) {
                return $values[0] ?? null;
            }
        }

        return null;
    }

    /**
     * @return TResponse
     */
    public function getData(): mixed
    {
        return $this->data;
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    /**
     * @return array<string, mixed>
     * @throws JsonException
     */
    public function toArray(): array
    {
        if (is_array($this->data)) {
            /** @var array<string, mixed> $result */
            $result = $this->data;

            return $result;
        }

        return self::decodeJsonAsArray($this->rawBody);
    }

    public function isSuccess(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    public function isClientError(): bool
    {
        return $this->statusCode >= 400 && $this->statusCode < 500;
    }

    public function isServerError(): bool
    {
        return $this->statusCode >= 500;
    }

    /**
     * @return array<string, mixed>
     */
    public function getInfo(): array
    {
        return $this->info;
    }

    /**
     * @param array<string, mixed> $additionalInfo
     * @return self<TResponse>
     */
    public function withInfo(array $additionalInfo): self
    {
        return new self(
            statusCode: $this->statusCode,
            headers: $this->headers,
            rawBody: $this->rawBody,
            data: $this->data,
            info: array_merge($this->info, $additionalInfo),
        );
    }
}
