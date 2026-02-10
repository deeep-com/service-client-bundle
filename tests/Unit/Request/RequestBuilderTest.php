<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Tests\Unit\Request;

use Deeep\ServiceClient\Config\RetryConfig;
use Deeep\ServiceClient\Contract\AuthRequiredInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Request\AuthenticatedRequest;
use Deeep\ServiceClient\Request\Request;
use Deeep\ServiceClient\Request\RequestBuilder;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RequestBuilder::class)]
final class RequestBuilderTest extends TestCase
{
    public function testBuildSimpleGetRequest(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/users')
            ->build();

        self::assertInstanceOf(AuthenticatedRequest::class, $request);
        self::assertSame('api', $request->getService());
        self::assertSame(HttpMethod::GET, $request->getMethod());
        self::assertSame('/users', $request->getUri());
    }

    #[DataProvider('httpMethodsProvider')]
    public function testHttpMethods(string $method, HttpMethod $expectedMethod): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->$method('/path')
            ->build();

        self::assertSame($expectedMethod, $request->getMethod());
    }

    public static function httpMethodsProvider(): iterable
    {
        yield 'get' => ['get', HttpMethod::GET];
        yield 'post' => ['post', HttpMethod::POST];
        yield 'put' => ['put', HttpMethod::PUT];
        yield 'patch' => ['patch', HttpMethod::PATCH];
        yield 'delete' => ['delete', HttpMethod::DELETE];
        yield 'head' => ['head', HttpMethod::HEAD];
        yield 'options' => ['options', HttpMethod::OPTIONS];
    }

    public function testWithHeaders(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/path')
            ->header('X-Custom', 'value')
            ->headers(['Accept' => 'application/json', 'X-Another' => 'test'])
            ->build();

        $headers = $request->getHeaders();
        self::assertSame('value', $headers['X-Custom']);
        self::assertSame('application/json', $headers['Accept']);
        self::assertSame('test', $headers['X-Another']);
    }

    public function testWithQuery(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/users')
            ->queryParam('page', 1)
            ->query(['limit' => 10, 'sort' => 'name'])
            ->build();

        $query = $request->getQuery();
        self::assertSame(1, $query['page']);
        self::assertSame(10, $query['limit']);
        self::assertSame('name', $query['sort']);
    }

    public function testWithJsonBody(): void
    {
        $builder = new RequestBuilder();
        $data = ['name' => 'John', 'age' => 30];

        $request = $builder
            ->service('api')
            ->post('/users')
            ->json($data)
            ->build();

        self::assertSame($data, $request->getBody());
    }

    public function testWithRawBody(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->post('/webhook')
            ->body('<xml>data</xml>', 'application/xml')
            ->build();

        self::assertSame('<xml>data</xml>', $request->getBody());
        self::assertSame('application/xml', $request->getHeaders()['Content-Type']);
    }

    public function testWithFormData(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->post('/login')
            ->form(['username' => 'john', 'password' => 'secret'])
            ->build();

        $body = $request->getBody();
        self::assertIsArray($body);
        self::assertArrayHasKey(RequestOptions::FORM_PARAMS, $body);
        self::assertSame(['username' => 'john', 'password' => 'secret'], $body[RequestOptions::FORM_PARAMS]);
    }

    public function testWithMultipart(): void
    {
        $builder = new RequestBuilder();

        $parts = [
            ['name' => 'file', 'contents' => 'file content', 'filename' => 'test.txt'],
        ];

        $request = $builder
            ->service('api')
            ->post('/upload')
            ->multipart($parts)
            ->build();

        $body = $request->getBody();
        self::assertIsArray($body);
        self::assertArrayHasKey(RequestOptions::MULTIPART, $body);
    }

    public function testWithTimeout(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/slow')
            ->timeout(10.0, 120.0)
            ->build();

        $timeout = $request->getTimeout();
        self::assertNotNull($timeout);
        self::assertSame(10.0, $timeout->connect);
        self::assertSame(120.0, $timeout->request);
    }

    public function testWithRetryConfig(): void
    {
        $builder = new RequestBuilder();
        $retryConfig = new RetryConfig(enabled: true, maxAttempts: 5, delay: 2000);

        $request = $builder
            ->service('api')
            ->get('/flaky')
            ->retry($retryConfig)
            ->build();

        self::assertSame($retryConfig, $request->getRetry());
    }

    public function testNoRetry(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/no-retry')
            ->noRetry()
            ->build();

        $retry = $request->getRetry();
        self::assertNotNull($retry);
        self::assertFalse($retry->enabled);
    }

    public function testWithoutAuthReturnsRegularRequest(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/public')
            ->withoutAuth()
            ->build();

        self::assertInstanceOf(Request::class, $request);
        self::assertNotInstanceOf(AuthRequiredInterface::class, $request);
    }

    public function testWithAuthReturnsAuthenticatedRequest(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->get('/private')
            ->withoutAuth()
            ->withAuth()
            ->build();

        self::assertInstanceOf(AuthenticatedRequest::class, $request);
        self::assertInstanceOf(AuthRequiredInterface::class, $request);
    }

    public function testBuilderIsImmutable(): void
    {
        $builder1 = new RequestBuilder();
        $builder2 = $builder1->service('api1');
        $builder3 = $builder2->service('api2');

        self::assertNotSame($builder1, $builder2);
        self::assertNotSame($builder2, $builder3);

        $request2 = $builder2->get('/path')->build();
        $request3 = $builder3->get('/path')->build();

        self::assertSame('api1', $request2->getService());
        self::assertSame('api2', $request3->getService());
    }

    public function testBuildThrowsWhenServiceNotSet(): void
    {
        $builder = new RequestBuilder();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Service must be set');

        $builder->get('/path')->build();
    }

    public function testRequestMethodSetsMethodAndUri(): void
    {
        $builder = new RequestBuilder();

        $request = $builder
            ->service('api')
            ->request(HttpMethod::PATCH, '/custom')
            ->build();

        self::assertSame(HttpMethod::PATCH, $request->getMethod());
        self::assertSame('/custom', $request->getUri());
    }
}
