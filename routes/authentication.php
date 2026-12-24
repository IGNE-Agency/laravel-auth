<?php

declare(strict_types=1);

use Igne\Auth\AccountDeletion\Http\Controllers\AccountController;
use Igne\Auth\Contexts\Context;
use Igne\Auth\EmailChange\Http\Controllers\ConfirmEmailChangeController;
use Igne\Auth\EmailChange\Http\Controllers\EmailController;
use Igne\Auth\EmailChange\Http\Controllers\RevertEmailChangeController;
use Igne\Auth\EmailVerification\Http\Controllers\ResendEmailVerificationController;
use Igne\Auth\EmailVerification\Http\Controllers\VerifyEmailController;
use Igne\Auth\Feature;
use Igne\Auth\Http\Controllers\AuthenticatableController;
use Igne\Auth\IdentityConfirmation\Http\Controllers\IdentityConfirmationStatusController;
use Igne\Auth\MagicLinks\Http\Controllers\ConfirmationCodeController;
use Igne\Auth\MagicLinks\Http\Controllers\MagicLinkController;
use Igne\Auth\Passwords\Http\Controllers\NewPasswordController;
use Igne\Auth\Passwords\Http\Controllers\PasswordController;
use Igne\Auth\Passwords\Http\Middleware\ConcealPasswordResetOutcome;
use Igne\Auth\Passwords\Http\Middleware\EnsurePasswordAuthenticatable;
use Igne\Auth\Registration\Http\Controllers\RegistrationController;
use Igne\Auth\Sessions\Http\Controllers\ActiveSessionController;
use Igne\Auth\Sessions\Http\Controllers\TrustedDeviceController;
use Igne\Auth\Sessions\Http\Middleware\StartHeaderSession;
use Igne\Auth\TwoFactor\Http\Middleware\PrepareTwoFactorStepUp;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;

/*
|--------------------------------------------------------------------------
| Authentication routes
|--------------------------------------------------------------------------
|
| The provider calls this closure once per context, inside a group with the
| context's prefix, middleware and route name prefix, plus AcceptJson. The
| routes point at Fortify's own controllers, or at a thin subclass that
| validates the input with a FormRequest first. The two-factor challenge is
| always there: users who set two-factor authentication up pass it in every
| context.
|
*/

