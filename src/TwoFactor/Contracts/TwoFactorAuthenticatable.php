<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Contracts;

use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A user that can have TOTP two-factor authentication.
 *
 * @api
 */
interface TwoFactorAuthenticatable extends Authenticatable
{
    public function requiresTwoFactorAuthentication(): bool;

    /**
     * The user requires two-factor authentication and hasn't enabled it yet.
     */
    public function mustSetUpTwoFactorAuthentication(): bool;

    /**
     * Untyped, because Fortify's TwoFactorAuthenticatable trait implements it.
     *
     * @return bool
     */
    public function hasEnabledTwoFactorAuthentication();

    /**
     * @return MorphMany<TrustedDevice, covariant Model>
     */
    public function trustedDevices(): MorphMany;
}
