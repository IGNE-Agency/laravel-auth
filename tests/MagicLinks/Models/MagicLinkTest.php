<?php

declare(strict_types=1);

use Igne\Auth\MagicLinks\Models\MagicLink;
use Igne\Auth\Tests\Fixtures\User;

it('prunes codes that expired or were used more than a day ago', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $codes = MagicLink::factory()->for($user, 'authenticatable');
    $active = $codes->create();
    $recentlyExpired = $codes->create(['expires_at' => now()->subHours(23)]);
    $recentlyUsed = $codes->create(['consumed_at' => now()->subHours(23)]);
    $codes->create(['expires_at' => now()->subHours(25)]);
    $codes->create(['consumed_at' => now()->subHours(25)]);

    $this->artisan('model:prune', ['--model' => [MagicLink::class]])->assertSuccessful();

    expect(MagicLink::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$active, $recentlyExpired, $recentlyUsed])->pluck('id')->sort()->values()->all());
});

it('prunes codes after the configured days', function (): void {
    $this->freezeTime();
    config(['authentication.expiration.magic_link.prune_after_days' => 3]);
    $codes = MagicLink::factory()->for(User::factory()->create(), 'authenticatable');
    $kept = $codes->create(['expires_at' => now()->subDays(2)]);
    $codes->create(['expires_at' => now()->subDays(4)]);

    $this->artisan('model:prune', ['--model' => [MagicLink::class]])->assertSuccessful();

    expect(MagicLink::query()->pluck('id')->all())->toBe([$kept->id]);
});

it('never shows the code hash when serialized', function (): void {
    $magicLink = MagicLink::factory()->for(User::factory()->create(), 'authenticatable')->create();

    expect($magicLink->toArray())->not->toHaveKey('code_hash');
});
