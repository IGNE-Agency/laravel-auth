<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Closure;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use LogicException;

/**
 * Checks one two-factor code of an account at a time. Fortify checks a code
 * and marks it used in two steps, so two requests at the same moment could
 * otherwise both use the same authenticator or recovery code.
 *
 * @api
 */
final class TwoFactorCodeLock
{
    private const int LOCK_SECONDS = 10;

    public function __construct(
        private readonly CacheFactory $caches,
        private readonly Repository $config,
    ) {}

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $check
     * @return TResult
     *
     * @throws ThrottleRequestsException
     */
    public function run(Authenticatable $user, Closure $check): mixed
    {
        $lock = $this->locks()->lock(self::key($user), self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 1]);
        }

        try {
            return $check();
        } finally {
            $lock->release();
        }
    }

    /**
     * @throws LogicException
     */
    public static function key(Authenticatable $user): string
    {
        $userId = $user->getAuthIdentifier();

        if (! \is_int($userId) && ! \is_string($userId)) {
            throw new LogicException(\sprintf('The user model [%s] needs an integer or string identifier.', $user::class));
        }

        $type = $user instanceof Model ? $user->getMorphClass() : $user::class;

        return \sprintf('authentication:two-factor-code:%s:%s', $type, $userId);
    }

    /**
     * @throws LogicException
     */
    private function locks(): LockProvider
    {
        $storeName = $this->config->get('authentication.lockout.cache_store');
        $store = $this->caches->store(\is_string($storeName) ? $storeName : null)->getStore();

        if (! $store instanceof LockProvider) {
            throw new LogicException('The [authentication.lockout.cache_store] cache store must support locks.');
        }

        return $store;
    }
}
