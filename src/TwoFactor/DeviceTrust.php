<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\Http\DeviceName;
use Igne\Auth\Tokens\AccessToken;
use Igne\Auth\Tokens\Contracts\IssuesAccessTokens;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Igne\Auth\TwoFactor\Events\DeviceTrusted;
use Igne\Auth\TwoFactor\Events\DeviceTrustRevoked;
use Igne\Auth\TwoFactor\Models\TrustedDevice;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cookie\QueueingFactory as CookieJar;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use LogicException;

/**
 * Decides which devices skip the two-factor challenge, and trusts a device
 * once the user verified two-factor authentication on it.
 *
 * @api
 */
final class DeviceTrust
{
    public const string SESSION_KEY = 'authentication.two_factor_trust';

    /**
     * Trust from a recovery code is never remembered.
     */
    public const string RECOVERY_CODE_ATTRIBUTE = 'authentication.two_factor.recovery_code_used';

    /**
     * Throttles the write that records a device's use on every trusted request.
     */
    private const int USE_RECORDING_INTERVAL_SECONDS = 60;

    public function __construct(
        private readonly Repository $config,
        private readonly CookieJar $cookies,
        private readonly IssuesAccessTokens $tokens,
        private readonly Dispatcher $events,
        private readonly Contexts $contexts,
    ) {}

    public function isTrusted(Request $request, TwoFactorAuthenticatable $user): bool
    {
        if ($this->sessionIsTrusted($request, $user)) {
            return true;
        }

        $device = $this->rememberedDevice($request, $user) ?? $this->deviceOfCurrentAccessToken($user);

        if ($device === null) {
            return false;
        }

        $this->recordUse($device);

        return true;
    }

    /**
     * At login there is no trusted session or access token yet, so only a
     * remembered device counts.
     */
    public function isTrustedForLogin(Request $request, TwoFactorAuthenticatable $user): bool
    {
        $device = $this->rememberedDevice($request, $user);

        if ($device === null) {
            return false;
        }

        $this->recordUse($device);

        return true;
    }

    public function trustSession(Request $request, Authenticatable $user, bool $remember = false, bool $recoveryCodeUsed = false): void
    {
        if (! $user instanceof TwoFactorAuthenticatable) {
            return;
        }

        $days = $recoveryCodeUsed ? null : $this->lifetime()->daysFor($remember);

        if ($days === null) {
            $request->session()->put($this->sessionKey(), (new SessionTrust(
                self::userType($user),
                self::userId($user),
                $this->enrollmentOf($user),
                Date::now()->getTimestamp(),
            ))->toSession());

            $this->events->dispatch(new DeviceTrusted($user, null, false, null));

            return;
        }

        $deviceToken = $this->createDevice($request, $user, $remember, $days);

        $this->cookies->queue($this->cookies->make($this->cookieName(), $deviceToken, $days * 24 * 60));
    }

    /**
     * @return string|null the device token, when trust outlasts the access token
     */
    public function trustAccessToken(
        Request $request,
        Authenticatable $user,
        string $accessTokenId,
        bool $remember = false,
        bool $recoveryCodeUsed = false,
    ): ?string {
        if (! $user instanceof TwoFactorAuthenticatable) {
            return null;
        }

        $days = $recoveryCodeUsed ? null : $this->lifetime()->daysFor($remember);

        $user->trustedDevices()->where('access_token_id', $accessTokenId)->whereNull('token_hash')->delete();

        if ($days !== null) {
            return $this->createDevice($request, $user, $remember, $days, $accessTokenId);
        }

        $device = $this->newDevice($request, $user, false, $this->accessTokenExpiry($user, $accessTokenId));
        $device->access_token_id = $accessTokenId;
        $device->save();

        $this->events->dispatch(new DeviceTrusted($user, $device->id, false, $device->expires_at));

        return null;
    }