return static function (Context $context): void {
    Route::post('auth/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware([StartHeaderSession::class, 'throttle:authentication.login'])
        ->name('login');

    Route::post('auth/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard])
        ->name('logout');

    if ($context->hasFeature(Feature::MagicLink)) {
        Route::post('auth/magic-link', [MagicLinkController::class, 'store'])
            ->middleware('throttle:authentication-magic-link')
            ->name('magic-link');
    }

    if ($context->hasFeature(Feature::Registration)) {
        Route::post('auth/register', RegistrationController::class)
            ->middleware('throttle:authentication-registration')
            ->name('register');
    }

    if ($context->hasFeature(Feature::EmailVerification)) {
        Route::post('auth/verify-email', VerifyEmailController::class)
            ->middleware([StartHeaderSession::class, 'throttle:authentication.login'])
            ->name('verification.verify');

        Route::post('auth/verify-email/resend', ResendEmailVerificationController::class)
            ->middleware('throttle:authentication-email-verification')
            ->name('verification.send');
    }

    if ($context->hasFeature(Feature::EmailChange)) {
        Route::post('auth/email-change/confirm', ConfirmEmailChangeController::class)
            ->middleware('throttle:authentication-email-change-link')
            ->name('email-change.confirm');

        Route::post('auth/email-change/revert', RevertEmailChangeController::class)
            ->middleware('throttle:authentication-email-change-link')
            ->name('email-change.revert');
    }

    Route::post('auth/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
        ->middleware([StartHeaderSession::class, PrepareTwoFactorStepUp::class, 'throttle:authentication-two-factor'])
        ->name('two-factor.challenge');

    if ($context->hasFeature(Feature::PasswordReset)) {
        Route::post('auth/forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware(['throttle:authentication-password-reset', ConcealPasswordResetOutcome::class])
            ->name('password.email');

        Route::post('auth/reset-password', NewPasswordController::class)
            ->name('password.update');
    }

    Route::get('user', AuthenticatableController::class)
        ->middleware('auth:'.$context->apiGuard)
        ->name('user');

    if ($context->hasFeature(Feature::AccountDeletion)) {
        Route::delete('user', [AccountController::class, 'destroy'])
            ->middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard, 'authentication.confirmed'])
            ->name('user.destroy');
    }

    if ($context->hasFeature(Feature::PasswordUpdate)) {
        Route::put('user/password', PasswordController::class)
            ->middleware(['auth:'.$context->apiGuard, 'throttle:authentication.password-update', EnsurePasswordAuthenticatable::class])
            ->name('user-password.update');
    }

    if ($context->hasFeature(Feature::EmailChange)) {
        Route::patch('user/email', [EmailController::class, 'update'])
            ->middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard, 'authentication.confirmed', 'throttle:authentication-email-change'])
            ->name('user-email.update');
    }

    Route::post('user/confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard, 'throttle:authentication.password-confirmation'])
        ->name('password.confirm.store');

    Route::get('user/confirmed-password-status', IdentityConfirmationStatusController::class)
        ->middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard])
        ->name('password.confirmation');

    if ($context->hasFeature(Feature::MagicLink)) {
        Route::post('user/confirm-password/code', [ConfirmationCodeController::class, 'store'])
            ->middleware(['auth:'.$context->apiGuard, 'throttle:authentication-confirmation-code'])
            ->name('password.confirm.code');
    }

    if ($context->hasFeature(Feature::TwoFactor)) {
        Route::middleware(array_filter([
            StartHeaderSession::class,
            'auth:'.$context->apiGuard,
            $context->fortifyTwoFactorOptions()['confirmPassword'] ? 'authentication.confirmed' : null,
        ]))->group(static function (): void {
            Route::post('user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'store'])
                ->name('two-factor.enable');

            Route::delete('user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'destroy'])
                ->name('two-factor.disable');

            Route::post('user/confirmed-two-factor-authentication', [ConfirmedTwoFactorAuthenticationController::class, 'store'])
                ->name('two-factor.confirm');

            Route::get('user/two-factor-qr-code', [TwoFactorQrCodeController::class, 'show'])
                ->name('two-factor.qr-code');

            Route::get('user/two-factor-secret-key', [TwoFactorSecretKeyController::class, 'show'])
                ->name('two-factor.secret-key');

            Route::get('user/two-factor-recovery-codes', [RecoveryCodeController::class, 'index'])
                ->name('two-factor.recovery-codes');

            Route::post('user/two-factor-recovery-codes', [RecoveryCodeController::class, 'store'])
                ->name('two-factor.regenerate-recovery-codes');
        });

        Route::get('user/devices', [TrustedDeviceController::class, 'index'])
            ->middleware('auth:'.$context->apiGuard)
            ->name('devices.index');

        Route::delete('user/devices/{trustedDevice}', [TrustedDeviceController::class, 'destroy'])
            ->middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard, 'authentication.confirmed'])
            ->name('devices.destroy');
    }

    if ($context->hasFeature(Feature::Sessions)) {
        Route::get('user/sessions', [ActiveSessionController::class, 'index'])
            ->middleware('auth:'.$context->apiGuard)
            ->name('sessions.index');

        Route::middleware([StartHeaderSession::class, 'auth:'.$context->apiGuard, 'authentication.confirmed'])->group(static function (): void {
            Route::delete('user/sessions/{session}', [ActiveSessionController::class, 'destroy'])
                ->name('sessions.destroy');

            Route::delete('user/sessions', [ActiveSessionController::class, 'destroyOthers'])
                ->name('sessions.destroy-others');
        });
    }
};
