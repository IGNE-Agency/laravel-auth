<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Events;

use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * An account was suspended and logged out everywhere.
 */
final class AccountSuspended
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly AccountSuspension $suspension,
        public readonly ?Authenticatable $suspendedBy,
    ) {}
}
