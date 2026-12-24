<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

/**
 * The factors a user proved during a request.
 */
enum AuthenticationMethod: string
{
    case Password = 'password';
    case MagicLink = 'magic_link';
    case Totp = 'totp';
    case RecoveryCode = 'recovery_code';
    case VerificationLink = 'verification_link';
}
