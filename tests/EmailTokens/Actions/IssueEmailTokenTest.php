<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\Actions\IssueEmailToken;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Tests\Fixtures\User;

it('stores a link token without a code, with the address it is about', function (): void {
    $user = User::factory()->create();

    $issued = app(IssueEmailToken::class)->execute($user, EmailTokenPurpose::EmailChange, now()->addHour(), null, true, 'new@example.com');

    $emailToken = $issued->emailToken->fresh();
    expect($issued->code)->toBeNull()
        ->and($issued->token)->toHaveLength(64)
        ->and($emailToken->code_hash)->toBeNull()
        ->and($emailToken->token_hash)->toBe(EmailToken::hashFor($issued->token))
        ->and($emailToken->email)->toBe('new@example.com')
        ->and($emailToken->authenticatable->is($user))->toBeTrue();
});

it('keeps the unused tokens for the purpose when asked to', function (): void {
    $user = User::factory()->create();
    $issue = app(IssueEmailToken::class);

    $issue->execute($user, EmailTokenPurpose::MagicLink, now()->addHour(), '123456', true);
    $issue->execute($user, EmailTokenPurpose::MagicLink, now()->addHour(), '654321', true, replaceActive: false);

    expect($user->emailTokens()->count())->toBe(2);
});

it('keeps the used tokens when it replaces the unused ones', function (): void {
    $user = User::factory()->create();
    $used = EmailToken::factory()->for($user, 'authenticatable')->consumed()->create();

    app(IssueEmailToken::class)->execute($user, EmailTokenPurpose::MagicLink, now()->addHour(), '123456', true);

    expect($user->emailTokens()->count())->toBe(2)
        ->and($used->fresh())->not->toBeNull();
});
