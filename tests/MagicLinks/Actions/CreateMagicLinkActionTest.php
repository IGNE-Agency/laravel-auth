<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\ConsumeEmailTokenResult;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\MagicLinks\Actions\CreateMagicLinkAction;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

it('emails a six-digit code and a link token that expire in ten minutes and stores only their hashes', function (): void {
    $this->freezeSecond();
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();
    $request = Request::create('/api/auth/magic-link', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'TestBrowser/1.0']);

    $issued = app(CreateMagicLinkAction::class)->execute($user, EmailTokenPurpose::MagicLink, $request);

    $notification = $this->lastMagicLinkNotification($user);
    $emailToken = $issued->emailToken->fresh();
    expect($notification->code)->toMatch('/^\d{6}$/')->toBe($issued->code)
        ->and($issued->token)->toHaveLength(64)
        ->and($notification->expiresAt->equalTo(now()->addMinutes(10)))->toBeTrue()
        ->and($emailToken->getAttributes())->toMatchArray([
            'purpose' => 'magic_link',
            'attempts' => 0,
            'ip_address' => '203.0.113.7',
            'user_agent' => 'TestBrowser/1.0',
        ])
        ->and($emailToken->code_hash)->toHaveLength(64)->not->toContain($notification->code)
        ->and($emailToken->token_hash)->toHaveLength(64)->not->toBe($issued->token)
        ->and($emailToken->matchesCode($notification->code))->toBeTrue();
});

it('emails a confirmation code without a link token', function (): void {
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();

    $issued = app(CreateMagicLinkAction::class)->execute($user, EmailTokenPurpose::Confirmation);

    expect($issued->token)->toBeNull()
        ->and($issued->emailToken->fresh()->token_hash)->toBeNull()
        ->and($this->lastMagicLinkNotification($user)->url)->toBeNull();
});

it('refuses a purpose that is not a magic link or a confirmation', function (): void {
    $user = User::factory()->withoutPassword()->create();

    expect(fn () => app(CreateMagicLinkAction::class)->execute($user, EmailTokenPurpose::EmailVerification))
        ->toThrow(LogicException::class, "A magic link can't be created for the [email_verification] purpose.");
});

it('makes the previous code for the same purpose stop working when a new one is sent', function (): void {
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();
    $create = app(CreateMagicLinkAction::class);
    $create->execute($user, EmailTokenPurpose::Confirmation);
    $create->execute($user, EmailTokenPurpose::MagicLink);
    $previousCode = $this->lastMagicLinkNotification($user)->code;

    $create->execute($user, EmailTokenPurpose::MagicLink);

    expect($user->emailTokens()->where('purpose', EmailTokenPurpose::MagicLink)->count())->toBe(1)
        ->and($user->emailTokens()->where('purpose', EmailTokenPurpose::Confirmation)->count())->toBe(1)
        ->and(app(ConsumeEmailToken::class)->consumeCode($user, EmailTokenPurpose::MagicLink, $previousCode))->toBe(ConsumeEmailTokenResult::Incorrect);
});

it('links to APP_URL/login/{token} by default', function (): void {
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();

    $issued = app(CreateMagicLinkAction::class)->execute($user, EmailTokenPurpose::MagicLink);

    expect($this->lastMagicLinkNotification($user)->url)->toBe('http://localhost/login/'.$issued->token);
});

it('links to the configured URL with the token and email address filled in', function (): void {
    config([
        'authentication.contexts.default.mail_links.magic_link.url' => 'https://app.example.com/login?email={email}&token={token}',
        'authentication.contexts.default.mail_links.magic_link.placeholders' => ['token', 'email'],
    ]);
    $user = User::factory()->withoutPassword()->create(['email' => 'ada+test@example.com']);
    Notification::fake();

    $issued = app(CreateMagicLinkAction::class)->execute($user, EmailTokenPurpose::MagicLink);

    expect($this->lastMagicLinkNotification($user)->url)->toBe('https://app.example.com/login?email=ada%2Btest%40example.com&token='.$issued->token);
});

it('sends no link when no link URL is configured', function (): void {
    config(['authentication.contexts.default.mail_links.magic_link.url' => null]);
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();

    app(CreateMagicLinkAction::class)->execute($user, EmailTokenPurpose::MagicLink);

    expect($this->lastMagicLinkNotification($user)->url)->toBeNull();
});
