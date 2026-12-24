<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\Http\Channel;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Cookie\QueueingFactory as CookieJar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Binds a magic link to the device that asked for it, so a forwarded mail is
 * of no use to whoever gets it: its link and its code only log in on that
 * device.
 *
 * The answer to every magic link request, also for an unknown address or a
 * throttled request, gives the device a random secret: in session mode as the
 * "magic_link.device_binding.cookie" cookie, in token mode as "device", which
 * the client sends back as the "magic_link.device_binding.header" header when
 * it logs in. The token stores only the secret's HMAC. Turn it off with the
 * context's "magic_link.device_binding.enabled" option.
 */
final class MagicLinkDevice
{
    /**
     * The request attribute that holds the secret given out in this request.
     */
    public const string SECRET_ATTRIBUTE = 'authentication.magic_link_device';

    private const int SECRET_LENGTH = 40;

    public function __construct(
        private readonly Contexts $contexts,
        private readonly Repository $config,
        private readonly CookieJar $cookies,
    ) {}

    /**
     * Determine whether the current context binds magic links to a device.
     */
    public function isEnabled(): bool
    {
        return $this->contexts->current()->booleanOption(Feature::MagicLink, 'device_binding.enabled', true);
    }

    /**
     * Get the secret this request gives the device, the same for every call
     * within the request.
     */
    public function secretFor(Request $request): string
    {
        $secret = $request->attributes->get(self::SECRET_ATTRIBUTE);

        if (! is_string($secret)) {
            $secret = Str::random(self::SECRET_LENGTH);
            $request->attributes->set(self::SECRET_ATTRIBUTE, $secret);
        }

        return $secret;
    }

    /**
     * Get the secret the device sent back, if any.
     */
    public function secretOf(Request $request): ?string
    {
        $secret = $request->cookie($this->cookieName()) ?? $request->header($this->headerName());

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /**
     * Give the device its secret with the answer to a magic link request.
     */
    public function attachTo(Request $request, JsonResponse $response): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $secret = $this->secretFor($request);

        if (Channel::of($request) === Channel::Session) {
            $response->headers->setCookie($this->cookies->make($this->cookieName(), $secret, $this->config->integer('authentication.expiration.magic_link.minutes', 10)));

            return;
        }

        $body = $response->getData(true);
        $response->setData([...(is_array($body) ? $body : []), 'device' => $secret]);
    }

    public function cookieName(): string
    {
        return $this->contexts->current()->stringOption(Feature::MagicLink, 'device_binding.cookie', 'magic_link_device');
    }

    public function headerName(): string
    {
        return $this->contexts->current()->stringOption(Feature::MagicLink, 'device_binding.header', 'X-Magic-Link-Device');
    }
}
