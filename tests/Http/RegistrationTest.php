<?php

declare(strict_types=1);

use Igne\Auth\EmailVerification\Notifications\VerifyEmailNotification;
use Igne\Auth\Registration\Notifications\AccountExistsNotification;
use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\Tests\Support\WithAdminContext;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Contracts\CreatesNewUsers;

uses(WithAdminContext::class);

const REGISTRATION_MESSAGE = 'If the address can be used, we have emailed it. Check your inbox to continue.';

it('signs a user up with the app\'s action, answers 202 and emails a verification link', function (): void {
    Notification::fake();
    Event::fake([Registered::class]);

    $response = $this->postJson('/api/auth/register', ['email' => 'ada@example.com', 'password' => 'a-long-password']);

    $response->assertAccepted()->assertExactJson(['message' => REGISTRATION_MESSAGE])->assertMatchesOpenApi('authentication.register');
    $user = User::query()->where('email', 'ada@example.com')->sole();
    expect($user->hasVerifiedEmail())->toBeFalse();
    $this->assertGuest('web');
    Event::assertDispatched(Registered::class, fn (Registered $event): bool => $user->is($event->user));
});

it('sends one verification link, without or with Laravel\'s Registered listener', function (bool $withListener): void {
    Notification::fake();

    if ($withListener) {
        Event::listen(Registered::class, SendEmailVerificationNotification::class);
    }

    $this->postJson('/api/auth/register', ['email' => 'ada@example.com', 'password' => 'a-long-password'])->assertAccepted();

    Notification::assertSentToTimes(User::query()->sole(), VerifyEmailNotification::class, 1);
})->with(['without the listener' => false, 'with the listener' => true]);

it('answers the same for an address that has an account, mails it, and never calls the app\'s action', function (): void {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ada@example.com']);
    $this->mock(CreatesNewUsers::class)->shouldNotReceive('create');

    $response = $this->postJson('/api/auth/register', ['email' => 'ada@example.com', 'password' => 'a-long-password']);

    $response->assertAccepted()->assertExactJson(['message' => REGISTRATION_MESSAGE])->assertMatchesOpenApi('authentication.register');
    Notification::assertSentToTimes($user, AccountExistsNotification::class, 1);
    expect(User::query()->count())->toBe(1);
});

it('sends no account exists mail when it is turned off', function (): void {
    Notification::fake();
    config(['authentication.contexts.default.features.registration' => ['account_exists_notification' => null]]);
    User::factory()->create(['email' => 'ada@example.com']);

    $this->postJson('/api/auth/register', ['email' => 'ada@example.com', 'password' => 'a-long-password'])->assertAccepted();

    Notification::assertNothingSent();
});

it('answers the same when a concurrent sign-up wins the race on the unique address', function (): void {
    $this->mock(CreatesNewUsers::class)->shouldReceive('create')->andThrow(new UniqueConstraintViolationException('testing', 'insert', [], new RuntimeException('UNIQUE constraint failed')));

    $response = $this->postJson('/api/auth/register', ['email' => 'ada@example.com', 'password' => 'a-long-password']);

    $response->assertAccepted()->assertExactJson(['message' => REGISTRATION_MESSAGE])->assertMatchesOpenApi('authentication.register');
});

it('answers 422 with the errors of the app\'s action', function (): void {
    $response = $this->postJson('/api/auth/register', ['email' => 'ada@example.com', 'password' => 'short']);

    $response->assertUnprocessable()->assertJsonValidationErrorFor('password')->assertMatchesOpenApi('authentication.register');
    expect(User::query()->count())->toBe(0);
});

it('rejects an invalid email address with 422', function (): void {
    $response = $this->postJson('/api/auth/register', ['email' => 'not-an-email', 'password' => 'a-long-password']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['email'])->assertMatchesOpenApi('authentication.register');
});

it('answers 202 with the same body when sign-ups for an address are rate-limited', function (): void {
    Notification::fake();
    User::factory()->create(['email' => 'ada@example.com']);

    foreach (range(1, 3) as $attempt) {
        $this->postJson('/api/auth/register', ['email' => 'ada@example.com'])->assertAccepted();
    }
    $response = $this->postJson('/api/auth/register', ['email' => 'ada@example.com']);

    $response->assertAccepted()->assertExactJson(['message' => REGISTRATION_MESSAGE])->assertMatchesOpenApi('authentication.register');
    Notification::assertSentTimes(AccountExistsNotification::class, 3);
});

it('has no sign-up or verification routes in a context that doesn\'t offer them', function (): void {
    $this->postJson('/api/admin/auth/register', ['email' => 'ada@example.com'])->assertNotFound();
    $this->postJson('/api/admin/auth/verify-email', ['token' => 'token'])->assertNotFound();
});
