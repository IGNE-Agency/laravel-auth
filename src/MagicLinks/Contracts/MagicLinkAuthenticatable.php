<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Contracts;

use Igne\Auth\MagicLinks\Models\MagicLink;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A user that can log in with an emailed code. The MagicLinkAuthenticatable
 * trait gives the default implementation. The model must be notifiable to
 * receive the codes.
 */
interface MagicLinkAuthenticatable extends Authenticatable
{
    /**
     * Determine whether the user can log in with an emailed code right now.
     */
    public function canAuthenticateWithMagicLink(): bool;

    /**
     * Get the emailed codes of the user.
     *
     * @return MorphMany<MagicLink, covariant Model>
     */
    public function magicLinks(): MorphMany;
}
