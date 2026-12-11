<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange\Listeners;

use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/**
 * Notes on a user's open "this wasn't me" links that their two-factor
 * authentication changed. Someone who took the account over may have set up
 * their own; using such a link resets it.
 */
final class FlagEmailChangeRevertTokens
{
    public function handle(TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|RecoveryCodesGenerated $event): void
    {
        if ($event->user instanceof HasEmailTokens) {
            $this->flag($event->user);
        }
    }

    private function flag(HasEmailTokens $user): void
    {
        $user->emailTokens()
            ->where('purpose', EmailTokenPurpose::EmailChangeRevert)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', Date::now())
            ->whereNull('two_factor_changed_at')
            ->update(['two_factor_changed_at' => Date::now()]);
    }
}
