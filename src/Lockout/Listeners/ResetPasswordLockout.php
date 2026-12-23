<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Listeners;

use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Starts the password lockout over after a password reset: the reset link
 * proved the user owns the address, so the new password works on every
 * device right away.
 */
final class ResetPasswordLockout
{
    public function __construct(private readonly Lockout $lockout) {}

    public function handle(PasswordReset $event): void
    {
        $this->lockout->reset($event->user, LockoutMethod::Password);
    }
}
