<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Config;

final class ServiceClientConfigKey
{
    public const string DEFAULTS = 'defaults';
    public const string SERVICES = 'services';

    public const string ENABLED = 'enabled';
    public const string TIMEOUT = 'timeout';

    public const string CONNECT = 'connect';
    public const string REQUEST = 'request';

    public const string RETRY = 'retry';
    public const string MAX_ATTEMPTS = 'max_attempts';
    public const string DELAY = 'delay';
    public const string MULTIPLIER = 'multiplier';
    public const string MAX_DELAY = 'max_delay';
    public const string JITTER = 'jitter';
    public const string RETRY_ON = 'retry_on';
    public const string RETRY_ON_METHODS = 'retry_on_methods';
    public const string RESPECT_RETRY_AFTER = 'respect_retry_after';

    public const string LOGGING = 'logging';
    public const string LEVEL = 'level';
    public const string LOG_BODY = 'log_body';
    public const string MAX_BODY_LENGTH = 'max_body_length';
    public const string SENSITIVE_HEADERS = 'sensitive_headers';

    public const string CIRCUIT_BREAKER = 'circuit_breaker';
    public const string FAILURE_THRESHOLD = 'failure_threshold';
    public const string OPEN_TIMEOUT = 'open_timeout';
    public const string HALF_OPEN_REQUESTS = 'half_open_requests';

    public const string HOSTS = 'hosts';
    public const string HOST = 'host';
    public const string LIST = 'list';
    public const string STRATEGY = 'strategy';
    public const string MODE = 'mode';
    public const string HEALTH_CHECK = 'health_check';
    public const string URL = 'url';
    public const string PROXY = 'proxy';
    public const string WEIGHT = 'weight';
    public const string HEALTHY = 'healthy';

    public const string INTERVAL = 'interval';
    public const string PATH = 'path';

    public const string AUTH = 'auth';
    public const string TYPE = 'type';
    public const string CREDENTIALS = 'credentials';

    public const string HOST_STRATEGY_FAILOVER = 'failover';
    public const string HOST_STRATEGY_ROUND_ROBIN = 'round_robin';
    public const string HOST_STRATEGY_PARALLEL = 'parallel';

    public const string AUTH_TYPE_BEARER = 'bearer';
    public const string AUTH_TYPE_BASIC = 'basic';
    public const string AUTH_TYPE_API_KEY = 'api_key';

    public const string MODE_FIRST = 'first';
    public const string MODE_ALL = 'all';
}
