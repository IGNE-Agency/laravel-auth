<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Contracts;

use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Illuminate\Contracts\Auth\MustVerifyEmail;

/**
 * A user that verifies their email address with a link the package emails. The
 * InteractsWithEmailVerification trait implements it.
 */
interface VerifiesEmail extends HasEmailTokens, MustVerifyEmail {}
