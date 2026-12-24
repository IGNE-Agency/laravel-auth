<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Actions;

use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Igne\Auth\Suspension\Events\AccountSuspensionLifted;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Lifts every suspension in force on an account, so the user can log in
 * again. An account that isn't suspended is left as it is.
 */
final class LiftSuspension
{
    public function __construct(private readonly Dispatcher $events) {}

    /**
     * @param  Authenticatable|null  $liftedBy  the admin, or null from the console
     */
    public function execute(CanBeSuspended $user, ?Authenticatable $liftedBy = null): void
    {
        $suspensions = $user->accountSuspensions()->active()->get();

        if ($suspensions->isEmpty()) {
            return;
        }

        $suspensions->each(static function (AccountSuspension $suspension) use ($liftedBy): void {
            $suspension->lifted_at = Date::now();

            if ($liftedBy instanceof Model) {
                $suspension->liftedBy()->associate($liftedBy);
            }

            $suspension->save();
        });

        $this->events->dispatch(new AccountSuspensionLifted($user, $liftedBy));
    }
}
