<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Contracts;

use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A user whose account admins can suspend. The InteractsWithSuspensions trait
 * implements it.
 */
interface CanBeSuspended extends Authenticatable
{
    /**
     * Get every suspension of the account, the lifted and ended ones too.
     *
     * @return MorphMany<AccountSuspension, covariant Model>
     */
    public function accountSuspensions(): MorphMany;

    /**
     * Get the suspension in force that ends last, or null when the account
     * isn't suspended.
     */
    public function activeSuspension(): ?AccountSuspension;
}
