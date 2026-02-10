<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Request;

use Deeep\ServiceClient\Contract\RequestInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use GuzzleHttp\RequestOptions;

abstract readonly class AbstractRequest implements RequestInterface
{
    abstract public function getService(): string;

    abstract public function getMethod(): HttpMethod;

    abstract public function getUri(): string;

    /**
     * @return array<string, string|string[]>
     */
    public function getHeaders(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getQuery(): array
    {
        return [];
    }

    public function getBody(): mixed
    {
        if (($multipart = $this->getMultipartBody()) !== null) {
            return [RequestOptions::MULTIPART => $multipart];
        }

        if (($form = $this->getFormBody()) !== null) {
            return [RequestOptions::FORM_PARAMS => $form];
        }

        return $this->getJsonBody();
    }

    /**
     * @return array<int, array{
     *     name: string,
     *     contents: mixed,
     *     filename?: string,
     *     headers?: array<string, string>
     * }>|null
     */
    protected function getMultipartBody(): ?array
    {
        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function getJsonBody(): ?array
    {
        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function getFormBody(): ?array
    {
        return null;
    }
}
