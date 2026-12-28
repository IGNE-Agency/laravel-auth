<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Contracts;

use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A user whose account admins can suspend.
 *
 * @api
 */
interface CanBeSuspended extends Authenticatable
{
    /**
     * The lifted and ended suspensions too.
     *
     * @return MorphMany<AccountSuspension, covariant Model>
     */
    public function accountSuspensions(): MorphMany;

    /**
     * The suspension in force that ends last.
     */
    public function activeSuspension(): ?AccountSuspension;
}
