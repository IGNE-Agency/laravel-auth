<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Http\Controllers\Concerns;

use Igne\Auth\TwoFactor\TwoFactorCodeLock;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

/**
 * Runs an account's challenge one request at a time, because Fortify marks a
 * code used only after it checked it.
 */
trait LocksTwoFactorChallenge
{
    public function store(TwoFactorLoginRequest $request): mixed
    {
        $user = $request->challengedUser();

        if (! $user instanceof Authenticatable) {
            return parent::store($request);
        }

        return Container::getInstance()->make(TwoFactorCodeLock::class)->run($user, fn (): mixed => parent::store($request));
    }
}
