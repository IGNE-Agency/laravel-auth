<?php

declare(strict_types=1);

namespace Igne\Auth\Contexts;

use Igne\Auth\Feature;
use Laravel\Fortify\Features;
use LogicException;

/**
 * One part of the app that users log in to, such as the SPA or Nova: its
 * guards, password broker and session cookie, the features it offers with
 * their options, and the pages its mails link to.
 *
 * A feature in "features" is on when it is listed with its options (or
 * true); false or leaving it out turns it off. The options of a feature
 * apply even when the feature is off, so the parts of a feature that always
 * run, such as the device trust behind every two-factor challenge, keep
 * their settings.
 */
final readonly class Context
{
    /**
     * The name of the context whose routes keep the "authentication.*" names.
     */
    public const string DEFAULT = 'default';

    /**
     * @param  list<string>  $middleware
     * @param  array<string, array<array-key, mixed>>  $featureOptions  the options by feature value
     * @param  list<Feature>  $features  the features that are on
     * @param  array<string, array<array-key, mixed>>  $mailLinks  the mail link settings by feature value
     * @param  bool  $configuresFortify  whether the package registers the context's routes and sets Fortify up for them
     */
    public function __construct(
        public string $name,
        public string $prefix,
        public array $middleware,
        public string $sessionGuard,
        public string $apiGuard,
        public ?string $passwordBroker,
        public ?string $sessionCookie,
        public array $features,
        public array $featureOptions,
        public array $mailLinks,
        public bool $configuresFortify = true,
    ) {}

    /**
     * Build a context from its "authentication.contexts.{name}" settings.
     *
     * @param  array<array-key, mixed>  $settings
     * @param  array<string, array<array-key, mixed>>  $inheritedOptions  the feature options the context starts from
     * @param  bool  $configuresFortify  false for a context whose routes an integration registers
     *
     * @throws LogicException when a setting has the wrong type
     */
    public static function fromConfig(string $name, array $settings, array $inheritedOptions = [], bool $configuresFortify = true): self
    {
        $featureSettings = self::arraySetting($name, $settings, 'features');
        $features = [];
        $featureOptions = $inheritedOptions;

        foreach ($featureSettings as $key => $value) {
            $feature = Feature::tryFrom((string) $key)
                ?? throw new LogicException("The [authentication.contexts.{$name}.features] setting lists the unknown feature [{$key}].");

            if ($value === false) {
                continue;
            }

            $features[] = $feature;

            if (is_array($value)) {
                $featureOptions[$feature->value] = array_replace_recursive($featureOptions[$feature->value] ?? [], $value);
            }
        }

        /** @var array<string, array<array-key, mixed>> $mailLinks */
        $mailLinks = array_filter(self::arraySetting($name, $settings, 'mail_links'), is_array(...));

        return new self(
            $name,
            self::stringSetting($name, $settings, 'prefix') ?? '',
            array_values(array_filter(self::arraySetting($name, $settings, 'middleware'), is_string(...))),
            self::stringSetting($name, $settings, 'session_guard') ?? 'web',
            self::stringSetting($name, $settings, 'api_guard') ?? 'sanctum',
            self::stringSetting($name, $settings, 'password_broker'),
            self::stringSetting($name, $settings, 'session_cookie'),
            $features,
            $featureOptions,
            $mailLinks,
            $configuresFortify,
        );
    }

    public function isDefault(): bool
    {
        return $this->name === self::DEFAULT;
    }

    public function hasFeature(Feature $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /**
     * Get an option of a feature, by its dot-notation key.
     */
    public function option(Feature $feature, string $key, mixed $default = null): mixed
    {
        return data_get($this->featureOptions[$feature->value] ?? [], $key, $default);
    }

    /**
     * @throws LogicException when the option is not a string
     */
    public function stringOption(Feature $feature, string $key, string $default): string
    {
        $value = $this->option($feature, $key, $default);

        return is_string($value) ? $value : throw $this->invalidOption($feature, $key, 'a string');
    }

    /**
     * @throws LogicException when the option is not an integer
     */
    public function integerOption(Feature $feature, string $key, int $default): int
    {
        $value = $this->option($feature, $key, $default);

        return is_int($value) ? $value : throw $this->invalidOption($feature, $key, 'an integer');
    }

    /**
     * @throws LogicException when the option is not a boolean
     */
    public function booleanOption(Feature $feature, string $key, bool $default): bool
    {
        $value = $this->option($feature, $key, $default);

        return is_bool($value) ? $value : throw $this->invalidOption($feature, $key, 'a boolean');
    }

    /**
     * Get a setting of the link a feature's mail offers ("url" or
     * "placeholders").
     */
    public function mailLink(Feature $feature, string $key, mixed $default = null): mixed
    {
        return data_get($this->mailLinks[$feature->value] ?? [], $key, $default);
    }

    /**
     * Get the full name of one of the context's routes: "authentication.login"
     * in the default context, "authentication.{context}.login" in others.
     */
    public function routeName(string $name): string
    {
        return $this->routeNamePrefix().$name;
    }

    public function routeNamePrefix(): string
    {
        return $this->isDefault() ? 'authentication.' : "authentication.{$this->name}.";
    }

    /**
     * Get the Fortify features the context's routes run with. Fortify's
     * two-factor feature is always on, so users who set two-factor
     * authentication up always pass the challenge.
     *
     * @return list<string>
     */
    public function fortifyFeatures(): array
    {
        return array_values(array_filter([
            $this->hasFeature(Feature::PasswordReset) ? Features::resetPasswords() : null,
            $this->hasFeature(Feature::PasswordUpdate) ? Features::updatePasswords() : null,
            Features::twoFactorAuthentication(),
        ]));
    }

    /**
     * Get the options of Fortify's two-factor feature.
     *
     * @return array{confirm: bool, confirmPassword: bool}
     */
    public function fortifyTwoFactorOptions(): array
    {
        return [
            'confirm' => $this->booleanOption(Feature::TwoFactor, 'confirm', true),
            'confirmPassword' => $this->booleanOption(Feature::TwoFactor, 'confirm_password', true),
        ];
    }

    private function invalidOption(Feature $feature, string $key, string $type): LogicException
    {
        return new LogicException("The [{$key}] option of the [{$feature->value}] feature in the [{$this->name}] context must be {$type}.");
    }

    /**
     * @param  array<array-key, mixed>  $settings
     * @return array<array-key, mixed>
     */
    private static function arraySetting(string $name, array $settings, string $key): array
    {
        $value = $settings[$key] ?? [];

        return is_array($value) ? $value : throw new LogicException("The [authentication.contexts.{$name}.{$key}] setting must be an array.");
    }

    /**
     * @param  array<array-key, mixed>  $settings
     */
    private static function stringSetting(string $name, array $settings, string $key): ?string
    {
        $value = $settings[$key] ?? null;

        return $value === null || is_string($value) ? $value : throw new LogicException("The [authentication.contexts.{$name}.{$key}] setting must be a string.");
    }
}
