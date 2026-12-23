<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens;

/**
 * The outcome of consuming a typed emailed code.
 */
enum ConsumeEmailTokenResult
{
    /**
     * The code was correct and its token is now used up.
     */
    case Ok;

    /**
     * The user has no unused, unexpired token with a code for the purpose, or
     * another request used it first.
     */
    case NotFound;

    /**
     * The code did not match. It counts as a failed attempt for the token and
     * towards the lockout.
     */
    case Incorrect;

    /**
     * The token had too many failed attempts and no longer works.
     */
    case TooManyAttempts;

    /**
     * Typed codes are locked for the user after too many failures in a row,
     * so no code is checked until the lock ends.
     */
    case Locked;

    /**
     * The token only works on the device that asked for it, and the code was
     * typed on another one. The code is not checked and nothing counts, so
     * the answer reveals nothing about the code.
     */
    case OtherDevice;
}
