<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Contracts;

use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;

/**
 * A user that can log in with a magic link: an emailed code or link. The
 * AuthenticatesWithMagicLink trait gives the default implementation. The
 * model must be notifiable to receive the mails.
 */
interface MagicLinkAuthenticatable extends HasEmailTokens
{
    /**
     * Determine whether the user can log in with an emailed code right now.
     */
    public function canAuthenticateWithMagicLink(): bool;
}
