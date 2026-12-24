<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Suspension\Actions\LiftSuspension;
use Igne\Auth\Suspension\Actions\SuspendAccount;
use Igne\Auth\Suspension\Events\AccountSuspended;
use Igne\Auth\Suspension\Events\AccountSuspensionLifted;
use Igne\Auth\Suspension\Models\AccountSuspension;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

describe('suspending', function (): void {
    it('records the suspension and logs the user out everywhere', function (): void {
        Event::fake([AccountSuspended::class]);
        $admin = User::factory()->create();
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $user->createToken('Phone');
        $endsAt = now()->addDays(3)->startOfSecond();

        $suspension = app(SuspendAccount::class)->execute($user, $endsAt, 'Chargeback', $admin);

        expect($suspension->authenticatable->is($user))->toBeTrue()
            ->and($suspension->suspendedBy?->is($admin))->toBeTrue()
            ->and($suspension->reason)->toBe('Chargeback')
            ->and($suspension->ends_at?->equalTo($endsAt))->toBeTrue()
            ->and($user->activeSuspension()?->is($suspension))->toBeTrue()
            ->and(PersonalAccessToken::query()->count())->toBe(0)
            ->and($user->fresh()->remember_token)->not->toBe('old-remember-token');
        Event::assertDispatched(AccountSuspended::class, fn (AccountSuspended $event): bool => $event->user->is($user) && $event->suspendedBy?->is($admin) === true);
    });

    it('counts only suspensions that are not lifted or ended', function (string $state, bool $active): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->{$state}()->create();

        expect($user->activeSuspension() !== null)->toBe($active);
    })->with([
        'active until a date' => ['active', true],
        'ended' => ['ended', false],
        'lifted' => ['lifted', false],
    ]);

    it('takes the suspension without an end over one with an end', function (): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->active()->create();
        $withoutEnd = AccountSuspension::factory()->for($user, 'authenticatable')->create();

        expect($user->activeSuspension()?->is($withoutEnd))->toBeTrue();
    });
});

describe('lifting', function (): void {
    it('lifts every active suspension with the admin who did it', function (): void {
        Event::fake([AccountSuspensionLifted::class]);
        $admin = User::factory()->create();
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->count(2)->create();

        app(LiftSuspension::class)->execute($user, $admin);

        expect($user->activeSuspension())->toBeNull()
            ->and(AccountSuspension::query()->whereNotNull('lifted_at')->count())->toBe(2)
            ->and(AccountSuspension::query()->first()?->liftedBy?->is($admin))->toBeTrue();
        Event::assertDispatched(AccountSuspensionLifted::class);
    });

    it('does nothing for an account that is not suspended', function (): void {
        Event::fake([AccountSuspensionLifted::class]);

        app(LiftSuspension::class)->execute(User::factory()->create());

        Event::assertNotDispatched(AccountSuspensionLifted::class);
    });
});

describe('logging in', function (): void {
    it('refuses a suspended account with 403, until when and without the reason', function (): void {
        $user = User::factory()->create();
        $suspension = AccountSuspension::factory()->for($user, 'authenticatable')->active()->create(['reason' => 'Secret admin note']);

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertForbidden()
            ->assertExactJson([
                'message' => 'This account is suspended until '.$suspension->ends_at?->toDayDateTimeString().'.',
                'code' => 'account_suspended',
                'ends_at' => $suspension->ends_at?->toIso8601String(),
            ])
            ->assertMatchesOpenApi('authentication.login');
        expect($response->content())->not->toContain('Secret admin note')
            ->and($user->tokens()->count())->toBe(0);
    });

    it('refuses a suspension without an end with a null "ends_at"', function (): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->create();

        $response = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertForbidden()->assertJson(['message' => 'This account is suspended.', 'code' => 'account_suspended', 'ends_at' => null]);
        $this->assertGuest('web');
    });

    it('answers a wrong password as usual, so it never reveals the suspension', function (): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    });

    it('refuses a magic link login', function (): void {
        Notification::fake();
        $user = User::factory()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->magicLink()->withToken($token)->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->create();

        $this->postJson('/api/auth/login', ['token' => $token])->assertForbidden()->assertJsonPath('code', 'account_suspended');
    });

    it('refuses the login of a verification link, after verifying the address', function (): void {
        $user = User::factory()->unverified()->create();
        $token = Str::random(64);
        EmailToken::factory()->for($user, 'authenticatable')->emailVerification()->withToken($token)->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->create();

        $response = $this->postJson('/api/auth/verify-email', ['token' => $token]);

        $response->assertForbidden()->assertJsonPath('code', 'account_suspended')->assertMatchesOpenApi('authentication.verification.verify');
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
            ->and($user->tokens()->count())->toBe(0);
    });

    it('lets the user in once the suspension ended or was lifted', function (string $state): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->{$state}()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    })->with(['ended', 'lifted']);

    it('lets the user in when the end passes', function (): void {
        $user = User::factory()->create();
        AccountSuspension::factory()->for($user, 'authenticatable')->active()->create();
        $this->travel(4)->days();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    });
});

describe('pruning', function (): void {
    it('prunes the suspensions that are over for longer than "prune_after_days"', function (?int $pruneAfterDays, array $kept): void {
        config(['authentication.expiration.account_suspension.prune_after_days' => $pruneAfterDays]);
        $user = User::factory()->create();
        $suspensions = collect([
            'in force' => AccountSuspension::factory()->for($user, 'authenticatable')->create(),
            'ended recently' => AccountSuspension::factory()->for($user, 'authenticatable')->create(['ends_at' => now()->subDays(10)]),
            'lifted recently' => AccountSuspension::factory()->for($user, 'authenticatable')->create(['lifted_at' => now()->subDays(10)]),
            'ended long ago' => AccountSuspension::factory()->for($user, 'authenticatable')->create(['ends_at' => now()->subDays(400)]),
            'lifted long ago' => AccountSuspension::factory()->for($user, 'authenticatable')->create(['lifted_at' => now()->subDays(400)]),
        ]);

        $this->artisan('model:prune', ['--model' => [AccountSuspension::class]])->assertSuccessful();

        expect(AccountSuspension::query()->pluck('id')->sort()->values()->all())
            ->toBe($suspensions->only($kept)->pluck('id')->sort()->values()->all());
    })->with([
        'after a year' => [365, ['in force', 'ended recently', 'lifted recently']],
        'never, without a limit' => [null, ['in force', 'ended recently', 'lifted recently', 'ended long ago', 'lifted long ago']],
    ]);
});
