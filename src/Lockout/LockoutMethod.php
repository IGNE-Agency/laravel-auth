<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout;

/**
 * A way of proving identity that locks after too many failures in a row. Each
 * method counts on its own.
 */
enum LockoutMethod: string
{
    /**
     * A typed code from an email. The link token in the same mail doesn't
     * count.
     */
    case EmailCode = 'email_code';

    /**
     * Authenticator app codes and recovery codes count together.
     */
    case TwoFactor = 'two_factor';

    /**
     * The lock only stops devices the account didn't log in on with its
     * password before, so it can't be used to lock the owner out.
     */
    case Password = 'password';
}
