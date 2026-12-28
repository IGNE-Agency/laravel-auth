<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Sessions\Http\Middleware\StartHeaderSession;
use Igne\Auth\TwoFactor\Console\ResetTwoFactorAuthenticationCommand;
use Igne\Auth\TwoFactor\Events\TwoFactorAuthenticationReset;
use Igne\Auth\TwoFactor\Http\Middleware\EnsureTwoFactorAuthenticated;
use Igne\Auth\TwoFactor\Http\Middleware\PrepareTwoFactorStepUp;
use Igne\Auth\TwoFactor\Http\Requests\TwoFactorLoginRequest;
use Igne\Auth\TwoFactor\Http\Responses\TwoFactorLoginResponse;
use Igne\Auth\TwoFactor\Listeners\IssueDeviceTrust;
use Igne\Auth\TwoFactor\Listeners\RememberRecoveryCodeUse;
use Igne\Auth\TwoFactor\Listeners\RevokeDeviceTrust;
use Igne\Auth\TwoFactor\Listeners\SendTwoFactorAuthenticationResetNotification;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use LogicException;

/**
 * The two-factor challenge, trusted devices, enforcement on every route and
 * resetting a user's two-factor authentication.
 */
final class TwoFactorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(DeviceTrust::class);
        $this->app->singleton(TwoFactorEnforcement::class);
    }

    public function boot(Dispatcher $events): void
    {
        DeviceTrustLifetime::fromConfig($this->app->make('config'));

        $this->configureFortify();
        $this->configureDeviceTrust($events);
        $this->configureEnforcement();

        $events->listen(TwoFactorAuthenticationReset::class, SendTwoFactorAuthenticationResetNotification::class);

        // Denies everyone until the app defines it.
        if (! Gate::has('resetTwoFactorAuthentication')) {
            Gate::define('resetTwoFactorAuthentication', static fn (mixed $user, mixed $target = null): bool => false);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ResetTwoFactorAuthenticationCommand::class]);
        }
    }

    private function configureFortify(): void
    {
        Fortify::generateRecoveryCodesUsing(static fn (): string => Container::getInstance()->make(GenerateRecoveryCode::class)());

        // Nova rebinds only Fortify's concrete class, so this contract binding
        // also runs for Nova's login.
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        $this->app->bind(FortifyTwoFactorLoginRequest::class, TwoFactorLoginRequest::class);
        $this->app->scoped(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
    }

    private function configureDeviceTrust(Dispatcher $events): void
    {
        $events->listen([ValidTwoFactorAuthenticationCodeProvided::class, TwoFactorAuthenticationConfirmed::class], IssueDeviceTrust::class);
        $events->listen(RecoveryCodeReplaced::class, RememberRecoveryCodeUse::class);
        $events->listen([TwoFactorAuthenticationDisabled::class, PasswordUpdatedViaController::class], RevokeDeviceTrust::class);

        // Trust that is bound to an access token ends with the token. The app
        // may swap Sanctum's token model while it boots.
        $this->app->booted(static function () use ($events): void {
            $events->listen('eloquent.deleted: '.Sanctum::personalAccessTokenModel(), static function (PersonalAccessToken $token): void {
                $tokenId = $token->getKey();

                if (! \is_int($tokenId) && ! \is_string($tokenId)) {
                    throw new LogicException(\sprintf('The access token model [%s] needs an integer or string key.', $token::class));
                }

                Container::getInstance()->make(DeviceTrust::class)->forgetAccessToken((string) $tokenId);
            });
        });
    }

    /**
     * Enforcement runs in the "web" and "api" groups, on the app's own routes
     * too. The routes that log in and set two-factor authentication up are
     * exempt, so enforcement can't lock users out of them.
     */
    private function configureEnforcement(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('authentication.two-factor', EnsureTwoFactorAuthenticated::class);

        $kernel = $this->app->make(HttpKernel::class);
        $kernel->addToMiddlewarePriorityAfter(StartHeaderSession::class, PrepareTwoFactorStepUp::class);
        $kernel->addToMiddlewarePriorityAfter(AuthenticatesRequests::class, EnsureTwoFactorAuthenticated::class);

        foreach (['web', 'api'] as $group) {
            if (\array_key_exists($group, $kernel->getMiddlewareGroups())) {
                $kernel->appendMiddlewareToGroup($group, EnsureTwoFactorAuthenticated::class);
            }
        }

        $enforcement = $this->app->make(TwoFactorEnforcement::class);

        foreach ($this->app->make(Contexts::class)->configured() as $context) {
            $enforcement->except(...array_map($context->routeName(...), [
                'login',
                'logout',
                'magic-link',
                'two-factor.challenge',
                'user',
                'password.confirm.*',
                'password.confirmation',
            ]));
            $enforcement->exceptSetup($context->routeName('two-factor.*'));
        }
    }
}
