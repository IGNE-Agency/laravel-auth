<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout;

use Carbon\CarbonInterface;
use Igne\Auth\Events\AuthenticationMethodLockedOut;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use LogicException;

/**
 * Locks a method for an account after "authentication.lockout.max_failures"
 * failures in a row. The first lock lasts "authentication.lockout.minutes";
 * each further lock lasts twice as long as the one before. A success resets
 * the failures and the escalation, and so does time: the failures count for
 * "authentication.lockout.reset_after_minutes" after the first one, and the
 * escalation is kept that long after a lock ends.
 *
 * Unlike a rate limit, the count is carried across codes and challenges, so
 * requesting a new code doesn't start over. The counters live in the cache
 * store "authentication.lockout.cache_store", which must outlive a deploy.
 */
final class Lockout
{
    public function __construct(
        private readonly CacheFactory $caches,
        private readonly Repository $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Get when the method unlocks for the user, or null when it isn't locked.
     */
    public function lockedUntil(Authenticatable $user, LockoutMethod $method): ?CarbonInterface
    {
        $until = $this->cache()->get($this->key($user, $method, 'until'));

        if (! is_int($until) || $until <= Date::now()->getTimestamp()) {
            return null;
        }

        return Date::createFromTimestamp($until);
    }

    /**
     * Count a failure. The failure that reaches the maximum locks the method,
     * starts the count over and fires AuthenticationMethodLockedOut.
     */
    public function recordFailure(Authenticatable $user, LockoutMethod $method): void
    {
        $cache = $this->cache();
        $failuresKey = $this->key($user, $method, 'failures');

        $cache->add($failuresKey, 0, $this->resetAfterSeconds());
        $failures = $cache->increment($failuresKey);

        // Only the request that reaches the maximum locks, so concurrent
        // failures don't count as two locks.
        if ($failures !== $this->maxFailures()) {
            return;
        }

        $locksKey = $this->key($user, $method, 'locks');
        $locks = $cache->get($locksKey);
        $locks = (is_int($locks) ? $locks : 0) + 1;

        $lockSeconds = $this->config->integer('authentication.lockout.minutes', 15) * 60 * 2 ** ($locks - 1);
        $lockedUntil = Date::now()->addSeconds($lockSeconds);

        $cache->put($this->key($user, $method, 'until'), $lockedUntil->getTimestamp(), $lockSeconds);
        $cache->put($locksKey, $locks, $lockSeconds + $this->resetAfterSeconds());
        $cache->forget($failuresKey);

        $this->events->dispatch(new AuthenticationMethodLockedOut($user, $method, $lockedUntil));
    }

    /**
     * Start over after a success: forget the failures and the escalation.
     */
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

        return $this->caches->store(is_string($store) ? $store : null);
    }

    private function maxFailures(): int
    {
        return $this->config->integer('authentication.lockout.max_failures', 10);
    }

    private function resetAfterSeconds(): int
    {
        return $this->config->integer('authentication.lockout.reset_after_minutes', 1440) * 60;
    }

    /**
     * @throws LogicException
     */
    private function key(Authenticatable $user, LockoutMethod $method, string $counter): string
    {
        $userId = $user->getAuthIdentifier();

        if (! is_int($userId) && ! is_string($userId)) {
            throw new LogicException(sprintf('The user model [%s] needs an integer or string identifier.', $user::class));
        }

        $type = $user instanceof Model ? $user->getMorphClass() : $user::class;

        return sprintf('authentication:lockout:%s:%s:%s:%s', $method->value, $type, $userId, $counter);
    }
}
