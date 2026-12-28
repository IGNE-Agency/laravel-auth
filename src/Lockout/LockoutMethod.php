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
     * A code from an email (a magic link or a confirmation code), typed in.
     * The link token in the same mail doesn't count.
     */
    case EmailCode = 'email_code';
}
