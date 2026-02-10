<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Enum;

enum RetryDecision: string
{
    case RETRY = 'retry';
    case ABORT = 'abort';
    case PASS = 'pass';
}
