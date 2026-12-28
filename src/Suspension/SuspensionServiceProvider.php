<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Suspending accounts. Admins may only suspend once the app defines the
 * gate.
 */
final class SuspensionServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! Gate::has('suspendAccount')) {
            Gate::define('suspendAccount', static fn (mixed $user, mixed $target = null): bool => false);
        }
    }
}
