<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation\Http\Middleware;

use Closure;
use Igne\Auth\IdentityConfirmation\Exceptions\IdentityConfirmationRequiredException;
use Igne\Auth\IdentityConfirmation\IdentityConfirmation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when the user confirmed their identity
 * recently: by logging in, or on the confirm-password route. Otherwise it
 * answers 423 "identity_confirmation_required". The optional parameter sets
 * the window in seconds; it defaults to "auth.password_timeout".
 */
final class EnsureIdentityConfirmed
{
    public function __construct(private readonly IdentityConfirmation $identityConfirmation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $seconds = null): Response
    {
        if (! $request->hasSession() || ! $this->identityConfirmation->isRecent($request->session(), $seconds === null ? null : (int) $seconds)) {
            throw new IdentityConfirmationRequiredException;
        }

        return $next($request);
    }
}
