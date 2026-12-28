<?php

declare(strict_types=1);

namespace Igne\Auth\Sessions;

use Carbon\CarbonInterface;
use Igne\Auth\Http\Channel;

/**
 * A web session or access token a user is logged in with. Its id never holds
 * a raw session id or token.
 */
final readonly class ActiveSession
{
    public function __construct(
        public string $id,
        public Channel $type,
        public string $name,
        public ?string $ipAddress,
        public ?CarbonInterface $lastActiveAt,
        public bool $isCurrent,
    ) {}
}
