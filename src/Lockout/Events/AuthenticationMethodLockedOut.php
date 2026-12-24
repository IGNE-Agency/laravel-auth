<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Events;

use Carbon\CarbonInterface;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A method locked for a user after too many failures in a row.
 */
final class AuthenticationMethodLockedOut
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly LockoutMethod $method,
        public readonly CarbonInterface $lockedUntil,
    ) {}
}
