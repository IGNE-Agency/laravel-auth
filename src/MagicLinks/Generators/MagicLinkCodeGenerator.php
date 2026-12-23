<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Generators;

/**
 * Generates the plain text of emailed codes. Swap it in
 * "authentication.features.magic_link.code.generator".
 */
interface MagicLinkCodeGenerator
{
    /**
     * Generate a random code of the given length.
     */
    public function generate(int $length): string;
}
