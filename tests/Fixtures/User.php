<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Fixtures;

use Carbon\CarbonInterface;
use Igne\Auth\Authentication\AuthenticatesWithPassword;
use Igne\Auth\Authentication\Contracts\PasswordAuthenticatable;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\InteractsWithEmailVerification;
use Igne\Auth\MagicLinks\AuthenticatesWithMagicLink;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Igne\Auth\Suspension\InteractsWithSuspensions;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\InteractsWithTwoFactorAuthentication;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $email
 * @property CarbonInterface|null $email_verified_at
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonInterface|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property bool $magic_links_enabled
 */
final class User extends Authenticatable implements CanBeSuspended, MagicLinkAuthenticatable, PasswordAuthenticatable, TwoFactorAuthenticatable, VerifiesEmail
{
    /** @use HasFactory<UserFactory> */
    use AuthenticatesWithMagicLink, AuthenticatesWithPassword, HasApiTokens, HasFactory, InteractsWithEmailVerification, InteractsWithSuspensions, InteractsWithTwoFactorAuthentication, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'];

    protected $casts = [
        'magic_links_enabled' => 'boolean',
        'two_factor_confirmed_at' => 'datetime',
        'email_verified_at' => 'datetime',
    ];

    /**
     * Users can log in with codes unless the fixture switched them off.
     */
    public function canAuthenticateWithMagicLink(): bool
    {
        return $this->getAttribute('magic_links_enabled') !== false;
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
