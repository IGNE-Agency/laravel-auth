<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;

/**
 * When the user last confirmed their identity, kept in their session (the
 * header session in token mode). An explicit login counts as a confirmation,
 * and so does Fortify's confirm-password route, which writes the same key. A
 * session restored from a "remember me" cookie doesn't.
 */
final class IdentityConfirmation
{
    /**
     * The session key, the one Fortify's and Laravel's password confirmation
     * use.
     */
    public const string SESSION_KEY = 'auth.password_confirmed_at';

    public function __construct(private readonly Repository $config) {}

    public function record(Session $session): void
    {
        $session->put(self::SESSION_KEY, Date::now()->getTimestamp());
    }

    /**
     * Determine whether the identity was confirmed within the window:
     * "auth.password_timeout" seconds unless given.
     */
    public function isRecent(Session $session, ?int $seconds = null): bool
    {
        $confirmedAt = $session->get(self::SESSION_KEY);

        if (! is_numeric($confirmedAt)) {
            return false;
        }

        $seconds ??= $this->config->integer('auth.password_timeout', 10800);

        return Date::now()->getTimestamp() - (int) $confirmedAt < $seconds;
    }
}
