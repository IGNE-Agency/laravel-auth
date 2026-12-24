<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The suspension of an account was lifted before its end.
 */
final class AccountSuspensionLifted
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly ?Authenticatable $liftedBy,
    ) {}
}
