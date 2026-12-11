<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Igne\Auth\Authentication\Contracts\PasswordAuthenticatable;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\MagicLinks\Actions\ConsumeMagicLinkAction;
use Igne\Auth\MagicLinks\ConsumeMagicLinkResult;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Fortify;
use LogicException;
use SensitiveParameter;

/**
 * Checks the login credentials. It is registered with
 * Fortify::authenticateUsing(), so it replaces Fortify's own credential check
 * for the package routes and for Nova.
 *
 * The "password" field holds the user's password or an emailed magic link.
 * The password is checked for users that can log in with one; when that does
 * not authenticate, a magic link is consumed for users that can log in with
 * one, when the current context offers magic links.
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
    ) {}

    public function __invoke(Request $request): ?Authenticatable
    {
        if ($request->attributes->has(self::USER_ATTRIBUTE)) {
            $memoizedUser = $request->attributes->get(self::USER_ATTRIBUTE);

            return $memoizedUser instanceof Authenticatable ? $memoizedUser : null;
        }

        $authenticated = $this->authenticate($request);

        $request->attributes->set(self::USER_ATTRIBUTE, $authenticated[0] ?? null);

        if ($authenticated !== null) {
            $this->recordMethod($request, $authenticated[1]);
        }

        return $authenticated[0] ?? null;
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

        $actionClass = $context->stringOption(Feature::MagicLink, 'actions.consume_magic_link', ConsumeMagicLinkAction::class);
        $action = $this->container->make($actionClass);

        if (! $action instanceof ConsumeMagicLinkAction) {
            throw new LogicException("The consume magic link action [{$actionClass}] must extend [".ConsumeMagicLinkAction::class.'].');
        }

        return $action->execute($user, MagicLinkPurpose::Login, $code) === ConsumeMagicLinkResult::Ok;
    }
}
