<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens;

/**
 * What an emailed token is for. A token only works for the purpose it was
 * issued for, so a magic link can't confirm an identity or verify an email
 * address, and the reverse.
 */
enum EmailTokenPurpose: string
{
    /**
     * Logging in: the typed code as the "password", or the link's token.
     */
    case MagicLink = 'magic_link';

    /**
     * Confirming the identity of a logged-in user, as the "password" on the
     * confirm-password route.
     */
    case Confirmation = 'confirmation';

    /**
     * Verifying the email address of a new account.
     */
    case EmailVerification = 'email_verification';

    /**
     * Confirming a new email address.
     */
    case EmailChange = 'email_change';

    /**
     * Undoing an email change from the old address.
     */
    case EmailChangeRevert = 'email_change_revert';
}
