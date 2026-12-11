<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Listeners;

use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Counts a wrong code on the two-factor challenge towards the lockout. Fortify
 * fires the event for a wrong code and a wrong recovery code alike.
 */
final class RecordTwoFactorFailure
{
    public function __construct(private readonly Lockout $lockout) {}

    public function handle(TwoFactorAuthenticationFailed $event): void
    {
        if ($event->user instanceof Authenticatable) {
            $this->lockout->recordFailure($event->user, LockoutMethod::TwoFactor);
        }
    }
}
