<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Listeners;

use Igne\Auth\Sessions\ActiveSessions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Laravel\Fortify\Events\PasswordUpdatedViaController;

/**
 * Ends the user's other web sessions and access tokens after they changed
 * their password, so nobody stays logged in with the old one. The session or
 * token the change was made with stays.
 */
final class RevokeOtherSessionsAfterPasswordUpdate
{
    public function __construct(
        private readonly ActiveSessions $activeSessions,
        private readonly Request $request,
    ) {}

    public function handle(PasswordUpdatedViaController $event): void
    {
        if (! $event->user instanceof Authenticatable) {
            return;
        }

        $this->activeSessions->revokeOthers($this->request, $event->user, 'password_updated');
    }
}
