<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation;

use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\ConsumeEmailTokenResult;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\Feature;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\Passwords\Contracts\PasswordAuthenticatable;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\TwoFactorCodeLock;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use SensitiveParameter;

/**
 * Confirms the identity of a logged-in user before a sensitive action, with
 * the strongest factor they have. Wrong answers count towards the same lock
 * as at login, so a stolen session can't guess the password or code.
 */
final class ConfirmIdentity
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly TwoFactorAuthenticationProvider $twoFactor,
        private readonly Contexts $contexts,
        private readonly Lockout $lockout,
        private readonly TwoFactorCodeLock $codeLock,
    ) {}

    public function __invoke(mixed $user, #[SensitiveParameter] ?string $password = null): bool
    {
        if ($password === null || $password === '' || mb_strlen($password) > 1024) {
            return false;
        }

        return match ($this->methodFor($user)) {
            AuthenticationMethod::Password => $user instanceof PasswordAuthenticatable && $this->verifyPassword($user, $password),
            AuthenticationMethod::Totp => $user instanceof TwoFactorAuthenticatable && $this->verifyTwoFactorCode($user, $password),
            AuthenticationMethod::MagicLink => $user instanceof MagicLinkAuthenticatable && $this->consumeConfirmationCode($user, $password),
            default => false,
        };
    }

    public function methodFor(mixed $user): ?AuthenticationMethod
    {
        if ($user instanceof PasswordAuthenticatable && $user->canAuthenticateWithPassword()) {
            return AuthenticationMethod::Password;
        }

        if ($user instanceof TwoFactorAuthenticatable && $user->hasEnabledTwoFactorAuthentication()) {
            return AuthenticationMethod::Totp;
        }

        if ($user instanceof MagicLinkAuthenticatable && $user->canAuthenticateWithMagicLink() && $this->contexts->current()->hasFeature(Feature::MagicLink)) {
            return AuthenticationMethod::MagicLink;
        }

        return null;
    }

    /**
     * A right password doesn't start the count over: like a login on a known
     * device, it would open the lock for new devices.
     */
    private function verifyPassword(PasswordAuthenticatable $user, #[SensitiveParameter] string $password): bool
    {
        if ($this->lockout->lockedUntil($user, LockoutMethod::Password) !== null) {
            return false;
        }

        if ($this->users->resolve()->validateCredentials($user, ['password' => $password])) {
            return true;
        }

        $this->lockout->recordFailure($user, LockoutMethod::Password);

        return false;
    }

    /**
     * Fortify's provider rejects a code that was used before.
     */
    private function verifyTwoFactorCode(TwoFactorAuthenticatable $user, #[SensitiveParameter] string $code): bool
    {
        return $this->codeLock->run($user, fn (): bool => $this->checkTwoFactorCode($user, $code));
    }

    private function checkTwoFactorCode(TwoFactorAuthenticatable $user, #[SensitiveParameter] string $code): bool
    {
        if ($this->lockout->lockedUntil($user, LockoutMethod::TwoFactor) !== null) {
            return false;
        }

        $encryptedSecret = data_get($user, 'two_factor_secret');
        $secret = \is_string($encryptedSecret) && $encryptedSecret !== '' ? Fortify::currentEncrypter()->decrypt($encryptedSecret) : null;

        if (\is_string($secret) && $this->twoFactor->verify($secret, $code)) {
            $this->lockout->reset($user, LockoutMethod::TwoFactor);

            return true;
        }

        $this->lockout->recordFailure($user, LockoutMethod::TwoFactor);

        return false;
    }

    private function consumeConfirmationCode(MagicLinkAuthenticatable $user, #[SensitiveParameter] string $code): bool
    {
        return $this->consumeEmailToken->consumeCode($user, EmailTokenPurpose::Confirmation, $code) === ConsumeEmailTokenResult::Ok;
    }
}
