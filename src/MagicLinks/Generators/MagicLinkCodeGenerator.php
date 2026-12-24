<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Generators;

/**
 * Generates the plain text of emailed codes.
 */
interface MagicLinkCodeGenerator
{
    public function generate(int $length): string;
}
