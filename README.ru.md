# Service Client Bundle

> 🌐 **Язык:** [English](README.md) | [Русский](README.ru.md)

Symfony-бандл: HTTP-клиент с повторными запросами, failover между хостами, circuit breaker и асинхронной поддержкой через PHP Fibers.

## Возможности

- **Повторные запросы с экспоненциальной задержкой** — настраиваемая задержка, jitter и статус-коды
- **Стратегии multi-host** — failover, round-robin, parallel
- **Circuit breaker** — автоматическое обнаружение сбоев и восстановление
- **Асинхронность через Fibers** — неблокирующие запросы с Revolt event loop
- **Middleware pipeline** — расширяемая обработка запросов/ответов
- **Несколько методов авторизации** — Bearer, API Key, Basic
- **Типизированные запросы** — интерфейсы на основе ISP с маппингом ответов

## Требования

- PHP 8.4+
- Symfony 7.4+ | 8.0+
- Guzzle 7.9+

## Установка

```bash
composer require deeep/service-client-bundle
```

Зарегистрируйте бандл в `config/bundles.php`:

```php
return [
    // ...
    Deeep\ServiceClient\ServiceClientBundle::class => ['all' => true],
];
```

## Конфигурация

```php
<?php
// config/packages/deeep_service_client.php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'deeep_service_client' => [
        'defaults' => [
            'timeout' => [
                'connect' => 5.0,
                'request' => 30.0,
            ],
            'retry' => [
                'enabled' => true,
                'max_attempts' => 3,
                'delay' => 1000,
                'multiplier' => 2.0,
                'jitter' => 0.1,
            ],
        ],

        'services' => [
            'my_api' => [
                'host' => '%env(resolve:MY_API_HOST)%',
                'auth' => [
                    'type' => 'bearer',
                    'credentials' => [
                        'token' => '%env(resolve:MY_API_TOKEN)%',
                    ],
                ],
            ],

            'resilient_api' => [
                'hosts' => [
                    'strategy' => 'failover',
                    'list' => [
                        ['url' => '%env(resolve:API_PRIMARY)%'],
                        ['url' => '%env(resolve:API_BACKUP)%'],
                    ],
                ],
            ],
        ],
    ],
]);
```

## Использование

### Типизированный запрос (рекомендуется)

```php
use Deeep\ServiceClient\Contract\AuthRequiredInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Request\AbstractRequest;

/**
 * @implements MappableRequestInterface<User>
 */
final readonly class GetUserRequest extends AbstractRequest implements
    AuthRequiredInterface,
    MappableRequestInterface
{
    public function __construct(
        private int $userId,
    ) {}

    public function getService(): string
    {
        return 'my_api';
    }

    public function getMethod(): HttpMethod
    {
        return HttpMethod::GET;
    }

    public function getUri(): string
    {
        return "/users/{$this->userId}";
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function mapResponse(ResponseInterface $response): User
    {
        $data = $response->toArray();

        return new User($data['id'], $data['name'], $data['email']);
    }
}

// Использование
$request = new GetUserRequest(123);
$response = $httpClient->send($request);
$user = $response->getData(); // User
```

### POST-запрос с телом

```php
use Deeep\ServiceClient\Contract\AuthRequiredInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Enum\HttpMethod;
use Deeep\ServiceClient\Request\AbstractRequest;

/**
 * @implements MappableRequestInterface<User>
 */
final readonly class CreateUserRequest extends AbstractRequest implements
    AuthRequiredInterface,
    MappableRequestInterface
{
    public function __construct(
        private string $name,
        private string $email,
    ) {}

    public function getService(): string
    {
        return 'my_api';
    }

    public function getMethod(): HttpMethod
    {
        return HttpMethod::POST;
    }

    public function getUri(): string
    {
        return '/users';
    }

    /**
     * @return array{name: string, email: string}
     */
    public function getBody(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
        ];
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function mapResponse(ResponseInterface $response): User
    {
        $data = $response->toArray();

        return new User($data['id'], $data['name'], $data['email']);
    }
}
```

### Request Builder (быстрые запросы)

```php
$request = $requestBuilder
    ->service('my_api')
    ->get('/users')
    ->query(['limit' => 10])
    ->build();

$response = $httpClient->send($request);
$users = $response->toArray();
```

Builder иммутабелен — каждый метод возвращает новый экземпляр:

```php
$base = $requestBuilder->service('api')->header('X-Tenant', 'acme');
$request1 = $base->get('/users')->build();
$request2 = $base->get('/orders')->build();  // Оба имеют заголовок X-Tenant
```

### Асинхронные запросы

```php
// Запуск нескольких запросов
$results = [];
foreach ($userIds as $id) {
    $results[$id] = $httpClient->sendAsync(new GetUserRequest($id));
}

// Ожидание всех
$responses = $httpClient->await(...$results);

foreach ($responses as $id => $response) {
    $users[$id] = $response->getData();
}
```

### Колбэки

```php
$httpClient->sendAsync(
    $request,
    onResponse: fn($response) => $this->process($response),
    onError: fn($e) => $this->logger->error($e->getMessage()),
);
```

### Колбэки для ответов с ошибками

Используйте `onErrorResponse()` для отдельной обработки 4xx/5xx ответов:

```php
$result = $httpClient->sendAsync($request);

$result
    ->then(fn($response) => $this->handleSuccess($response))
    ->onErrorResponse(fn($response) => $this->handleApiError($response))
    ->then(null, fn($e) => $this->handleNetworkError($e));

$response = $result->await();
```

