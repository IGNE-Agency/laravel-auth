<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\Member;
use Igne\Auth\Tests\Fixtures\Patient;
use Igne\Auth\Tests\Support\WithPatientContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(WithPatientContext::class);

/**
 * Create a member and a patient with the same identifier.
 *
 * @return array{Member, Patient}
 */
function memberAndPatientWithTheSameId(bool $withTwoFactor = false): array
{
    $id = (string) Str::uuid();
    $memberFactory = Member::factory();
    $patientFactory = Patient::factory();

    if ($withTwoFactor) {
        $memberFactory = $memberFactory->withTwoFactorAuthentication();
        $patientFactory = $patientFactory->withTwoFactorAuthentication();
    }

    return [$memberFactory->create(['id' => $id]), $patientFactory->create(['id' => $id])];
}

it('logs a patient in on the patient context only', function (): void {
    [$member, $patient] = memberAndPatientWithTheSameId();

    $this->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->assertOk();
    $this->postJson('/api/auth/login', ['email' => $patient->email, 'password' => 'password'])->assertUnprocessable();
});

it('accepts a patient\'s access token on the patient context only, despite a member with the same id', function (): void {
    [$member, $patient] = memberAndPatientWithTheSameId();
    $token = $this->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->json('token');
    $this->forgetAuthenticatedUsers();

    $this->withToken((string) $token)->getJson('/api/patient/user')->assertOk()->assertJsonPath('email', $patient->email);
    $this->forgetAuthenticatedUsers();
    $this->withToken((string) $token)->getJson('/api/user')->assertUnauthorized();
});

it('keeps a patient\'s cookie session off the member guard, despite a member with the same id', function (): void {
    [$member, $patient] = memberAndPatientWithTheSameId();

    $this->fromSpa()->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->assertOk();
    $this->forgetAuthenticatedUsers();

    $this->fromSpa()->getJson('/api/patient/user')->assertOk()->assertJsonPath('email', $patient->email);
    $this->forgetAuthenticatedUsers();
    $this->fromSpa()->getJson('/api/user')->assertUnauthorized();
});

it('rejects a pending challenge of another context, so it never logs in a member with the patient\'s id', function (): void {
    [$member, $patient] = memberAndPatientWithTheSameId(withTwoFactor: true);
    $challenge = $this->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])
        ->assertOk()
        ->assertJson(['two_factor' => true])
        ->json('challenge');
    $this->forgetAuthenticatedUsers();
    $secret = (string) Fortify::currentEncrypter()->decrypt((string) $member->two_factor_secret);

    $response = $this->withHeader('X-Auth-Challenge', (string) $challenge)
        ->postJson('/api/auth/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)]);

    $response->assertUnprocessable()->assertJsonMissingPath('token');
    expect($member->tokens()->count())->toBe(0);
});

it('lets the patient pass the challenge on the patient context', function (): void {
    [, $patient] = memberAndPatientWithTheSameId(withTwoFactor: true);
    $challenge = $this->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->json('challenge');
    $this->forgetAuthenticatedUsers();
    $secret = (string) Fortify::currentEncrypter()->decrypt((string) $patient->two_factor_secret);

    $this->withHeader('X-Auth-Challenge', (string) $challenge)
        ->postJson('/api/patient/auth/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertOk()
        ->assertJsonStructure(['token']);
    expect($patient->tokens()->count())->toBe(1);
});

it('creates the package\'s morph columns for the configured key type', function (): void {
    expect(Schema::getColumnType('trusted_devices', 'authenticatable_id'))->toBe('varchar')
        ->and(Schema::getColumnType('audit_logs', 'subject_id'))->toBe('varchar');
});

it('checks the current password of a patient on the patient context\'s API guard', function (): void {
    [$member, $patient] = memberAndPatientWithTheSameId();
    $token = $this->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->json('token');
    $this->forgetAuthenticatedUsers();

    $this->withToken((string) $token)->putJson('/api/patient/user/password', [
        'current_password' => 'password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertOk();

    expect(Hash::check('new-password-123', $patient->fresh()->password))->toBeTrue();
});

it('puts the app\'s own routes in the patient context, so they accept its session and identity confirmation', function (): void {
    Route::authenticationContext('patient')->middleware(['api', 'auth:patient-api', 'authentication.confirmed'])->group(function (): void {
        Route::post('/api/patient-payouts', fn (): string => 'paid');
    });
    Route::middleware(['api', 'auth:patient-api', 'authentication.confirmed'])->authenticationContext('patient')->delete('/api/patient-records', fn (): string => 'deleted');
    [$member, $patient] = memberAndPatientWithTheSameId();

    $this->fromSpa()->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->assertOk();

    $this->fromSpa()->postJson('/api/patient-payouts')->assertOk()->assertSee('paid');
    $this->fromSpa()->deleteJson('/api/patient-records')->assertOk()->assertSee('deleted');
});

it('keeps the app\'s own routes in the default context without the route macro', function (): void {
    Route::middleware(['api', 'auth:patient-api'])->get('/api/patient-overview', fn (): string => 'overview');
    [$member, $patient] = memberAndPatientWithTheSameId();

    $this->fromSpa()->postJson('/api/patient/auth/login', ['email' => $patient->email, 'password' => 'password'])->assertOk();

    $this->fromSpa()->getJson('/api/patient-overview')->assertUnauthorized();
});
