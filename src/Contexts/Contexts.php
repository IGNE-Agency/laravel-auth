<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Closure;
use Igne\Auth\Feature;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

/**
 * Contexts are built from the config on every call, so a changed config
 * applies at once.
 *
 * @api
 */
final class Contexts
{
    public const string ROUTE_ACTION = 'authentication_context';

    private ?string $current = null;

    /**
     * @var array<string, ContextExtension>
     */
    private array $extensions = [];

    public function __construct(private readonly Repository $config) {}

    /**
     * Add a context whose routes an integration registers.
     *
     * @param  Closure(): Context  $factory
     * @param  Closure(Route): bool  $matcher
     */
    public function extend(string $name, Closure $factory, Closure $matcher): void
    {
        $this->extensions[$name] = new ContextExtension($factory, $matcher);
    }

    /**
     * Get the contexts whose routes the package registers.
     *
     * @return list<Context>
     */
    public function configured(): array
    {
        return $this->named(array_keys($this->settings()));
    }

    /**
     * Includes the contexts added with extend().
     *
     * @return list<Context>
     */
    public function all(): array
    {
        return [...$this->configured(), ...$this->named(array_keys($this->extensions))];
    }

    /**
     * @throws InvalidArgumentException when no context has the name
     */
    public function get(string $name): Context
    {
        if (isset($this->extensions[$name])) {
            return ($this->extensions[$name]->factory)();
        }

        $settings = $this->settings();

        if (! isset($settings[$name]) || ! \is_array($settings[$name])) {
            throw new InvalidArgumentException("No authentication context is named [{$name}].");
        }

        return Context::fromConfig($name, $settings[$name], $name === Context::DEFAULT ? [] : $this->default()->featureOptions);
    }

    public function default(): Context
    {
        return $this->get(Context::DEFAULT);
    }

    /**
     * Outside a context's routes, such as in a queued job or a command, this
     * is the default context.
     */
    public function current(): Context
    {
        return $this->get($this->current ?? Context::DEFAULT);
    }

    /**
     * Null goes back to the default context.
     */
    public function use(?string $name): void
    {
        $this->current = $name;
    }

    /**
     * Null for the app's own routes.
     */
    public function forRoute(Route $route): ?Context
    {
        $name = $route->getAction(self::ROUTE_ACTION);

        if (\is_string($name)) {
            return $this->get($name);
        }

        $extensionName = collect($this->extensions)->search(fn (ContextExtension $extension): bool => ($extension->matcher)($route));

        return $extensionName === false ? null : $this->get($extensionName);
    }

    /**
     * @throws LogicException
     */
    public function validate(): void
    {
        if (! \array_key_exists(Context::DEFAULT, $this->settings())) {
            throw new LogicException('The [authentication.contexts] setting needs a ['.Context::DEFAULT.'] context.');
        }

        $this->validatePrefixes();

        foreach ($this->configured() as $context) {
            $this->validateReferences($context);
        }

        $this->validateModels();
        $this->validateBrokerTables();
        $this->validateMagicLinkUrls();
    }

    /**
     * @throws LogicException
     */
    private function validatePrefixes(): void
    {
        $contextsSharingPrefix = collect($this->configured())
            ->groupBy(fn (Context $context): string => trim($context->prefix, '/'))
            ->first(fn (Collection $contexts): bool => $contexts->count() > 1);

        if ($contextsSharingPrefix !== null) {
            [$first, $second] = $contextsSharingPrefix->all();

            throw new LogicException(\sprintf('The [%s] and [%s] authentication contexts both use the [%s] prefix.', $first->name, $second->name, trim($first->prefix, '/')));
        }
    }

    /**
     * @throws LogicException
     */
    private function validateReferences(Context $context): void
    {
        if (isset($this->extensions[$context->name])) {
            throw new LogicException("The [{$context->name}] authentication context is defined by an integration; pick another name.");
        }

        $undefinedGuard = collect([$context->sessionGuard, $context->apiGuard])
            ->first(fn (string $guard): bool => ! \is_array($this->config->get("auth.guards.{$guard}")));

        if ($undefinedGuard !== null) {
            throw new LogicException("The [{$context->name}] authentication context uses the [{$undefinedGuard}] guard, which is not defined.");
        }

        if ($context->passwordBroker !== null && ! \is_array($this->config->get("auth.passwords.{$context->passwordBroker}"))) {
            throw new LogicException("The [{$context->name}] authentication context uses the [{$context->passwordBroker}] password broker, which is not defined.");
        }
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
        $context = collect($this->all())->first(function (Context $context): bool {
            $url = $context->mailLink(Feature::MagicLink, 'url');

            return \is_string($url) && str_contains($url, '{code}');
        });

        if ($context !== null) {
            throw new LogicException("The [mail_links.magic_link.url] setting of the [{$context->name}] context holds [{code}]; link with [{token}] instead.");
        }
    }

