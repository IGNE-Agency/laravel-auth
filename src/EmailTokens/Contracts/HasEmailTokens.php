<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens\Contracts;

use Igne\Auth\EmailTokens\Models\EmailToken;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A user the package can email codes and links to.
 */
interface HasEmailTokens extends Authenticatable
{
    /**
     * @return MorphMany<EmailToken, covariant Model>
     */
    public function emailTokens(): MorphMany;
}
