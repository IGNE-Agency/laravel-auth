<?php

declare(strict_types=1);

use Igne\Auth\EmailChange\Actions\RequestEmailChange;
use Igne\Auth\EmailChange\Events\EmailChangeCancelled;
use Igne\Auth\EmailChange\Events\EmailChanged;
use Igne\Auth\EmailChange\Events\EmailChangeRequested;
use Igne\Auth\EmailChange\Events\EmailChangeReverted;
use Igne\Auth\EmailChange\Notifications\ConfirmEmailChangeNotification;
use Igne\Auth\EmailChange\Notifications\EmailChangeRequestedNotification;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Passwords\Notifications\ResetPasswordNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodesGenerated;

function confirmEmailChangeToken(): string
{
    $notification = null;
    Notification::assertSentOnDemand(ConfirmEmailChangeNotification::class, function (ConfirmEmailChangeNotification $sent) use (&$notification): bool {
        $notification = $sent;

        return true;
    });

    return Str::afterLast($notification->url, '/');
}

function revertEmailChangeToken(User $user): string
{
    $notification = Notification::sent($user, EmailChangeRequestedNotification::class)->last();

    expect($notification)->toBeInstanceOf(EmailChangeRequestedNotification::class);

    return Str::afterLast($notification->revertUrl, '/');
}

describe('requesting', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'old@example.com']);
        $this->withToken($this->user->createToken('Phone')->plainTextToken);
    });

    it('mails a confirmation link to the new address and a revert link to the old one', function (): void {
        Event::fake([EmailChangeRequested::class]);
        $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

        $response = $this->patchJson('/api/user/email', ['email' => 'new@example.com']);

        $response->assertAccepted()
            ->assertExactJson(['message' => 'We have emailed a link to the new address. The change takes effect once it is confirmed there.'])
            ->assertMatchesOpenApi('authentication.user-email.update');
        expect($this->user->fresh()->email)->toBe('old@example.com');
        Notification::assertSentOnDemand(ConfirmEmailChangeNotification::class, fn (ConfirmEmailChangeNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'new@example.com'
            && str_starts_with($notification->url, 'http://localhost/email-change/confirm/'));
        Notification::assertSentTo($this->user, EmailChangeRequestedNotification::class, fn (EmailChangeRequestedNotification $notification): bool => $notification->newEmail === 'new@example.com'
            && $notification->requestedBy === null
            && str_starts_with($notification->revertUrl, 'http://localhost/email-change/revert/'));
        expect(EmailToken::query()->where('purpose', EmailTokenPurpose::EmailChange)->sole()->email)->toBe('new@example.com')
            ->and(EmailToken::query()->where('purpose', EmailTokenPurpose::EmailChangeRevert)->sole()->email)->toBe('old@example.com');
        Event::assertDispatched(EmailChangeRequested::class, fn (EmailChangeRequested $event): bool => $this->user->is($event->user) && $event->newEmail === 'new@example.com');
    });

    it('replaces an earlier confirmation link but keeps every revert link', function (): void {
        $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

        $this->patchJson('/api/user/email', ['email' => 'first@example.com'])->assertAccepted();
        $this->patchJson('/api/user/email', ['email' => 'second@example.com'])->assertAccepted();

        expect(EmailToken::query()->where('purpose', EmailTokenPurpose::EmailChange)->pluck('email')->all())->toBe(['second@example.com'])
            ->and(EmailToken::query()->where('purpose', EmailTokenPurpose::EmailChangeRevert)->count())->toBe(2);
    });

    it('answers the same for an address another account uses, without mailing it', function (): void {
        User::factory()->create(['email' => 'taken@example.com']);
        $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

        $response = $this->patchJson('/api/user/email', ['email' => 'taken@example.com']);

        $response->assertAccepted()->assertMatchesOpenApi('authentication.user-email.update');
        Notification::assertSentOnDemandTimes(ConfirmEmailChangeNotification::class, 0);
        Notification::assertSentTo($this->user, EmailChangeRequestedNotification::class);
        expect(EmailToken::query()->where('purpose', EmailTokenPurpose::EmailChange)->exists())->toBeFalse();
    });

    it('rejects the current address and invalid input with 422', function (array $input, string $message): void {
        $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

        $response = $this->patchJson('/api/user/email', $input);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => $message])->assertMatchesOpenApi('authentication.user-email.update');
        Notification::assertNothingSent();
    })->with([
        'the current address' => [['email' => 'OLD@example.com'], 'This is already your email address.'],
        'no address' => [[], 'The email field is required.'],
        'not an address' => [['email' => 'not-an-address'], 'The email field must be a valid email address.'],
    ]);

    it('returns 423 without a recent identity confirmation', function (): void {
        $response = $this->patchJson('/api/user/email', ['email' => 'new@example.com']);

        $response->assertStatus(423)->assertMatchesOpenApi('authentication.user-email.update');
        Notification::assertNothingSent();
    });

    it('returns 401 to a guest', function (): void {
        $this->forgetAuthenticatedUsers();

        $this->withHeaders(['Authorization' => ''])->patchJson('/api/user/email', ['email' => 'new@example.com'])
            ->assertUnauthorized()
            ->assertMatchesOpenApi('authentication.user-email.update');
    });

    it('tells the old address when an administrator asked for the change', function (): void {
        $admin = User::factory()->create();

        app(RequestEmailChange::class)->execute($this->user, 'new@example.com', $admin);

        Notification::assertSentTo($this->user, EmailChangeRequestedNotification::class, function (EmailChangeRequestedNotification $notification) use ($admin): bool {
            $mail = $notification->toMail($this->user);

            return $notification->requestedBy?->is($admin) === true
                && $mail->introLines[0] === 'An administrator asked to change the email address of your account to new@example.com.';
        });
    });
});

