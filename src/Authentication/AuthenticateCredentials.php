<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Igne\Auth\Authentication\Contracts\PasswordAuthenticatable;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\ConsumeEmailTokenResult;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailVerification\Actions\MarkEmailVerified;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\Feature;
use Igne\Auth\Http\Exceptions\EmailUnverifiedException;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Fortify;
use SensitiveParameter;

/**
 * Checks the login credentials. It is registered with
 * Fortify::authenticateUsing(), so it replaces Fortify's own credential check
 * for the package routes and for Nova.
 *
 * The "password" field holds the user's password or the code from a magic
 * link mail. The password is checked for users that can log in with one; when
 * that does not authenticate, the code is consumed for users that can log in
 * with magic links, when the current context offers them. Instead of the
 * username and password, the request may hold the "token" from the link in
 * a magic link mail.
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
        private readonly Timebox $timebox,
        private readonly Contexts $contexts,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly MarkEmailVerified $markEmailVerified,
    ) {}

    public function __invoke(Request $request): ?Authenticatable
    {
        if ($request->attributes->has(self::USER_ATTRIBUTE)) {
            $memoizedUser = $request->attributes->get(self::USER_ATTRIBUTE);

            return $memoizedUser instanceof Authenticatable ? $memoizedUser : null;
        }

        $authenticated = $this->authenticate($request);

        if ($authenticated !== null) {
            $this->ensureEmailVerified(...$authenticated);
        }

        $request->attributes->set(self::USER_ATTRIBUTE, $authenticated[0] ?? null);

        if ($authenticated !== null) {
            $this->recordMethod($request, $authenticated[1]);
        }

        return $authenticated[0] ?? null;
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
     * Record the proved factor in the "authentication.methods" attribute.
     * Fortify passes its LoginRequest, a copy of the current request, so the
     * current request gets it too: the two-factor listeners and the audit log
     * read it from there.
     */
    private function recordMethod(Request $request, AuthenticationMethod $method): void
    {
        $request->attributes->set(self::METHODS_ATTRIBUTE, [$method]);

        $currentRequest = $this->container->bound('request') ? $this->container->make('request') : null;

        if ($currentRequest instanceof Request && $currentRequest !== $request) {
            $currentRequest->attributes->set(self::METHODS_ATTRIBUTE, [$method]);
        }
    }

    /**
     * Find the user and check the submitted secret. The check takes a fixed
     * minimum time, like Laravel's own guard, so the response time does not
     * reveal whether the user exists.
     *
     * @return array{Authenticatable, AuthenticationMethod}|null
     */
    private function authenticate(Request $request): ?array
    {
        $token = $request->input('token');

        if (is_string($token) && $token !== '') {
            return $this->timebox->call(function (Timebox $timebox) use ($token): ?array {
                $user = $this->authenticateWithMagicLinkToken($token);

                if ($user === null) {
                    return null;
                }

                $timebox->returnEarly();

                return [$user, AuthenticationMethod::MagicLink];
            }, $this->config->integer('auth.timebox_duration', 200000));
        }

        $username = $request->input(Fortify::username());
        $secret = $request->input('password');

        if (! is_string($username) || ! is_string($secret) || $secret === '') {
            return null;
        }

        return $this->timebox->call(function (Timebox $timebox) use ($username, $secret): ?array {
            $user = $this->users->findByUsername($username);

            if ($user === null) {
                return null;
            }

            $method = match (true) {
                $this->authenticateWithPassword($user, $secret) => AuthenticationMethod::Password,
                $this->authenticateWithMagicLink($user, $secret) => AuthenticationMethod::MagicLink,
                default => null,
            };

            if ($method === null) {
                return null;
            }

            $timebox->returnEarly();

            return [$user, $method];
        }, $this->config->integer('auth.timebox_duration', 200000));
    }

    /**
     * Check the password of a user that can log in with one, and rehash it
     * when its hash is outdated.
     */
    private function authenticateWithPassword(Authenticatable $user, #[SensitiveParameter] string $password): bool
    {
        if (! $user instanceof PasswordAuthenticatable || ! $user->canAuthenticateWithPassword()) {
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

    /**
     * Consume a magic link of a user that can log in with one, in a context
     * that offers magic links.
     */
    private function authenticateWithMagicLink(Authenticatable $user, #[SensitiveParameter] string $code): bool
    {
        $context = $this->contexts->current();

        if (! $context->hasFeature(Feature::MagicLink) || ! $user instanceof MagicLinkAuthenticatable || ! $user->canAuthenticateWithMagicLink()) {
            return false;
        }

        return $this->consumeEmailToken->consumeCode($user, EmailTokenPurpose::MagicLink, $code) === ConsumeEmailTokenResult::Ok;
    }

    /**
     * Consume the token from a magic link mail, in a context that offers
     * magic links, and get its user: a user of the context's model that can
     * log in with magic links.
     */
    private function authenticateWithMagicLinkToken(#[SensitiveParameter] string $token): ?Authenticatable
    {
        $provider = $this->users->resolve();

        if (! $this->contexts->current()->hasFeature(Feature::MagicLink) || ! $provider instanceof EloquentUserProvider) {
            return null;
        }

        $emailToken = $this->consumeEmailToken->consumeToken(EmailTokenPurpose::MagicLink, $token, $provider->createModel()->getMorphClass());
        $user = $emailToken === null ? null : $provider->retrieveById($emailToken->authenticatable_id);

        return $user instanceof MagicLinkAuthenticatable && $user->canAuthenticateWithMagicLink() ? $user : null;
    }
}
