<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Http\Requests;

use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;

/**
 * Fortify's two-factor challenge request, which refuses the challenge while
 * two-factor codes are locked for the challenged user, and takes a recovery
 * code typed in small letters or with spaces around it. The package binds it in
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

    /**
     * Get the user's recovery code that matches the submitted one, ignoring
     * case and surrounding spaces: people copy the codes by hand.
     */
    public function validRecoveryCode(): ?string
    {
        $submittedCode = $this->input('recovery_code');

        if (! is_string($submittedCode) || trim($submittedCode) === '') {
            return null;
        }

        $user = $this->challengedUser();
        $recoveryCodes = is_object($user) && method_exists($user, 'recoveryCodes') ? $user->recoveryCodes() : [];
        $normalizedCode = mb_strtoupper(trim($submittedCode));

        foreach (is_array($recoveryCodes) ? $recoveryCodes : [] as $recoveryCode) {
            if (is_string($recoveryCode) && hash_equals(mb_strtoupper($recoveryCode), $normalizedCode)) {
                $this->session()->forget('login.id');

                return $recoveryCode;
            }
        }

        return null;
    }
}
