<?php

declare(strict_types=1);

namespace Igne\Auth\Exceptions;

use InvalidArgumentException;

/**
 * A setting in "config/authentication.php" has a value the package can't use.
 */
final class InvalidConfigurationException extends InvalidArgumentException
{
    /**
     * A device trust lifetime is not a number of days from 1 to the maximum.
     */
    public static function invalidDays(string $key, mixed $value, int $maxDays, bool $allowsSession): self
    {
        return new self(sprintf(
            'The [authentication.expiration.trusted_device.%s] setting must be %sa number of days from 1 to %d, %s given.',
            $key,
            $allowsSession ? '"session" or ' : '',
            $maxDays,
            (string) json_encode($value),
        ));
    }

    /**
     * A lockout setting is not a whole number of at least 1.
     */
    public static function notPositive(string $key, mixed $value): self
    {
        return new self(sprintf(
            'The [authentication.lockout.%s] setting must be a whole number of at least 1, %s given.',
            $key,
            (string) json_encode($value),
        ));
    }
}
