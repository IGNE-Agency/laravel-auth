<?php

declare(strict_types=1);

use Igne\Auth\MagicLinks\Actions\ConsumeMagicLinkAction;
use Igne\Auth\MagicLinks\Actions\CreateMagicLinkAction;
use Igne\Auth\MagicLinks\ConsumeMagicLinkResult;
use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

it('emails a six-digit code that expires in ten minutes and stores only its hash', function (): void {
    $this->freezeTime();
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();
    $request = Request::create('/api/auth/magic-link', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'TestBrowser/1.0']);

    $magicLink = app(CreateMagicLinkAction::class)->execute($user, MagicLinkPurpose::Login, $request);

    $notification = $this->lastMagicLinkNotification($user);
    expect($notification->code)->toMatch('/^\d{6}$/')
        ->and($notification->expiresAt->equalTo(now()->addMinutes(10)))->toBeTrue()
        ->and($magicLink->fresh()->getAttributes())->toMatchArray([
            'purpose' => 'login',
            'attempts' => 0,
            'ip_address' => '203.0.113.7',
            'user_agent' => 'TestBrowser/1.0',
        ])
        ->and($magicLink->code_hash)->toHaveLength(64)->not->toContain($notification->code)
        ->and($magicLink->matches($notification->code))->toBeTrue();
});

it('makes the previous code for the same purpose stop working when a new one is sent', function (): void {
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();
    $create = app(CreateMagicLinkAction::class);
    $create->execute($user, MagicLinkPurpose::Confirm);
    $create->execute($user, MagicLinkPurpose::Login);
    $previousCode = $this->lastMagicLinkNotification($user)->code;

    $create->execute($user, MagicLinkPurpose::Login);

    expect($user->magicLinks()->where('purpose', MagicLinkPurpose::Login)->count())->toBe(1)
        ->and($user->magicLinks()->where('purpose', MagicLinkPurpose::Confirm)->count())->toBe(1)
        ->and(app(ConsumeMagicLinkAction::class)->execute($user, MagicLinkPurpose::Login, $previousCode))->toBe(ConsumeMagicLinkResult::Incorrect);
});

it('links to the configured URL with the email address and code filled in', function (): void {
    config(['authentication.contexts.default.mail_links.magic_link.url' => 'https://app.example.com/login?email={email}&code={code}']);
    $user = User::factory()->withoutPassword()->create(['email' => 'ada+test@example.com']);
    Notification::fake();

    app(CreateMagicLinkAction::class)->execute($user, MagicLinkPurpose::Login);

    $notification = $this->lastMagicLinkNotification($user);
    expect($notification->url)->toBe('https://app.example.com/login?email=ada%2Btest%40example.com&code='.$notification->code);
});

it('sends no link when no link URL is configured', function (): void {
    config(['authentication.contexts.default.mail_links.magic_link.url' => null]);
    $user = User::factory()->withoutPassword()->create();
    Notification::fake();

    app(CreateMagicLinkAction::class)->execute($user, MagicLinkPurpose::Login);

    expect($this->lastMagicLinkNotification($user)->url)->toBeNull();
});
