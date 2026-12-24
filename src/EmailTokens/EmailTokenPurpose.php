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
    case MagicLink = 'magic_link';

    case Confirmation = 'confirmation';

    case EmailVerification = 'email_verification';

    case EmailChange = 'email_change';

    case EmailChangeRevert = 'email_change_revert';
}
