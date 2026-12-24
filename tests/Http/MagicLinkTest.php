<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\MagicLinks\Events\MagicLinkRequested;
use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

describe('requesting a code', function (): void {
    it('answers 202 with the same body whether or not a code is sent', function (): void {
        $codeUser = User::factory()->withoutPassword()->create();
        $passwordUser = User::factory()->withoutMagicLinks()->create();
        Notification::fake();
        Event::fake([MagicLinkRequested::class]);

        $responses = collect([$codeUser->email, 'nobody@example.com', $passwordUser->email])
            ->map(fn (string $email): TestResponse => $this->postJson('/api/auth/magic-link', ['email' => $email]));

        $responses->each(fn (TestResponse $response): TestResponse => $response->assertAccepted()->assertJsonPath('message', 'If the account can log in with a code, we have emailed one.')->assertJsonStructure(['message', 'device'])->assertMatchesOpenApi('authentication.magic-link'));
        Notification::assertSentToTimes($codeUser, MagicLinkNotification::class, 1);
        Notification::assertNotSentTo($passwordUser, MagicLinkNotification::class);
        Event::assertDispatchedTimes(MagicLinkRequested::class, 1);
        Event::assertDispatched(MagicLinkRequested::class, fn (MagicLinkRequested $event): bool => $event->user->is($codeUser) && $event->purpose === EmailTokenPurpose::MagicLink);
    });

    it('answers 202 with the same body when the requests for an address are rate-limited', function (): void {
        $user = User::factory()->withoutPassword()->create();
        Notification::fake();

        foreach (range(1, 3) as $request) {
            $this->postJson('/api/auth/magic-link', ['email' => $user->email])->assertAccepted()->assertMatchesOpenApi('authentication.magic-link');
        }
        $response = $this->postJson('/api/auth/magic-link', ['email' => $user->email]);

        $response->assertAccepted()->assertJsonPath('message', 'If the account can log in with a code, we have emailed one.')->assertJsonStructure(['message', 'device'])->assertMatchesOpenApi('authentication.magic-link');
        Notification::assertSentToTimes($user, MagicLinkNotification::class, 3);
    });

    it('finds the user by the lowercased email address when Fortify lowercases usernames', function (): void {
        config(['fortify.lowercase_usernames' => true]);
        $user = User::factory()->withoutPassword()->create(['email' => 'ada@example.com']);
        Notification::fake();

        $this->postJson('/api/auth/magic-link', ['email' => 'Ada@Example.com'])->assertAccepted()->assertMatchesOpenApi('authentication.magic-link');

        Notification::assertSentToTimes($user, MagicLinkNotification::class, 1);
    });

    it('rejects an invalid email address with 422', function (): void {
        Notification::fake();

        $response = $this->postJson('/api/auth/magic-link', ['email' => 'not-an-email']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => 'The email field must be a valid email address.'])->assertMatchesOpenApi('authentication.magic-link');
        Notification::assertNothingSent();
    });
});

describe('logging in with a code', function (): void {
    it('gives a bearer client an access token for an emailed code', function (): void {
        $user = User::factory()->withoutPassword()->create();
        Notification::fake();
        $this->requestMagicLink($user->email);

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $this->lastMagicLinkNotification($user)->code]);

        $response->assertOk()->assertJson(['two_factor' => false])->assertJsonStructure(['token', 'expires_at'])->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(1)
            ->and($user->emailTokens()->sole()->consumed_at)->not->toBeNull();
    });

    it('logs the SPA into the session with a code', function (): void {
        $user = User::factory()->withoutPassword()->create();
        EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();

        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => '123456']);

        $response->assertOk()->assertExactJson(['two_factor' => false])->assertMatchesOpenApi('authentication.login');
        $this->assertAuthenticatedAs($user, 'web');
    });

    it('rejects a used code with 422', function (): void {
        $user = User::factory()->withoutPassword()->create();
        EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
        $this->loginForToken($user, '123456');

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => '123456']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.failed')])->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(1);
    });

    it('rejects a confirmation code with 422', function (): void {
        $user = User::factory()->withoutPassword()->create();
        EmailToken::factory()->for($user, 'authenticatable')->confirmation()->withCode('123456')->create();

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => '123456']);

        $response->assertUnprocessable()->assertJsonValidationErrorFor('email')->assertMatchesOpenApi('authentication.login');
        expect($user->emailTokens()->sole()->consumed_at)->toBeNull();
    });

    it('rejects the code of a user that can\'t log in with codes with 422', function (): void {
        $user = User::factory()->withoutMagicLinks()->create();
        EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => '123456']);

        $response->assertUnprocessable()->assertJsonValidationErrorFor('email')->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(0);
    });

    it('logs in a user who may use both with their password or a code', function (): void {
        $user = User::factory()->create();
        EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();

        $this->loginForToken($user, 'password');
        $this->loginForToken($user, '123456');

        expect($user->tokens()->count())->toBe(2);
    });
});

