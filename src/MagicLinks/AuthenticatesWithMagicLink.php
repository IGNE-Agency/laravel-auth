<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\MagicLinks\Models\MagicLink;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/**
 * The default implementation of the MagicLinkAuthenticatable contract.
 */
trait AuthenticatesWithMagicLink
{
    /**
     * Determine whether the user can log in with an emailed code right now.
     * Override it to limit codes to some users, e.g. to users without a
     * password.
     */
    public function canAuthenticateWithMagicLink(): bool
    {
        return true;
    }

    /**
     * Get the emailed codes of the user, as the model in the current
     * context's "magic_link.model" option.
     *
     * @return MorphMany<MagicLink, $this>
     */
    public function magicLinks(): MorphMany
    {
        $model = Container::getInstance()->make(Contexts::class)->current()->stringOption(Feature::MagicLink, 'model', MagicLink::class);

        if (! is_a($model, MagicLink::class, true)) {
            throw new LogicException("The magic link model [{$model}] must extend [".MagicLink::class.'].');
        }

        return $this->morphMany($model, 'authenticatable');
    }
}
