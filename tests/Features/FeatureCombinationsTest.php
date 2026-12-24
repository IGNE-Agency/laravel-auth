<?php

declare(strict_types=1);

use Igne\Auth\EmailVerification\Notifications\VerifyEmailNotification;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\NewDeviceNotification\Notifications\NewDeviceNotification;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\Tests\Support\WithFeatureContexts;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(WithFeatureContexts::class);

beforeEach(function (): void {
    Notification::fake();
});

describe('magic links', function (): void {
    it('send a user with two-factor authentication to the challenge', function (): void {
        $user = User::factory()->withTwoFactorAuthentication()->create();
        $this->requestMagicLink($user->email);

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $this->lastMagicLinkNotification($user)->code]);

        $response->assertOk()->assertJson(['two_factor' => true])->assertJsonMissingPath('token');
    });

    it('keep working while the password is locked', function (): void {
        $user = User::factory()->create();
        $lockout = app(Lockout::class);

        foreach (range(1, config()->integer('authentication.lockout.max_failures')) as $failure) {
            $lockout->recordFailure($user, LockoutMethod::Password);
        }

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();

        $this->requestMagicLink($user->email);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $this->lastMagicLinkNotification($user)->code])
            ->assertOk()
            ->assertJsonStructure(['token']);
    });

    it('verify the email address in a context that verifies email addresses', function (): void {
        $user = User::factory()->unverified()->withoutPassword()->create();
        $this->requestMagicLink($user->email);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $this->lastMagicLinkNotification($user)->code])->assertOk();

        expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('do not log in, and stay usable, in a context without magic links', function (): void {
        $user = User::factory()->withoutPassword()->create();
        $this->requestMagicLink($user->email);
        $code = $this->lastMagicLinkNotification($user)->code;

        $this->postJson('/api/only/none/auth/login', ['email' => $user->email, 'password' => $code])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $code])->assertOk();
    });
});

describe('email verification', function (): void {
    it('sends a user with two-factor authentication from the verification link to the challenge', function (): void {
        $user = User::factory()->unverified()->withTwoFactorAuthentication()->create();
        $user->sendEmailVerificationNotification();

        $response = $this->postJson('/api/auth/verify-email', ['token' => lastVerificationLinkToken($user)]);

        $response->assertOk()->assertJson(['two_factor' => true])->assertJsonMissingPath('token');
        expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('refuses a suspended account the login after the verification link', function (): void {
        $user = User::factory()->unverified()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->create();
        $user->sendEmailVerificationNotification();

        $this->postJson('/api/auth/verify-email', ['token' => lastVerificationLinkToken($user)])
            ->assertForbidden()
            ->assertJson(['code' => 'account_suspended']);
        expect($user->tokens()->count())->toBe(0);
    });

    it('lets an unverified user log in with a password only in a context that does not verify', function (): void {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertForbidden()
            ->assertJson(['code' => 'email_unverified']);
        $this->postJson('/api/only/none/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    });
});

describe('registration', function (): void {
    it('lets the new user log in straight away without email verification', function (): void {
        $this->postJson('/api/only/registration/auth/register', ['email' => 'new@example.com', 'password' => 'a-long-password'])->assertAccepted();

        $user = User::query()->where('email', 'new@example.com')->sole();
        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
        $this->postJson('/api/only/registration/auth/login', ['email' => 'new@example.com', 'password' => 'a-long-password'])->assertOk();
    });

    it('sends the new user a verification link with email verification', function (): void {
        $this->postJson('/api/auth/register', ['email' => 'new@example.com', 'password' => 'a-long-password'])->assertAccepted();

        $user = User::query()->where('email', 'new@example.com')->sole();
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->postJson('/api/auth/login', ['email' => 'new@example.com', 'password' => 'a-long-password'])->assertForbidden();
    });
});

describe('new device notification', function (): void {
    it('mails a login on a new device only in a context that offers it', function (string $prefix, bool $mailed): void {
        $user = User::factory()->create();

        $this->postJson("/api/{$prefix}auth/login", ['email' => $user->email, 'password' => 'password'])->assertOk();

        expect(Notification::sent($user, NewDeviceNotification::class)->count())->toBe($mailed ? 1 : 0);
    })->with([
        'offered' => ['only/new-device-notification/', true],
        'not offered' => ['only/none/', false],
    ]);
});

function lastVerificationLinkToken(User $user): string
{
    $notification = Notification::sent($user, VerifyEmailNotification::class)->last();

    expect($notification)->toBeInstanceOf(VerifyEmailNotification::class);

    return Str::afterLast($notification->url, '/');
}
