<?php

declare(strict_types=1);

namespace Igne\Auth\Tokens;

use Igne\Auth\Tokens\Contracts\IssuesAccessTokens;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use LogicException;

/**
 * The access tokens of token clients, and their idle timeout.
 */
final class TokensServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(IssuesAccessTokens::class, static function (Application $app): IssuesAccessTokens {
            $issuer = $app->make(Repository::class)->string('authentication.tokens.issuer');
            $tokenIssuer = $app->make($issuer);

            if (! $tokenIssuer instanceof IssuesAccessTokens) {
                throw new LogicException("The access token issuer [{$issuer}] must implement [".IssuesAccessTokens::class.'].');
            }

            return $tokenIssuer;
        });
    }

    public function boot(): void
    {
        Sanctum::authenticateAccessTokensUsing(static fn (PersonalAccessToken $token, bool $isValid): bool => $isValid && ! AccessTokenIdleTimeout::isIdle($token->last_used_at, $token->created_at));
    }
}
