<?php

declare(strict_types=1);

use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\ConsumeEmailTokenResult;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Igne\Auth\Tests\Fixtures\Patient;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function consumeEmailCode(User $user, string $code, EmailTokenPurpose $purpose = EmailTokenPurpose::MagicLink): ConsumeEmailTokenResult
{
    return app(ConsumeEmailToken::class)->consumeCode($user, $purpose, $code);
}

it('consumes a correct code once', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $emailToken = EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();

    $first = consumeEmailCode($user, '123456');
    $second = consumeEmailCode($user, '123456');

    expect($first)->toBe(ConsumeEmailTokenResult::Ok)
        ->and($second)->toBe(ConsumeEmailTokenResult::NotFound)
        ->and($emailToken->fresh()->consumed_at)->not->toBeNull()
        ->and($emailToken->fresh()->attempts)->toBe(1);
});

it('rejects a code after it expires', function (): void {
    $user = User::factory()->withoutPassword()->create();
    EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    $this->travel(10)->minutes();

    expect(consumeEmailCode($user, '123456'))->toBe(ConsumeEmailTokenResult::NotFound);
});

it('kills the code at the fifth wrong attempt', function (): void {
    $user = User::factory()->withoutPassword()->create();
    EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    $wrongAttempts = collect(range(1, 5))->map(fn (): ConsumeEmailTokenResult => consumeEmailCode($user, '000000'));

    $result = consumeEmailCode($user, '123456');

    expect($wrongAttempts->unique()->all())->toBe([ConsumeEmailTokenResult::Incorrect])
        ->and($result)->toBe(ConsumeEmailTokenResult::TooManyAttempts);
});

it('reserves the attempt before it checks the code, so concurrent guesses cannot pass the cap', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $emailToken = EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create(['attempts' => 4]);
    EmailToken::retrieved(function (EmailToken $retrieved): void {
        // Another request reserves the last attempt right after this one read the token.
        DB::table('email_tokens')->where('id', $retrieved->id)->where('attempts', 4)->update(['attempts' => 5]);
    });

    $result = consumeEmailCode($user, '123456');

    expect($result)->toBe(ConsumeEmailTokenResult::TooManyAttempts)
        ->and($emailToken->fresh()->consumed_at)->toBeNull()
        ->and($emailToken->fresh()->attempts)->toBe(5);
});

it('lets only one of two concurrent requests consume a code', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $emailToken = EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    $consumedAt = now()->subMinute()->startOfSecond();
    EmailToken::retrieved(function (EmailToken $retrieved) use ($consumedAt): void {
        // The other request consumes the code right after this one read it.
        DB::table('email_tokens')->where('id', $retrieved->id)->whereNull('consumed_at')->update(['consumed_at' => $consumedAt]);
    });

    $result = consumeEmailCode($user, '123456');

    expect($result)->toBe(ConsumeEmailTokenResult::NotFound)
        ->and($emailToken->fresh()->consumed_at->equalTo($consumedAt))->toBeTrue();
});

it('only consumes a code made for the purpose', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $emailToken = EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();

    $result = consumeEmailCode($user, '123456', EmailTokenPurpose::Confirmation);

    expect($result)->toBe(ConsumeEmailTokenResult::NotFound)
        ->and($emailToken->fresh()->consumed_at)->toBeNull();
});

it('accepts a code made under the previous app key', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $previousKey = config('app.key');
    EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32)), 'app.previous_keys' => [$previousKey]]);

    expect(consumeEmailCode($user, '123456'))->toBe(ConsumeEmailTokenResult::Ok);
});

it('does not accept a code made under a key that is no longer listed', function (): void {
    $user = User::factory()->withoutPassword()->create();
    EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32)), 'app.previous_keys' => []]);

    expect(consumeEmailCode($user, '123456'))->toBe(ConsumeEmailTokenResult::Incorrect);
});

it('keeps counting wrong codes across codes until the method locks', function (): void {
    config(['authentication.lockout.max_failures' => 3]);
    $user = User::factory()->withoutPassword()->create();
    EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    collect(range(1, 2))->each(fn (): ConsumeEmailTokenResult => consumeEmailCode($user, '000000'));
    EmailToken::factory()->for($user, 'authenticatable')->withCode('654321')->create();
    consumeEmailCode($user, '000000');

    $result = consumeEmailCode($user, '654321');

    expect($result)->toBe(ConsumeEmailTokenResult::Locked)
        ->and(app(Lockout::class)->lockedUntil($user, LockoutMethod::EmailCode))->not->toBeNull();
});

it('starts the count over after a correct code', function (): void {
    config(['authentication.lockout.max_failures' => 3]);
    $user = User::factory()->withoutPassword()->create();
    EmailToken::factory()->for($user, 'authenticatable')->withCode('123456')->create();
    collect(range(1, 2))->each(fn (): ConsumeEmailTokenResult => consumeEmailCode($user, '000000'));
    consumeEmailCode($user, '123456');
    EmailToken::factory()->for($user, 'authenticatable')->withCode('654321')->create();
    collect(range(1, 2))->each(fn (): ConsumeEmailTokenResult => consumeEmailCode($user, '000000'));

    expect(consumeEmailCode($user, '654321'))->toBe(ConsumeEmailTokenResult::Ok);
});

it('consumes a link token once, while typed codes are locked', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $token = Str::random(64);
    $emailToken = EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();
    config(['authentication.lockout.max_failures' => 1]);
    consumeEmailCode($user, '000000');
    $consume = app(ConsumeEmailToken::class);

    $first = $consume->consumeToken(EmailTokenPurpose::MagicLink, $token, $user->getMorphClass());
    $second = $consume->consumeToken(EmailTokenPurpose::MagicLink, $token, $user->getMorphClass());

    expect($first?->is($emailToken))->toBeTrue()
        ->and($first->consumed_at)->not->toBeNull()
        ->and($second)->toBeNull()
        ->and($emailToken->fresh()->attempts)->toBe(1);
});

it('does not consume a link token that expired, is for another purpose or belongs to another model', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $token = Str::random(64);
    EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();
    $consume = app(ConsumeEmailToken::class);

    $otherPurpose = $consume->consumeToken(EmailTokenPurpose::EmailVerification, $token, $user->getMorphClass());
    $otherModel = $consume->consumeToken(EmailTokenPurpose::MagicLink, $token, (new Patient)->getMorphClass());
    $this->travel(10)->minutes();
    $expired = $consume->consumeToken(EmailTokenPurpose::MagicLink, $token, $user->getMorphClass());

    expect([$otherPurpose, $otherModel, $expired])->each->toBeNull();
});

it('does not look up a link token of the wrong length', function (): void {
    $user = User::factory()->withoutPassword()->create();
    EmailToken::factory()->for($user, 'authenticatable')->withToken('short')->create();

    expect(app(ConsumeEmailToken::class)->consumeToken(EmailTokenPurpose::MagicLink, 'short', $user->getMorphClass()))->toBeNull();
});

it('lets only one of two concurrent requests consume a link token', function (): void {
    $user = User::factory()->withoutPassword()->create();
    $token = Str::random(64);
    EmailToken::factory()->for($user, 'authenticatable')->withToken($token)->create();
    EmailToken::retrieved(function (EmailToken $retrieved): void {
        DB::table('email_tokens')->where('id', $retrieved->id)->update(['consumed_at' => now()]);
    });

    expect(app(ConsumeEmailToken::class)->consumeToken(EmailTokenPurpose::MagicLink, $token, $user->getMorphClass()))->toBeNull();
});
