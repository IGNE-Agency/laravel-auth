<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\EmailVerification\Notifications\VerifyEmailNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

function lastVerificationToken(User $user): string
{
    $notification = Notification::sent($user, VerifyEmailNotification::class)->last();

    expect($notification)->toBeInstanceOf(VerifyEmailNotification::class);

    return Str::afterLast($notification->url, '/');
}

describe('verifying', function (): void {
    it('verifies the address with the link and gives a bearer client an access token', function (): void {
        Notification::fake();
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();

        $response = $this->postJson('/api/auth/verify-email', ['token' => lastVerificationToken($user)]);

        $response->assertOk()->assertJson(['two_factor' => false])->assertJsonStructure(['token', 'expires_at'])->assertMatchesOpenApi('authentication.verification.verify');
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
            ->and($user->tokens()->count())->toBe(1);
        Event::assertDispatched(Verified::class, fn (Verified $event): bool => $user->is($event->user));
    });

    it('logs the SPA into the session', function (): void {
        $user = User::factory()->unverified()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->emailVerification()->withToken($token)->create();

        $response = $this->fromSpa()->postJson('/api/auth/verify-email', ['token' => $token]);

        $response->assertOk()->assertExactJson(['two_factor' => false])->assertMatchesOpenApi('authentication.verification.verify');
        $this->assertAuthenticatedAs($user, 'web');
    });

    it('sends a user with two-factor authentication to the challenge, with the address verified', function (): void {
        $user = User::factory()->unverified()->withTwoFactorAuthentication()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->emailVerification()->withToken($token)->create();

        $response = $this->postJson('/api/auth/verify-email', ['token' => $token]);

        $response->assertOk()->assertJson(['two_factor' => true])->assertJsonStructure(['challenge'])->assertMatchesOpenApi('authentication.verification.verify');
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
            ->and($user->tokens()->count())->toBe(0);
    });

    it('rejects a used, expired or magic link token with 422', function (string $state): void {
        $user = User::factory()->unverified()->create();
        $token = Str::random(64);
        $emailTokens = EmailToken::factory()->for($user, 'authenticatable')->withToken($token);
        match ($state) {
            'used' => $emailTokens->emailVerification()->withToken($token)->consumed()->create(),
            'expired' => $emailTokens->emailVerification()->withToken($token)->expired()->create(),
            'magic link' => $emailTokens->magicLink()->create(),
        };

        $response = $this->postJson('/api/auth/verify-email', ['token' => $token]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => 'This link was used, has expired or was replaced by a newer one. Request a new link.'])
            ->assertMatchesOpenApi('authentication.verification.verify');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    })->with(['used', 'expired', 'magic link']);

    it('requires the token', function (): void {
        $this->postJson('/api/auth/verify-email', [])->assertUnprocessable()->assertJsonValidationErrors(['token'])->assertMatchesOpenApi('authentication.verification.verify');
    });

    it('makes an earlier link stop working when a new one is sent', function (): void {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();
        $earlierToken = lastVerificationToken($user);

        $user->sendEmailVerificationNotification();

        $this->postJson('/api/auth/verify-email', ['token' => $earlierToken])->assertUnprocessable();
        $this->postJson('/api/auth/verify-email', ['token' => lastVerificationToken($user)])->assertOk();
    });

    it('links to APP_URL/verify-email/{token} and expires after a day', function (): void {
        $this->freezeSecond();
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        $notification = Notification::sent($user, VerifyEmailNotification::class)->sole();
        $emailToken = $user->emailTokens()->sole();
        expect($notification->url)->toStartWith('http://localhost/verify-email/')
            ->and($emailToken->purpose)->toBe(EmailTokenPurpose::EmailVerification)
            ->and($emailToken->code_hash)->toBeNull()
            ->and($emailToken->expires_at->equalTo(now()->addDay()))->toBeTrue();
    });

    it('fails loudly without a link URL', function (): void {
        config(['authentication.contexts.default.mail_links.email_verification.url' => null]);
        $user = User::factory()->unverified()->create();

        expect(fn () => $user->sendEmailVerificationNotification())
            ->toThrow(LogicException::class, 'The [default] context needs [mail_links.email_verification.url] to verify email addresses.');
    });
});

describe('logging in unverified', function (): void {
    it('refuses a password login with 403 email_unverified and sends a new link', function (): void {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertForbidden()->assertExactJson(['message' => 'Verify your email address first. We have emailed you a new link.', 'code' => 'email_unverified'])->assertMatchesOpenApi('authentication.login');
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
        expect($user->tokens()->count())->toBe(0);
    });

    it('answers a wrong password as any other, without sending a link', function (): void {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable()->assertMatchesOpenApi('authentication.login');

        Notification::assertNothingSent();
    });

    it('verifies the address with a magic link code instead', function (): void {
        $user = User::factory()->unverified()->withoutPassword()->create();
        EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => '123456']);

        $response->assertOk()->assertMatchesOpenApi('authentication.login');
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('lets an unverified user log in when the context doesn\'t verify addresses', function (): void {
        config(['authentication.contexts.default.features.email_verification' => false]);
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    });

    it('tells GET user whether the address is verified', function (): void {
        $user = User::factory()->create();

        $this->withToken($user->createToken('test')->plainTextToken)->getJson('/api/user')
            ->assertOk()->assertJsonPath('email_verified', true)->assertMatchesOpenApi('authentication.user');
    });
});

describe('resending', function (): void {
    it('emails a new link to an unverified account, and answers the same for every address', function (): void {
        Notification::fake();
        $unverified = User::factory()->unverified()->create();
        $verified = User::factory()->create();

        $responses = collect([$unverified->email, $verified->email, 'nobody@example.com'])
            ->map(fn (string $email) => $this->postJson('/api/auth/verify-email/resend', ['email' => $email]));

        $responses->each(fn ($response) => $response->assertAccepted()
            ->assertExactJson(['message' => 'If the account still needs to verify its email address, we have emailed a new link.'])
            ->assertMatchesOpenApi('authentication.verification.send'));
        Notification::assertSentToTimes($unverified, VerifyEmailNotification::class, 1);
        Notification::assertNotSentTo($verified, VerifyEmailNotification::class);
    });

    it('rejects an invalid email address with 422', function (): void {
        $this->postJson('/api/auth/verify-email/resend', ['email' => 'nope'])->assertUnprocessable()->assertMatchesOpenApi('authentication.verification.send');
    });
});
