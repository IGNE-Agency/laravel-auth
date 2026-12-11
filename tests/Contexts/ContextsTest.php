<?php

declare(strict_types=1);

use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;

it('gets the default context outside a context\'s routes', function (): void {
    expect(app(Contexts::class)->current()->name)->toBe(Context::DEFAULT);
});

it('lets other contexts start from the default context\'s feature options', function (): void {
    config([
        'authentication.contexts.default.features.two_factor.device_trust.cookie' => 'app_device',
        'authentication.contexts.admin' => ['prefix' => 'admin', 'features' => ['two_factor' => ['required' => false]]],
    ]);

    $admin = app(Contexts::class)->get('admin');

    expect($admin->stringOption(Feature::TwoFactor, 'device_trust.cookie', ''))->toBe('app_device')
        ->and($admin->booleanOption(Feature::TwoFactor, 'required', true))->toBeFalse();
});

it('rejects an unknown context', function (): void {
    expect(fn (): Context => app(Contexts::class)->get('admin'))
        ->toThrow(InvalidArgumentException::class, 'No authentication context is named [admin].');
});

it('accepts the default contexts', function (): void {
    app(Contexts::class)->validate();
})->throwsNoExceptions();

it('needs a default context', function (): void {
    config(['authentication.contexts' => ['admin' => ['prefix' => 'admin']]]);

    expect(fn () => app(Contexts::class)->validate())
        ->toThrow(LogicException::class, 'The [authentication.contexts] setting needs a [default] context.');
});

it('rejects two contexts with the same prefix', function (): void {
    config(['authentication.contexts.admin' => ['prefix' => '/api/']]);

    expect(fn () => app(Contexts::class)->validate())
        ->toThrow(LogicException::class, 'The [default] and [admin] authentication contexts both use the [api] prefix.');
});

it('rejects a guard that is not defined', function (): void {
    config(['authentication.contexts.admin' => ['prefix' => 'admin', 'session_guard' => 'admin']]);

    expect(fn () => app(Contexts::class)->validate())
        ->toThrow(LogicException::class, 'The [admin] authentication context uses the [admin] guard, which is not defined.');
});

it('rejects a password broker that is not defined', function (): void {
    config(['authentication.contexts.admin' => ['prefix' => 'admin', 'password_broker' => 'admins']]);

    expect(fn () => app(Contexts::class)->validate())
        ->toThrow(LogicException::class, 'The [admin] authentication context uses the [admins] password broker, which is not defined.');
});
