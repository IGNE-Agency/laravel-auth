<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A web session of a user was revoked. The session is identified by the
 * SHA-256 hash of its id, never by the id itself. The reason is "revoked" when
 * the user revoked it on the sessions endpoint.
 */
final class SessionRevoked
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $sessionHash,
        public readonly string $reason = 'revoked',
    ) {}
}
