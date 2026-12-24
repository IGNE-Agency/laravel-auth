<?php

declare(strict_types=1);

namespace Igne\Auth\Tokens;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Tells whether an access token went unused for longer than
 * "authentication.expiration.access_token.idle_minutes" (null for no limit).
 */
final class AccessTokenIdleTimeout
{
    public static function isIdle(?CarbonInterface $lastUsedAt, ?CarbonInterface $createdAt): bool
    {
        if (config('authentication.expiration.access_token.idle_minutes') === null) {
            return false;
        }

        $lastActivity = $lastUsedAt ?? $createdAt;

        return $lastActivity === null
            || $lastActivity->lessThanOrEqualTo(Date::now()->subMinutes(config()->integer('authentication.expiration.access_token.idle_minutes')));
    }
}
