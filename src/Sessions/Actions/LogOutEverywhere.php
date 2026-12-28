<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Actions;

use Igne\Auth\Sessions\ActiveSessions;
use Igne\Auth\TwoFactor\DeviceTrust;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\DatabaseManager;

/**
 * Logs a user out everywhere, in one transaction: every web session (with
 * the "database" session driver), access token and trusted device ends, and
 * the remember token cycles.
 */
final class LogOutEverywhere
{
    public function __construct(
        private readonly ActiveSessions $activeSessions,
        private readonly DeviceTrust $deviceTrust,
        private readonly DatabaseManager $database,
    ) {}

    /**
     * @param  string  $reason  the reason on the revoked events, such as "suspended"
     */
    public function execute(Authenticatable $user, string $reason): void
    {
        $this->database->connection()->transaction(function () use ($user, $reason): void {
            $this->activeSessions->revokeAll($user, $reason);
            $this->deviceTrust->revokeAll($user, $reason);
        });
    }
}
