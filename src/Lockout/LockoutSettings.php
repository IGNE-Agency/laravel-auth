<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout;

use Igne\Auth\Lockout\Exceptions\InvalidLockoutConfigurationException;
use Illuminate\Config\Repository;

/**
 * The lockout's limits from "authentication.lockout". Each must be at least
 * 1: a zero would keep no counter, so nothing would ever lock.
 */
final readonly class LockoutSettings
{
    private function __construct(
        public int $maxFailures,
        public int $minutes,
        public int $resetAfterMinutes,
    ) {}

    /**
     * Read and validate the settings from the config.
     *
     * @throws InvalidLockoutConfigurationException
     */
    public static function fromConfig(Repository $config): self
    {
        return new self(
            self::positive('max_failures', $config->get('authentication.lockout.max_failures', 10)),
            self::positive('minutes', $config->get('authentication.lockout.minutes', 15)),
            self::positive('reset_after_minutes', $config->get('authentication.lockout.reset_after_minutes', 1440)),
        );
    }

    /**
     * @throws InvalidLockoutConfigurationException
     */
    private static function positive(string $key, mixed $value): int
    {
        $number = match (true) {
            is_int($value) => $value,
            is_string($value) && ctype_digit($value) => (int) $value,
            default => null,
        };

        if ($number === null || $number < 1) {
            throw InvalidLockoutConfigurationException::notPositive($key, $value);
        }

        return $number;
    }
}
