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
use Igne\Auth\TwoFactor\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Igne\Auth\TwoFactor\Http\Middleware\PrepareTwoFactorStepUp;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;

/*
|--------------------------------------------------------------------------
| Authentication routes
|--------------------------------------------------------------------------
|
| The provider calls this closure once per context, inside a group with the
| context's prefix, middleware and route name prefix. The two-factor
| challenge is always there: users who set two-factor authentication up
| pass it in every context.
|
*/

return static function (Context $context): void {
    $authenticated = 'auth:'.$context->apiGuard;

    Route::prefix('auth')->group(static function () use ($context, $authenticated): void {
        Route::controller(AuthenticatedSessionController::class)->middleware(StartHeaderSession::class)->group(static function () use ($authenticated): void {
            Route::post('login', 'store')->middleware('throttle:authentication.login')->name('login');
            Route::post('logout', 'destroy')->middleware($authenticated)->name('logout');
        });

        Route::post('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
            ->middleware([StartHeaderSession::class, PrepareTwoFactorStepUp::class, 'throttle:authentication.two-factor'])
            ->name('two-factor.challenge');

        if ($context->hasFeature(Feature::MagicLink)) {
            Route::post('magic-link', [MagicLinkController::class, 'store'])
                ->middleware('throttle:authentication.magic-link')
                ->name('magic-link');
        }

        if ($context->hasFeature(Feature::Registration)) {
            Route::post('register', RegistrationController::class)
                ->middleware('throttle:authentication.registration')
                ->name('register');
        }

        if ($context->hasFeature(Feature::EmailVerification)) {
            Route::prefix('verify-email')->name('verification.')->group(static function (): void {
                Route::post('/', VerifyEmailController::class)
                    ->middleware([StartHeaderSession::class, 'throttle:authentication.login'])
                    ->name('verify');

                Route::post('resend', ResendEmailVerificationController::class)
                    ->middleware('throttle:authentication.email-verification')
                    ->name('send');
            });
        }

        if ($context->hasFeature(Feature::EmailChange)) {
            Route::prefix('email-change')->name('email-change.')->middleware('throttle:authentication.email-change-link')->group(static function (): void {
                Route::post('confirm', ConfirmEmailChangeController::class)->name('confirm');
                Route::post('revert', RevertEmailChangeController::class)->name('revert');
            });
        }

        if ($context->hasFeature(Feature::PasswordReset)) {
            Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
                ->middleware(['throttle:authentication.password-reset', ConcealPasswordResetOutcome::class])
                ->name('password.email');

            Route::post('reset-password', NewPasswordController::class)
                ->middleware('throttle:authentication.password-reset-submission')
                ->name('password.update');
        }
    });

    Route::prefix('user')->middleware($authenticated)->group(static function () use ($context): void {
        Route::get('/', AuthenticatableController::class)->name('user');

        if ($context->hasFeature(Feature::AccountDeletion)) {
            Route::delete('/', [AccountController::class, 'destroy'])
                ->middleware([StartHeaderSession::class, 'authentication.confirmed'])
                ->name('user.destroy');
        }

        if ($context->hasFeature(Feature::PasswordUpdate)) {
            Route::put('password', PasswordController::class)
                ->middleware(['throttle:authentication.password-update', EnsurePasswordAuthenticatable::class])
                ->name('user-password.update');
        }

        if ($context->hasFeature(Feature::EmailChange)) {
            Route::patch('email', [EmailController::class, 'update'])
                ->middleware([StartHeaderSession::class, 'authentication.confirmed', 'throttle:authentication.email-change'])
                ->name('user-email.update');
        }

        Route::middleware(StartHeaderSession::class)->group(static function (): void {
            Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
                ->middleware('throttle:authentication.password-confirmation')
                ->name('password.confirm.store');

            Route::get('confirmed-password-status', IdentityConfirmationStatusController::class)->name('password.confirmation');
        });

        if ($context->hasFeature(Feature::MagicLink)) {
            Route::post('confirm-password/code', [ConfirmationCodeController::class, 'store'])
                ->middleware('throttle:authentication.confirmation-code')
                ->name('password.confirm.code');
        }

        if ($context->hasFeature(Feature::TwoFactor)) {
            Route::middleware(array_filter([
                StartHeaderSession::class,
                $context->fortifyTwoFactorOptions()['confirmPassword'] ? 'authentication.confirmed' : null,
            ]))->name('two-factor.')->group(static function (): void {
                Route::controller(TwoFactorAuthenticationController::class)->group(static function (): void {
                    Route::post('two-factor-authentication', 'store')->name('enable');
                    Route::delete('two-factor-authentication', 'destroy')->name('disable');
                });

                Route::post('confirmed-two-factor-authentication', [ConfirmedTwoFactorAuthenticationController::class, 'store'])->name('confirm');
                Route::get('two-factor-qr-code', [TwoFactorQrCodeController::class, 'show'])->name('qr-code');
                Route::get('two-factor-secret-key', [TwoFactorSecretKeyController::class, 'show'])->name('secret-key');

                Route::controller(RecoveryCodeController::class)->group(static function (): void {
                    Route::get('two-factor-recovery-codes', 'index')->name('recovery-codes');
                    Route::post('two-factor-recovery-codes', 'store')->name('regenerate-recovery-codes');
                });
            });

            Route::controller(TrustedDeviceController::class)->prefix('devices')->name('devices.')->group(static function (): void {
                Route::get('/', 'index')->name('index');
                Route::delete('{trustedDevice}', 'destroy')
                    ->middleware([StartHeaderSession::class, 'authentication.confirmed'])
                    ->name('destroy');
            });
        }

        if ($context->hasFeature(Feature::Sessions)) {
            Route::controller(ActiveSessionController::class)->prefix('sessions')->name('sessions.')->group(static function (): void {
                Route::get('/', 'index')->name('index');

                Route::middleware([StartHeaderSession::class, 'authentication.confirmed'])->group(static function (): void {
                    Route::delete('{session}', 'destroy')->name('destroy');
                    Route::delete('/', 'destroyOthers')->name('destroy-others');
                });
            });
        }
    });
};
