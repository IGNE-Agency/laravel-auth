<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens;

/**
 * The outcome of consuming a typed emailed code.
 */
enum ConsumeEmailTokenResult
{
    case Ok;

    /**
     * Also when another request used the token first.
     */
    case NotFound;

    case Incorrect;

    case TooManyAttempts;

    case Locked;

    /**
     * The code is not checked and nothing counts, so the answer reveals
     * nothing about the code.
     */
    case OtherDevice;
}
