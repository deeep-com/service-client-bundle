<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Client;

use Deeep\ServiceClient\Client\Response;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Response::class)]
final class ResponseTest extends TestCase
{
    public function testGetStatusCode(): void
    {
        $response = new Response(200, [], '', []);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testGetHeaders(): void
    {
        $headers = ['Content-Type' => ['application/json']];
        $response = new Response(200, $headers, '', []);

        self::assertSame($headers, $response->getHeaders());
    }

    public function testGetHeader(): void
    {
        $headers = [
            'Content-Type' => ['application/json'],
            'X-Request-Id' => ['abc123'],
        ];
        $response = new Response(200, $headers, '', []);

        self::assertSame('application/json', $response->getHeader('Content-Type'));
        self::assertSame('abc123', $response->getHeader('X-Request-Id'));
        self::assertNull($response->getHeader('X-Missing'));
    }

    public function testGetHeaderCaseInsensitive(): void
    {
        $headers = ['Content-Type' => ['application/json']];
        $response = new Response(200, $headers, '', []);

        self::assertSame('application/json', $response->getHeader('content-type'));
        self::assertSame('application/json', $response->getHeader('CONTENT-TYPE'));
    }

    public function testGetRawBody(): void
    {
        $body = '{"key":"value"}';
        $response = new Response(200, [], $body, []);

        self::assertSame($body, $response->getRawBody());
    }

    public function testGetData(): void
    {
        $data = ['key' => 'value'];
        $response = new Response(200, [], '', $data);

        self::assertSame($data, $response->getData());
    }

    public function testGetInfo(): void
    {
        $info = ['time' => 0.5];
        $response = new Response(200, [], '', [], $info);

        self::assertSame($info, $response->getInfo());
    }

    #[DataProvider('successStatusCodeProvider')]
    public function testIsSuccess(int $statusCode, bool $expected): void
    {
        $response = new Response($statusCode, [], '', []);

        self::assertSame($expected, $response->isSuccess());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function successStatusCodeProvider(): iterable
    {
        yield '199 is not success' => [199, false];
        yield '200 is success' => [200, true];
        yield '201 is success' => [201, true];
        yield '299 is success' => [299, true];
        yield '300 is not success' => [300, false];
        yield '400 is not success' => [400, false];
        yield '500 is not success' => [500, false];
    }

    #[DataProvider('clientErrorStatusCodeProvider')]
    public function testIsClientError(int $statusCode, bool $expected): void
    {
        $response = new Response($statusCode, [], '', []);

        self::assertSame($expected, $response->isClientError());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function clientErrorStatusCodeProvider(): iterable
    {
        yield '399 is not client error' => [399, false];
        yield '400 is client error' => [400, true];
        yield '404 is client error' => [404, true];
        yield '499 is client error' => [499, true];
        yield '500 is not client error' => [500, false];
    }

    #[DataProvider('serverErrorStatusCodeProvider')]
    public function testIsServerError(int $statusCode, bool $expected): void
    {
        $response = new Response($statusCode, [], '', []);

        self::assertSame($expected, $response->isServerError());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function serverErrorStatusCodeProvider(): iterable
    {
        yield '499 is not server error' => [499, false];
        yield '500 is server error' => [500, true];
        yield '502 is server error' => [502, true];
        yield '599 is server error' => [599, true];
        yield '600 is server error' => [600, true];
    }

    public function testToArrayWithArrayData(): void
    {
        $data = ['key' => 'value'];
        $response = new Response(200, [], '', $data);

        self::assertSame($data, $response->toArray());
    }

    public function testToArrayWithJsonBody(): void
    {
        $response = new Response(200, [], '{"key":"value"}', null);

        self::assertSame(['key' => 'value'], $response->toArray());
    }

    public function testToArrayWithEmptyBody(): void
    {
        $response = new Response(200, [], '', null);

        self::assertSame([], $response->toArray());
    }

    public function testToArrayThrowsOnInvalidJson(): void
    {
        $response = new Response(200, [], 'invalid json', null);

        $this->expectException(JsonException::class);

        $response->toArray();
    }

    public function testWithData(): void
    {
        $originalResponse = new Response(200, ['X-Header' => ['value']], '{"old":"data"}', ['old' => 'data']);
        $newData = ['new' => 'data'];

        $newResponse = $originalResponse->withData($newData);

        self::assertSame($newData, $newResponse->getData());
        self::assertSame(200, $newResponse->getStatusCode());
        self::assertSame(['X-Header' => ['value']], $newResponse->getHeaders());
        self::assertSame('{"old":"data"}', $newResponse->getRawBody());

        self::assertSame(['old' => 'data'], $originalResponse->getData());
    }

    public function testWithInfo(): void
    {
        $originalResponse = new Response(200, [], '', [], ['original' => 'info']);
        $additionalInfo = ['new' => 'info'];

        $newResponse = $originalResponse->withInfo($additionalInfo);

        self::assertSame(['original' => 'info', 'new' => 'info'], $newResponse->getInfo());
        self::assertSame(['original' => 'info'], $originalResponse->getInfo());
    }

    public function testFromPsrWithJsonBody(): void
    {
        $response = Response::fromRawResponse(
            statusCode: 200,
            headers: ['Content-Type' => ['application/json']],
            body: '{"key":"value"}',
            info: ['time' => 0.1],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['key' => 'value'], $response->getData());
        self::assertSame('{"key":"value"}', $response->getRawBody());
        self::assertSame(['time' => 0.1], $response->getInfo());
    }

    public function testFromPsrWithEmptyBody(): void
    {
        $response = Response::fromRawResponse(200, [], '');

        self::assertSame([], $response->getData());
    }

    public function testFromPsrWithInvalidJson(): void
    {
        $response = Response::fromRawResponse(200, [], 'invalid json');

        self::assertSame([], $response->getData());
        self::assertSame('invalid json', $response->getRawBody());
    }
}
