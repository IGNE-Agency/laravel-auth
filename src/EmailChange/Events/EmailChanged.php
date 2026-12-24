<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A user's new email address was confirmed and is now theirs.
 */
final class EmailChanged
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $oldEmail,
        public readonly string $newEmail,
    ) {}
}