describe('confirming', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        $this->user = User::factory()->unverified()->create(['email' => 'old@example.com']);
        app(RequestEmailChange::class)->execute($this->user, 'new@example.com');
    });

    it('changes the address and marks it verified, without logging in', function (): void {
        Event::fake([EmailChanged::class]);

        $response = $this->postJson('/api/auth/email-change/confirm', ['token' => confirmEmailChangeToken()]);

        $response->assertOk()->assertExactJson(['message' => 'Your email address was changed.'])->assertMatchesOpenApi('authentication.email-change.confirm');
        $user = $this->user->fresh();
        expect($user->email)->toBe('new@example.com')
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->tokens()->count())->toBe(0);
        $this->assertGuest('web');
        Event::assertDispatched(EmailChanged::class, fn (EmailChanged $event): bool => $event->oldEmail === 'old@example.com' && $event->newEmail === 'new@example.com');
    });

    it('rejects a used, expired or revert token with 422', function (string $state): void {
        $token = match ($state) {
            'used' => tap(confirmEmailChangeToken(), fn (string $token) => $this->postJson('/api/auth/email-change/confirm', ['token' => $token])->assertOk()),
            'expired' => tap(confirmEmailChangeToken(), fn () => $this->travel(1441)->minutes()),
            'revert' => revertEmailChangeToken($this->user),
        };

        $response = $this->postJson('/api/auth/email-change/confirm', ['token' => $token]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => 'This link was used, has expired or was replaced by a newer one.'])
            ->assertMatchesOpenApi('authentication.email-change.confirm');
    })->with(['used', 'expired', 'revert']);

    it('rejects the link when another account took the address since the request', function (): void {
        $token = confirmEmailChangeToken();
        User::factory()->create(['email' => 'new@example.com']);

        $response = $this->postJson('/api/auth/email-change/confirm', ['token' => $token]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => 'This email address can\'t be used.'])
            ->assertMatchesOpenApi('authentication.email-change.confirm');
        expect($this->user->fresh()->email)->toBe('old@example.com');
    });

    it('requires the token', function (): void {
        $this->postJson('/api/auth/email-change/confirm', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token'])
            ->assertMatchesOpenApi('authentication.email-change.confirm');
    });
});

