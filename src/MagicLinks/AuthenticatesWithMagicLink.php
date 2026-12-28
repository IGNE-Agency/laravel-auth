<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks;

use Igne\Auth\EmailTokens\InteractsWithEmailTokens;

/**
 * The default implementation of the MagicLinkAuthenticatable contract.
 */
trait AuthenticatesWithMagicLink
{
    use InteractsWithEmailTokens;

    /**
     * Determine whether the user can log in with a magic link right now.
     * Override it to limit magic links to some users, e.g. to users without
     * a password.
     */
    public function canAuthenticateWithMagicLink(): bool
    {
        return true;
    }
}
