<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Laravel\Fortify\Fortify;
use LogicException;

/**
 * Finds users through the user provider of the guard Fortify logs in with,
 * of a given context's session guard, or of a user's own model.
 */
final class UserProviderResolver
{
    public function __construct(
        private readonly AuthManager $auth,
        private readonly Repository $config,
        private readonly Contexts $contexts,
    ) {}

    /**
     * Get the user provider of the guard Fortify logs in with, or of the
     * context's session guard.
     */
    public function resolve(?Context $context = null): UserProvider
    {
        $guard = $context->sessionGuard ?? $this->config->string('fortify.guard', 'web');
        $providerName = $this->config->get("auth.guards.{$guard}.provider");
        $provider = $this->auth->createUserProvider(is_string($providerName) ? $providerName : null);

        if ($provider === null) {
            throw new LogicException("The [{$guard}] guard has no user provider.");
        }

        return $provider;
    }

    /**
     * Get the user provider of the user's own model: the current context's
     * when it holds that model, else the first context's that does. Outside
     * HTTP, such as in a command or a queued job, that finds the right
     * provider for any user.
     */
    public function forUser(Authenticatable $user): UserProvider
    {
        foreach ([$this->contexts->current(), ...$this->contexts->all()] as $context) {
            $provider = $this->resolve($context);

            if ($provider instanceof EloquentUserProvider && is_a($user, $provider->getModel())) {
                return $provider;
            }
        }

        return $this->resolve();
    }

    /**
     * Find the user with the given username (Fortify's "username" field).
     */
    public function findByUsername(string $username, ?Context $context = null): ?Authenticatable
    {
        return $this->resolve($context)->retrieveByCredentials([Fortify::username() => $username]);
    }

    /**
     * Find the user of the same model as the given one with the given email
     * address (Fortify's "email" field).
     */
    public function findByEmail(string $email, Authenticatable $sameModelAs): ?Authenticatable
    {
        return $this->forUser($sameModelAs)->retrieveByCredentials([Fortify::email() => $email]);
    }
}
