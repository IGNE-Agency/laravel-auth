<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A confirmed change of a user's email address was undone from the old address.
 */
final class EmailChangeReverted
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $restoredEmail,
        public readonly string $revertedEmail,
    ) {}
}
