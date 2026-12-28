<?php

declare(strict_types=1);

namespace Igne\Auth\Login\Http\Responses\Concerns;

use Igne\Auth\Http\DeviceName;
use Igne\Auth\IdentityConfirmation\IdentityConfirmation;
use Igne\Auth\Sessions\HeaderSessionFactory;
use Igne\Auth\Tokens\Contracts\IssuesAccessTokens;
use Igne\Auth\Tokens\NewAccessToken;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;

/**
 * Turns a login Fortify completed on the session guard into an access token
 * for a token-mode client.
 *
 * @property-read IssuesAccessTokens $tokens
 * @property-read StatefulGuard $guard
 * @property-read HeaderSessionFactory $headerSessions
 * @property-read IdentityConfirmation $identityConfirmation
 */
trait IssuesAccessTokenAfterLogin
{
    /**
     * The login confirmed the user's identity, so the token's own header
     * session starts confirmed.
     */
    protected function issueAccessToken(Request $request, Authenticatable $user): NewAccessToken
    {
        $token = $this->tokens->issue($user, DeviceName::of($request));

        $request->session()->invalidate();
        $this->forgetSessionLogin();

        $tokenSession = $this->headerSessions->forToken($token->plainTextToken);
        $tokenSession->start();
        $this->identityConfirmation->record($tokenSession);
        $tokenSession->save();

        return $token;
    }

    /**
     * Fortify logged the user into the session guard to get here, but a token
     * client never gets that session.
     */
    protected function forgetSessionLogin(): void
    {
        if ($this->guard instanceof SessionGuard) {
            $this->guard->getSession()->forget($this->guard->getName());
            $this->guard->forgetUser();
        }
    }
}
