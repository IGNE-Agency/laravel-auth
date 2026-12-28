<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Deleting an account, which needs the app's own deletion.
 */
final class AccountDeletionServiceProvider extends ServiceProvider
{
    /**
     * Checked once every provider booted, so the app can bind it first.
     */
    public function boot(): void
    {
        $this->app->booted(static function (Application $app): void {
            $app->make(EnsureDeletesAccountsIsBound::class)();
        });
    }
}
