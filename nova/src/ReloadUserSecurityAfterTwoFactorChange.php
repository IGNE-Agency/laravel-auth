<?php

declare(strict_types=1);

namespace Igne\Auth\Nova;

use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\TwoFactorConfirmedResponse;
use Laravel\Fortify\Contracts\TwoFactorDisabledResponse;
use Laravel\Nova\Util;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reloads Nova's User Security page after its two-factor panel confirms or
 * disables two-factor authentication for a user who requires it.
 *
 * The change ends or starts the enforced setup, and Nova only renders what
 * depends on it on a full page load, while the panel only updates itself.
 * Reloading User Security, rather than going elsewhere, keeps the recovery
 * codes one click away right after the setup.
 */
final class ReloadUserSecurityAfterTwoFactorChange implements TwoFactorConfirmedResponse, TwoFactorDisabledResponse
{
    public function __construct(private readonly Responsable $response) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if (! $this->changesEnforcedSetup($request)) {
            return $this->response->toResponse($request);
        }

        return NovaRedirect::to($request, route('nova.pages.user-security'));
    }

    /**
     * On Nova's routes the current context is the Nova context, so
     * requiresTwoFactorAuthentication() follows its options.
     */
    private function changesEnforcedSetup(Request $request): bool
    {
        $user = $request->user();

        return Util::isNovaRequest($request)
            && NovaRedirect::isClientCall($request)
            && $user instanceof TwoFactorAuthenticatable
            && $user->requiresTwoFactorAuthentication();
    }
}
