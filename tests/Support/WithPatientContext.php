<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Support;

use Igne\Auth\Tests\Fixtures\Member;
use Igne\Auth\Tests\Fixtures\Patient;
use Illuminate\Foundation\Application;

/**
 * Logs in two models with UUID keys before the app boots: members in the
 * default context and patients in a "patient" context under "api/patient",
 * each on its own guards and password broker.
 */
trait WithPatientContext
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set([
            'authentication.morph_key_type' => 'uuid',
            'auth.providers.users.model' => Member::class,
            'auth.providers.patients' => ['driver' => 'eloquent', 'model' => Patient::class],
            'auth.guards.sanctum.provider' => 'users',
            'auth.guards.patient' => ['driver' => 'session', 'provider' => 'patients'],
            'auth.guards.patient-api' => ['driver' => 'sanctum', 'provider' => 'patients'],
            'auth.passwords.patients' => ['provider' => 'patients', 'table' => 'patient_password_reset_tokens', 'expire' => 60, 'throttle' => 60],
            'authentication.contexts.patient' => [
                'prefix' => 'api/patient',
                'middleware' => ['api'],
                'session_guard' => 'patient',
                'api_guard' => 'patient-api',
                'password_broker' => 'patients',
                'features' => [
                    'two_factor' => true,
                    'password_update' => true,
                ],
            ],
        ]);
    }
}
