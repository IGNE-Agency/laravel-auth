<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Generators;

/**
 * Generates two-factor recovery codes. Swap it in a context's
 * "two_factor.recovery_codes.generator" option.
 */
interface RecoveryCodeGenerator
{
    /**
     * Generate a random code of the given number of characters, separators
     * not counted.
     */
    public function generate(int $length): string;
}
