<?php

declare(strict_types=1);

namespace Igne\Auth\Tests\Support;

use Igne\Auth\Feature;
use Illuminate\Foundation\Application;

/**
 * Adds a context per feature that offers only that feature, a context that
 * offers none, and contexts with options that change which routes exist.
 */
trait WithFeatureContexts
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $allOff = array_fill_keys(array_map(static fn (Feature $feature): string => $feature->value, Feature::cases()), false);
        $contexts = ['only_none' => ['prefix' => 'api/only/none', 'middleware' => ['api'], 'features' => $allOff]];

        foreach (Feature::cases() as $feature) {
            $contexts["only_{$feature->value}"] = [
                'prefix' => 'api/only/'.str_replace('_', '-', $feature->value),
                'middleware' => ['api'],
                'features' => [...$allOff, $feature->value => true],
            ];
        }

        $contexts['two_factor_without_confirmation'] = [
            'prefix' => 'api/two-factor-without-confirmation',
            'middleware' => ['api'],
            'features' => [...$allOff, Feature::TwoFactor->value => ['required' => false, 'confirm_password' => false]],
        ];

        foreach ($contexts as $name => $context) {
            $app['config']->set("authentication.contexts.{$name}", $context);
        }
    }
}
