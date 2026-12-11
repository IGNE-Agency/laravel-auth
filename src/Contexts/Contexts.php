<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Closure;
use Igne\Auth\Feature;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use InvalidArgumentException;
use LogicException;

/**
 * The contexts from "authentication.contexts", plus those an integration
 * adds (Nova), and the context of the current request.
 *
 * Contexts are built from the config on every call, so a changed config
 * applies at once. Outside a context's routes, such as on the app's own
 * routes, in a queued job or in a command, the current context is the
 * default one.
 */
final class Contexts
{
    /**
     * The route action key that holds the name of a route's context.
     */
    public const string ROUTE_ACTION = 'authentication_context';

    private ?string $current = null;

    /**
     * @var array<string, array{factory: Closure(): Context, matcher: Closure(Route): bool}>
     */
    private array $extensions = [];

    public function __construct(private readonly Repository $config) {}

    /**
     * Add a context that an integration defines, with the routes it owns.
     *
     * @param  Closure(): Context  $factory
     * @param  Closure(Route): bool  $matcher
     */
    public function extend(string $name, Closure $factory, Closure $matcher): void
    {
        $this->extensions[$name] = ['factory' => $factory, 'matcher' => $matcher];
    }

    /**
     * Get the contexts whose routes the package registers.
     *
     * @return list<Context>
     */
    public function configured(): array
    {
        return array_map($this->get(...), array_map(strval(...), array_keys($this->settings())));
    }

    /**
     * Get every context, the added ones included.
     *
     * @return list<Context>
     */
    public function all(): array
    {
        return [...$this->configured(), ...array_map($this->get(...), array_map(strval(...), array_keys($this->extensions)))];
    }

    /**
     * @throws InvalidArgumentException when no context has the name
     */
    public function get(string $name): Context
    {
        if (isset($this->extensions[$name])) {
            return ($this->extensions[$name]['factory'])();
        }

        $settings = $this->settings();

        if (! isset($settings[$name]) || ! is_array($settings[$name])) {
            throw new InvalidArgumentException("No authentication context is named [{$name}].");
        }

        return Context::fromConfig($name, $settings[$name], $name === Context::DEFAULT ? [] : $this->default()->featureOptions);
    }

    public function default(): Context
    {
        return $this->get(Context::DEFAULT);
    }

    /**
     * Get the context of the current request, or the default context.
     */
    public function current(): Context
    {
        return $this->get($this->current ?? Context::DEFAULT);
    }

    /**
     * Make the named context the current one; null goes back to the default.
     */
    public function use(?string $name): void
    {
        $this->current = $name;
    }

    /**
     * Get the context that owns the route, or null for the app's own routes.
     */
    public function forRoute(Route $route): ?Context
    {
        $name = $route->getAction(self::ROUTE_ACTION);

        if (is_string($name)) {
            return $this->get($name);
        }

        foreach ($this->extensions as $extensionName => $extension) {
            if (($extension['matcher'])($route)) {
                return $this->get((string) $extensionName);
            }
        }

        return null;
    }

    /**
     * Check the contexts: a default one exists, names and prefixes are
     * unique, every guard and password broker they name exists, a context's
     * guards share one model, more than one model only comes with UUID or
     * ULID keys, and contexts of different models don't share password reset
     * tokens.
     *
     * @throws LogicException
     */
    public function validate(): void
    {
        if (! array_key_exists(Context::DEFAULT, $this->settings())) {
            throw new LogicException('The [authentication.contexts] setting needs a ['.Context::DEFAULT.'] context.');
        }

        $prefixes = [];

        foreach ($this->configured() as $context) {
            if (isset($this->extensions[$context->name])) {
                throw new LogicException("The [{$context->name}] authentication context is defined by an integration; pick another name.");
            }

            $prefix = trim($context->prefix, '/');

            if (isset($prefixes[$prefix])) {
                throw new LogicException("The [{$prefixes[$prefix]}] and [{$context->name}] authentication contexts both use the [{$prefix}] prefix.");
            }

            $prefixes[$prefix] = $context->name;

            foreach ([$context->sessionGuard, $context->apiGuard] as $guard) {
                if (! is_array($this->config->get("auth.guards.{$guard}"))) {
                    throw new LogicException("The [{$context->name}] authentication context uses the [{$guard}] guard, which is not defined.");
                }
            }

            if ($context->passwordBroker !== null && ! is_array($this->config->get("auth.passwords.{$context->passwordBroker}"))) {
                throw new LogicException("The [{$context->name}] authentication context uses the [{$context->passwordBroker}] password broker, which is not defined.");
            }
        }

        $this->validateModels();
        $this->validateMagicLinkUrls();
    }

