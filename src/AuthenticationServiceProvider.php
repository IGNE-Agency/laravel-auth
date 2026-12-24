<?php

declare(strict_types=1);

namespace Igne\Auth;

use Closure;
use Dedoc\Scramble\Scramble;
use Igne\Auth\AccountDeletion\EnsureDeletesAccountsIsBound;
use Igne\Auth\Audit\Listeners\AuditEventSubscriber;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Contexts\ContextSwitch;
use Igne\Auth\Contexts\Listeners\ResetContext;
use Igne\Auth\Contexts\Listeners\SwitchContext;
use Igne\Auth\EmailChange\Listeners\FlagEmailChangeRevertTokens;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Http\Middleware\AcceptJson;
use Igne\Auth\Http\RateLimiters;
use Igne\Auth\IdentityConfirmation\ConfirmIdentity;
use Igne\Auth\IdentityConfirmation\Http\Middleware\EnsureIdentityConfirmed;
use Igne\Auth\IdentityConfirmation\Http\Responses\RecordIdentityConfirmation;
use Igne\Auth\KnownDevices\Events\LoggedInOnNewDevice;
use Igne\Auth\KnownDevices\KnownDevices;
use Igne\Auth\KnownDevices\Listeners\RememberLoginDevice;
use Igne\Auth\Lockout\Events\AuthenticationMethodLockedOut;
use Igne\Auth\Lockout\Listeners\RecordTwoFactorFailure;
use Igne\Auth\Lockout\Listeners\ResetPasswordLockout;
use Igne\Auth\Lockout\Listeners\ResetTwoFactorLockout;
use Igne\Auth\Lockout\Listeners\SendLockoutNotification;
use Igne\Auth\Lockout\LockoutSettings;
use Igne\Auth\Login\AuthenticateCredentials;
use Igne\Auth\Login\Http\Requests\LoginRequest;
use Igne\Auth\Login\Http\Responses\LoginResponse;
use Igne\Auth\Login\Http\Responses\LogoutResponse;
use Igne\Auth\NewDeviceNotification\Listeners\SendNewDeviceNotification;
use Igne\Auth\OpenApi\Scramble\ScrambleIntegration;
use Igne\Auth\Passwords\Actions\ResetPassword;
use Igne\Auth\Passwords\Actions\UpdatePassword;
use Igne\Auth\Passwords\Http\Middleware\ConcealPasswordResetOutcome;
use Igne\Auth\Passwords\Http\Middleware\EnsurePasswordAuthenticatable;
use Igne\Auth\Sessions\HeaderSessionFactory;
use Igne\Auth\Sessions\Http\Middleware\StartHeaderSession;
use Igne\Auth\Sessions\Listeners\RevokeOtherSessionsAfterPasswordUpdate;
use Igne\Auth\Sessions\Listeners\RevokeSessionsAfterPasswordReset;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Igne\Auth\Tokens\AccessTokenIdleTimeout;
use Igne\Auth\Tokens\Contracts\IssuesAccessTokens;
use Igne\Auth\TwoFactor\Console\ResetTwoFactorAuthenticationCommand;
use Igne\Auth\TwoFactor\DeviceTrust;
use Igne\Auth\TwoFactor\DeviceTrustLifetime;
use Igne\Auth\TwoFactor\Events\TwoFactorAuthenticationReset;
use Igne\Auth\TwoFactor\GenerateRecoveryCode;
use Igne\Auth\TwoFactor\Http\Middleware\EnsureTwoFactorAuthenticated;
use Igne\Auth\TwoFactor\Http\Middleware\PrepareTwoFactorStepUp;
use Igne\Auth\TwoFactor\Http\Requests\TwoFactorLoginRequest;
use Igne\Auth\TwoFactor\Http\Responses\TwoFactorLoginResponse;
use Igne\Auth\TwoFactor\Listeners\IssueDeviceTrust;
use Igne\Auth\TwoFactor\Listeners\RememberRecoveryCodeUse;
use Igne\Auth\TwoFactor\Listeners\RevokeDeviceTrust;
use Igne\Auth\TwoFactor\Listeners\SendTwoFactorAuthenticationResetNotification;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Igne\Auth\TwoFactor\RedirectIfTwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\TwoFactorEnforcement;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Config\Repository;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Wires the package into Fortify and Sanctum.
 *
 * The provider registers before Fortify's (igne-agency sorts before laravel),
 * and Fortify's register() binds its own response classes. So every Fortify
 * binding and callback is set in boot(), after all providers registered.
 */
