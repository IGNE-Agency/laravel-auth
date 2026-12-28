<?php

declare(strict_types=1);

namespace Igne\Auth\Audit;

use Igne\Auth\Audit\Listeners\AuditEventSubscriber;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

/**
 * The audit log of every security event.
 */
final class AuditServiceProvider extends ServiceProvider
{
    public function boot(Dispatcher $events): void
    {
        $events->subscribe(AuditEventSubscriber::class);
    }
}
