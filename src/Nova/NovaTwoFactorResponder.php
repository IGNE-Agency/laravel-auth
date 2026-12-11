<?php

declare(strict_types=1);

namespace Igne\Auth\Nova;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\TwoFactor\Contracts\RespondsToMissingTwoFactor;
use Igne\Auth\TwoFactor\Exceptions\MissingTwoFactorAuthenticationException;
use Igne\Auth\TwoFactor\Exceptions\TwoFactorRequiredException;
use Igne\Auth\TwoFactor\PendingTwoFactorChallenge;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Laravel\Nova\Util;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends Nova users to Nova's own two-factor screens:
 *
 * - a user who must set up two-factor authentication goes to User Security;
 * - a user whose device is not trusted is logged out of the session (which
 *   is kept), and goes to Nova's challenge for the same login. Nova's
 *   challenge has no "remember" option, so it trusts the device for
 *   "expires_in_days".
 *
 * Both go with a full page load ({@see NovaRedirect}).
 */
final class NovaTwoFactorResponder implements RespondsToMissingTwoFactor
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Contexts $contexts,
    ) {}

    public function handles(Request $request): bool
    {
        return Util::isNovaRequest($request);
    }

    public function toResponse(Request $request, MissingTwoFactorAuthenticationException $exception): Response
    {
        if (! $exception instanceof TwoFactorRequiredException) {
            return NovaRedirect::to($request, route('nova.pages.user-security'));
        }

        $this->restartLoginAtChallenge($request);

        return NovaRedirect::to($request, route('nova.two-factor.login'));
    }

    /**
     * Log the user out of the session but keep it, with their login pending
     * at the challenge, and return them to this page afterwards.
     */
    private function restartLoginAtChallenge(Request $request): void
    {
        $user = $request->user();
        $guard = $this->auth->guard(Util::userGuard());

        if ($guard instanceof SessionGuard) {
            $guard->logoutCurrentDevice();
        }

        if (! $user instanceof Authenticatable || ! $request->hasSession()) {
            return;
        }

        PendingTwoFactorChallenge::start($request->session(), $user, $this->contexts->current(), false);

        if ($request->isMethod('GET') && ! NovaRedirect::isClientCall($request)) {
            $request->session()->put('url.intended', $request->fullUrl());
        }
    }
}
