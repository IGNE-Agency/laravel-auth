<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Tests\Fixtures\User;

it('prunes tokens that expired or were used more than a day ago', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $emailTokens = EmailToken::factory()->for($user, 'authenticatable');
    $active = $emailTokens->create();
    $recentlyExpired = $emailTokens->create(['expires_at' => now()->subHours(23)]);
    $recentlyUsed = $emailTokens->create(['consumed_at' => now()->subHours(23)]);
    $emailTokens->create(['expires_at' => now()->subHours(25)]);
    $emailTokens->create(['consumed_at' => now()->subHours(25)]);

    $this->artisan('model:prune', ['--model' => [EmailToken::class]])->assertSuccessful();

    expect(EmailToken::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$active, $recentlyExpired, $recentlyUsed])->pluck('id')->sort()->values()->all());
});

it('prunes tokens after the configured days', function (): void {
    $this->freezeTime();
    config(['authentication.expiration.email_token.prune_after_days' => 3]);
    $emailTokens = EmailToken::factory()->for(User::factory()->create(), 'authenticatable');
    $kept = $emailTokens->create(['expires_at' => now()->subDays(2)]);
    $emailTokens->create(['expires_at' => now()->subDays(4)]);

    $this->artisan('model:prune', ['--model' => [EmailToken::class]])->assertSuccessful();

    expect(EmailToken::query()->pluck('id')->all())->toBe([$kept->id]);
});

it('never shows the hashes when serialized', function (): void {
    $emailToken = EmailToken::factory()->for(User::factory()->create(), 'authenticatable')->withToken(str_repeat('a', 64))->create();

    expect($emailToken->toArray())->not->toHaveKeys(['code_hash', 'token_hash']);
});

it('does not match a code when it holds a link token only', function (): void {
    $emailToken = EmailToken::factory()->for(User::factory()->create(), 'authenticatable')->emailVerification()->create();

    expect($emailToken->matchesCode('123456'))->toBeFalse();
});
