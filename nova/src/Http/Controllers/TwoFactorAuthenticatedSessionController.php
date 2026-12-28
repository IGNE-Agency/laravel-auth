<?php

declare(strict_types=1);

namespace Igne\Auth\Nova\Http\Controllers;

use Igne\Auth\TwoFactor\Http\Controllers\Concerns\LocksTwoFactorChallenge;
use Laravel\Nova\Http\Controllers\Fortify\TwoFactorAuthenticatedSessionController as NovaTwoFactorAuthenticatedSessionController;

/**
 * Bound in place of Nova's challenge controller.
 */
final class TwoFactorAuthenticatedSessionController extends NovaTwoFactorAuthenticatedSessionController
{
    use LocksTwoFactorChallenge;
}
