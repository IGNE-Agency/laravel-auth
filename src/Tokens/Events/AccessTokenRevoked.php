<?php

declare(strict_types=1);

namespace Igne\Auth\Tokens\Events;

use Illuminate\Contracts\Auth\Authenticatable;

final class AccessTokenRevoked
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $tokenId,
        public readonly string $reason,
    ) {}
}
