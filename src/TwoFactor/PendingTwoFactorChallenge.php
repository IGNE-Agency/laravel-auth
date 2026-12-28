<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\Contexts\Context;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;

/**
 * The login that waits for the two-factor challenge, in the session keys
 * Fortify's challenge reads ("login.id", "login.remember"), plus the context
 * it started in. The challenge route of another context drops it, so a
 * pending login never resolves to a user of another model with the same id.
 */
final class PendingTwoFactorChallenge
{
    /**
     * The session key of the context the challenge started in.
     */
    public const string CONTEXT_KEY = 'authentication.login_context';

    public static function start(Session $session, Authenticatable $user, Context $context, bool $remember): void
    {
        $session->put([
            'login.id' => $user->getAuthIdentifier(),
            'login.remember' => $remember,
            self::CONTEXT_KEY => $context->name,
        ]);
    }

    /**
     * Record the context of a challenge Fortify started.
     */
    public static function belongTo(Session $session, Context $context): void
    {
        if ($session->has('login.id')) {
            $session->put(self::CONTEXT_KEY, $context->name);
        }
    }

    public static function exists(Session $session): bool
    {
        return $session->has('login.id');
    }

    /**
     * Drop a pending challenge that started in another context, or whose
     * context is unknown.
     */
    public static function forgetIfForeign(Session $session, Context $context): void
    {
        if ($session->has('login.id') && $session->get(self::CONTEXT_KEY) !== $context->name) {
            $session->forget(['login.id', 'login.remember', self::CONTEXT_KEY]);
        }
    }
}
