<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Client;

use Deeep\ServiceClient\Client\AsyncResult;
use Deeep\ServiceClient\Client\Response;
use Deeep\ServiceClient\Config\TimeoutConfig;
use Deeep\ServiceClient\Exception\ConnectionException;
use Deeep\ServiceClient\Exception\TimeoutException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\RejectedPromise;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AsyncResult::class)]
final class AsyncResultTest extends TestCase
{
    public function testAwaitReturnsResponseOnSuccess(): void
    {
        $psrResponse = new PsrResponse(200, [], '{"data": "test"}');
        $promise = new FulfilledPromise($psrResponse);

        $asyncResult = $this->createAsyncResult($promise);
        $response = $asyncResult->await();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"data": "test"}', $response->getRawBody());
    }

    public function testAwaitReturnsCachedResultOnSubsequentCalls(): void
    {
        $psrResponse = new PsrResponse(200, [], '{}');
        $promise = new FulfilledPromise($psrResponse);

        $asyncResult = $this->createAsyncResult($promise);

        $response1 = $asyncResult->await();
        $response2 = $asyncResult->await();

        self::assertSame($response1, $response2);
    }

    public function testIsReadyReturnsFalseInitially(): void
    {
        $promise = new Promise();
        $asyncResult = $this->createAsyncResult($promise);

        self::assertFalse($asyncResult->isReady());
    }

    public function testIsReadyReturnsTrueAfterResolution(): void
    {
        $psrResponse = new PsrResponse(200, [], '{}');
        $promise = new FulfilledPromise($psrResponse);

        $asyncResult = $this->createAsyncResult($promise);
        $asyncResult->await();

        self::assertTrue($asyncResult->isReady());
    }

    public function testIsReadyReturnsTrueAfterError(): void
    {
        $promise = new RejectedPromise(new RuntimeException('Test error'));
        $asyncResult = $this->createAsyncResult($promise);

        try {
            $asyncResult->await();
        } catch (RuntimeException) {
        }

        self::assertTrue($asyncResult->isReady());
    }

    public function testPollReturnsNullWhenNotReady(): void
    {
        $promise = new Promise();
        $asyncResult = $this->createAsyncResult($promise);

        $result = $asyncResult->poll();

        self::assertNull($result);
    }

    public function testPollReturnsResponseWhenReady(): void
    {
        $psrResponse = new PsrResponse(200, [], '{}');
        $promise = new FulfilledPromise($psrResponse);

        $asyncResult = $this->createAsyncResult($promise);
        $asyncResult->await();

        $result = $asyncResult->poll();

        self::assertNotNull($result);
        self::assertSame(200, $result->getStatusCode());
    }

    public function testCancelStopsRequest(): void
    {
        $cancelled = false;
        $promise = new Promise(
            static function () {},
            static function () use (&$cancelled) {
                $cancelled = true;
            },
        );

        $asyncResult = $this->createAsyncResult($promise);
        $asyncResult->cancel();

        self::assertTrue($cancelled);
        self::assertTrue($asyncResult->isReady());
    }

    public function testCancelDoesNothingWhenAlreadyReady(): void
    {
        $psrResponse = new PsrResponse(200, [], '{}');
        $promise = new FulfilledPromise($psrResponse);

        $asyncResult = $this->createAsyncResult($promise);
        $asyncResult->await();

        $asyncResult->cancel();

        self::assertTrue($asyncResult->isReady());
    }

    public function testAwaitThrowsAfterCancel(): void
    {
        $promise = new Promise();
        $asyncResult = $this->createAsyncResult($promise);

        $asyncResult->cancel();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Request was cancelled');

        $asyncResult->await();
    }

    public function testThenCallsSuccessCallbackImmediatelyWhenReady(): void
    {
        $psrResponse = new PsrResponse(200, [], '{}');
        $promise = new FulfilledPromise($psrResponse);

        $asyncResult = $this->createAsyncResult($promise);
        $asyncResult->await();

        $callbackCalled = false;
        $asyncResult->then(static function () use (&$callbackCalled) {
            $callbackCalled = true;
        });

        self::assertTrue($callbackCalled);
    }

    public function testThenCallsErrorCallbackImmediatelyWhenError(): void
    {
        $exception = new RuntimeException('Test error');
        $promise = new RejectedPromise($exception);

        $asyncResult = $this->createAsyncResult($promise);

        try {
            $asyncResult->await();
        } catch (RuntimeException) {
        }

        $errorCalled = false;
        $caughtException = null;
        $asyncResult->then(
            static function () {},
            static function ($e) use (&$errorCalled, &$caughtException) {
                $errorCalled = true;
                $caughtException = $e;
            },
        );

        self::assertTrue($errorCalled);
        self::assertSame($exception, $caughtException);
    }

    public function testThenQueuesCallbacksWhenNotReady(): void
    {
        $promise = new Promise(static function () use (&$promise) {
            $promise->resolve(new PsrResponse(200, [], '{}'));
        });

        $asyncResult = $this->createAsyncResult($promise);

        $successCalled = false;
        $asyncResult->then(static function () use (&$successCalled) {
            $successCalled = true;
        });

        self::assertFalse($successCalled);

        $asyncResult->await();

        self::assertTrue($successCalled);
    }

    public function testThenReturnsSelf(): void
    {
        $promise = new FulfilledPromise(new PsrResponse(200, [], '{}'));
        $asyncResult = $this->createAsyncResult($promise);

        $result = $asyncResult->then(static function () {});

        self::assertSame($asyncResult, $result);
    }

    public function testConnectExceptionConvertsToConnectionException(): void
    {
        $psrRequest = new PsrRequest('GET', 'https://api.example.com/test');
        $connectException = new ConnectException('Connection refused', $psrRequest);
        $promise = new RejectedPromise($connectException);

        $asyncResult = $this->createAsyncResult($promise);

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('Connection failed');

        $asyncResult->await();
    }

    public function testTimeoutExceptionConvertedFromConnectException(): void
    {
        $psrRequest = new PsrRequest('GET', 'https://api.example.com/test');
        $connectException = new ConnectException('Connection timed out', $psrRequest);
        $promise = new RejectedPromise($connectException);

        $asyncResult = $this->createAsyncResult($promise);

        $this->expectException(TimeoutException::class);

        $asyncResult->await();
    }

    public function testRequestExceptionWithResponseReturnsResponse(): void
    {
        $psrRequest = new PsrRequest('GET', 'https://api.example.com/test');
        $psrResponse = new PsrResponse(500, [], '{"error": "Server Error"}');
        $requestException = new RequestException('Server Error', $psrRequest, $psrResponse);
        $promise = new RejectedPromise($requestException);

        $asyncResult = $this->createAsyncResult($promise);
        $response = $asyncResult->await();

        self::assertSame(500, $response->getStatusCode());
    }

    public function testRequestExceptionWithoutResponseRethrows(): void
    {
        $psrRequest = new PsrRequest('GET', 'https://api.example.com/test');
        $requestException = new RequestException('No response', $psrRequest);
        $promise = new RejectedPromise($requestException);

        $asyncResult = $this->createAsyncResult($promise);

        $this->expectException(RequestException::class);
        $this->expectExceptionMessage('No response');

        $asyncResult->await();
    }

    public function testPollThrowsStoredError(): void
    {
        $exception = new RuntimeException('Test error');
        $promise = new RejectedPromise($exception);

        $asyncResult = $this->createAsyncResult($promise);

        try {
            $asyncResult->await();
        } catch (RuntimeException) {
        }

        $this->expectException(RuntimeException::class);
        $asyncResult->poll();
    }

    private function createAsyncResult(mixed $promise): AsyncResult
    {
        $responseMapper = static function ($psrResponse): Response {
            return Response::fromRawResponse(
                $psrResponse->getStatusCode(),
                $psrResponse->getHeaders(),
                (string) $psrResponse->getBody(),
            );
        };

        return new AsyncResult(
            $promise,
            $responseMapper,
            'https://api.example.com/test',
            TimeoutConfig::fromArray([]),
        );
    }
}
