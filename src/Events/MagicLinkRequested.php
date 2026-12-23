<?php

declare(strict_types=1);

namespace Igne\Auth\Events;

use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * An emailed code was created and sent to a user. It is not fired for
 * requests that send nothing, such as one for an unknown email address.
 */
final class MagicLinkRequested
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly MagicLinkPurpose $purpose,
    ) {}
}
