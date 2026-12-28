<?php

declare(strict_types=1);

namespace Igne\Auth\Login;

use Igne\Auth\Login\Http\Requests\LoginRequest;
use Igne\Auth\Login\Http\Responses\LoginResponse;
use Igne\Auth\Login\Http\Responses\LogoutResponse;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

/**
 * The credential check behind every login, and Fortify's login and logout
 * answers.
 */
final class LoginServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Nova keeps the first callbacks it sees in static properties, so the
        // callback resolves its class from the current container instead of
        // capturing this provider's application.
        Fortify::authenticateUsing(static fn (Request $request) => Container::getInstance()->make(AuthenticateCredentials::class)($request));

        $this->app->bind(FortifyLoginRequest::class, LoginRequest::class);
        $this->app->scoped(LoginResponseContract::class, LoginResponse::class);
        $this->app->scoped(LogoutResponseContract::class, LogoutResponse::class);
    }
}