- `then($onSuccess)` — вызывается для 2xx ответов
- `onErrorResponse($callback)` — вызывается для 4xx/5xx ответов с телом
- `then(null, $onError)` — вызывается для сетевых ошибок (timeout, connection failed)

## Интерфейсы запросов (ISP)

| Интерфейс | Назначение |
|-----------|------------|
| `RequestInterface` | Базовый запрос (service, method, uri, headers, query, body) |
| `AuthRequiredInterface` | Маркер: запрос требует аутентификации |
| `ConfigurableRequestInterface` | Переопределение timeout/retry для конкретного запроса |
| `MappableRequestInterface<T>` | Кастомный маппинг ответа в тип T |
| `ErrorMappableRequestInterface<E>` | Кастомный маппинг ответа с ошибкой (4xx/5xx) в тип E |

Также доступен `BaseRequest` — базовый класс с дефолтными реализациями `getHeaders()`, `getQuery()`, `getBody()`.

### Обработка ответов с ошибками

Реализуйте `ErrorMappableRequestInterface` для кастомного маппинга ответов с ошибками (4xx/5xx):

```php
use Deeep\ServiceClient\Contract\ErrorMappableRequestInterface;
use Deeep\ServiceClient\Contract\MappableRequestInterface;
use Deeep\ServiceClient\Contract\ResponseInterface;
use Deeep\ServiceClient\Request\AbstractRequest;

/**
 * @implements MappableRequestInterface<User>
 * @implements ErrorMappableRequestInterface<ApiError>
 */
final readonly class GetUserRequest extends AbstractRequest implements
    MappableRequestInterface,
    ErrorMappableRequestInterface
{
    // ... getService(), getMethod(), getUri()

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function mapResponse(ResponseInterface $response): User
    {
        $data = $response->toArray();

        return new User($data['id'], $data['name'], $data['email']);
    }

    /**
     * @param ResponseInterface<mixed> $response
     */
    public function mapErrorResponse(ResponseInterface $response): ApiError
    {
        $data = $response->toArray();

        return new ApiError($data['code'], $data['message']);
    }
}
```

## Стратегии Multi-Host

### Failover

Пробует хосты по порядку, переключается при 5xx или сетевой ошибке:

```php
'services' => [
    'api' => [
        'hosts' => [
            'strategy' => 'failover',
            'list' => [
                ['url' => 'https://primary.example.com'],
                ['url' => 'https://backup.example.com'],
            ],
        ],
    ],
],
```

### Round-Robin

Распределяет нагрузку между хостами:

```php
'services' => [
    'api' => [
        'hosts' => [
            'strategy' => 'round_robin',
            'list' => [
                ['url' => 'https://node1.example.com'],
                ['url' => 'https://node2.example.com'],
                ['url' => 'https://node3.example.com'],
            ],
        ],
    ],
],
```

### Parallel

Отправляет на все хосты, возвращает первый успешный ответ:

```php
'services' => [
    'api' => [
        'hosts' => [
            'strategy' => 'parallel',
            'list' => [
                ['url' => 'https://fast.example.com'],
                ['url' => 'https://slow.example.com'],
            ],
        ],
    ],
],
```

## Конфигурация Retry

```php
'defaults' => [
    'retry' => [
        'enabled' => true,
        'max_attempts' => 3,           // Всего попыток (1 начальная + 2 повтора)
        'delay' => 1000,               // Начальная задержка в мс
        'multiplier' => 2.0,           // Экспоненциальный множитель
        'max_delay' => 30000,          // Максимальная задержка в мс
        'jitter' => 0.1,               // Случайный разброс (0-1)
        'retry_on' => [429, 502, 503, 504],
        'retry_on_methods' => ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'],
        'respect_retry_after' => true,
    ],
],
```

## Типы аутентификации

### Bearer Token

```php
'services' => [
    'api' => [
        'host' => '%env(resolve:API_HOST)%',
        'auth' => [
            'type' => 'bearer',
            'credentials' => [
                'token' => '%env(resolve:API_TOKEN)%',
            ],
        ],
    ],
],
```

### API Key

```php
'services' => [
    'api' => [
        'host' => '%env(resolve:API_HOST)%',
        'auth' => [
            'type' => 'api_key',
            'credentials' => [
                'header' => 'X-Api-Key',  // По умолчанию: Api-Key
                'token' => '%env(resolve:API_KEY)%',
            ],
        ],
    ],
],
```

### Basic Auth

```php
'services' => [
    'api' => [
        'host' => '%env(resolve:API_HOST)%',
        'auth' => [
            'type' => 'basic',
            'credentials' => [
                'username' => '%env(resolve:API_USER)%',
                'password' => '%env(resolve:API_PASS)%',
            ],
        ],
    ],
],
```

## Middleware Pipeline

Запросы проходят через цепочку middleware в порядке приоритета:

```
Request → Auth(100) → Retry(90) → Logging(80) → CircuitBreaker(60) → MultiHost(10) → Transport
```

| Приоритет | Middleware | Назначение |
|-----------|------------|------------|
| 100 | AuthMiddleware | Добавляет Authorization header |
| 90 | RetryMiddleware | Повторы с exponential backoff |
| 80 | LoggingMiddleware | Логирование запросов/ответов |
| 60 | CircuitBreakerMiddleware | Защита от каскадных сбоев |
| 10 | MultiHostMiddleware | Failover/round-robin/parallel |

Подробнее: [docs/ru/middleware.md](docs/ru/middleware.md)

## Документация

- [Конфигурация](docs/ru/configuration.md)
- [Middleware](docs/ru/middleware.md)
- [Multi-Host](docs/ru/multi-host.md)

## Лицензия

BSD-3-Clause
