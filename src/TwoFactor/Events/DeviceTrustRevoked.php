<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor\Events;

use Illuminate\Contracts\Auth\Authenticatable;

final class DeviceTrustRevoked
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $deviceId,
        public readonly string $reason,
    ) {}
}
