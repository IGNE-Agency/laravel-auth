<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout;

use Igne\Auth\Lockout\Events\AuthenticationMethodLockedOut;
use Igne\Auth\Lockout\Listeners\RecordTwoFactorFailure;
use Igne\Auth\Lockout\Listeners\ResetPasswordLockout;
use Igne\Auth\Lockout\Listeners\ResetTwoFactorLockout;
use Igne\Auth\Lockout\Listeners\SendLockoutNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/**
 * Locking a factor of an account after too many wrong answers in a row.
 */
final class LockoutServiceProvider extends ServiceProvider
{
    public function boot(Dispatcher $events): void
    {
        LockoutSettings::fromConfig($this->app->make('config'));

        $events->listen(AuthenticationMethodLockedOut::class, SendLockoutNotification::class);
        $events->listen(TwoFactorAuthenticationFailed::class, RecordTwoFactorFailure::class);
        $events->listen(ValidTwoFactorAuthenticationCodeProvided::class, ResetTwoFactorLockout::class);
        $events->listen(PasswordReset::class, ResetPasswordLockout::class);
    }
}
