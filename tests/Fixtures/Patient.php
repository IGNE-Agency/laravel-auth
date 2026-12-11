<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Fixtures;

use Carbon\CarbonInterface;
use Igne\Auth\Authentication\AuthenticatesWithPassword;
use Igne\Auth\Authentication\Contracts\PasswordAuthenticatable;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\InteractsWithTwoFactorAuthentication;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A patient with a UUID key, for the tests that log in two models in two
 * contexts.
 *
 * @property string $id
 * @property string $email
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property CarbonInterface|null $two_factor_confirmed_at
 */
final class Patient extends Authenticatable implements PasswordAuthenticatable, TwoFactorAuthenticatable
{
    /** @use HasFactory<PatientFactory> */
    use AuthenticatesWithPassword, HasApiTokens, HasFactory, HasUuids, InteractsWithTwoFactorAuthentication, Notifiable;

    protected $table = 'patients';

    protected $guarded = [];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'];

    protected $casts = [
        'two_factor_confirmed_at' => 'datetime',
    ];

    protected static function newFactory(): PatientFactory
    {
        return PatientFactory::new();
    }
}
