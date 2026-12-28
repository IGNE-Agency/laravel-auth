<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Generators;

interface RecoveryCodeGenerator
{
    /**
     * The length doesn't count separators.
     */
    public function generate(int $length): string;
}
