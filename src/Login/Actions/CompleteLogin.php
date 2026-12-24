<?php

declare(strict_types=1);

namespace Igne\Auth\Login\Actions;

use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\Login\AuthenticateCredentials;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs in a user who proved who they are outside the login route, through
 * Fortify's login steps: a user with two-factor authentication gets the
 * challenge, the others the login response.
 */
final class CompleteLogin
{
    public function __construct(
        private readonly AuthenticateCredentials $authenticateCredentials,
        private readonly Container $container,
    ) {}

    public function execute(Request $request, Authenticatable $user, AuthenticationMethod $method): Response
    {
        // Fortify's steps ask the package's credential check for the user,
        // which then answers with this one.
        $this->authenticateCredentials->remember($request, $user, $method);

        $response = (new Pipeline($this->container))
            ->send($request)
            ->through([RedirectsIfTwoFactorAuthenticatable::class, AttemptToAuthenticate::class, PrepareAuthenticatedSession::class])
            ->then(fn (): mixed => $this->container->make(LoginResponse::class));

        return match (true) {
            $response instanceof Response => $response,
            $response instanceof Responsable => $response->toResponse($request),
            default => throw new LogicException('The login steps must answer with a response.'),
        };
    }
}
