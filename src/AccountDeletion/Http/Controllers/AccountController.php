<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion\Http\Controllers;

use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Igne\Auth\AccountDeletion\Events\AccountDeleted;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Sessions\Actions\LogOutEverywhere;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;

/**
 * Deletes the authenticated user's own account with the app's
 * DeletesAccounts, after logging them out everywhere: every web session,
 * access token and trusted device, the one the request comes from too.
 */
final class AccountController
{
    public function __construct(
        private readonly LogOutEverywhere $logOutEverywhere,
        private readonly DeletesAccounts $deletesAccounts,
        private readonly DatabaseManager $database,
        private readonly AuthFactory $auth,
        private readonly Contexts $contexts,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @throws LogicException without an authenticated user
     */
    public function destroy(Request $request): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            throw new LogicException('Deleting an account needs an authenticated user.');
        }

        $this->database->connection()->transaction(function () use ($user): void {
            $this->logOutEverywhere->execute($user, 'account_deleted');
            $this->deletesAccounts->delete($user);
        });

        $this->endCurrentSession($request);

        $this->events->dispatch(new AccountDeleted($user));

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * End the cookie session the request comes from, which only the
     * "database" session driver lets LogOutEverywhere reach.
     */
    private function endCurrentSession(Request $request): void
    {
        $guard = $this->auth->guard($this->contexts->current()->sessionGuard);

        if ($guard instanceof StatefulGuard && $guard->check()) {
            $guard->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
