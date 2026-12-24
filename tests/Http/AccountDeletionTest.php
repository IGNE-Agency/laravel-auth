<?php

declare(strict_types=1);

use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Igne\Auth\AccountDeletion\EnsureDeletesAccountsIsBound;
use Igne\Auth\AccountDeletion\Events\AccountDeleted;
use Igne\Auth\Audit\AuditEvent;
use Igne\Auth\Audit\Models\AuditLog;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function (): void {
    $this->user = User::factory()->create();
});

it('logs a token client out everywhere and deletes the account', function (): void {
    Event::fake([AccountDeleted::class]);
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => str_repeat('a', 40), 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    $this->user->createToken('Tablet');
    $this->withToken($this->user->createToken('Phone')->plainTextToken);
    $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

    $response = $this->deleteJson('/api/user');

    $response->assertNoContent()->assertMatchesOpenApi('authentication.user.destroy');
    $this->assertModelMissing($this->user);
    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0);
    Event::assertDispatched(AccountDeleted::class, fn (AccountDeleted $event): bool => $event->user->is($this->user));
});

it('ends the SPA\'s own cookie session', function (): void {
    $this->fromSpa()->postJson('/api/auth/login', ['email' => $this->user->email, 'password' => 'password'])->assertOk();

    $this->fromSpa()->deleteJson('/api/user')->assertNoContent()->assertMatchesOpenApi('authentication.user.destroy');

    $this->assertGuest('web');
    $this->assertModelMissing($this->user);
});

it('keeps the account deleted when the SPA ticked "remember me"', function (): void {
    $this->fromSpa()->postJson('/api/auth/login', ['email' => $this->user->email, 'password' => 'password', 'remember' => true])->assertOk();

    $this->fromSpa()->deleteJson('/api/user')->assertNoContent();

    $this->assertGuest('web');
    $this->assertModelMissing($this->user);
});

it('records the deletion in the audit log', function (): void {
    $this->withToken($this->user->createToken('Phone')->plainTextToken);
    $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

    $this->deleteJson('/api/user')->assertNoContent();

    $entry = AuditLog::query()->where('event', AuditEvent::AccountDeleted->value)->sole();
    expect($entry->subject_id)->toEqual($this->user->id);
});

it('returns 423 without a recent identity confirmation', function (): void {
    $this->withToken($this->user->createToken('Phone')->plainTextToken);

    $this->deleteJson('/api/user')->assertStatus(423)->assertMatchesOpenApi('authentication.user.destroy');

    $this->assertModelExists($this->user);
});

it('returns 401 to a guest', function (): void {
    $this->deleteJson('/api/user')->assertUnauthorized()->assertMatchesOpenApi('authentication.user.destroy');

    $this->assertModelExists($this->user);
});

it('keeps everything when the app\'s deletion fails', function (): void {
    $this->app->bind(DeletesAccounts::class, fn (): DeletesAccounts => new class implements DeletesAccounts
    {
        public function delete(Authenticatable $user): void
        {
            throw new RuntimeException('The deletion failed.');
        }
    });
    $token = $this->user->createToken('Phone');
    $this->withToken($token->plainTextToken);
    $this->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();

    $this->withoutExceptionHandling();
    expect(fn () => $this->deleteJson('/api/user'))->toThrow(RuntimeException::class);

    $this->assertModelExists($this->user);
    $this->assertModelExists($token->accessToken);
});

it('refuses to boot when a context deletes accounts without the app\'s DeletesAccounts', function (): void {
    $this->app->offsetUnset(DeletesAccounts::class);

    expect(fn () => app(EnsureDeletesAccountsIsBound::class)())
        ->toThrow(LogicException::class, 'The [default] authentication context deletes accounts, so the app must bind ['.DeletesAccounts::class.'].');
});

it('boots without the binding when no context deletes accounts', function (): void {
    $this->app->offsetUnset(DeletesAccounts::class);
    config(['authentication.contexts.default.features.account_deletion' => false]);

    expect(fn () => app(EnsureDeletesAccountsIsBound::class)())->not->toThrow(LogicException::class);
});
