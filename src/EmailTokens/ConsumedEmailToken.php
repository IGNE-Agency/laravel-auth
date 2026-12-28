<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens;

use Igne\Auth\EmailTokens\Models\EmailToken;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A link token that was just used up, with its user as the user provider
 * retrieved them.
 */
final readonly class ConsumedEmailToken
{
    public function __construct(
        public EmailToken $emailToken,
        public Authenticatable $user,
    ) {}
}
