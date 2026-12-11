<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Actions;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\MagicLinks\ConsumeMagicLinkResult;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Igne\Auth\MagicLinks\Models\MagicLink;
use Illuminate\Cache\RateLimiter;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Date;
use LogicException;
use SensitiveParameter;

/**
 * Checks an emailed code and uses it up. Swap it in
 * the context's "magic_link.actions.consume_magic_link" option.
 *
 * Only the user's newest unused code for the purpose counts. A code takes a
 * limited number of wrong attempts; on top of that, the user's failed attempts
 * across codes are rate limited, and a new code does not reset that limit.
 */
class ConsumeMagicLinkAction
{
    public function __construct(
        private readonly Repository $config,
        private readonly RateLimiter $limiter,
        private readonly Contexts $contexts,
    ) {}

    public function execute(MagicLinkAuthenticatable $user, MagicLinkPurpose $purpose, #[SensitiveParameter] string $code): ConsumeMagicLinkResult
    {
        $limiterKey = $this->limiterKey($user);

        if ($this->limiter->tooManyAttempts($limiterKey, $this->maxFailuresPerUser())) {
            return ConsumeMagicLinkResult::RateLimited;
        }

        $magicLink = $this->newestUnusedCode($user, $purpose);

        if ($magicLink === null) {
            return ConsumeMagicLinkResult::NotFound;
        }

        if ($magicLink->attempts >= $this->maxAttemptsPerCode()) {
            return ConsumeMagicLinkResult::TooManyAttempts;
        }

        if (! $magicLink->expires_at->isFuture()) {
            return ConsumeMagicLinkResult::Expired;
        }

        if (! $magicLink->matches($code)) {
            $this->recordFailure($magicLink, $limiterKey);

            return ConsumeMagicLinkResult::Incorrect;
        }

        if (! $this->markConsumed($magicLink)) {
            return ConsumeMagicLinkResult::NotFound;
        }

        $this->limiter->clear($limiterKey);

        return ConsumeMagicLinkResult::Ok;
    }

    private function newestUnusedCode(MagicLinkAuthenticatable $user, MagicLinkPurpose $purpose): ?MagicLink
    {
        $relation = $user->magicLinks();

        return $relation
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->orderByDesc('created_at')
            ->orderByDesc($relation->getRelated()->getKeyName())
            ->first();
    }

    /**
     * Use the code up, unless another request did so first or it lapsed in the
     * meantime. The condition makes concurrent requests succeed only once.
     */
    private function markConsumed(MagicLink $magicLink): bool
    {
        $now = Date::now();

        $updated = $magicLink->newQuery()
            ->whereKey($magicLink->getKey())
            ->whereNull('consumed_at')
            ->where('attempts', '<', $this->maxAttemptsPerCode())
            ->where('expires_at', '>', $now)
            ->update(['consumed_at' => $now]);

        return $updated === 1;
    }

    /**
     * Count a wrong code against the code and against the user. The code
     * stops working at its attempt cap.
     */
    private function recordFailure(MagicLink $magicLink, string $limiterKey): void
    {
        $magicLink->newQuery()->whereKey($magicLink->getKey())->increment('attempts');

        $magicLink->newQuery()
            ->whereKey($magicLink->getKey())
            ->where('attempts', '>=', $this->maxAttemptsPerCode())
            ->update(['expires_at' => Date::now()]);

        $this->limiter->hit($limiterKey, $this->config->integer('authentication.rate_limiting.magic_link.failures_per_user.per_seconds', 3600));
    }

    private function limiterKey(MagicLinkAuthenticatable $user): string
    {
        $userId = $user->getAuthIdentifier();

        if (! is_int($userId) && ! is_string($userId)) {
            throw new LogicException(sprintf('The user model [%s] needs an integer or string identifier.', $user::class));
        }

        return sprintf('authentication:magic-link-failures:%s:%s', $user->magicLinks()->getMorphClass(), $userId);
    }

    private function maxAttemptsPerCode(): int
    {
        return $this->contexts->current()->integerOption(Feature::MagicLink, 'code.max_attempts', 5);
    }

    private function maxFailuresPerUser(): int
    {
        return $this->config->integer('authentication.rate_limiting.magic_link.failures_per_user.max', 20);
    }
}
