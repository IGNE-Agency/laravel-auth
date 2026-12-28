<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A pending change of a user's email address was cancelled from the old address, before the new one confirmed it.
 */
final class EmailChangeCancelled
{
    public function __construct(
        public readonly Authenticatable $user,
    ) {}
}
