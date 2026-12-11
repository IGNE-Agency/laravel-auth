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
 * For such a user, the change ends or starts the setup the package enforces,
 * and Nova only renders what depends on it on a full page load: the
 * enforcement itself, and whatever the app hides until the setup is done,
 * such as the main menu. The panel saves with Nova's HTTP client and only
 * updates itself, so without the reload the page keeps showing the state from
 * before the change. Reloading User Security, rather than going elsewhere,
 * keeps the recovery codes one click away right after the setup.
 *
 * Every other request, such as the API's, gets the response it decorates.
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
     * Determine whether the request comes from the two-factor panel of Nova's
     * User Security page, for a user whose setup the package enforces. On
     * Nova's routes the current context is the Nova context, so the user's
     * requiresTwoFactorAuthentication() follows its "two_factor" options.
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