    /**
     * The magic link mail shows the code to type apart from the link, so the
     * link can't carry it: a link leaks through browser history and referrers,
     * and a code in it would skip the lockout that guards typed codes.
     *
     * @throws LogicException
     */
    private function validateMagicLinkUrls(): void
    {
        foreach ($this->all() as $context) {
            $url = $context->mailLink(Feature::MagicLink, 'url');

            if (is_string($url) && str_contains($url, '{code}')) {
                throw new LogicException("The [mail_links.magic_link.url] setting of the [{$context->name}] context holds [{code}]; link with [{token}] instead.");
            }
        }
    }

    /**
     * @throws LogicException
     */
    private function validateModels(): void
    {
        $models = [];
        $brokerTables = [];
        $apiGuardsWithoutModel = [];

        foreach ($this->all() as $context) {
            $model = $this->modelOf($context->sessionGuard);
            $apiModel = $this->modelOf($context->apiGuard);

            if ($apiModel === null) {
                $apiGuardsWithoutModel[] = $context->apiGuard;
            } elseif ($apiModel !== $model) {
                throw new LogicException("The [{$context->name}] authentication context's guards [{$context->sessionGuard}] and [{$context->apiGuard}] use different models.");
            }

            if ($model === null) {
                continue;
            }

            $models[$model] = true;

            if (! $context->configuresFortify) {
                continue;
            }

            $broker = $context->passwordBroker ?? $this->config->get('fortify.passwords') ?? $this->config->get('auth.defaults.passwords');
            $table = is_string($broker) ? $this->config->get("auth.passwords.{$broker}.table") : null;

            if (! is_string($table)) {
                continue;
            }

            $owner = $brokerTables[$table] ?? null;

            if ($owner !== null && $owner['model'] !== $model) {
                throw new LogicException("The [{$owner['context']}] and [{$context->name}] authentication contexts log in different models, so their password brokers can't share the [{$table}] table.");
            }

            $brokerTables[$table] = ['context' => $context->name, 'model' => $model];
        }

        if (count($models) < 2) {
            return;
        }

        // Sanctum accepts the token of any model on a guard without a
        // provider.
        if ($apiGuardsWithoutModel !== []) {
            throw new LogicException(sprintf(
                'The authentication contexts log in more than one model, so every API guard needs a user provider, but [%s] has none.',
                implode(', ', array_unique($apiGuardsWithoutModel)),
            ));
        }

        foreach (array_keys($models) as $model) {
            if ((new $model)->getKeyType() === 'int') {
                throw new LogicException(sprintf(
                    'The authentication contexts log in more than one model [%s], so every model needs UUID or ULID keys, but [%s] has integer keys.',
                    implode(', ', array_keys($models)),
                    $model,
                ));
            }
        }
    }

    /**
     * Get the Eloquent model a guard's user provider returns, or null for a
     * provider without one.
     *
     * @return class-string<Model>|null
     */
    private function modelOf(string $guard): ?string
    {
        $provider = $this->config->get("auth.guards.{$guard}.provider");
        $model = is_string($provider) ? $this->config->get("auth.providers.{$provider}.model") : null;

        return is_string($model) && is_a($model, Model::class, true) ? $model : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function settings(): array
    {
        $settings = $this->config->get('authentication.contexts', []);

        return is_array($settings) ? $settings : throw new LogicException('The [authentication.contexts] setting must be an array.');
    }
}
