<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension;

use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Igne\Auth\Suspension\Exceptions\AccountSuspendedException;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Refuses a login of a suspended account, after its credentials were
 * checked, so the refusal never reveals a suspension to someone without them.
 */
final class EnsureNotSuspended
{
    /**
     * @throws AccountSuspendedException
     */
    public function __invoke(Authenticatable $user): void
    {
        if (! $user instanceof CanBeSuspended) {
            return;
        }

        $suspension = $user->activeSuspension();

        if ($suspension !== null) {
            throw new AccountSuspendedException($suspension->ends_at);
        }
    }
}