describe('logging in with the link', function (): void {
    it('gives a bearer client an access token for the token from the link, which uses up the code too', function (): void {
        $user = User::factory()->withoutPassword()->create();
        Notification::fake();
        $this->requestMagicLink($user->email);
        $notification = $this->lastMagicLinkNotification($user);
        $token = Str::afterLast((string) $notification->url, '/');

        $response = $this->postJson('/api/auth/login', ['token' => $token]);
        $withCode = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $notification->code]);

        $response->assertOk()->assertJson(['two_factor' => false])->assertJsonStructure(['token', 'expires_at'])->assertMatchesOpenApi('authentication.login');
        $withCode->assertUnprocessable()->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(1)
            ->and($user->emailTokens()->sole()->consumed_at)->not->toBeNull();
    });

    it('logs the SPA into the session with the token', function (): void {
        $user = User::factory()->withoutPassword()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();

        $response = $this->fromSpa()->postJson('/api/auth/login', ['token' => $token]);

        $response->assertOk()->assertExactJson(['two_factor' => false])->assertMatchesOpenApi('authentication.login');
        $this->assertAuthenticatedAs($user, 'web');
    });

    it('does not count token logins under one shared key, so junk tokens from other addresses can\'t block a valid link', function (): void {
        config(['authentication.rate_limiting.login.per_email.max' => 2]);
        $user = User::factory()->withoutPassword()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/login', ['token' => Str::random(64)])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4'])->postJson('/api/auth/login', ['token' => $token])
            ->assertOk()->assertMatchesOpenApi('authentication.login');
    });

    it('sends a user with two-factor authentication to the challenge', function (): void {
        $user = User::factory()->withoutPassword()->withTwoFactorAuthentication()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();

        $response = $this->postJson('/api/auth/login', ['token' => $token]);

        $response->assertOk()->assertJson(['two_factor' => true])->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(0);
    });

    it('logs in with the token while typed codes are locked', function (): void {
        config(['authentication.lockout.max_failures' => 1]);
        $user = User::factory()->withoutPassword()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->withToken($token)->create();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => '000000'])->assertUnprocessable();

        $withCode = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => '123456']);
        $withToken = $this->postJson('/api/auth/login', ['token' => $token]);

        $withCode->assertUnprocessable()->assertMatchesOpenApi('authentication.login');
        $withToken->assertOk()->assertMatchesOpenApi('authentication.login');
    });

    it('rejects a used, unknown or confirmation token with 422', function (string $state): void {
        $user = User::factory()->withoutPassword()->create();
        $token = Str::random(64);
        $emailTokens = EmailToken::factory()->for($user, 'authenticatable')->withToken($token);
        match ($state) {
            'used' => $emailTokens->consumed()->create(),
            'confirmation' => $emailTokens->confirmation()->withToken($token)->create(),
            'unknown' => $emailTokens->withToken(Str::random(64))->create(),
        };

        $response = $this->postJson('/api/auth/login', ['token' => $token]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.failed')])->assertMatchesOpenApi('authentication.login');
        expect($user->tokens()->count())->toBe(0);
    })->with(['used', 'unknown', 'confirmation']);

    it('rejects the token of a user that can\'t log in with magic links with 422', function (): void {
        $user = User::factory()->withoutMagicLinks()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();

        $this->postJson('/api/auth/login', ['token' => $token])->assertUnprocessable()->assertMatchesOpenApi('authentication.login');

        expect($user->tokens()->count())->toBe(0);
    });

    it('requires the email address and password without a token', function (): void {
        $response = $this->postJson('/api/auth/login', []);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email', 'password'])->assertMatchesOpenApi('authentication.login');
    });
});
