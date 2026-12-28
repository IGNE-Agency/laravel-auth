<?php

declare(strict_types=1);

namespace Igne\Auth\Login;

use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\Authentication\TimeboxedCheck;
use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\ConsumeEmailTokenResult;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailVerification\Actions\MarkEmailVerified;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\Exceptions\EmailUnverifiedException;
use Igne\Auth\Feature;
use Igne\Auth\KnownDevices\KnownDevices;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\MagicLinkDevice;
use Igne\Auth\Passwords\Contracts\PasswordAuthenticatable;
use Igne\Auth\Suspension\EnsureNotSuspended;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use SensitiveParameter;

/**
 * Checks the login credentials in place of Fortify's own check.
 *
 * Fortify calls the callback twice for one login, so the outcome is memoized
 * on the request, and a magic link is consumed only once.
 */
final class AuthenticateCredentials
{
    public const string USER_ATTRIBUTE = 'authentication.user';

    /**
     * The AuthenticationMethod cases the user proved.
     */
    public const string METHODS_ATTRIBUTE = 'authentication.methods';

    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly Repository $config,
        private readonly Container $container,
        private readonly TimeboxedCheck $timeboxedCheck,
        private readonly Contexts $contexts,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly MarkEmailVerified $markEmailVerified,
        private readonly EnsureNotSuspended $ensureNotSuspended,
        private readonly Lockout $lockout,
        private readonly KnownDevices $knownDevices,
        private readonly MagicLinkDevice $magicLinkDevice,
    ) {}

    public function __invoke(Request $request): ?Authenticatable
    {
        if ($request->attributes->has(self::USER_ATTRIBUTE)) {
            $memoizedUser = $request->attributes->get(self::USER_ATTRIBUTE);

            return $memoizedUser instanceof Authenticatable ? $memoizedUser : null;
        }

        $credentials = $this->authenticate($request);

        if ($credentials === null) {
            $request->attributes->set(self::USER_ATTRIBUTE, null);

            return null;
        }

        ($this->ensureNotSuspended)($credentials->user);
        $this->ensureEmailVerified($credentials->user, $credentials->method);
        $this->remember($request, $credentials->user, $credentials->method);

        return $credentials->user;
    }

    /**
     * Fortify passes its LoginRequest, a copy of the current request, so the
     * current request gets the factor too.
     */
    public function remember(Request $request, Authenticatable $user, AuthenticationMethod $method): void
    {
        $request->attributes->set(self::USER_ATTRIBUTE, $user);
        $request->attributes->set(self::METHODS_ATTRIBUTE, [$method]);

        $currentRequest = $this->container->bound('request') ? $this->container->make('request') : null;

        if ($currentRequest instanceof Request && $currentRequest !== $request) {
            $currentRequest->attributes->set(self::METHODS_ATTRIBUTE, [$method]);
        }
    }

    /**
     * A magic link proves the address, so it verifies it instead of refusing
     * the login.
     *
     * @throws EmailUnverifiedException
     */
    private function ensureEmailVerified(Authenticatable $user, AuthenticationMethod $method): void
    {
        if (! $this->contexts->current()->hasFeature(Feature::EmailVerification) || ! $user instanceof VerifiesEmail || $user->hasVerifiedEmail()) {
            return;
        }

        if ($method === AuthenticationMethod::MagicLink) {
            $this->markEmailVerified->execute($user);

            return;
        }

        $user->sendEmailVerificationNotification();

        throw new EmailUnverifiedException;
    }

    private function authenticate(Request $request): ?ProvenCredentials
    {
        $token = $request->input('token');

        if (\is_string($token) && $token !== '') {
            return $this->timeboxedCheck->run(function () use ($request, $token): ?ProvenCredentials {
                $user = $this->authenticateWithMagicLinkToken($request, $token);

                return $user === null ? null : new ProvenCredentials($user, AuthenticationMethod::MagicLink);
            });
        }

        $username = $request->input(Fortify::username());
        $secret = $request->input('password');

        if (! \is_string($username) || ! \is_string($secret) || $secret === '') {
            return null;
        }

        return $this->timeboxedCheck->run(function () use ($request, $username, $secret): ?ProvenCredentials {
            $user = $this->users->findByUsername($username);
            $method = $user === null ? null : $this->methodProvedBy($request, $user, $secret);

            return $user === null || $method === null ? null : new ProvenCredentials($user, $method);
        });
    }

    /**
     * The password lockout doesn't apply on a device the account logged in
     * on before.
     */
    private function methodProvedBy(Request $request, Authenticatable $user, #[SensitiveParameter] string $secret): ?AuthenticationMethod
    {
        $passwordCounts = $this->usesPassword($user) && ! $this->knownDevices->isKnown($request, $user);
        $passwordLocked = $passwordCounts && $this->lockout->lockedUntil($user, LockoutMethod::Password) !== null;

        if (! $passwordLocked && $this->authenticateWithPassword($user, $secret)) {
            // A known device's login doesn't start the count over, so it
            // doesn't open the lock for new devices.
            if ($passwordCounts) {
                $this->lockout->reset($user, LockoutMethod::Password);
            }

            return AuthenticationMethod::Password;
        }

        if ($this->authenticateWithMagicLink($request, $user, $secret)) {
            return AuthenticationMethod::MagicLink;
        }

        if ($passwordCounts && ! $passwordLocked) {
            $this->lockout->recordFailure($user, LockoutMethod::Password);
        }

        return null;
    }

    private function authenticateWithPassword(Authenticatable $user, #[SensitiveParameter] string $password): bool
    {
        if (! $this->usesPassword($user)) {
            return false;
        }

        $provider = $this->users->resolve();
        $credentials = ['password' => $password];

        if (! $provider->validateCredentials($user, $credentials)) {
            return false;
        }

        if ($this->config->get('hashing.rehash_on_login', true)) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }

        return true;
    }

    private function usesPassword(Authenticatable $user): bool
    {
        return $user instanceof PasswordAuthenticatable && $user->canAuthenticateWithPassword();
    }

    /**
     * A code typed on another device than the one that asked for it fails
     * like a wrong one.
     */
    private function authenticateWithMagicLink(Request $request, Authenticatable $user, #[SensitiveParameter] string $code): bool
    {
        $context = $this->contexts->current();

        if (! $context->hasFeature(Feature::MagicLink) || ! $user instanceof MagicLinkAuthenticatable || ! $user->canAuthenticateWithMagicLink()) {
            return false;
        }

        return $this->consumeEmailToken->consumeCode($user, EmailTokenPurpose::MagicLink, $code, $this->magicLinkDevice->secretOf($request)) === ConsumeEmailTokenResult::Ok;
    }

    private function authenticateWithMagicLinkToken(Request $request, #[SensitiveParameter] string $token): ?Authenticatable
    {
        if (! $this->contexts->current()->hasFeature(Feature::MagicLink)) {
            return null;
        }

        $user = $this->consumeEmailToken->consumeTokenOf($this->users->resolve(), EmailTokenPurpose::MagicLink, $token, $this->magicLinkDevice->secretOf($request))?->user;

        return $user instanceof MagicLinkAuthenticatable && $user->canAuthenticateWithMagicLink() ? $user : null;
    }
}
