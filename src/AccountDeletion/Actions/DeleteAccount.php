<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion\Actions;

use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Igne\Auth\AccountDeletion\Events\AccountDeleted;
use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Logs a user out everywhere and deletes their account with the app's
 * DeletesAccounts.
 */
final class DeleteAccount
{
    public function __construct(
        private readonly LogOutEverywhere $logOutEverywhere,
        private readonly DeletesAccounts $deletesAccounts,
        private readonly Dispatcher $events,
    ) {}

    public function execute(Authenticatable $user): void
    {
        $this->logOutEverywhere->execute($user, 'account_deleted', fn () => $this->deletesAccounts->delete($user));

        $this->events->dispatch(new AccountDeleted($user));
    }
}
