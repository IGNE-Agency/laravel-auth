<?php

declare(strict_types=1);

use Igne\Auth\Suspension\Models\AccountSuspension;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function (): void {
    $this->admin = User::factory()->create();
    Gate::define('viewNova', fn (User $user): bool => $user->is($this->admin));
});

it('refuses a suspended account on Nova\'s login form with an error on the email field', function (): void {
    $user = User::factory()->create();
    AccountSuspension::factory()->for($user, 'authenticatable')->create();

    $response = $this->from(route('nova.pages.login'))->post(route('nova.login'), ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect(route('nova.pages.login'))->assertSessionHasErrors(['email' => 'This account is suspended.']);
    $this->assertGuest('web');
});

describe('the account actions', function (): void {
    beforeEach(function (): void {
        Gate::define('suspendAccount', fn (User $user, User $target): bool => ! $user->is($target));
        Gate::define('logOutEverywhere', fn (User $user, User $target): bool => ! $user->is($target));
        $this->actingAs($this->admin);
    });

    it('offers them for the users the gates allow', function (): void {
        $user = User::factory()->create();

        $forOtherUser = $this->getJson($this->novaApiUrl('/users/actions').'?'.http_build_query(['resources' => [$user->id]]));
        $forSelf = $this->getJson($this->novaApiUrl('/users/actions').'?'.http_build_query(['resources' => [$this->admin->id]]));

        expect($forOtherUser->assertOk()->json('actions.*.uriKey'))->toContain('suspend-account', 'lift-suspension', 'log-out-everywhere')
            ->and($forSelf->assertOk()->json('actions.*.uriKey'))->not->toContain('suspend-account')
            ->and($forSelf->json('actions.*.uriKey'))->not->toContain('log-out-everywhere');
    });

    it('hides them when the gates deny', function (): void {
        Gate::define('suspendAccount', fn (): bool => false);
        Gate::define('logOutEverywhere', fn (): bool => false);
        $user = User::factory()->create();

        $response = $this->getJson($this->novaApiUrl('/users/actions').'?'.http_build_query(['resources' => [$user->id]]));

        expect($response->assertOk()->json('actions.*.uriKey'))->not->toContain('suspend-account')
            ->and($response->json('actions.*.uriKey'))->not->toContain('lift-suspension')
            ->and($response->json('actions.*.uriKey'))->not->toContain('log-out-everywhere');
    });

    it('suspends the selected user until a date, with the reason and the admin', function (): void {
        $user = User::factory()->create();
        $user->createToken('Phone');

        $response = $this->postJson($this->novaApiUrl('/users/action').'?action=suspend-account', [
            'resources' => (string) $user->id,
            'ends_at' => now()->addDays(2)->toDateTimeString(),
            'reason' => 'Chargeback',
        ]);

        $response->assertOk();
        $suspension = $user->activeSuspension();
        expect($suspension?->reason)->toBe('Chargeback')
            ->and($suspension?->ends_at)->not->toBeNull()
            ->and($suspension?->suspendedBy?->is($this->admin))->toBeTrue()
            ->and(PersonalAccessToken::query()->count())->toBe(0);
    });

    it('suspends without an end or a reason', function (): void {
        $user = User::factory()->create();

        $this->postJson($this->novaApiUrl('/users/action').'?action=suspend-account', ['resources' => (string) $user->id])->assertOk();

        expect($user->activeSuspension()?->ends_at)->toBeNull()
            ->and($user->activeSuspension()?->reason)->toBeNull();
    });

    it('refuses an end in the past', function (): void {
        $user = User::factory()->create();

        $response = $this->postJson($this->novaApiUrl('/users/action').'?action=suspend-account', ['resources' => (string) $user->id, 'ends_at' => now()->subDay()->toDateTimeString()]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['ends_at']);
        expect($user->activeSuspension())->toBeNull();
    });

    it('lifts the suspension of the selected user', function (): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->create();

        $this->postJson($this->novaApiUrl('/users/action').'?action=lift-suspension', ['resources' => (string) $user->id])->assertOk();

        expect($user->activeSuspension())->toBeNull()
            ->and(AccountSuspension::query()->sole()->liftedBy?->is($this->admin))->toBeTrue();
    });

    it('logs the selected user out everywhere', function (): void {
        $user = User::factory()->create();
        $user->createToken('Phone');

        $this->postJson($this->novaApiUrl('/users/action').'?action=log-out-everywhere', ['resources' => (string) $user->id])->assertOk();

        expect(PersonalAccessToken::query()->count())->toBe(0)
            ->and($user->activeSuspension())->toBeNull();
    });
});
