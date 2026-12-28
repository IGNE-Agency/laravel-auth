<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Arr;

/**
 * Builds the session of a token-mode request, whose ID comes from a header
 * instead of a cookie. After login the ID is an HMAC of the bearer token,
 * never the token itself.
 */
final class HeaderSessionFactory
{
    /**
     * Tells a header session apart from a cookie session.
     */
    public const string SESSION_NAME = 'authentication_header_session';

    public function __construct(
        private readonly CacheFactory $cache,
        private readonly Repository $config,
    ) {}

    /**
     * The session is not started.
     */
    public function forRequest(Request $request): Store
    {
        $bearerToken = $request->bearerToken();

        if (\is_string($bearerToken) && $bearerToken !== '') {
            return $this->forToken($bearerToken);
        }

        $challengeId = $request->header($this->challengeHeader());

        return $this->make(
            \is_string($challengeId) ? $challengeId : null,
            $this->minutes('challenge_minutes'),
        );
    }

    /**
     * For the login that issued the token, which doesn't send it yet. The
     * session is not started.
     */
    public function forToken(string $bearerToken): Store
    {
        return $this->make($this->idForToken($bearerToken), $this->minutes('minutes'));
    }

    public static function isHeaderSession(Session $session): bool
    {
        return $session->getName() === self::SESSION_NAME;
    }

    public function idForToken(string $bearerToken): string
    {
        return substr(hash_hmac('sha256', $bearerToken, $this->config->string('app.key')), 0, 40);
    }

    public function challengeHeader(): string
    {
        return $this->config->string('authentication.header_sessions.challenge_header', 'X-Auth-Challenge');
    }

    /**
     * An ID the request moved away from is destroyed, so an incoming
     * challenge ID can't be used twice.
     */
    public function persist(Store $session, string $incomingId): void
    {
        if (Arr::except($session->all(), ['_token', '_flash', '_previous']) === []) {
            $session->getHandler()->destroy($session->getId());
        } else {
            $session->save();
        }

        if ($incomingId !== $session->getId()) {
            $session->getHandler()->destroy($incomingId);
        }
    }

    /**
     * An invalid or missing ID gets a fresh random one.
     */
    private function make(?string $id, int $minutes): Store
    {
        $store = $this->config->get('authentication.header_sessions.cache_store');

        return new Store(
            self::SESSION_NAME,
            new HeaderSessionHandler($this->cache->store(\is_string($store) ? $store : null), $minutes),
            $id,
        );
    }

    private function minutes(string $key): int
    {
        return $this->config->integer("authentication.expiration.header_session.{$key}");
    }
}
