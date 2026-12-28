<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Http\Requests;

use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Suspension\EnsureNotSuspended;
use Igne\Auth\Suspension\Exceptions\AccountSuspendedException;
use Igne\Auth\TwoFactor\PendingTwoFactorChallenge;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;

/**
 * Bound in place of Fortify's request, so every challenge checks before any
 * code that the login may still finish: the password didn't change since it
 * started, the account isn't suspended, and two-factor codes aren't locked.
 */
final class TwoFactorLoginRequest extends FortifyTwoFactorLoginRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:255'],
            'recovery_code' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @throws HttpResponseException
     * @throws AccountSuspendedException
     * @throws ThrottleRequestsException
     */
    public function challengedUser(): mixed
    {
        if ($this->challengedUser !== null) {
            return $this->challengedUser;
        }

        $user = parent::challengedUser();

        if (! $user instanceof Authenticatable) {
            return $user;
        }

        $this->ensureLoginMayFinish($user);
        $this->ensureCodesNotLocked($user);

        return $user;
    }

    /**
     * @throws HttpResponseException
     * @throws AccountSuspendedException
     */
    private function ensureLoginMayFinish(Authenticatable $user): void
    {
        if (PendingTwoFactorChallenge::passwordChangedSinceStart($this->session(), $user)) {
            PendingTwoFactorChallenge::forget($this->session());

            throw new HttpResponseException($this->container->make(FailedTwoFactorLoginResponse::class)->toResponse($this));
        }

        try {
            $this->container->make(EnsureNotSuspended::class)($user);
        } catch (AccountSuspendedException $exception) {
            PendingTwoFactorChallenge::forget($this->session());

            throw $exception;
        }
    }

    /**
     * @throws ThrottleRequestsException
     */
    private function ensureCodesNotLocked(Authenticatable $user): void
    {
        $lockedUntil = $this->container->make(Lockout::class)->lockedUntil($user, LockoutMethod::TwoFactor);

        if ($lockedUntil !== null) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, [
                'Retry-After' => max(1, $lockedUntil->getTimestamp() - Date::now()->getTimestamp()),
            ]);
        }
    }

    /**
     * Ignores case and surrounding spaces: people copy the codes by hand.
     */
    public function validRecoveryCode(): ?string
    {
        // The rules let only a string or nothing through.
        $submittedCode = $this->string('recovery_code')->trim()->upper()->toString();

        if ($submittedCode === '') {
            return null;
        }

        $user = $this->challengedUser();
        $recoveryCodes = \is_object($user) && method_exists($user, 'recoveryCodes') ? $user->recoveryCodes() : [];

        $recoveryCode = collect(\is_array($recoveryCodes) ? $recoveryCodes : [])
            ->first(fn (mixed $recoveryCode): bool => \is_string($recoveryCode) && hash_equals(Str::upper($recoveryCode), $submittedCode));

        if (\is_string($recoveryCode)) {
            PendingTwoFactorChallenge::forget($this->session());

            return $recoveryCode;
        }

        return null;
    }
}
