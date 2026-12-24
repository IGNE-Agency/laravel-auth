<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Igne\Auth\Suspension\Events\AccountSuspended;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Suspends an account and logs it out everywhere: every web session, access
 * token and trusted device ends, and the remember token cycles. Until the
 * suspension ends or is lifted, every login answers 403 "account_suspended".
 */
final class SuspendAccount
{
    public function __construct(
        private readonly LogOutEverywhere $logOutEverywhere,
        private readonly DatabaseManager $database,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  CarbonInterface|null  $endsAt  when the suspension ends by itself, or null for never
     * @param  string|null  $reason  a note for admins; the user never sees it
     * @param  Authenticatable|null  $suspendedBy  the admin, or null from the console
     */
    public function execute(CanBeSuspended $user, ?CarbonInterface $endsAt = null, ?string $reason = null, ?Authenticatable $suspendedBy = null): AccountSuspension
    {
        $suspension = $this->database->connection()->transaction(function () use ($user, $endsAt, $reason, $suspendedBy): AccountSuspension {
            $suspension = $user->accountSuspensions()->make(['ends_at' => $endsAt, 'reason' => $reason]);

            if ($suspendedBy instanceof Model) {
                $suspension->suspendedBy()->associate($suspendedBy);
            }

            $suspension->save();

            $this->logOutEverywhere->execute($user, 'suspended');

            return $suspension;
        });

        $this->events->dispatch(new AccountSuspended($user, $suspension, $suspendedBy));

        return $suspension;
    }
}
