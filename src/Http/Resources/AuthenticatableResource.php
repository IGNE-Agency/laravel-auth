<?php

declare(strict_types=1);

namespace Igne\Auth\Http\Resources;

use Igne\Auth\IdentityConfirmation\ConfirmIdentity;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Fortify\Fortify;

/**
 * Apps extend it to add their own fields.
 *
 * @property Authenticatable $resource
 */
class AuthenticatableResource extends JsonResource
{
    /**
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{id: mixed, email: mixed, confirmation_method: string|null, two_factor_enabled: bool, two_factor_required: bool, email_verified: bool}
     */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->getAuthIdentifier(),
            'email' => data_get($user, Fortify::email()),
            'confirmation_method' => app(ConfirmIdentity::class)->methodFor($user)?->value,
            'two_factor_enabled' => $user instanceof TwoFactorAuthenticatable && (bool) $user->hasEnabledTwoFactorAuthentication(),
            'two_factor_required' => $user instanceof TwoFactorAuthenticatable && $user->requiresTwoFactorAuthentication(),
            'email_verified' => ! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail(),
        ];
    }
}
