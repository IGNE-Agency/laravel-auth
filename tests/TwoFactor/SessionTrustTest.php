<?php

declare(strict_types=1);

use Igne\Auth\TwoFactor\SessionTrust;

it('reads back the trust it stored in the session', function (): void {
    $trust = new SessionTrust('user', '1', 'enrollment', 1_700_000_000);

    expect(SessionTrust::fromSession($trust->toSession()))->toEqual($trust);
});

it('reads nothing but a stored trust', function (mixed $stored): void {
    expect(SessionTrust::fromSession($stored))->toBeNull();
})->with([
    'nothing' => [null],
    'a string' => ['trusted'],
    'a missing key' => [['type' => 'user', 'user' => '1', 'enrollment' => 'enrollment']],
    'a wrong type' => [['type' => 'user', 'user' => 1, 'enrollment' => 'enrollment', 'verified_at' => 1_700_000_000]],
]);
