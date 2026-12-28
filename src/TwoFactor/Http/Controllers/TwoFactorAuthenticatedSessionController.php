<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Http\Controllers;

use Igne\Auth\TwoFactor\Http\Controllers\Concerns\LocksTwoFactorChallenge;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController as FortifyTwoFactorAuthenticatedSessionController;

final class TwoFactorAuthenticatedSessionController extends FortifyTwoFactorAuthenticatedSessionController
{
    use LocksTwoFactorChallenge;
}