final class AuthenticationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(self::path('config/authentication.php'), 'authentication');

        Fortify::ignoreRoutes();

        $this->app->scoped(IssuesAccessTokens::class, static function (Application $app): IssuesAccessTokens {
            $issuer = $app->make(Repository::class)->string('authentication.tokens.issuer');
            $tokenIssuer = $app->make($issuer);

            if (! $tokenIssuer instanceof IssuesAccessTokens) {
                throw new LogicException("The access token issuer [{$issuer}] must implement [".IssuesAccessTokens::class.'].');
            }

            return $tokenIssuer;
        });

        $this->app->singleton(Contexts::class);
        $this->app->singleton(ContextSwitch::class);
        $this->app->scoped(HeaderSessionFactory::class);
        $this->app->scoped(DeviceTrust::class);
        $this->app->scoped(KnownDevices::class);
        $this->app->singleton(TwoFactorEnforcement::class);
    }

    public function boot(): void
    {
        $this->configurePublishing();
        $this->configureTranslations();

        $this->configureContexts();
        $this->configureFortify();
        $this->configureTokens();
        $this->configureTwoFactor();
        $this->configureGates();
        $this->configureLockout();
        $this->configureKnownDevices();
        $this->configureSessions();
        $this->configureEmailChange();
        $this->configureAudit();
        $this->configureMiddleware();
        $this->configureRateLimiting();
        $this->configureRoutes();
        $this->configureCommands();
        $this->configureSchedule();
        $this->configureOpenApi();
    }

    private function configurePublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            self::path('config/authentication.php') => $this->app->configPath('authentication.php'),
        ], 'authentication-config');

        $this->publishes([
            self::path('lang') => $this->app->langPath('vendor/authentication'),
        ], 'authentication-lang');

        $this->publishesMigrations([
            self::path('database/migrations') => $this->app->databasePath('migrations'),
        ], 'authentication-migrations');
    }

    /**
     * Load the package's translations, and fill in Laravel's "auth" group
     * with the package's own lines, for each locale the app doesn't
     * translate that group for itself.
     */
    private function configureTranslations(): void
    {
        $this->loadTranslationsFrom(self::path('lang'), 'authentication');

        $this->callAfterResolving('translator', function (Translator $translator): void {
            foreach (glob(self::path('lang/*/auth.php')) ?: [] as $file) {
                $locale = basename(dirname($file));

                if (file_exists($this->app->langPath("{$locale}/auth.php"))) {
                    continue;
                }

                /** @var array<string, string> $lines */
                $lines = require $file;
                $translator->load('*', 'auth', $locale);
                $translator->addLines(Arr::prependKeysWith($lines, 'auth.'), $locale);
            }
        });
    }

    /**
     * Switch Fortify, Sanctum and the session to the context of every matched
     * route, put the config back after the request, and check the contexts
     * and the bindings their features need once every provider, integrations
     * included, booted.
     */
    private function configureContexts(): void
    {
        $events = $this->app->make(Dispatcher::class);
        $events->listen(RouteMatched::class, SwitchContext::class);
        $events->listen(RequestHandled::class, ResetContext::class);

        $this->app->booted(static function (Application $app): void {
            $app->make(Contexts::class)->validate();
            $app->make(EnsureDeletesAccountsIsBound::class)();
        });
    }

    /**
     * Point Fortify at the package's credential check, actions and responses.
     * Apps override the actions with the same Fortify calls in their own
     * providers, which boot after this one.
     */
    private function configureFortify(): void
    {
        // Nova keeps the first callbacks it sees in static properties, so the
        // callbacks resolve their classes from the current container instead
        // of capturing this provider's application.
        Fortify::authenticateUsing(static fn (Request $request) => Container::getInstance()->make(AuthenticateCredentials::class)($request));
        Fortify::confirmPasswordsUsing(static fn (mixed $user, ?string $password = null): bool => Container::getInstance()->make(ConfirmIdentity::class)($user, $password));
        Fortify::resetUserPasswordsUsing(ResetPassword::class);
        Fortify::updateUserPasswordsUsing(UpdatePassword::class);
        Fortify::generateRecoveryCodesUsing(static fn (): string => Container::getInstance()->make(GenerateRecoveryCode::class)());

        // Nova rebinds only Fortify's concrete class, so this contract binding
        // also runs for Nova's login.
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        $this->app->bind(FortifyLoginRequest::class, LoginRequest::class);
        $this->app->bind(FortifyTwoFactorLoginRequest::class, TwoFactorLoginRequest::class);
        $this->app->scoped(LoginResponseContract::class, LoginResponse::class);
        $this->app->scoped(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->scoped(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);

        // Also when the app or Nova binds its own confirmation response.
        $this->app->extend(PasswordConfirmedResponse::class, static fn (Responsable $response): RecordIdentityConfirmation => new RecordIdentityConfirmation($response));
    }

    private function configureTokens(): void
    {
        Sanctum::authenticateAccessTokensUsing(static fn (PersonalAccessToken $token, bool $isValid): bool => $isValid && ! AccessTokenIdleTimeout::isIdle($token->last_used_at, $token->created_at));
    }

    private function configureLockout(): void
    {
        LockoutSettings::fromConfig($this->app->make('config'));

        $events = $this->app->make(Dispatcher::class);
        $events->listen(AuthenticationMethodLockedOut::class, SendLockoutNotification::class);
        $events->listen(TwoFactorAuthenticationFailed::class, RecordTwoFactorFailure::class);
        $events->listen(ValidTwoFactorAuthenticationCodeProvided::class, ResetTwoFactorLockout::class);
        $events->listen(PasswordReset::class, ResetPasswordLockout::class);
    }

    private function configureKnownDevices(): void
    {
        $events = $this->app->make(Dispatcher::class);
        $events->listen(Login::class, RememberLoginDevice::class);
        $events->listen(LoggedInOnNewDevice::class, SendNewDeviceNotification::class);
    }

    private function configureTwoFactor(): void
    {
        $events = $this->app->make(Dispatcher::class);
        $events->listen(TwoFactorAuthenticationReset::class, SendTwoFactorAuthenticationResetNotification::class);

        $this->configureDeviceTrust($events);
        $this->configureTwoFactorEnforcement();
    }

    private function configureDeviceTrust(Dispatcher $events): void
    {
        DeviceTrustLifetime::fromConfig($this->app->make('config'));

        $events->listen([ValidTwoFactorAuthenticationCodeProvided::class, TwoFactorAuthenticationConfirmed::class], IssueDeviceTrust::class);
        $events->listen(RecoveryCodeReplaced::class, RememberRecoveryCodeUse::class);
        $events->listen([TwoFactorAuthenticationDisabled::class, PasswordUpdatedViaController::class], RevokeDeviceTrust::class);

        // Trust that is bound to an access token ends with the token. The app
        // may swap Sanctum's token model while it boots.
        $this->app->booted(static function () use ($events): void {
            $events->listen('eloquent.deleted: '.Sanctum::personalAccessTokenModel(), static function (PersonalAccessToken $token): void {
                $tokenId = $token->getKey();

                if (! is_int($tokenId) && ! is_string($tokenId)) {
                    throw new LogicException(sprintf('The access token model [%s] needs an integer or string key.', $token::class));
                }

                Container::getInstance()->make(DeviceTrust::class)->forgetAccessToken((string) $tokenId);
            });
        });
    }

    /**
     * Exempt the package's own routes from the checks they serve: logging in,
     * the challenge and the setup itself.
     */
    private function configureTwoFactorEnforcement(): void
    {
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

    /**
     * Define the gates of the admin operations on accounts to deny everyone,
     * unless the app defines them itself.
     */
    private function configureGates(): void
    {
        foreach (['resetTwoFactorAuthentication', 'suspendAccount', 'logOutEverywhere'] as $ability) {
            if (! Gate::has($ability)) {
                Gate::define($ability, static fn (mixed $user, mixed $target = null): bool => false);
            }
        }
    }

    /**
     * Log a user out everywhere after a password reset, and elsewhere after a
     * password change.
     */
    private function configureSessions(): void
    {
        $events = $this->app->make(Dispatcher::class);
        $events->listen(PasswordReset::class, RevokeSessionsAfterPasswordReset::class);
        $events->listen(PasswordUpdatedViaController::class, RevokeOtherSessionsAfterPasswordUpdate::class);
    }

    /**
     * Note a change of two-factor authentication on the user's open "this
     * wasn't me" links, so using one resets it.
     */
    private function configureEmailChange(): void
    {
        $this->app->make(Dispatcher::class)->listen([
            TwoFactorAuthenticationEnabled::class,
            TwoFactorAuthenticationConfirmed::class,
            TwoFactorAuthenticationDisabled::class,
            RecoveryCodesGenerated::class,
        ], FlagEmailChangeRevertTokens::class);
    }

    /**
     * Write the security events to the audit log. The subscriber listens
     * after the package's own listeners, so it sees the factors they record.
     */
    private function configureAudit(): void
    {
        $this->app->make(Dispatcher::class)->subscribe(AuditEventSubscriber::class);
    }

    /**
     * Register the middleware aliases. The header session runs right after
     * where a cookie session would start, before authentication and
     * throttling; the two-factor enforcement runs in the "web" and "api"
     * groups, right after authentication.
     */
    private function configureMiddleware(): void
    {
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('authentication.accept-json', AcceptJson::class);
        $router->aliasMiddleware('authentication.header-session', StartHeaderSession::class);
        $router->aliasMiddleware('authentication.password-authenticatable', EnsurePasswordAuthenticatable::class);
        $router->aliasMiddleware('authentication.conceal-password-reset', ConcealPasswordResetOutcome::class);
        $router->aliasMiddleware('authentication.two-factor', EnsureTwoFactorAuthenticated::class);
        $router->aliasMiddleware('authentication.confirmed', EnsureIdentityConfirmed::class);

        $kernel = $this->app->make(HttpKernel::class);
        $kernel->addToMiddlewarePriorityAfter(StartSession::class, StartHeaderSession::class);
        $kernel->addToMiddlewarePriorityAfter(StartHeaderSession::class, PrepareTwoFactorStepUp::class);
        $kernel->addToMiddlewarePriorityAfter(AuthenticatesRequests::class, EnsureTwoFactorAuthenticated::class);
        $kernel->addToMiddlewarePriorityAfter(EnsureTwoFactorAuthenticated::class, EnsureIdentityConfirmed::class);

        foreach (['web', 'api'] as $group) {
            if (array_key_exists($group, $kernel->getMiddlewareGroups())) {
                $kernel->appendMiddlewareToGroup($group, EnsureTwoFactorAuthenticated::class);
            }
        }
    }

    private function configureRateLimiting(): void
    {
        RateLimiters::register();
    }

    private function configureRoutes(): void
    {
        if (! config('authentication.routes.enabled') || ($this->app instanceof CachesRoutes && $this->app->routesAreCached())) {
            return;
        }

        /** @var Closure(Context): void $routes */
        $routes = require self::path('routes/authentication.php');

        foreach ($this->app->make(Contexts::class)->configured() as $context) {
            Route::group([
                'prefix' => $context->prefix,
                'middleware' => [AcceptJson::class, ...$context->middleware],
                'as' => $context->routeNamePrefix(),
                Contexts::ROUTE_ACTION => $context->name,
            ], static fn () => $routes($context));
        }
    }

    private function configureCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ResetTwoFactorAuthenticationCommand::class]);
        }
    }

    private function configureSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            if (! config('authentication.schedule')) {
                return;
            }

            $schedule->command('sanctum:prune-expired', ['--hours' => config()->integer('authentication.expiration.access_token.prune_after_hours', 24)])->daily();
            $contexts = Container::getInstance()->make(Contexts::class)->all();

            $schedule->command('model:prune', ['--model' => array_values(array_unique([
                config()->string('authentication.email_tokens.model', EmailToken::class),
                ...array_map(static fn (Context $context): string => $context->stringOption(Feature::TwoFactor, 'model', TrustedDevice::class), $contexts),
                config()->string('authentication.audit.model', AuditLog::class),
                AccountSuspension::class,
            ]))])->daily();
        });
    }

    /**
     * Document the package routes in the app's Scramble spec, when the app
     * uses Scramble.
     */
    private function configureOpenApi(): void
    {
        if (! class_exists(Scramble::class)) {
            return;
        }

        $this->app->make(ScrambleIntegration::class)->boot();
    }

    private static function path(string $path): string
    {
        return dirname(__DIR__).'/'.$path;
    }
}
