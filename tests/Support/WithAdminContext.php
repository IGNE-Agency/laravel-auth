<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Support;

use Illuminate\Foundation\Application;

/**
 * Adds an "admin" context next to the default one before the app boots: its
 * routes live under "api/admin", and it offers password changes only, so
 * its users can't reset a password, use magic links, manage two-factor
 * authentication or list their sessions there.
 */
trait WithAdminContext
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('authentication.contexts.admin', [
            'prefix' => 'api/admin',
            'middleware' => ['api'],
            'features' => [
                'password_update' => true,
            ],
        ]);
    }
}
