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
 * The default implementation of the TwoFactorAuthenticatable contract.
 */
trait InteractsWithTwoFactorAuthentication
{
    use TwoFactorAuthenticatable;

    /**
     * Override it to require two-factor authentication from some users only.
     */
    public function requiresTwoFactorAuthentication(): bool
    {
        $context = Container::getInstance()->make(Contexts::class)->current();

        return $context->hasFeature(Feature::TwoFactor) && $context->booleanOption(Feature::TwoFactor, 'required', true);
    }

    public function mustSetUpTwoFactorAuthentication(): bool
    {
        return $this->requiresTwoFactorAuthentication()
            && ! $this->hasEnabledTwoFactorAuthentication();
    }

    /**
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
