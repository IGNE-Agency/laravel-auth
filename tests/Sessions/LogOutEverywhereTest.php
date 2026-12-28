<?php

declare(strict_types=1);

use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function (): void {
    Route::middleware('web')->post('/test/log-out-everywhere/{userId}', function (string $userId) {
        app(LogOutEverywhere::class)->execute(User::query()->findOrFail($userId), 'test');

        return response()->noContent();
    });
});

it('ends the session the request runs in when it belongs to the user', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')->post("/test/log-out-everywhere/{$user->id}")->assertNoContent();

    $this->assertGuest('web');
});

it('keeps the session of another user', function (): void {
    $admin = User::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($admin, 'web')->post("/test/log-out-everywhere/{$user->id}")->assertNoContent();

    $this->assertAuthenticatedAs($admin, 'web');
});

it('runs the change alongside after the logout and returns its result', function (): void {
    $user = User::factory()->create();
    $user->createToken('Phone');

    $result = app(LogOutEverywhere::class)->execute($user, 'test', fn (): int => PersonalAccessToken::query()->count());

    expect($result)->toBe(0);
});

it('keeps everything when the change alongside fails', function (): void {
    $user = User::factory()->create();
    $user->createToken('Phone');

    expect(fn () => app(LogOutEverywhere::class)->execute($user, 'test', fn () => throw new RuntimeException('The change failed.')))
        ->toThrow(RuntimeException::class, 'The change failed.');

    expect(PersonalAccessToken::query()->count())->toBe(1);
});
