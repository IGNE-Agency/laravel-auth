<?php

declare(strict_types=1);

use Igne\Auth\MagicLinks\Actions\ConsumeMagicLinkAction;
use Igne\Auth\MagicLinks\ConsumeMagicLinkResult;
use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Igne\Auth\MagicLinks\Models\MagicLink;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;

function consumeMagicLink(User $user, string $code, MagicLinkPurpose $purpose = MagicLinkPurpose::Login): ConsumeMagicLinkResult
{
    return app(ConsumeMagicLinkAction::class)->execute($user, $purpose, $code);
}

it('consumes a correct code once', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $magicLink = MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();

    $first = consumeMagicLink($user, '123456');
    $second = consumeMagicLink($user, '123456');

    expect($first)->toBe(ConsumeMagicLinkResult::Ok)
        ->and($second)->toBe(ConsumeMagicLinkResult::NotFound)
        ->and($magicLink->fresh()->consumed_at)->not->toBeNull();
});

it('rejects a code after it expires', function (): void {
    $user = User::factory()->withoutPassword()->create();
    MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    $this->travel(10)->minutes();

    $result = consumeMagicLink($user, '123456');

    expect($result)->toBe(ConsumeMagicLinkResult::Expired);
});

it('kills the code at the fifth wrong attempt', function (): void {
    $user = User::factory()->withoutPassword()->create();
    MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    $wrongAttempts = collect(range(1, 5))->map(fn (): ConsumeMagicLinkResult => consumeMagicLink($user, '000000'));

    $result = consumeMagicLink($user, '123456');

    expect($wrongAttempts->unique()->all())->toBe([ConsumeMagicLinkResult::Incorrect])
        ->and($result)->toBe(ConsumeMagicLinkResult::TooManyAttempts);
});

it('keeps counting a user\'s wrong attempts when a new code is sent', function (): void {
    config(['authentication.magic_link.rate_limit_attempts.max_attempts_per_user' => 3]);
    $user = User::factory()->withoutPassword()->create();
    MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    collect(range(1, 3))->each(fn (): ConsumeMagicLinkResult => consumeMagicLink($user, '000000'));
    MagicLink::factory()->for($user, 'authenticatable')->withCode('654321')->create();

    $result = consumeMagicLink($user, '654321');

    expect($result)->toBe(ConsumeMagicLinkResult::RateLimited);
});

it('forgets a user\'s wrong attempts after a correct code', function (): void {
    config(['authentication.magic_link.rate_limit_attempts.max_attempts_per_user' => 3]);
    $user = User::factory()->withoutPassword()->create();
    MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    collect(range(1, 2))->each(fn (): ConsumeMagicLinkResult => consumeMagicLink($user, '000000'));
    consumeMagicLink($user, '123456');
    MagicLink::factory()->for($user, 'authenticatable')->withCode('654321')->create();
    collect(range(1, 2))->each(fn (): ConsumeMagicLinkResult => consumeMagicLink($user, '000000'));

    $result = consumeMagicLink($user, '654321');

    expect($result)->toBe(ConsumeMagicLinkResult::Ok);
});

it('accepts a code made under the previous app key', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $previousKey = config('app.key');
    MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32)), 'app.previous_keys' => [$previousKey]]);

    $result = consumeMagicLink($user, '123456');

    expect($result)->toBe(ConsumeMagicLinkResult::Ok);
});

it('does not accept a code made under a key that is no longer listed', function (): void {
    $user = User::factory()->withoutPassword()->create();
    MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32)), 'app.previous_keys' => []]);

    $result = consumeMagicLink($user, '123456');

    expect($result)->toBe(ConsumeMagicLinkResult::Incorrect);
});

it('lets only one of two concurrent requests consume a code', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $magicLink = MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    $consumedAt = now()->subHour()->startOfSecond();
    MagicLink::retrieved(function (MagicLink $retrieved) use ($consumedAt): void {
        // The other request consumes the code right after this one read it.
        DB::table('login_codes')->where('id', $retrieved->id)->whereNull('consumed_at')->update(['consumed_at' => $consumedAt]);
    });

    $result = consumeMagicLink($user, '123456');

    expect($result)->toBe(ConsumeMagicLinkResult::NotFound)
        ->and($magicLink->fresh()->consumed_at->equalTo($consumedAt))->toBeTrue();
});

it('only consumes a code made for the purpose', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $magicLink = MagicLink::factory()->for($user, 'authenticatable')->withCode('123456')->create();

    $result = consumeMagicLink($user, '123456', MagicLinkPurpose::Confirm);

    expect($result)->toBe(ConsumeMagicLinkResult::NotFound)
        ->and($magicLink->fresh()->consumed_at)->toBeNull();
});
