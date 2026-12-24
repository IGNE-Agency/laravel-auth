<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions\Actions;

use Closure;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Sessions\ActiveSessions;
use Igne\Auth\TwoFactor\DeviceTrust;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;

/**
 * Logs a user out everywhere: their web sessions, access tokens and trusted
 * devices end, and their remember token cycles. When the request runs in a
 * session of that same user, that session ends as well, also with a session
 * driver the session list can't reach.
 */
final class LogOutEverywhere
{
    public function __construct(
        private readonly ActiveSessions $activeSessions,
        private readonly DeviceTrust $deviceTrust,
        private readonly DatabaseManager $database,
        private readonly AuthFactory $auth,
        private readonly Contexts $contexts,
        private readonly Request $request,
    ) {}

    /**
     * @template TResult
     *
     * @param  string  $reason  the reason on the revoked events, such as "suspended"
     * @param  (Closure(): TResult)|null  $alongside  a change that must succeed or fail together with the logout, run after it
     * @return ($alongside is null ? null : TResult)
     */
    public function execute(Authenticatable $user, string $reason, ?Closure $alongside = null): mixed
    {
        return $this->database->connection()->transaction(function () use ($user, $reason, $alongside): mixed {
            $this->activeSessions->revokeAll($user, $reason);
            $this->deviceTrust->revokeAll($user, $reason);
            $this->endCurrentSessionOf($user);

            return $alongside === null ? null : $alongside();
        });
    }

    private function endCurrentSessionOf(Authenticatable $user): void
    {
        $guard = $this->auth->guard($this->contexts->current()->sessionGuard);
        $currentUser = $guard->user();

        if (! $guard instanceof StatefulGuard || ! $currentUser instanceof $user || $currentUser->getAuthIdentifier() !== $user->getAuthIdentifier()) {
            return;
        }

        $guard->logout();

        if ($this->request->hasSession()) {
            $this->request->session()->invalidate();
            $this->request->session()->regenerateToken();
        }
    }
}
