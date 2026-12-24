<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Actions;

use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\Events\TwoFactorAuthenticationReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Resets the two-factor authentication of a user who lost their
 * authenticator, and logs them out everywhere. They set it up again when
 * they next log in.
 */
final class ResetTwoFactorAuthentication
{
    public function __construct(
        private readonly DisableTwoFactorAuthentication $disableTwoFactorAuthentication,
        private readonly LogOutEverywhere $logOutEverywhere,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  Authenticatable|null  $resetBy  the admin, or null from the console
     */
    public function __invoke(TwoFactorAuthenticatable $user, ?Authenticatable $resetBy = null): void
    {
        $this->logOutEverywhere->execute($user, 'two_factor_reset', fn () => ($this->disableTwoFactorAuthentication)($user));

        $this->events->dispatch(new TwoFactorAuthenticationReset($user, $resetBy, Date::now()));
    }
}
