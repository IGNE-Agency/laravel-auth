<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A change of a user's email address was requested. The new address still confirms it.
 */
final class EmailChangeRequested
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $newEmail,
        public readonly ?Authenticatable $requestedBy,
    ) {}
}
