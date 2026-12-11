<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens;

use Igne\Auth\EmailTokens\Models\EmailToken;
use SensitiveParameter;

/**
 * A token that was just issued, with the plain code and link token that only
 * exist until the mail is sent: the database keeps their hashes.
 */
final readonly class IssuedEmailToken
{
    public function __construct(
        public EmailToken $emailToken,
        #[SensitiveParameter] public ?string $code,
        #[SensitiveParameter] public ?string $token,
    ) {}
}
