<?php

declare(strict_types=1);

namespace Igne\Auth\Http;

/**
 * The stable "code" values of the package's error responses.
 */
enum ErrorCode: string
{
    case PasswordUnavailable = 'password_unavailable';
    case MagicLinkUnavailable = 'magic_link_unavailable';
    case MagicLinkOtherDevice = 'magic_link_other_device';
    case TwoFactorSetupRequired = 'two_factor_setup_required';
    case TwoFactorRequired = 'two_factor_required';
    case CurrentSession = 'current_session';
    case IdentityConfirmationRequired = 'identity_confirmation_required';
    case EmailUnverified = 'email_unverified';
    case AccountSuspended = 'account_suspended';
}
