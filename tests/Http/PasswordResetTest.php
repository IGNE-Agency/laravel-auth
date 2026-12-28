<?php

declare(strict_types=1);

use Igne\Auth\Passwords\Notifications\ResetPasswordNotification;
use Igne\Auth\Sessions\Events\SessionRevoked;
use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\Tokens\Events\AccessTokenRevoked;
use Igne\Auth\TwoFactor\Events\DeviceTrustRevoked;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Testing\TestResponse;

describe('forgot password', function (): void {
    it('answers the same success for a password user, an unknown email and a passwordless user', function (): void {
        Notification::fake();
        $passwordUser = User::factory()->create();
        $passwordlessUser = User::factory()->withoutPassword()->create();

        $responses = collect([$passwordUser->email, 'nobody@example.com', $passwordlessUser->email])
            ->map(fn (string $email): TestResponse => $this->postJson('/api/auth/forgot-password', ['email' => $email]));

        $responses->each(fn (TestResponse $response): TestResponse => $response->assertOk()->assertExactJson(['message' => 'We have emailed your password reset link.'])->assertMatchesOpenApi('authentication.password.email'));
        Notification::assertSentToTimes($passwordUser, ResetPasswordNotification::class, 1);
        Notification::assertNotSentTo($passwordlessUser, ResetPasswordNotification::class);
    });

    it('takes the same minimum time for a password user, an unknown email and a passwordless user', function (string $state): void {
        Notification::fake();
        config(['auth.timebox_duration' => 123456]);
        $timebox = new class extends Timebox
        {
            /** @var list<int> */
            public array $sleptMicroseconds = [];

            public function usleep(int $microseconds): void
            {
                $this->sleptMicroseconds[] = $microseconds;
            }
        };
        $this->app->instance(Timebox::class, $timebox);
        $email = match ($state) {
            'password' => User::factory()->create()->email,
            'passwordless' => User::factory()->withoutPassword()->create()->email,
            default => 'nobody@example.com',
        };
        $startedAt = hrtime(true);

        $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertOk()->assertMatchesOpenApi('authentication.password.email');

        // The broker really sleeps; the request's own timebox only records it.
        $workedMicroseconds = (hrtime(true) - $startedAt) / 1000;
        expect($timebox->sleptMicroseconds)->toHaveCount(1)
            ->and($timebox->sleptMicroseconds[0] + $workedMicroseconds)->toBeGreaterThanOrEqual(2 * 123456);
    })->with(['password', 'unknown', 'passwordless']);

    it('queues the mail with the link of the request, encrypted', function (): void {
        config([
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90],
            'authentication.contexts.default.mail_links.password_reset.url' => 'https://app.example.com/reset?token={token}',
        ]);
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $user = User::factory()->create();

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk()->assertMatchesOpenApi('authentication.password.email');

        $mails = fn (): Collection => app('mailer')->getSymfonyTransport()->messages();
        expect($mails())->toHaveCount(0)
            ->and(DB::table('jobs')->sole()->payload)->not->toContain('app.example.com');

        // The worker no longer knows the context the request ran in.
        config(['authentication.contexts.default.mail_links.password_reset.url' => 'https://other.example.com/{token}']);
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

        expect($mails())->toHaveCount(1)
            ->and($mails()->first()->toString())->toContain('https://app.example.com/reset?token');
    });

    it('sends the mail of a toMailUsing() callback within the request', function (): void {
        config(['queue.default' => 'null', 'queue.connections.null' => ['driver' => 'null']]);
        ResetPassword::toMailUsing(fn (): MailMessage => (new MailMessage)->subject('From the callback'));
        $user = User::factory()->create();

        try {
            $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk()->assertMatchesOpenApi('authentication.password.email');
        } finally {
            ResetPassword::$toMailCallback = null;
        }

        expect(app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getSubject())->toBe('From the callback');
    });

    it('answers the same success when a password user asks again too soon', function (): void {
        Notification::fake();
        $user = User::factory()->create();
        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk()->assertMatchesOpenApi('authentication.password.email');

        $response = $this->postJson('/api/auth/forgot-password', ['email' => $user->email]);

        $response->assertOk()->assertExactJson(['message' => 'We have emailed your password reset link.'])->assertMatchesOpenApi('authentication.password.email');
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    });

    it('rejects an invalid email address with 422', function (): void {
        Notification::fake();

        $response = $this->postJson('/api/auth/forgot-password', ['email' => 'not-an-email']);

        $response->assertUnprocessable()->assertJsonValidationErrorFor('email')->assertMatchesOpenApi('authentication.password.email');
        Notification::assertNothingSent();
    });

    it('throttles requests for the same email address with 429', function (): void {
        Notification::fake();

        foreach (range(1, 3) as $request) {
            $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->assertMatchesOpenApi('authentication.password.email');
        }
        $response = $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.com']);

        $response->assertTooManyRequests()->assertMatchesOpenApi('authentication.password.email');
    });
});

