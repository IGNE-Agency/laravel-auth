<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Config\Repository;
use Laravel\Fortify\Features;

/**
 * Points Fortify, Sanctum and the session at the context of the matched
 * route, and puts the config back afterwards.
 *
 * It runs on RouteMatched rather than in a middleware: the router builds the
 * Fortify controllers, which capture the guard, before route middleware
 * runs, and priority middleware would run before a middleware of its own.
 *
 * On the routes of an added context (Nova) it only makes the context the
 * current one: Nova sets Fortify up itself.
 */
final class ContextSwitch
{
    /**
     * The config keys a context sets.
     */
    private const array KEYS = [
        'auth.defaults.guard',
        'fortify.guard',
        'fortify.passwords',
        'fortify.features',
        'fortify-options',
        'fortify.limiters.login',
        'sanctum.guard',
        'session.cookie',
    ];

    /**
     * The config values from before the current context set them, or null
     * when no context did.
     *
     * @var array<string, mixed>|null
     */
    private ?array $saved = null;

    public function __construct(
        private readonly Contexts $contexts,
        private readonly Repository $config,
        private readonly AuthManager $auth,
    ) {}

    /**
     * Switch to the context, or back to the app's config without one.
     */
    public function switchTo(?Context $context): void
    {
        $this->reset();

        if ($context === null) {
            return;
        }

        $this->contexts->use($context->name);

        if (! $context->configuresFortify) {
            return;
        }

        $this->saved = [];

        foreach (self::KEYS as $key) {
            $this->saved[$key] = $this->config->get($key);
        }

        $this->config->set([
            'fortify.guard' => $context->sessionGuard,
            'fortify.features' => $context->fortifyFeatures(),
            'fortify-options.'.Features::twoFactorAuthentication() => $context->fortifyTwoFactorOptions(),
            // The login route throttles per context with the package's own
            // limiter, so Fortify's shared login throttle stays out.
            'fortify.limiters.login' => 'authentication.login',
            'sanctum.guard' => [$context->sessionGuard],
        ]);

        if ($context->passwordBroker !== null) {
            $this->config->set('fortify.passwords', $context->passwordBroker);
        }

        if ($context->sessionCookie !== null) {
            $this->config->set('session.cookie', $context->sessionCookie);
        }

        $this->auth->shouldUse($context->sessionGuard);
    }

    /**
     * Put back the config from before the current context, and make the
     * default context the current one.
     */
    public function reset(): void
    {
        $this->contexts->use(null);

        if ($this->saved === null) {
            return;
        }

        $saved = $this->saved;
        $this->saved = null;

        $this->config->set($saved);

        $defaultGuard = $saved['auth.defaults.guard'];

        if (is_string($defaultGuard)) {
            $this->auth->shouldUse($defaultGuard);
        }
    }
}
