<?php

declare(strict_types=1);

use Igne\Auth\Contexts\Context;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\IdentityConfirmation\IdentityConfirmation;
use Igne\Auth\Tests\Fixtures\Member;
use Igne\Auth\Tests\Fixtures\Patient;
use Igne\Auth\Tests\Fixtures\User;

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

it('rejects a magic link URL that holds the typed code', function (): void {
    config(['authentication.contexts.default.mail_links.magic_link.url' => 'https://app.example.com/login?code={code}']);

    expect(fn () => app(Contexts::class)->validate())
        ->toThrow(LogicException::class, 'The [mail_links.magic_link.url] setting of the [default] context holds [{code}]; link with [{token}] instead.');
});

it('rejects a password broker that is not defined', function (): void {
    config(['authentication.contexts.admin' => ['prefix' => 'admin', 'password_broker' => 'admins']]);

    expect(fn () => app(Contexts::class)->validate())
        ->toThrow(LogicException::class, 'The [admin] authentication context uses the [admins] password broker, which is not defined.');
});

describe('with more than one model', function (): void {
    beforeEach(function (): void {
        config([
            'auth.providers.users.model' => Member::class,
            'auth.providers.patients' => ['driver' => 'eloquent', 'model' => Patient::class],
            'auth.guards.sanctum.provider' => 'users',
            'auth.guards.patient' => ['driver' => 'session', 'provider' => 'patients'],
            'auth.guards.patient-api' => ['driver' => 'sanctum', 'provider' => 'patients'],
            'auth.passwords.patients' => ['provider' => 'patients', 'table' => 'patient_password_reset_tokens'],
            'authentication.contexts.patient' => ['prefix' => 'patient', 'session_guard' => 'patient', 'api_guard' => 'patient-api', 'password_broker' => 'patients'],
        ]);
    });

    it('accepts models with UUID keys on their own guards and brokers', function (): void {
        app(Contexts::class)->validate();
    })->throwsNoExceptions();

    it('rejects a model with integer keys', function (): void {
        config(['auth.providers.users.model' => User::class]);

        expect(fn () => app(Contexts::class)->validate())
            ->toThrow(LogicException::class, 'so every model needs UUID or ULID keys, but ['.User::class.'] has integer keys.');
    });

    it('rejects an API guard without a user provider', function (): void {
        config(['auth.guards.sanctum.provider' => null]);

        expect(fn () => app(Contexts::class)->validate())
            ->toThrow(LogicException::class, 'so every API guard needs a user provider, but [sanctum] has none.');
    });

    it('rejects guards of one context that use different models', function (): void {
        config(['auth.guards.patient-api.provider' => 'users']);

        expect(fn () => app(Contexts::class)->validate())
            ->toThrow(LogicException::class, 'The [patient] authentication context\'s guards [patient] and [patient-api] use different models.');
    });

    it('rejects password brokers of different models that share a table', function (): void {
        config(['auth.passwords.patients.table' => 'password_reset_tokens']);

        expect(fn () => app(Contexts::class)->validate())
            ->toThrow(LogicException::class, 'The [default] and [patient] authentication contexts log in different models, so their password brokers can\'t share the [password_reset_tokens] table.');
    });
});

it('keeps an identity confirmation to the context it happened in', function (): void {
    config(['authentication.contexts.admin' => ['prefix' => 'admin']]);
    $contexts = app(Contexts::class);
    $session = app('session.store');
    $identityConfirmation = app(IdentityConfirmation::class);

    $contexts->use('admin');
    $identityConfirmation->record($session);
    $inAdmin = $identityConfirmation->isRecent($session);
    $contexts->use(null);

    expect($inAdmin)->toBeTrue()
        ->and($identityConfirmation->isRecent($session))->toBeFalse();
});
