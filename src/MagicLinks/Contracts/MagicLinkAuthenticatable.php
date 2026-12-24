<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Contracts;

use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;

/**
 * A user that can log in with an emailed code or link. The model must be
 * notifiable to receive the mails.
 */
interface MagicLinkAuthenticatable extends HasEmailTokens
{
    public function canAuthenticateWithMagicLink(): bool;
}