    /**
     * So the new access token's requests are trusted without sending the
     * device token.
     */
    public function bindRememberedDevice(Request $request, Authenticatable $user, string $accessTokenId): void
    {
        if (! $user instanceof TwoFactorAuthenticatable) {
            return;
        }

        $this->rememberedDevice($request, $user)?->forceFill(['access_token_id' => $accessTokenId])->save();
    }

    /**
     * With a request, the trust that request comes from is kept.
     */
    public function revokeAll(Authenticatable $user, string $reason, ?Request $keepCurrentOf = null): void
    {
        if (! $user instanceof TwoFactorAuthenticatable) {
            return;
        }

        $currentDeviceIds = $keepCurrentOf === null ? [] : $this->currentDeviceIds($keepCurrentOf, $user);

        $user->trustedDevices()->whereKeyNot($currentDeviceIds)->get()->each(
            fn (TrustedDevice $device) => $this->revoke($user, $device, $reason),
        );
    }

    public function revoke(TwoFactorAuthenticatable $user, TrustedDevice $device, string $reason): void
    {
        $device->delete();

        $this->events->dispatch(new DeviceTrustRevoked($user, $device->id, $reason));
    }

    /**
     * @return list<string>
     */
    public function currentDeviceIds(Request $request, TwoFactorAuthenticatable $user): array
    {
        return array_values(array_unique(array_filter([
            $this->rememberedDevice($request, $user)?->id,
            $this->deviceOfCurrentAccessToken($user)?->id,
        ])));
    }

    public function forgetAccessToken(string $accessTokenId): void
    {
        $model = $this->model();

        $model::query()->where('access_token_id', $accessTokenId)->whereNull('token_hash')->delete();
        $model::query()->where('access_token_id', $accessTokenId)->update(['access_token_id' => null]);
    }

    public function lifetime(): DeviceTrustLifetime
    {
        return DeviceTrustLifetime::fromConfig(
            $this->config,
            $this->contexts->current()->booleanOption(Feature::TwoFactor, 'device_trust.extend_on_use', false),
        );
    }

    private function sessionIsTrusted(Request $request, TwoFactorAuthenticatable $user): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $trust = SessionTrust::fromSession($request->session()->get($this->sessionKey()));

