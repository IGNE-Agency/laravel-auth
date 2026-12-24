<?php

declare(strict_types=1);

namespace Igne\Auth\Http;

use Igne\Auth\Sessions\HeaderSessionFactory;
use Illuminate\Http\Request;

/**
 * How a client is authenticated: with a session cookie or a bearer token.
 * The middleware stack decides, never a header the client sends.
 */
enum Channel: string
{
    case Session = 'session';
    case Token = 'token';

    public const string ATTRIBUTE = 'authentication.channel';

    /**
     * Also stores the channel on the request.
     */
    public static function of(Request $request): self
    {
        $channel = match (true) {
            $request->attributes->get('sanctum') === true => self::Session,
            $request->hasSession() && ! HeaderSessionFactory::isHeaderSession($request->session()) => self::Session,
            default => self::Token,
        };

        $request->attributes->set(self::ATTRIBUTE, $channel);

        return $channel;
    }
}
