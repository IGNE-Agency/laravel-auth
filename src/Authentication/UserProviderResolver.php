<?php

declare(strict_types=1);

namespace Igne\Auth\Authentication;

use Igne\Auth\Contexts\Context;
use Illuminate\Auth\AuthManager;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Laravel\Fortify\Fortify;
use LogicException;

/**
 * Finds users through the user provider of the guard Fortify logs in with,
 * or of a given context's session guard.
 */
final class UserProviderResolver
{
    public function __construct(
        private readonly AuthManager $auth,
        private readonly Repository $config,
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
     * Find the user with the given username (Fortify's "username" field).
     */
    public function findByUsername(string $username, ?Context $context = null): ?Authenticatable
    {
        return $this->resolve($context)->retrieveByCredentials([Fortify::username() => $username]);
    }
}
