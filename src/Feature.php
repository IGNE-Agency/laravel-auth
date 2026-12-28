<?php

declare(strict_types=1);

namespace Igne\Auth;

/**
 * The package's features, by the key that names them in the config.
 *
 * @api
 */
enum Feature: string
{
    case MagicLink = 'magic_link';
    case TwoFactor = 'two_factor';
    case PasswordReset = 'password_reset';
    case PasswordUpdate = 'password_update';
    case Sessions = 'sessions';
    case Registration = 'registration';
    case EmailVerification = 'email_verification';
    case EmailChange = 'email_change';
    case AccountDeletion = 'account_deletion';
    case NewDeviceNotification = 'new_device_notification';
}
