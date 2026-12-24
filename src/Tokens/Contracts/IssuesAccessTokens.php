<?php

declare(strict_types=1);

namespace Igne\Auth\Tokens\Contracts;

use Igne\Auth\Tokens\AccessToken;
use Igne\Auth\Tokens\NewAccessToken;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;

/**
 * Issues and revokes the access tokens of bearer-token clients.
 */
interface IssuesAccessTokens
{
    public function issue(Authenticatable $user, string $name): NewAccessToken;

    /**
     * Does nothing when the request was not authenticated with a token.
     */
    public function revokeCurrent(Authenticatable $user, string $reason = 'logout'): void;

    /**
     * @return bool whether the user had the token
     */
    public function revoke(Authenticatable $user, string $tokenId, string $reason = 'revoked'): bool;

    public function revokeAll(Authenticatable $user, string $reason = 'revoked'): void;

    public function currentTokenId(Authenticatable $user): ?string;

    /**
     * Newest first.
     *
     * @return Collection<int, AccessToken>
     */
    public function list(Authenticatable $user): Collection;
}
