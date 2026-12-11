<?php

declare(strict_types=1);

use Igne\Auth\Feature;
use Igne\Auth\MailLinks\MailLinkUrl;

it('fills in the placeholders the config lists, URL-encoded', function (): void {
    config(['authentication.contexts.default.mail_links.password_reset' => [
        'url' => 'https://app.example.com/reset?token={token}&email={email}',
        'placeholders' => ['token', 'email'],
    ]]);

    $url = app(MailLinkUrl::class)->for(Feature::PasswordReset, ['token' => 'a b', 'email' => 'ada+1@example.com']);

    expect($url)->toBe('https://app.example.com/reset?token=a%20b&email=ada%2B1%40example.com');
});

it('leaves a placeholder the config does not list as it is, so its value stays out of the URL', function (): void {
    config(['authentication.contexts.default.mail_links.password_reset' => [
        'url' => 'https://app.example.com/reset/{token}',
        'placeholders' => ['token'],
    ]]);

    $url = app(MailLinkUrl::class)->for(Feature::PasswordReset, ['token' => 'reset-token', 'email' => 'ada@example.com']);

    expect($url)->toBe('https://app.example.com/reset/reset-token');
});

it('gives no link without a URL', function (?string $url): void {
    config(['authentication.contexts.default.mail_links.magic_link.url' => $url]);

    expect(app(MailLinkUrl::class)->for(Feature::MagicLink, ['email' => 'ada@example.com', 'code' => '123456']))->toBeNull();
})->with(['null' => null, 'empty' => '']);

it('rejects a placeholder the feature does not offer', function (): void {
    config(['authentication.contexts.default.mail_links.magic_link' => [
        'url' => 'https://app.example.com/login/{token}',
        'placeholders' => ['token'],
    ]]);

    expect(fn (): ?string => app(MailLinkUrl::class)->for(Feature::MagicLink, ['email' => 'ada@example.com', 'code' => '123456']))
        ->toThrow(LogicException::class, 'The [mail_links.magic_link.placeholders] setting of the [default] context lists [token], but the feature only offers [email, code].');
});
