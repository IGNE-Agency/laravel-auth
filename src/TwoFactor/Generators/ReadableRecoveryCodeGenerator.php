<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Generators;

use LogicException;

/**
 * Generates recovery codes that fit on a small screen and are easy to copy
 * by hand, without characters that look alike. The two-factor lockout stops
 * guessing long before their length matters.
 */
final class ReadableRecoveryCodeGenerator implements RecoveryCodeGenerator
{
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTVWXYZ23456789';

    private const int MINIMUM_LENGTH = 8;

    /**
     * @throws LogicException when the length is too short to be safe
     */
    public function generate(int $length): string
    {
        if ($length < self::MINIMUM_LENGTH) {
            throw new LogicException('Recovery codes need at least '.self::MINIMUM_LENGTH." characters, not {$length}.");
        }

        $code = '';

        for ($position = 0; $position < $length; $position++) {
            $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        $firstHalf = (int) ceil($length / 2);

        return substr($code, 0, $firstHalf).'-'.substr($code, $firstHalf);
    }
}
