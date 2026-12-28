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
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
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

    public function resolve(?Context $context = null): UserProvider
    {
        $guard = $context->sessionGuard ?? $this->config->string('fortify.guard', 'web');
        $providerName = $this->config->get("auth.guards.{$guard}.provider");
        $provider = $this->auth->createUserProvider(\is_string($providerName) ? $providerName : null);

        if ($provider === null) {
            throw new LogicException("The [{$guard}] guard has no user provider.");
        }

        return $provider;
    }

    /**
     * Falls back to the first context of the user's model, so it also finds
     * the right provider outside HTTP, such as in a command or a queued job.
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
     * An id that can't be a key of the model matches no user, and some
     * databases reject comparing it to one.
     */
    public function findById(string $id, ?Context $context = null): ?Authenticatable
    {
        $provider = $this->resolve($context);

        if ($provider instanceof EloquentUserProvider && ! self::canBeKeyOf($provider->createModel(), $id)) {
            return null;
        }

        return $provider->retrieveById($id);
    }

    private static function canBeKeyOf(Model $model, string $id): bool
    {
        if ($model->getKeyType() === 'int') {
            return ctype_digit($id);
        }

        return ! \in_array(HasUuids::class, class_uses_recursive($model), true) || Str::isUuid($id);
    }

    public function findByUsername(string $username, ?Context $context = null): ?Authenticatable
    {
        return $this->resolve($context)->retrieveByCredentials([Fortify::username() => $username]);
    }

    public function findByEmail(string $email, Authenticatable $sameModelAs): ?Authenticatable
    {
        return $this->forUser($sameModelAs)->retrieveByCredentials([Fortify::email() => $email]);
    }
}
