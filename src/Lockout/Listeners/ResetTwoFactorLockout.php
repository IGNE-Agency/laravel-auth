<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Listeners;

use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/**
 * Starts the two-factor lockout over once the user passes the challenge, with
 * a code or a recovery code.
 */
final class ResetTwoFactorLockout
{
    public function __construct(private readonly Lockout $lockout) {}

    public function handle(ValidTwoFactorAuthenticationCodeProvided $event): void
    {
        if ($event->user instanceof Authenticatable) {
            $this->lockout->reset($event->user, LockoutMethod::TwoFactor);
        }
    }
}
