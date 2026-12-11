<?php

declare(strict_types=1);

use Igne\Auth\Contexts\Context;
use Igne\Auth\Feature;
use Laravel\Fortify\Features;

it('turns on the features it lists, with their options', function (): void {
    $context = Context::fromConfig('admin', [
        'features' => [
            'two_factor' => ['required' => false],
            'sessions' => true,
            'magic_link' => false,
        ],
    ]);

    expect($context->hasFeature(Feature::TwoFactor))->toBeTrue()
        ->and($context->hasFeature(Feature::Sessions))->toBeTrue()
        ->and($context->hasFeature(Feature::MagicLink))->toBeFalse()
        ->and($context->hasFeature(Feature::PasswordReset))->toBeFalse()
        ->and($context->booleanOption(Feature::TwoFactor, 'required', true))->toBeFalse();
});

it('starts from the inherited options and overrides what it lists', function (): void {
    $context = Context::fromConfig('admin', [
        'features' => ['two_factor' => ['device_trust' => ['cookie' => 'admin_device']]],
    ], [
        'two_factor' => ['required' => true, 'device_trust' => ['cookie' => 'two_factor_device', 'header' => 'X-Two-Factor-Device']],
        'magic_link' => ['code' => ['length' => 8]],
    ]);

    expect($context->stringOption(Feature::TwoFactor, 'device_trust.cookie', ''))->toBe('admin_device')
        ->and($context->stringOption(Feature::TwoFactor, 'device_trust.header', ''))->toBe('X-Two-Factor-Device')
        ->and($context->booleanOption(Feature::TwoFactor, 'required', false))->toBeTrue()
        ->and($context->integerOption(Feature::MagicLink, 'code.length', 6))->toBe(8)
        ->and($context->hasFeature(Feature::MagicLink))->toBeFalse();
});

it('falls back to the given default for an option nobody set', function (): void {
    $context = Context::fromConfig('admin', []);

    expect($context->stringOption(Feature::TwoFactor, 'device_trust.cookie', 'two_factor_device'))->toBe('two_factor_device')
        ->and($context->sessionGuard)->toBe('web')
        ->and($context->apiGuard)->toBe('sanctum');
});

it('rejects an option of the wrong type', function (): void {
    $context = Context::fromConfig('admin', ['features' => ['magic_link' => ['code' => ['length' => 'six']]]]);

    expect(fn (): int => $context->integerOption(Feature::MagicLink, 'code.length', 6))
        ->toThrow(LogicException::class, 'The [code.length] option of the [magic_link] feature in the [admin] context must be an integer.');
});

it('rejects an unknown feature', function (): void {
    expect(fn (): Context => Context::fromConfig('admin', ['features' => ['passkeys' => true]]))
        ->toThrow(LogicException::class, 'The [authentication.contexts.admin.features] setting lists the unknown feature [passkeys].');
});

it('names the default context\'s routes "authentication.*" and the others\' "authentication.{context}.*"', function (): void {
    expect(Context::fromConfig('default', [])->routeName('login'))->toBe('authentication.login')
        ->and(Context::fromConfig('admin', [])->routeName('login'))->toBe('authentication.admin.login');
});

it('always runs Fortify\'s two-factor feature, with the context\'s options', function (): void {
    $context = Context::fromConfig('admin', [
        'features' => ['password_reset' => true, 'two_factor' => false],
    ], ['two_factor' => ['confirm_password' => false]]);

    expect($context->fortifyFeatures())->toBe([Features::resetPasswords(), Features::twoFactorAuthentication()])
        ->and($context->fortifyTwoFactorOptions())->toBe(['confirm' => true, 'confirmPassword' => false]);
});
