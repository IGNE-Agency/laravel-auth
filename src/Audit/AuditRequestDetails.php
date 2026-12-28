<?php

declare(strict_types=1);

namespace Igne\Auth\Audit;

/**
 * What an audit entry records of the HTTP request it happened in.
 */
final readonly class AuditRequestDetails
{
    /**
     * @param  list<string>|null  $authMethods  the factors the user proved in the request
     * @param  string  $requestId  the same for every entry of one request
     */
    public function __construct(
        public string $channel,
        public ?array $authMethods,
        public ?string $ipAddress,
        public ?string $userAgent,
        public string $requestId,
    ) {}
}
