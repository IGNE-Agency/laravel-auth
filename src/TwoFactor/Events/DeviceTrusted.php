<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The device id is null when only the session is trusted.
 */
final class DeviceTrusted
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly ?string $deviceId,
        public readonly bool $remembered,
        public readonly ?CarbonInterface $expiresAt,
    ) {}
}
