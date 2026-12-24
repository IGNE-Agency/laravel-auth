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
 * Sends Nova users to Nova's own two-factor screens. Nova's challenge has no
 * "remember" option, so its trust lasts as long as an unremembered one.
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
     * The session is kept, so the login can wait at Nova's challenge.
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
