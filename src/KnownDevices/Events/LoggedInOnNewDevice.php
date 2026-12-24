<?php

declare(strict_types=1);

namespace Igne\Auth\KnownDevices\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A user logged in on a device they didn't log in on before, or not since
 * their password last changed.
 */
final class LoggedInOnNewDevice
{
    public function __construct(
        public readonly Authenticatable $user,
        public readonly string $deviceName,
        public readonly CarbonInterface $loggedInAt,
    ) {}
}
