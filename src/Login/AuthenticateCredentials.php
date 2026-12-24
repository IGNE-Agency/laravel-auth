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
 * Checks the login credentials in place of Fortify's own check
 * (Fortify::authenticateUsing()). The "password" field holds the user's
 * password or a magic link code; instead of a username and password, the
 * request may hold the "token" from a magic link mail.
 *
 * Fortify calls the callback twice for one login, so the outcome is memoized
 * on the request, and a magic link is consumed only once.
 */
final class AuthenticateCredentials
{
    /**
     * The request attribute that holds the memoized outcome.
     */
    public const string USER_ATTRIBUTE = 'authentication.user';

    /**
     * The request attribute that lists the AuthenticationMethod cases the user
     * proved.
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

        $authenticated = $this->authenticate($request);

        if ($authenticated === null) {
            $request->attributes->set(self::USER_ATTRIBUTE, null);

            return null;
        }

        [$user, $method] = $authenticated;

        ($this->ensureNotSuspended)($user);
        $this->ensureEmailVerified($user, $method);
        $this->remember($request, $user, $method);

        return $user;
    }

    /**
     * Remember the user and the factor they proved, so the next call answers
     * with this user. Fortify passes its LoginRequest, a copy of the current
     * request, so the current request gets the factor too: the two-factor
     * listeners and the audit log read it from there.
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
     * In a context that verifies email addresses, refuse a user who hasn't
     * verified theirs, and email them a new link. A magic link proves the
     * address, so it verifies it instead.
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

    /**
     * Find the user and check what they submitted: the token from a magic
     * link mail, or a username with a password or magic link code.
     *
     * @return array{Authenticatable, AuthenticationMethod}|null
     */
    private function authenticate(Request $request): ?array
    {
        $token = $request->input('token');

        if (is_string($token) && $token !== '') {
            return $this->timeboxedCheck->run(function () use ($request, $token): ?array {
                $user = $this->authenticateWithMagicLinkToken($request, $token);

                return $user === null ? null : [$user, AuthenticationMethod::MagicLink];
            });
        }

        $username = $request->input(Fortify::username());
        $secret = $request->input('password');

        if (! is_string($username) || ! is_string($secret) || $secret === '') {
            return null;
        }

        return $this->timeboxedCheck->run(function () use ($request, $username, $secret): ?array {
            $user = $this->users->findByUsername($username);
            $method = $user === null ? null : $this->methodProvedBy($request, $user, $secret);

            return $user === null || $method === null ? null : [$user, $method];
        });
    }

    /**
     * Get the factor the secret proves: the password, unless the password
     * lockout stops it, else a magic link code. A wrong password counts
     * towards the lockout, except on a device the account logged in on
     * before.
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

    /**
     * Check the password of a user that can log in with one, and rehash it
     * when its hash is outdated.
     */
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
     * Consume a magic link of a user that can log in with one, in a context
     * that offers magic links. A code typed on another device than the one
     * that asked for it fails like a wrong one.
     */
    private function authenticateWithMagicLink(Request $request, Authenticatable $user, #[SensitiveParameter] string $code): bool
    {
        $context = $this->contexts->current();

        if (! $context->hasFeature(Feature::MagicLink) || ! $user instanceof MagicLinkAuthenticatable || ! $user->canAuthenticateWithMagicLink()) {
            return false;
        }

        return $this->consumeEmailToken->consumeCode($user, EmailTokenPurpose::MagicLink, $code, $this->magicLinkDevice->secretOf($request)) === ConsumeEmailTokenResult::Ok;
    }

    /**
     * Consume the token from a magic link mail, in a context that offers
     * magic links, and get its user: a user of the context's model that can
     * log in with magic links.
     */
    private function authenticateWithMagicLinkToken(Request $request, #[SensitiveParameter] string $token): ?Authenticatable
    {
        if (! $this->contexts->current()->hasFeature(Feature::MagicLink)) {
            return null;
        }

        $user = $this->consumeEmailToken->consumeTokenOf($this->users->resolve(), EmailTokenPurpose::MagicLink, $token, $this->magicLinkDevice->secretOf($request))?->user;

        return $user instanceof MagicLinkAuthenticatable && $user->canAuthenticateWithMagicLink() ? $user : null;
    }
}
