<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens\Contracts;

use Igne\Auth\EmailTokens\Models\EmailToken;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A user the package can email codes and links to. The
 * InteractsWithEmailTokens trait implements it.
 */
interface HasEmailTokens extends Authenticatable
{
    /**
     * Get the user's emailed tokens.
     *
     * @return MorphMany<EmailToken, covariant Model>
     */
    public function emailTokens(): MorphMany;
}
