<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Fixtures;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;

/**
 * The factory state of a fixture model that set up and confirmed two-factor
 * authentication.
 */
trait TwoFactorFactoryStates
{
    /**
     * A user that set up and confirmed two-factor authentication.
     */
    public function withTwoFactorAuthentication(): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt((new Google2FA)->generateSecretKey()),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt((string) json_encode(
                Collection::times(8, static fn (): string => RecoveryCode::generate())->all(),
            )),
            'two_factor_confirmed_at' => Date::now(),
        ]);
    }
}
