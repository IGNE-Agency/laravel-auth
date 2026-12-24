<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A user deleted their own account. The user may no longer exist in the
 * database; the object holds what it held before the deletion.
 */
final class AccountDeleted
{
    public function __construct(public readonly Authenticatable $user) {}
}
