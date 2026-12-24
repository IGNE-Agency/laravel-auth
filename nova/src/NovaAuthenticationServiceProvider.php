<?php

declare(strict_types=1);

namespace Igne\Auth\Nova;

use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\TwoFactor\TwoFactorEnforcement;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\TwoFactorConfirmedResponse;
use Laravel\Fortify\Contracts\TwoFactorDisabledResponse;
use Laravel\Fortify\Features;
use Laravel\Nova\Events\ServingNova;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaCoreServiceProvider;
use Laravel\Nova\Util;
use Laravel\Octane\Events\RequestTerminated;

/**
 * Lets Nova's own screens handle two-factor authentication: its login,
 * challenge and password reset pages skip the enforcement, its User Security
 * page sets two-factor authentication up and reloads once it is, and its
 * users are sent to those pages instead of getting a JSON 403.
 *
 * Nova is a context of its own. The package never changes Fortify's config
 * on Nova's routes: Nova sets it up itself.
 */
final class NovaAuthenticationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(self::path('config/authentication-nova.php'), 'authentication-nova');
    }

    public function boot(): void
    {
        if (! $this->novaIsLoaded()) {
            return;
        }

        $this->configurePublishing();
        $this->loadTranslationsFrom(self::path('lang'), 'authentication-nova');

        $this->app->make(Contexts::class)->extend('nova', $this->context(...), self::isNovaRoute(...));

        $enforcement = $this->app->make(TwoFactorEnforcement::class);
        $enforcement->except(...$this->exemptions());
        $enforcement->exceptSetup(...$this->setupExemptions());
        $enforcement->respondUsing($this->app->make(NovaTwoFactorResponder::class));

        $this->reloadUserSecurityAfterTwoFactorChange();
        $this->hideChromeDuringTwoFactorSetup();

        // Nova registers its routes once the app booted.
        $this->app->booted(function (): void {
            $this->registerPasswordConfirmationRoute();
        });
    }

    private function novaIsLoaded(): bool
    {
        return class_exists(NovaCoreServiceProvider::class)
            && $this->app instanceof Application
            && $this->app->providerIsLoaded(NovaCoreServiceProvider::class);
    }

    private function configurePublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            self::path('config/authentication-nova.php') => $this->app->configPath('authentication-nova.php'),
        ], 'authentication-nova-config');

        $this->publishes([
            self::path('lang') => $this->app->langPath('vendor/authentication-nova'),
        ], 'authentication-nova-lang');
    }

    /**
     * Build the Nova context from Nova's Fortify features, Nova's guard and
     * password broker, and the "authentication-nova" options.
     */
    private function context(): Context
    {
        $config = $this->app->make(Repository::class);
        $fortify = Nova::fortify();
        $options = $config->get('authentication-nova.features', []);
        $options = is_array($options) ? $options : [];
        $features = [];

        foreach ([
            Feature::TwoFactor->value => Features::twoFactorAuthentication(),
            Feature::PasswordReset->value => Features::resetPasswords(),
            Feature::PasswordUpdate->value => Features::updatePasswords(),
        ] as $feature => $fortifyFeature) {
            $features[$feature] = $fortify->enabled($fortifyFeature) ? ($options[$feature] ?? true) : false;
        }

        foreach ([Feature::MagicLink->value, Feature::Sessions->value, Feature::NewDeviceNotification->value] as $feature) {
            $features[$feature] = $options[$feature] ?? false;
        }

        $passwordBroker = $config->get('nova.passwords');

        return Context::fromConfig('nova', [
            'prefix' => Nova::path(),
            'session_guard' => Util::userGuard(),
            'api_guard' => Util::userGuard(),
            'password_broker' => is_string($passwordBroker) ? $passwordBroker : null,
            'features' => $features,
            'mail_links' => $config->get('authentication-nova.mail_links', []),
        ], $this->app->make(Contexts::class)->default()->featureOptions, false);
    }

    /**
     * Determine whether the route is one of Nova's: they all run in one of
     * Nova's middleware groups.
     */
    private static function isNovaRoute(Route $route): bool
    {
        foreach ($route->middleware() as $middleware) {
            if ($middleware === 'nova' || str_starts_with($middleware, 'nova:')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The Nova routes that skip every check: logging in and out, the
     * challenge, the password reset pages and the assets.
     *
     * @return list<string>
     */
    private function exemptions(): array
    {
        return [
            'nova.pages.login',
            'nova.login',
            'nova.logout',
            'nova.two-factor.login',
            $this->novaPath('user-security/two-factor-challenge'),
            'nova.pages.password.email',
            'nova.password.email',
            'nova.pages.password.reset',
            'nova.password.reset',
            'nova-api/scripts/*',
            'nova-api/styles/*',
        ];
    }

    /**
     * The Nova routes that skip the setup check: the User Security page and
     * its endpoints, which set two-factor authentication up, and the
     * notifications every Nova page loads.
     *
     * @return list<string>
     */
    private function setupExemptions(): array
    {
        return [
            'nova.pages.user-security',
            $this->novaPath('user-security'),
            $this->novaPath('user-security/*'),
            'nova-api/nova-notifications',
            'nova-api/nova-notifications/*',
        ];
    }

    /**
     * Decorate the responses of confirming and disabling two-factor
     * authentication, which Nova's User Security page shares with the API,
     * also when the app binds its own.
     */
    private function reloadUserSecurityAfterTwoFactorChange(): void
    {
        foreach ([TwoFactorConfirmedResponse::class, TwoFactorDisabledResponse::class] as $contract) {
            $this->app->extend($contract, static fn (Responsable $response): ReloadUserSecurityAfterTwoFactorChange => new ReloadUserSecurityAfterTwoFactorChange($response));
        }
    }

    /**
     * Show only User Security while the user must set up two-factor
     * authentication, and put Nova's settings back after every request, on
     * Octane too.
     */
    private function hideChromeDuringTwoFactorSetup(): void
    {
        // Nova syncs Fortify's config in its own serving listener, which the
        // app's providers register while they boot; this one runs after it.
        $hideChrome = $this->app->make(HideChromeDuringTwoFactorSetup::class);

        $this->app->booted(static function () use ($hideChrome): void {
            Nova::serving(static fn (ServingNova $event) => $hideChrome->apply($event->request));
        });

        $restore = static fn () => $hideChrome->restore();
        $events = $this->app->make(Dispatcher::class);
        $events->listen(RequestHandled::class, $restore);

        if (class_exists(RequestTerminated::class)) {
            $events->listen(RequestTerminated::class, $restore);
        }
    }

    /**
     * Nova sends an Inertia request with a lapsed password confirmation to
     * the route named "password.confirm". Without a frontend that defines it,
     * that route redirects to Nova's own confirmation page.
     */
    private function registerPasswordConfirmationRoute(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        $router = $this->app->make(Router::class);
        $routes = $router->getRoutes();
        $routes->refreshNameLookups();

        if ($routes->hasNamedRoute('password.confirm')) {
            return;
        }

        $router->redirect('user/confirm-password', Nova::url('/user-security/confirm-password'))->name('password.confirm');

        $routes->refreshNameLookups();
    }

    private function novaPath(string $uri): string
    {
        return ltrim(trim(Nova::path(), '/').'/'.$uri, '/');
    }

    private static function path(string $path): string
    {
        return dirname(__DIR__).'/'.$path;
    }
}