        return $trust !== null
            && $trust->userType === self::userType($user)
            && $trust->userId === self::userId($user)
            && hash_equals($trust->enrollment, $this->enrollmentOf($user))
            && $trust->verifiedAt > Date::now()->subDays($this->lifetime()->maxDays)->getTimestamp();
    }

    private function rememberedDevice(Request $request, TwoFactorAuthenticatable $user): ?TrustedDevice
    {
        foreach ([$request->cookie($this->cookieName()), $request->header($this->headerName())] as $deviceToken) {
            if (! \is_string($deviceToken) || ! str_contains($deviceToken, '|')) {
                continue;
            }

            [$id, $secret] = explode('|', $deviceToken, 2);

            if (! Str::isUlid($id)) {
                continue;
            }

            $device = $user->trustedDevices()->whereKey($id)->first();

            if ($device instanceof TrustedDevice && $device->matchesSecret($secret) && $device->isActive()) {
                return $device;
            }
        }

        return null;
    }

    private function deviceOfCurrentAccessToken(TwoFactorAuthenticatable $user): ?TrustedDevice
    {
        $accessTokenId = $this->tokens->currentTokenId($user);

        if ($accessTokenId === null) {
            return null;
        }

        return $user->trustedDevices()
            ->where('access_token_id', $accessTokenId)
            ->get()
            ->first(static fn (TrustedDevice $device): bool => $device->isActive());
    }

    /**
     * Trust that lasts as long as the access token ends with it, also when the
     * token is pruned without an event.
     */
    private function accessTokenExpiry(Authenticatable $user, string $accessTokenId): ?CarbonInterface
    {
        return $this->tokens->list($user)
            ->first(static fn (AccessToken $token): bool => $token->id === $accessTokenId)
            ?->expiresAt;
    }

    private function recordUse(TrustedDevice $device): void
    {
        if ($device->last_used_at !== null && $device->last_used_at->greaterThan(Date::now()->subSeconds(self::USE_RECORDING_INTERVAL_SECONDS))) {
            return;
        }

        $device->last_used_at = Date::now();

        $lifetime = $this->lifetime();
        $days = $device->token_hash === null ? null : $lifetime->daysFor($device->remembered);

        if ($lifetime->extendOnUse && $days !== null) {
            $extendedExpiry = Date::now()->addDays($days);
            $latestExpiry = $device->verified_at->copy()->addDays($lifetime->maxDays);

            $device->expires_at = $extendedExpiry->lessThan($latestExpiry) ? $extendedExpiry : $latestExpiry;
        }

        $device->save();
    }

    /**
     * @return string the device token
     */
    private function createDevice(Request $request, TwoFactorAuthenticatable $user, bool $remember, int $days, ?string $accessTokenId = null): string
    {
        $secret = Str::random(40);

        $device = $this->newDevice($request, $user, $remember, Date::now()->addDays($days));
        $device->token_hash = TrustedDevice::hashSecret($secret);
        $device->access_token_id = $accessTokenId;
        $device->save();

        $this->events->dispatch(new DeviceTrusted($user, $device->id, $remember, $device->expires_at));

        return $device->id.'|'.$secret;
    }

    private function newDevice(Request $request, TwoFactorAuthenticatable $user, bool $remembered, ?CarbonInterface $expiresAt): TrustedDevice
    {
        return $user->trustedDevices()->make([
            'name' => DeviceName::of($request),
            'ip_address' => $request->ip(),
            'remembered' => $remembered,
            'verified_at' => Date::now(),
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * A session flag stops counting once two-factor authentication is reset
     * and set up again.
     */
    private function enrollmentOf(TwoFactorAuthenticatable $user): string
    {
        $confirmedAt = data_get($user, 'two_factor_confirmed_at');
        $secret = data_get($user, 'two_factor_secret');

        $marker = match (true) {
            $confirmedAt instanceof DateTimeInterface => 'confirmed:'.$confirmedAt->format('Y-m-d H:i:s'),
            \is_string($confirmedAt) => 'confirmed:'.$confirmedAt,
            default => 'secret:'.(\is_string($secret) ? $secret : ''),
        };

        return hash('sha256', $marker);
    }

    private function sessionKey(): string
    {
        return self::SESSION_KEY.'.'.$this->contexts->current()->name;
    }

    /**
     * So a flag never trusts a user of another model with the same identifier.
     */
    private static function userType(TwoFactorAuthenticatable $user): string
    {
        return $user instanceof Model ? $user->getMorphClass() : $user::class;
    }

    private static function userId(TwoFactorAuthenticatable $user): string
    {
        $userId = $user->getAuthIdentifier();

        if (! \is_int($userId) && ! \is_string($userId)) {
            throw new LogicException(\sprintf('The user model [%s] needs an integer or string identifier.', $user::class));
        }

        return (string) $userId;
    }

    /**
     * @return class-string<TrustedDevice>
     */
    private function model(): string
    {
        $model = $this->contexts->current()->stringOption(Feature::TwoFactor, 'model', TrustedDevice::class);

        if (! is_a($model, TrustedDevice::class, true)) {
            throw new LogicException("The trusted device model [{$model}] must extend [".TrustedDevice::class.'].');
        }

        return $model;
    }

    private function cookieName(): string
    {
        return $this->contexts->current()->stringOption(Feature::TwoFactor, 'device_trust.cookie', 'two_factor_device');
    }

    private function headerName(): string
    {
        return $this->contexts->current()->stringOption(Feature::TwoFactor, 'device_trust.header', 'X-Two-Factor-Device');
    }
}
