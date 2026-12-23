<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout;

use Igne\Auth\Http\Channel;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cookie\QueueingFactory as CookieJar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use LogicException;
use SensitiveParameter;

/**
 * Recognizes the devices an account logged in on with its password, so the
 * password lockout only stops new devices: someone who guesses at an account
 * can't lock its owner out of the devices they already use.
 *
 * A device gets a device token after a password login: in session mode as the
 * "lockout.known_device.cookie" cookie, in token mode as "known_device" in
 * the login answer, which the client sends back in the
 * "lockout.known_device.header" header. The token is
 * "{expires}.{signature}", signed with the app key over the user and their
 * current password hash. Changing the password makes every token of the
 * account unknown, and the token itself holds nothing about the user.
 */
final class KnownDevices
{
    /**
     * The request attribute that holds the device token issued to a token
     * client during this request.
     */
    public const string TOKEN_ATTRIBUTE = 'authentication.known_device';

    public function __construct(
        private readonly Repository $config,
        private readonly CookieJar $cookies,
    ) {}

    /**
     * Determine whether the request comes from a device the user logged in on
     * with their current password.
     */
    public function isKnown(Request $request, Authenticatable $user): bool
    {
        $deviceToken = $this->deviceTokenOf($request);

        if ($deviceToken === null || ! str_contains($deviceToken, '.')) {
            return false;
        }

        [$expiresAt, $signature] = explode('.', $deviceToken, 2);

        if (! ctype_digit($expiresAt) || (int) $expiresAt <= Date::now()->getTimestamp()) {
            return false;
        }

        foreach ($this->keys() as $key) {
            if (hash_equals($this->sign($user, (int) $expiresAt, $key), $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether the request carries a device token at all, before
     * anything looks the user up.
     */
    public function hasDeviceToken(Request $request): bool
    {
        return $this->deviceTokenOf($request) !== null;
    }

    /**
     * Give the device a token after the user logged in on it with their
     * password: a cookie in session mode, otherwise the TOKEN_ATTRIBUTE
     * request attribute that the login answer passes on.
     *
     * @return string|null the device token for a token client, or null when it went into a cookie
     */
    public function remember(Request $request, Authenticatable $user): ?string
    {
        $days = $this->config->integer('authentication.expiration.known_device.days', 180);
        $expiresAt = Date::now()->addDays($days)->getTimestamp();
        $deviceToken = $expiresAt.'.'.$this->sign($user, $expiresAt, $this->keys()[0]);

        if (Channel::of($request) === Channel::Session) {
            $this->cookies->queue($this->cookies->make($this->cookieName(), $deviceToken, $days * 24 * 60));

            return null;
        }

        return $deviceToken;
    }

    /**
     * Get the device token issued to a token client during the request.
     */
    public static function issuedDuring(Request $request): ?string
    {
        $deviceToken = $request->attributes->get(self::TOKEN_ATTRIBUTE);

        return is_string($deviceToken) ? $deviceToken : null;
    }

    private function deviceTokenOf(Request $request): ?string
    {
        $deviceToken = $request->cookie($this->cookieName()) ?? $request->header($this->headerName());

        return is_string($deviceToken) && $deviceToken !== '' ? $deviceToken : null;
    }

    private function headerName(): string
    {
        return $this->config->string('authentication.lockout.known_device.header', 'X-Known-Device');
    }

    private function cookieName(): string
    {
        return $this->config->string('authentication.lockout.known_device.cookie', 'known_device');
    }

    /**
     * @throws LogicException
     */
    private function sign(Authenticatable $user, int $expiresAt, #[SensitiveParameter] string $key): string
    {
        $userId = $user->getAuthIdentifier();

        if (! is_int($userId) && ! is_string($userId)) {
            throw new LogicException(sprintf('The user model [%s] needs an integer or string identifier.', $user::class));
        }

        $type = $user instanceof Model ? $user->getMorphClass() : $user::class;

        return hash_hmac('sha256', implode('|', [$type, $userId, $expiresAt, $user->getAuthPassword()]), $key);
    }

    /**
     * Get the current app key first, then the previous ones, so rotating the
     * key keeps devices known.
     *
     * @return non-empty-list<string>
     *
     * @throws MissingAppKeyException
     */
    private function keys(): array
    {
        $currentKey = $this->config->get('app.key');

        if (! is_string($currentKey) || $currentKey === '') {
            throw new MissingAppKeyException;
        }

        $previousKeys = $this->config->get('app.previous_keys', []);

        return [
            $currentKey,
            ...array_values(array_filter(is_array($previousKeys) ? $previousKeys : [], static fn (mixed $key): bool => is_string($key) && $key !== '')),
        ];
    }
}
