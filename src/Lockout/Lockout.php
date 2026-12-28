<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout;

use Carbon\CarbonInterface;
use Igne\Auth\Lockout\Events\AuthenticationMethodLockedOut;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use LogicException;

/**
 * Locks a method for an account after too many failures in a row, longer
 * with every further lock.
 *
 * Unlike a rate limit, the count is carried across codes and challenges, so
 * requesting a new code doesn't start over. The counters' cache store must
 * outlive a deploy.
 */
final class Lockout
{
    public function __construct(
        private readonly CacheFactory $caches,
        private readonly Repository $config,
        private readonly Dispatcher $events,
    ) {}

    public function lockedUntil(Authenticatable $user, LockoutMethod $method): ?CarbonInterface
    {
        $until = $this->cache()->get($this->key($user, $method, 'until'));

        if (! \is_int($until) || $until <= Date::now()->getTimestamp()) {
            return null;
        }

        return Date::createFromTimestamp($until);
    }

    public function recordFailure(Authenticatable $user, LockoutMethod $method): void
    {
        $cache = $this->cache();
        $failuresKey = $this->key($user, $method, 'failures');

        $settings = LockoutSettings::fromConfig($this->config);
        $resetAfterSeconds = $settings->resetAfterMinutes * 60;

        $cache->add($failuresKey, 0, $resetAfterSeconds);
        $failures = $cache->increment($failuresKey);

        // Only the request that reaches the maximum locks, so concurrent
        // failures don't count as two locks.
        if ($failures !== $settings->maxFailures) {
            return;
        }

        $locksKey = $this->key($user, $method, 'locks');
        $locks = $cache->get($locksKey);
        $locks = (\is_int($locks) ? $locks : 0) + 1;

        $lockSeconds = $settings->minutes * 60 * 2 ** ($locks - 1);
        $lockedUntil = Date::now()->addSeconds($lockSeconds);

        $cache->put($this->key($user, $method, 'until'), $lockedUntil->getTimestamp(), $lockSeconds);
        $cache->put($locksKey, $locks, $lockSeconds + $resetAfterSeconds);
        $cache->forget($failuresKey);

        $this->events->dispatch(new AuthenticationMethodLockedOut($user, $method, $lockedUntil));
    }

    public function reset(Authenticatable $user, LockoutMethod $method): void
    {
        $cache = $this->cache();

        foreach (['failures', 'locks', 'until'] as $counter) {
            $cache->forget($this->key($user, $method, $counter));
        }
    }

    private function cache(): Cache
    {
        $store = $this->config->get('authentication.lockout.cache_store');

        return $this->caches->store(\is_string($store) ? $store : null);
    }

    /**
     * @throws LogicException
     */
    private function key(Authenticatable $user, LockoutMethod $method, string $counter): string
    {
        $userId = $user->getAuthIdentifier();

        if (! \is_int($userId) && ! \is_string($userId)) {
            throw new LogicException(\sprintf('The user model [%s] needs an integer or string identifier.', $user::class));
        }

        $type = $user instanceof Model ? $user->getMorphClass() : $user::class;

        return \sprintf('authentication:lockout:%s:%s:%s:%s', $method->value, $type, $userId, $counter);
    }
}
