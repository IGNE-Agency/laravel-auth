<?php

declare(strict_types=1);

namespace Igne\Auth\Http\Requests;

use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;

/**
 * Fortify's two-factor challenge request, which refuses the challenge while
 * two-factor codes are locked for the challenged user. The package binds it in
 * place of Fortify's, so the challenge of every context, Nova's included, and
 * the step-up check the lock before any code.
 */
final class TwoFactorLoginRequest extends FortifyTwoFactorLoginRequest
{
    /**
     * Get the challenged user, or answer 429 with Retry-After while
     * two-factor codes are locked for them.
     *
     * @throws ThrottleRequestsException
     */
    public function challengedUser(): mixed
    {
        $user = parent::challengedUser();

        $lockedUntil = $user instanceof Authenticatable
            ? $this->container->make(Lockout::class)->lockedUntil($user, LockoutMethod::TwoFactor)
            : null;

        if ($lockedUntil !== null) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, [
                'Retry-After' => max(1, $lockedUntil->getTimestamp() - Date::now()->getTimestamp()),
            ]);
        }

        return $user;
    }
}
