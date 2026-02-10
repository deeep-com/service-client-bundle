<?php
declare(strict_types=1);

namespace Deeep\ServiceClient\Request;

use Deeep\ServiceClient\Contract\AuthRequiredInterface;

readonly class AuthenticatedRequest extends Request implements AuthRequiredInterface
{
}
