<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The session is identified by a hash of its id, never by the id itself.
 */
final class SessionRevoked
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $sessionHash,
        public readonly string $reason = 'revoked',
    ) {}
}
