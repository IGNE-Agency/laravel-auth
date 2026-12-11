<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens;

use Igne\Auth\EmailTokens\Models\EmailToken;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/**
 * The default implementation of the HasEmailTokens contract.
 */
trait InteractsWithEmailTokens
{
    /**
     * Get the user's emailed tokens, as the model in
     * "authentication.email_tokens.model".
     *
     * @return MorphMany<EmailToken, $this>
     */
    public function emailTokens(): MorphMany
    {
        $model = config()->string('authentication.email_tokens.model', EmailToken::class);

        if (! is_a($model, EmailToken::class, true)) {
            throw new LogicException("The email token model [{$model}] must extend [".EmailToken::class.'].');
        }

        return $this->morphMany($model, 'authenticatable');
    }
}
