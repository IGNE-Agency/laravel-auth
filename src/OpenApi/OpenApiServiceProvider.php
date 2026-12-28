<?php

declare(strict_types=1);

namespace Igne\Auth\OpenApi;

use Dedoc\Scramble\Scramble;
use Igne\Auth\OpenApi\Scramble\ScrambleIntegration;
use Illuminate\Support\ServiceProvider;

/**
 * The OpenAPI documents of the package's routes, when the app uses Scramble.
 */
final class OpenApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (class_exists(Scramble::class)) {
            $this->app->make(ScrambleIntegration::class)->boot();
        }
    }
}
