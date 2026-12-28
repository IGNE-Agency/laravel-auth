<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Http\Middleware;

use Closure;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\PendingTwoFactorChallenge;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a logged-in user whose trust lapsed pass the two-factor challenge
 * again without logging in again. A pending login challenge of the same
 * context goes first; one that started in another context is dropped. A
 * step-up starts over on every request, so a wrong code doesn't turn the next
 * one into a login.
 */
final class PrepareTwoFactorStepUp
{
    public const string USER_ATTRIBUTE = 'authentication.two_factor.step_up_user';

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Contexts $contexts,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $context = $this->contexts->current();
        PendingTwoFactorChallenge::forgetIfForeign($request->session(), $context);

        if (PendingTwoFactorChallenge::isLogin($request->session())) {
            return $next($request);
        }

        $user = $this->auth->guard($context->apiGuard)->user();

        if ($user instanceof TwoFactorAuthenticatable && $user->hasEnabledTwoFactorAuthentication()) {
            PendingTwoFactorChallenge::startStepUp($request->session(), $user, $context);

            $request->attributes->set(self::USER_ATTRIBUTE, $user);
        }

        return $next($request);
    }
}