describe('reverting', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'old@example.com']);
        $this->accessToken = $this->user->createToken('Phone')->accessToken;
        app(RequestEmailChange::class)->execute($this->user, 'new@example.com');
    });

    it('cancels a change that waits for confirmation and logs the user out everywhere', function (): void {
        Event::fake([EmailChangeCancelled::class]);
        $confirmToken = confirmEmailChangeToken();

        $response = $this->postJson('/api/auth/email-change/revert', ['token' => revertEmailChangeToken($this->user)]);

        $response->assertOk()->assertJsonPath('message', 'The change of your email address was cancelled. You were logged out everywhere. If you log in with a password, we emailed you a link to set a new one.')
            ->assertMatchesOpenApi('authentication.email-change.revert');
        $this->assertModelMissing($this->accessToken);
        $this->assertGuest('web');
        Notification::assertSentTo($this->user, ResetPasswordNotification::class);
        Event::assertDispatched(EmailChangeCancelled::class);
        $this->postJson('/api/auth/email-change/confirm', ['token' => $confirmToken])->assertUnprocessable();
        expect($this->user->fresh()->email)->toBe('old@example.com');
    });

    it('puts the old address back after the change was confirmed', function (): void {
        Event::fake([EmailChangeReverted::class]);
        $this->postJson('/api/auth/email-change/confirm', ['token' => confirmEmailChangeToken()])->assertOk();

        $response = $this->postJson('/api/auth/email-change/revert', ['token' => revertEmailChangeToken($this->user)]);

        $response->assertOk()->assertJsonPath('message', 'Your email address was changed back. You were logged out everywhere. If you log in with a password, we emailed you a link to set a new one.')
            ->assertMatchesOpenApi('authentication.email-change.revert');
        expect($this->user->fresh()->email)->toBe('old@example.com');
        $this->assertModelMissing($this->accessToken);
        Notification::assertSentTo($this->user, ResetPasswordNotification::class);
        Event::assertDispatched(EmailChangeReverted::class, fn (EmailChangeReverted $event): bool => $event->restoredEmail === 'old@example.com' && $event->revertedEmail === 'new@example.com');
    });

    it('stops the revert links of later changes, but not of earlier ones', function (): void {
        $firstRevertToken = revertEmailChangeToken($this->user);
        $this->postJson('/api/auth/email-change/confirm', ['token' => confirmEmailChangeToken()])->assertOk();
        $this->travel(1)->minute();
        app(RequestEmailChange::class)->execute($this->user->fresh(), 'third@example.com');
        $laterRevertToken = revertEmailChangeToken($this->user);

        $this->postJson('/api/auth/email-change/revert', ['token' => $firstRevertToken])->assertOk();

        $this->postJson('/api/auth/email-change/revert', ['token' => $laterRevertToken])->assertUnprocessable();
        expect($this->user->fresh()->email)->toBe('old@example.com');
    });

    it('resets two-factor authentication only when it changed after the request', function (bool $changed): void {
        $this->user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        $revertToken = revertEmailChangeToken($this->user);

        if ($changed) {
            $this->user->forceFill(['two_factor_recovery_codes' => encrypt('[]')])->save();
            event(new RecoveryCodesGenerated($this->user));
        }

        $this->postJson('/api/auth/email-change/revert', ['token' => $revertToken])->assertOk();

        expect($this->user->fresh()->two_factor_secret === null)->toBe($changed);
    })->with(['changed' => [true], 'unchanged' => [false]]);

    it('works for seven days', function (): void {
        $token = revertEmailChangeToken($this->user);
        $this->travel(7 * 24 * 60 - 1)->minutes();
        $this->postJson('/api/auth/email-change/revert', ['token' => $token])->assertOk();
    });

    it('stops working after seven days', function (): void {
        $token = revertEmailChangeToken($this->user);
        $this->travel(7 * 24 * 60 + 1)->minutes();

        $this->postJson('/api/auth/email-change/revert', ['token' => $token])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => 'This link was used, has expired or was replaced by a newer one.'])
            ->assertMatchesOpenApi('authentication.email-change.revert');
    });

    it('requires the token', function (): void {
        $this->postJson('/api/auth/email-change/revert', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token'])
            ->assertMatchesOpenApi('authentication.email-change.revert');
    });
});