    /**
     * @throws LogicException
     */
    private function validateModels(): void
    {
        $contexts = collect($this->all());

        $contextWithMixedModels = $contexts->first(function (Context $context): bool {
            $apiModel = $this->modelOf($context->apiGuard);

            return $apiModel !== null && $apiModel !== $this->modelOf($context->sessionGuard);
        });

        if ($contextWithMixedModels !== null) {
            throw new LogicException("The [{$contextWithMixedModels->name}] authentication context's guards [{$contextWithMixedModels->sessionGuard}] and [{$contextWithMixedModels->apiGuard}] use different models.");
        }

        $models = $contexts->map(fn (Context $context): ?string => $this->modelOf($context->sessionGuard))->filter()->unique()->values();

        if ($models->count() > 1) {
            $apiGuardsWithoutModel = $contexts
                ->filter(fn (Context $context): bool => $this->modelOf($context->apiGuard) === null)
                ->map(fn (Context $context): string => $context->apiGuard);

            $this->validateMultipleModels($models->all(), $apiGuardsWithoutModel->unique()->values()->all());
        }
    }

    /**
     * Sanctum accepts the token of any model on a guard without a provider,
     * and integer keys of different models collide in the shared tables.
     *
     * @param  array<int, class-string<Model>>  $models
     * @param  array<int, string>  $apiGuardsWithoutModel
     *
     * @throws LogicException
     */
    private function validateMultipleModels(array $models, array $apiGuardsWithoutModel): void
    {
        if ($apiGuardsWithoutModel !== []) {
            throw new LogicException(\sprintf(
                'The authentication contexts log in more than one model, so every API guard needs a user provider, but [%s] has none.',
                implode(', ', $apiGuardsWithoutModel),
            ));
        }

        $modelWithIntegerKeys = collect($models)->first(fn (string $model): bool => (new $model)->getKeyType() === 'int');

        if ($modelWithIntegerKeys !== null) {
            throw new LogicException(\sprintf(
                'The authentication contexts log in more than one model [%s], so every model needs UUID or ULID keys, but [%s] has integer keys.',
                implode(', ', $models),
                $modelWithIntegerKeys,
            ));
        }
    }

    /**
     * @throws LogicException
     */
    private function validateBrokerTables(): void
    {
        $contextsByTable = collect($this->all())
            ->filter(fn (Context $context): bool => $context->configuresFortify && $this->modelOf($context->sessionGuard) !== null && $this->brokerTableOf($context) !== null)
            ->groupBy(fn (Context $context): string => (string) $this->brokerTableOf($context));

        foreach ($contextsByTable as $table => $contexts) {
            $firstContextPerModel = $contexts->unique(fn (Context $context): ?string => $this->modelOf($context->sessionGuard))->values();

            if ($firstContextPerModel->count() > 1) {
                [$first, $second] = $firstContextPerModel->all();

                throw new LogicException("The [{$first->name}] and [{$second->name}] authentication contexts log in different models, so their password brokers can't share the [{$table}] table.");
            }
        }
    }

    private function brokerTableOf(Context $context): ?string
    {
        $broker = $context->passwordBroker ?? $this->config->get('fortify.passwords') ?? $this->config->get('auth.defaults.passwords');
        $table = \is_string($broker) ? $this->config->get("auth.passwords.{$broker}.table") : null;

        return \is_string($table) ? $table : null;
    }

    /**
     * @return class-string<Model>|null
     */
    private function modelOf(string $guard): ?string
    {
        $provider = $this->config->get("auth.guards.{$guard}.provider");
        $model = \is_string($provider) ? $this->config->get("auth.providers.{$provider}.model") : null;

        return \is_string($model) && is_a($model, Model::class, true) ? $model : null;
    }

    /**
     * @param  list<array-key>  $names
     * @return list<Context>
     */
    private function named(array $names): array
    {
        return array_map(fn (int|string $name): Context => $this->get((string) $name), $names);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function settings(): array
    {
        $settings = $this->config->get('authentication.contexts', []);

        return \is_array($settings) ? $settings : throw new LogicException('The [authentication.contexts] setting must be an array.');
    }
}
