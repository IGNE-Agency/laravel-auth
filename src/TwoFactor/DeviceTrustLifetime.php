<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\TwoFactor\Exceptions\InvalidConfigurationException;
use Illuminate\Config\Repository;

/**
 * How long a device stays trusted after the user verified two-factor
 * authentication on it, from "authentication.expiration.trusted_device" and
 * the context's "two_factor.device_trust.extend_on_use" option.
 *
 * Without "remember_device", trust lasts the session ("session") or a number
 * of days; with it, "remembered_days". No device stays trusted for more than
 * "max_days" after its last verification.
 */
final readonly class DeviceTrustLifetime
{
    /**
     * @param  int|null  $expiresInDays  null when trust lasts the session
     */
    private function __construct(
        public ?int $expiresInDays,
        public int $rememberExpiresInDays,
        public int $maxDays,
        public bool $extendOnUse,
    ) {}

    /**
     * Read and validate the lifetime from the config.
     *
     * @param  bool  $extendOnUse  whether using a remembered device extends its expiry
     *
     * @throws InvalidConfigurationException
     */
    public static function fromConfig(Repository $config, bool $extendOnUse = false): self
    {
        $maxDays = $config->integer('authentication.expiration.trusted_device.max_days', 365);

        if ($maxDays < 1) {
            throw InvalidConfigurationException::invalidDays('max_days', $maxDays, PHP_INT_MAX, allowsSession: false);
        }

        $expiresInDays = $config->get('authentication.expiration.trusted_device.days', 'session');

        return new self(
            $expiresInDays === 'session' ? null : self::days('days', $expiresInDays, $maxDays, allowsSession: true),
            self::days('remembered_days', $config->get('authentication.expiration.trusted_device.remembered_days', 30), $maxDays, allowsSession: false),
            $maxDays,
            $extendOnUse,
        );
    }

    /**
     * Get the days a verification trusts the device for, or null when it
     * trusts the session (or access token) only.
     */
    public function daysFor(bool $remember): ?int
    {
        return $remember ? $this->rememberExpiresInDays : $this->expiresInDays;
    }

    /**
     * @throws InvalidConfigurationException
     */
    private static function days(string $key, mixed $value, int $maxDays, bool $allowsSession): int
    {
        $days = match (true) {
            is_int($value) => $value,
            is_string($value) && ctype_digit($value) => (int) $value,
            default => null,
        };

        if ($days === null || $days < 1 || $days > $maxDays) {
            throw InvalidConfigurationException::invalidDays($key, $value, $maxDays, $allowsSession);
        }

        return $days;
    }
}
