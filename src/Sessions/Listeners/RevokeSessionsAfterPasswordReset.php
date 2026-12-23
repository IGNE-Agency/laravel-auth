<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Listeners;

use Igne\Auth\Sessions\ActiveSessions;
use Igne\Auth\TwoFactor\DeviceTrust;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\DatabaseManager;

/**
 * Logs a user out everywhere after a password reset, in one transaction: a
 * reset is what a user does when someone else may know their password. It
 * ends every web session, access token and trusted device, and cycles the
 * remember token.
 */
final class RevokeSessionsAfterPasswordReset
{
    public function __construct(
        private readonly ActiveSessions $activeSessions,
        private readonly DeviceTrust $deviceTrust,
        private readonly DatabaseManager $database,
    ) {}

    public function handle(PasswordReset $event): void
    {
        $this->database->connection()->transaction(function () use ($event): void {
            $this->activeSessions->revokeAll($event->user, 'password_reset');
            $this->deviceTrust->revokeAll($event->user, 'password_reset');
        });
    }
}
