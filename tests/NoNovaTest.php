<?php

declare(strict_types=1);

use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

// Nova support lives in igne-agency/laravel-nova-auth.

it('registers no Nova route and no password.confirm route', function (): void {
    $routeNames = collect(app(Router::class)->getRoutes()->getRoutes())->map(fn (Route $route): ?string => $route->getName())->filter();

    expect($routeNames->filter(fn (string $name): bool => str_starts_with($name, 'nova.')))->toBeEmpty()
        ->and($routeNames)->not->toContain('password.confirm');
});

it('adds no Nova context', function (): void {
    expect(array_map(fn (Context $context): string => $context->name, app(Contexts::class)->all()))->toContain('default')->not->toContain('nova');
});

it('has no Nova config', function (): void {
    expect(config('authentication-nova'))->toBeNull()
        ->and(config('authentication.nova'))->toBeNull();
});
