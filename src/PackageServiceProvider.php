<?php

declare(strict_types=1);

namespace Igne\Auth;

use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Container\Container;
use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Laravel\Fortify\Fortify;

/**
 * The package's config, translations and migrations, their publishing, and
 * the scheduled pruning of what the features store.
 */
final class PackageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(self::path('config/authentication.php'), 'authentication');

        // The package registers Fortify's routes itself, per context.
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        $this->loadTranslations();
        $this->schedulePruning();

        if ($this->app->runningInConsole()) {
            $this->offerPublishing();
        }
    }

    public static function path(string $path): string
    {
        return \dirname(__DIR__).'/'.$path;
    }

    private function offerPublishing(): void
    {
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
     * Laravel's "auth" group gets the package's lines only for the locales
     * the app doesn't translate that group for itself.
     */
    private function loadTranslations(): void
    {
        $this->loadTranslationsFrom(self::path('lang'), 'authentication');

        $this->callAfterResolving('translator', function (Translator $translator): void {
            foreach (glob(self::path('lang/*/auth.php')) ?: [] as $file) {
                $locale = basename(\dirname($file));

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

    private function schedulePruning(): void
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
}
