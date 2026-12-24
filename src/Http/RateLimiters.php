<?php

declare(strict_types=1);

namespace Igne\Auth\Http;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailVerification\Http\Responses\EmailVerificationSentResponse;
use Igne\Auth\KnownDevices\KnownDevices;
use Igne\Auth\MagicLinks\Http\Responses\MagicLinkRequestedResponse;
use Igne\Auth\Registration\Http\Responses\RegistrationRequestedResponse;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * The rate limiters of the package routes, with their limits from
 * "authentication.rate_limiting.{feature}.{dimension}". Every key starts with
 * the current context, so the contexts count apart, and keys by email
 * address hash it, so they never hold personal data.
 *
 * The limiters resolve what they need on every request instead of holding
 * on to it, because the limiter callbacks live as long as the app.
 */
final class RateLimiters
{
    public static function register(): void
    {
        RateLimiter::for('authentication.login', self::login(...));
        RateLimiter::for('authentication.password-confirmation', static fn (Request $request): Limit => self::perUser($request, 'password_confirmation.per_user'));
        RateLimiter::for('authentication.password-update', static fn (Request $request): Limit => self::perUser($request, 'password_update.per_user'));
        RateLimiter::for('authentication.password-reset', static fn (Request $request): array => self::perIpAndEmail($request, Fortify::email(), 'password_reset.per_ip', 'password_reset.per_email'));
        RateLimiter::for('authentication.magic-link', static fn (Request $request): array => self::perIpAndEmail($request, Fortify::username(), 'magic_link.requests_per_ip', 'magic_link.requests_per_email', new MagicLinkRequestedResponse));
        RateLimiter::for('authentication.registration', static fn (Request $request): array => self::perIpAndEmail($request, Fortify::username(), 'registration.per_ip', 'registration.per_email', new RegistrationRequestedResponse));
        RateLimiter::for('authentication.email-verification', static fn (Request $request): array => self::perIpAndEmail($request, Fortify::username(), 'email_verification.resends_per_ip', 'email_verification.resends_per_email', new EmailVerificationSentResponse));
        RateLimiter::for('authentication.email-change', static fn (Request $request): Limit => self::perUser($request, 'email_change.requests_per_user'));
        RateLimiter::for('authentication.email-change-link', static fn (Request $request): Limit => self::perIp($request, 'email_change.links_per_ip'));
        RateLimiter::for('authentication.two-factor', self::twoFactorChallenge(...));
        RateLimiter::for('authentication.confirmation-code', static fn (Request $request): array => [
            self::perIp($request, 'confirmation_code.requests_per_ip'),
            self::perUser($request, 'confirmation_code.requests_per_user'),
        ]);
    }

    /**
     * Limit the guesses per email address and IP address, and per email
     * address from any IP address. A device the account logged in on before
     * skips the second limit, so it can't lock the owner out.
     *
     * Fortify leaves the login throttle to a route middleware when its config
     * is published, so these limits apply whatever "fortify.limiters.login"
     * says.
     *
     * @return list<Limit>
     */
    private static function login(Request $request): array
    {
        $username = $request->input(Fortify::username());
        $emailKey = self::emailKey($username);
        $lockoutResponse = static function (Request $request, array $headers): never {
            event(new Lockout($request));

            throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
        };

        $limits = [self::limit('login.per_email_and_ip')->by(self::contextKey().$emailKey.'|'.$request->ip())->response($lockoutResponse)];

        if (! self::comesFromKnownDevice($request, $username)) {
            $limits[] = self::limit('login.per_email')->by(self::contextKey().'email:'.$emailKey)->response($lockoutResponse);
        }

        return $limits;
    }

    /**
     * Limit per pending challenge (the challenged user), or per IP address
     * without one.
     */
    private static function twoFactorChallenge(Request $request): Limit
    {
        $challengedUserId = $request->hasSession() ? $request->session()->get('login.id') : null;

        if (! is_scalar($challengedUserId)) {
            return self::perIp($request, 'two_factor.per_challenge');
        }

        return self::limit('two_factor.per_challenge')->by(self::contextKey().'user:'.$challengedUserId);
    }

    /**
     * Limit per IP address and per submitted email address. With a concealed
     * response, a throttled request gets the answer any other request gets,
     * so the limit doesn't reveal whether the address was used before.
     *
     * @return list<Limit>
     */
    private static function perIpAndEmail(Request $request, string $emailField, string $ipKey, string $emailKey, ?Responsable $concealedResponse = null): array
    {
        $limits = [
            self::perIp($request, $ipKey),
            self::limit($emailKey)->by(self::contextKey().'email:'.self::emailKey($request->input($emailField))),
        ];

        if ($concealedResponse === null) {
            return $limits;
        }

        return array_map(
            static fn (Limit $limit): Limit => $limit->response(static fn (Request $request): Response => $concealedResponse->toResponse($request)),
            $limits,
        );
    }

    private static function perIp(Request $request, string $key): Limit
    {
        return self::limit($key)->by(self::contextKey().'ip:'.$request->ip());
    }

    /**
     * Limit per authenticated user (their model and identifier), or per IP
     * address without one.
     */
    private static function perUser(Request $request, string $key): Limit
    {
        $user = $request->user();
        $userId = $user?->getAuthIdentifier();

        if ($user === null || ! is_scalar($userId)) {
            return self::perIp($request, $key);
        }

        return self::limit($key)->by(self::contextKey().'user:'.self::typeOf($user).':'.$userId);
    }

    private static function typeOf(object $user): string
    {
        return $user instanceof Model ? $user->getMorphClass() : $user::class;
    }

    /**
     * Determine whether a login comes from a device the account logged in on
     * with its password before. The user is only looked up when the request
     * carries a device token.
     */
    private static function comesFromKnownDevice(Request $request, mixed $username): bool
    {
        $container = Container::getInstance();
        $knownDevices = $container->make(KnownDevices::class);

        if (! is_string($username) || ! $knownDevices->hasDeviceToken($request)) {
            return false;
        }

        $user = $container->make(UserProviderResolver::class)->findByUsername($username);

        return $user !== null && $knownDevices->isKnown($request, $user);
    }

    private static function emailKey(mixed $email): string
    {
        return hash('sha256', is_string($email) ? Str::lower(trim($email)) : '');
    }

    private static function contextKey(): string
    {
        return Container::getInstance()->make(Contexts::class)->current()->name.'|';
    }

    private static function limit(string $key): Limit
    {
        return Limit::perSecond(
            config()->integer("authentication.rate_limiting.{$key}.max"),
            config()->integer("authentication.rate_limiting.{$key}.per_seconds"),
        );
    }
}
