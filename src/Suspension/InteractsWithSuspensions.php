<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension;

use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Implements CanBeSuspended for an Eloquent user model.
 */
trait InteractsWithSuspensions
{
    /**
     * @return MorphMany<AccountSuspension, $this>
     */
    public function accountSuspensions(): MorphMany
    {
        return $this->morphMany(AccountSuspension::class, 'authenticatable');
    }

    public function activeSuspension(): ?AccountSuspension
    {
        // A suspension without an end outlasts every other.
        return $this->accountSuspensions()->active()->orderByRaw('ends_at is null desc')->orderByDesc('ends_at')->first();
    }
}
