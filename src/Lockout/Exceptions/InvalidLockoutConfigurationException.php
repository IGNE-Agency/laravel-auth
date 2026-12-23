<?php

declare(strict_types=1);

namespace Igne\Auth\Lockout\Exceptions;

use InvalidArgumentException;

/**
 * A lockout setting in "config/authentication.php" has a value the package
 * can't use.
 */
final class InvalidLockoutConfigurationException extends InvalidArgumentException
{
    /**
     * A setting that counts something is not a whole number of at least 1.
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
