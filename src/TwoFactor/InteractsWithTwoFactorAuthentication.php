<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Laravel\Fortify\TwoFactorAuthenticatable;
use LogicException;

/**
 * The default implementation of the TwoFactorAuthenticatable contract. It
 * includes Fortify's TwoFactorAuthenticatable trait, which handles the TOTP
 * secret and the recovery codes.
 */
trait InteractsWithTwoFactorAuthentication
{
    use TwoFactorAuthenticatable;

    /**
     * Determine whether the user must set up two-factor authentication before
     * they can use the app: when the current context offers it and its
     * "two_factor.required" option says so, by default. Override it to
     * require it from some users only.
     */
    public function requiresTwoFactorAuthentication(): bool
    {
        $context = Container::getInstance()->make(Contexts::class)->current();

        return $context->hasFeature(Feature::TwoFactor) && $context->booleanOption(Feature::TwoFactor, 'required', true);
    }

    /**
     * Determine whether the user still has to set up two-factor
     * authentication: requiresTwoFactorAuthentication() requires it and the
     * user hasn't enabled it yet.
     */
    public function mustSetUpTwoFactorAuthentication(): bool
    {
        return $this->requiresTwoFactorAuthentication()
            && ! $this->hasEnabledTwoFactorAuthentication();
    }

    /**
     * Get the devices the user verified two-factor authentication on, as the
     * model in the current context's "two_factor.model" option.
     *
     * @return MorphMany<TrustedDevice, $this>
     */
    public function trustedDevices(): MorphMany
    {
        $model = Container::getInstance()->make(Contexts::class)->current()->stringOption(Feature::TwoFactor, 'model', TrustedDevice::class);

        if (! is_a($model, TrustedDevice::class, true)) {
            throw new LogicException("The trusted device model [{$model}] must extend [".TrustedDevice::class.'].');
        }

        return $this->morphMany($model, 'authenticatable');
    }
}
