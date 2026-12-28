<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange;

use Igne\Auth\EmailChange\Listeners\FlagEmailChangeRevertTokens;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/**
 * Changing the email address.
 */
final class EmailChangeServiceProvider extends ServiceProvider
{
    /**
     * So using an open "this wasn't me" link also resets two-factor
     * authentication that changed since.
     */
    public function boot(Dispatcher $events): void
    {
        $events->listen([
            TwoFactorAuthenticationEnabled::class,
            TwoFactorAuthenticationConfirmed::class,
            TwoFactorAuthenticationDisabled::class,
            RecoveryCodesGenerated::class,
        ], FlagEmailChangeRevertTokens::class);
    }
}