describe('reset password', function (): void {
    it('sets the new password with a valid reset token', function (): void {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertOk()->assertExactJson(['message' => 'Your password has been reset.'])->assertMatchesOpenApi('authentication.password.update');
        expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    });

    it('logs the user out everywhere', function (): void {
        Event::fake([AccessTokenRevoked::class, SessionRevoked::class, DeviceTrustRevoked::class]);
        config(['session.driver' => 'database']);
        $user = User::factory()->withTwoFactorAuthentication()->create(['remember_token' => 'old-remember-token']);
        $token = $user->createToken('phone')->plainTextToken;
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        TrustedDevice::factory()->for($user, 'authenticatable')->create();

        $this->postJson('/api/auth/reset-password', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertOk()->assertMatchesOpenApi('authentication.password.update');

        $this->forgetAuthenticatedUsers();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized()->assertMatchesOpenApi('authentication.user');
        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and($user->trustedDevices()->count())->toBe(0)
            ->and($user->fresh()->getRememberToken())->not->toBe('old-remember-token');
        Event::assertDispatched(AccessTokenRevoked::class, fn (AccessTokenRevoked $event): bool => $event->reason === 'password_reset');
        Event::assertDispatched(SessionRevoked::class, fn (SessionRevoked $event): bool => $event->reason === 'password_reset');
        Event::assertDispatched(DeviceTrustRevoked::class, fn (DeviceTrustRevoked $event): bool => $event->reason === 'password_reset');
    });

    it('limits the resets for one address, from every IP address', function (): void {
        config(['authentication.rate_limiting.password_reset.resets_per_email.max' => 2]);
        $user = User::factory()->create();
        $attempt = fn (string $ip, string $token): TestResponse => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => strtoupper($user->email),
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $attempt('10.0.0.1', 'guess-1')->assertUnprocessable();
        $attempt('10.0.0.2', 'guess-2')->assertUnprocessable();
        $response = $attempt('10.0.0.3', Password::broker()->createToken($user));

        $response->assertTooManyRequests()->assertMatchesOpenApi('authentication.password.update');
        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    });

    it('rejects an invalid reset token with 422', function (): void {
        $user = User::factory()->create();

        $response = $this->postJson('/api/auth/reset-password', [
            'token' => 'invalid',
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => 'This password reset token is invalid.'])->assertMatchesOpenApi('authentication.password.update');
        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    });

    it('answers an unknown address like a wrong token', function (): void {
        $user = User::factory()->create();
        $reset = fn (string $email): TestResponse => $this->postJson('/api/auth/reset-password', [
            'token' => 'invalid',
            'email' => $email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $known = $reset($user->email);
        $unknown = $reset('nobody@example.com');

        $known->assertUnprocessable()->assertMatchesOpenApi('authentication.password.update');
        $unknown->assertUnprocessable()->assertMatchesOpenApi('authentication.password.update');
        expect($unknown->json())->toBe($known->json());
    });
});
