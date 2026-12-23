<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\User;
use Igne\Auth\TwoFactor\Generators\ReadableRecoveryCodeGenerator;
use Igne\Auth\TwoFactor\Generators\RecoveryCodeGenerator;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

final class FixedRecoveryCodeGenerator implements RecoveryCodeGenerator
{
    public function generate(int $length): string
    {
        return str_repeat('7', $length);
    }
}

/**
 * Log in through the challenge, replace the user's recovery codes and get
 * the new ones.
 *
 * @return list<string>
 */
function regenerateRecoveryCodes(User $user): array
{
    $token = test()->passChallenge(test()->loginForChallenge($user), ['code' => test()->twoFactorCode($user)])->assertOk()->json('token');
    test()->withToken((string) $token);
    test()->postJson('/api/user/confirm-password', ['password' => 'password'])->assertCreated();
    test()->postJson('/api/user/two-factor-recovery-codes')->assertOk();

    return test()->getJson('/api/user/two-factor-recovery-codes')
        ->assertOk()
        ->assertMatchesOpenApi('authentication.two-factor.recovery-codes')
        ->json();
}

it('makes recovery codes of eight readable characters in two halves', function (): void {
    $recoveryCodes = regenerateRecoveryCodes(User::factory()->withTwoFactorAuthentication()->create());

    expect($recoveryCodes)->toHaveCount(8)
        ->each->toMatch('/^[ABCDEFGHJKMNPQRSTVWXYZ2-9]{4}-[ABCDEFGHJKMNPQRSTVWXYZ2-9]{4}$/');
});

it('takes the length and the generator from the context', function (): void {
    config(['authentication.contexts.default.features.two_factor.recovery_codes.length' => 10]);
    expect(regenerateRecoveryCodes(User::factory()->withTwoFactorAuthentication()->create()))
        ->each->toMatch('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/');

    config(['authentication.contexts.default.features.two_factor.recovery_codes.generator' => FixedRecoveryCodeGenerator::class]);
    expect(RecoveryCode::generate())->toBe('7777777777');
});

it('refuses a length below eight characters', function (): void {
    (new ReadableRecoveryCodeGenerator)->generate(6);
})->throws(LogicException::class, 'Recovery codes need at least 8 characters, not 6.');

it('refuses a generator that is not a recovery code generator', function (): void {
    config(['authentication.contexts.default.features.two_factor.recovery_codes.generator' => stdClass::class]);

    RecoveryCode::generate();
})->throws(LogicException::class);

it('takes a recovery code typed in small letters with spaces around it, once', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $recoveryCode = $user->recoveryCodes()[0];

    $this->passChallenge($this->loginForChallenge($user), ['recovery_code' => ' '.strtolower($recoveryCode).' '])->assertOk();
    $this->passChallenge($this->loginForChallenge($user), ['recovery_code' => $recoveryCode])->assertUnprocessable();

    expect($user->fresh()->recoveryCodes())->toHaveCount(8)->not->toContain($recoveryCode);
});

it('keeps taking recovery codes in the format of before', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $previousFormatCode = 'aB3dE6gH9k-Lm2No5Pq8R';
    $user->forceFill(['two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt((string) json_encode([$previousFormatCode]))])->save();

    $this->passChallenge($this->loginForChallenge($user), ['recovery_code' => $previousFormatCode])->assertOk();
});
