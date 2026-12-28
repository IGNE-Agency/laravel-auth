<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Listeners;

use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Logs a user out everywhere after a password reset: a reset is what a user
 * does when someone else may know their password.
 */
final class RevokeSessionsAfterPasswordReset
{
    public function __construct(private readonly LogOutEverywhere $logOutEverywhere) {}

    public function handle(PasswordReset $event): void
    {
        $this->logOutEverywhere->execute($event->user, 'password_reset');
    }
}
