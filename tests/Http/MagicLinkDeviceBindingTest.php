<?php

declare(strict_types=1);

use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Notification::fake();
});

function magicLinkToken(MagicLinkNotification $notification): string
{
    return Str::afterLast((string) $notification->url, '/');
}

describe('requesting a magic link', function (): void {
    it('gives every token-mode answer a device secret, also for unknown addresses and throttled requests', function (): void {
        config(['authentication.rate_limiting.magic_link.requests_per_email.max' => 1]);
        $user = User::factory()->withoutPassword()->create();

        $answers = collect([$user->email, $user->email, 'nobody@example.com'])
            ->map(fn (string $email) => $this->postJson('/api/auth/magic-link', ['email' => $email]));

        $answers->each(fn ($answer) => $answer->assertAccepted()->assertMatchesOpenApi('authentication.magic-link'));
        expect($answers->map(fn ($answer): mixed => $answer->json('device'))->filter(fn (mixed $device): bool => is_string($device) && strlen($device) === 40))->toHaveCount(3);
        expect($user->emailTokens()->sole()->device_hash)->not->toBeNull();
    });

    it('gives a session-mode device the secret as a cookie, not in the body', function (): void {
        $user = User::factory()->withoutPassword()->create();

        $answer = $this->fromSpa()->postJson('/api/auth/magic-link', ['email' => $user->email]);

        $answer->assertAccepted()->assertJsonMissingPath('device')->assertMatchesOpenApi('authentication.magic-link');
        expect($answer->getCookie('magic_link_device')?->getValue())->toBeString();
    });

    it('tells the user in the mail that the link and code only work on this device', function (): void {
        $user = User::factory()->withoutPassword()->create();

        $this->requestMagicLink($user->email);

        $mail = $this->lastMagicLinkNotification($user)->toMail($user);
        expect($this->lastMagicLinkNotification($user)->boundToDevice)->toBeTrue()
            ->and($mail->outroLines)->toContain(__('authentication::messages.magic_link_mail.same_device'));
    });
});

describe('logging in on the device that asked', function (): void {
    it('logs in with the link and the device secret', function (): void {
        $user = User::factory()->withoutPassword()->create();
        $this->requestMagicLink($user->email);

        $answer = $this->postJson('/api/auth/login', ['token' => magicLinkToken($this->lastMagicLinkNotification($user))]);

        $answer->assertOk()->assertJsonStructure(['token'])->assertMatchesOpenApi('authentication.login');
    });

    it('logs the SPA in with the code and the cookie', function (): void {
        $user = User::factory()->withoutPassword()->create();
        $device = $this->fromSpa()->postJson('/api/auth/magic-link', ['email' => $user->email])->getCookie('magic_link_device')?->getValue();

        $answer = $this->fromSpa()->withCredentials()->withCookie('magic_link_device', (string) $device)
            ->postJson('/api/auth/login', ['email' => $user->email, 'password' => $this->lastMagicLinkNotification($user)->code]);

        $answer->assertOk()->assertMatchesOpenApi('authentication.login');
        $this->assertAuthenticatedAs($user, 'web');
    });
});

describe('opening a forwarded magic link', function (): void {
    it('refuses the link on another device with 403 magic_link_other_device, and keeps it working on the device that asked', function (): void {
        $user = User::factory()->withoutPassword()->create();
        $device = $this->requestMagicLink($user->email);
        $token = magicLinkToken($this->lastMagicLinkNotification($user));

        $withoutSecret = $this->flushHeaders()->postJson('/api/auth/login', ['token' => $token]);
        $withOtherSecret = $this->withHeader('X-Magic-Link-Device', Str::random(40))->postJson('/api/auth/login', ['token' => $token]);
        $onTheDevice = $this->withHeader('X-Magic-Link-Device', $device)->postJson('/api/auth/login', ['token' => $token]);

        $withoutSecret->assertForbidden()
            ->assertExactJson(['message' => __('authentication::messages.magic_link_other_device'), 'code' => 'magic_link_other_device'])
            ->assertMatchesOpenApi('authentication.login');
        $withOtherSecret->assertForbidden()->assertJson(['code' => 'magic_link_other_device']);
        $onTheDevice->assertOk();
    });

    it('fails a code typed on another device like a wrong one, without counting the attempt', function (): void {
        $user = User::factory()->withoutPassword()->create();
        $this->requestMagicLink($user->email);
        $code = $this->lastMagicLinkNotification($user)->code;

        $elsewhere = $this->flushHeaders()->postJson('/api/auth/login', ['email' => $user->email, 'password' => $code]);

        $elsewhere->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.'])
            ->assertMatchesOpenApi('authentication.login');
        expect($user->emailTokens()->sole())->attempts->toBe(0)->consumed_at->toBeNull();
    });

    it('does not take the cookie of a session-mode device for a link it did not ask for', function (): void {
        $owner = User::factory()->withoutPassword()->create();
        $other = User::factory()->withoutPassword()->create();
        $this->requestMagicLink($owner->email);
        $token = magicLinkToken($this->lastMagicLinkNotification($owner));
        $otherDevice = $this->flushHeaders()->fromSpa()->postJson('/api/auth/magic-link', ['email' => $other->email])->getCookie('magic_link_device')?->getValue();

        $answer = $this->fromSpa()->withCredentials()->withCookie('magic_link_device', (string) $otherDevice)->postJson('/api/auth/login', ['token' => $token]);

        $answer->assertForbidden()->assertJson(['code' => 'magic_link_other_device']);
        $this->assertGuest('web');
    });
});

describe('with device binding off', function (): void {
    beforeEach(function (): void {
        config(['authentication.contexts.default.features.magic_link.device_binding.enabled' => false]);
    });

    it('gives no secret and lets the link and the code log in on any device', function (): void {
        $user = User::factory()->withoutPassword()->create();

        $request = $this->postJson('/api/auth/magic-link', ['email' => $user->email]);
        $notification = $this->lastMagicLinkNotification($user);
        $login = $this->postJson('/api/auth/login', ['token' => magicLinkToken($notification)]);

        $request->assertAccepted()->assertExactJson(['message' => 'If the account can log in with a code, we have emailed one.'])->assertMatchesOpenApi('authentication.magic-link');
        expect($request->getCookie('magic_link_device'))->toBeNull()
            ->and($notification->boundToDevice)->toBeFalse()
            ->and($user->emailTokens()->sole()->device_hash)->toBeNull();
        $login->assertOk();
    });
});
