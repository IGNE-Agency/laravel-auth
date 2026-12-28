<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\Contexts\Context;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;

/**
 * The login that waits for the two-factor challenge, with the context it
 * started in. The challenge route of another context drops it, so a pending
 * login never resolves to a user of another model with the same id. It also
 * keeps a fingerprint of the user's password, so a password change ends the
 * logins that wait for the challenge on other devices.
 *
 * @api
 */
final class PendingTwoFactorChallenge
{
    public const string CONTEXT_KEY = 'authentication.login_context';

    private const string PASSWORD_KEY = 'authentication.login_password';

    private const string STEP_UP_KEY = 'authentication.login_step_up';

    public static function start(Session $session, Authenticatable $user, Context $context, bool $remember): void
    {
        $session->put([
            'login.id' => $user->getAuthIdentifier(),
            'login.remember' => $remember,
            self::CONTEXT_KEY => $context->name,
            self::PASSWORD_KEY => self::passwordFingerprint($user),
            self::STEP_UP_KEY => false,
        ]);
    }

    /**
     * A logged-in user passes the challenge again, so there is no login to
     * finish.
     */
    public static function startStepUp(Session $session, Authenticatable $user, Context $context): void
    {
        self::start($session, $user, $context, false);

        $session->put(self::STEP_UP_KEY, true);
    }

    public static function belongTo(Session $session, Context $context, Authenticatable $user): void
    {
        if ($session->has('login.id')) {
            $session->put([
                self::CONTEXT_KEY => $context->name,
                self::PASSWORD_KEY => self::passwordFingerprint($user),
                self::STEP_UP_KEY => false,
            ]);
        }
    }

    /**
     * Whether a login waits for the challenge, not a step-up after a wrong
     * code.
     */
    public static function isLogin(Session $session): bool
    {
        return $session->has('login.id') && $session->get(self::STEP_UP_KEY) !== true;
    }

    /**
     * A challenge whose context is unknown is dropped too.
     */
    public static function forgetIfForeign(Session $session, Context $context): void
    {
        if ($session->has('login.id') && $session->get(self::CONTEXT_KEY) !== $context->name) {
            self::forget($session);
        }
    }

    public static function passwordChangedSinceStart(Session $session, Authenticatable $user): bool
    {
        $startFingerprint = $session->get(self::PASSWORD_KEY);

        return ! \is_string($startFingerprint) || ! hash_equals($startFingerprint, self::passwordFingerprint($user));
    }

    public static function forget(Session $session): void
    {
        $session->forget(['login.id', 'login.remember', self::CONTEXT_KEY, self::PASSWORD_KEY, self::STEP_UP_KEY]);
    }

    /**
     * A hash of the hash, so the session never holds the password hash itself.
     */
    private static function passwordFingerprint(Authenticatable $user): string
    {
        return hash('sha256', (string) $user->getAuthPassword());
    }
}
