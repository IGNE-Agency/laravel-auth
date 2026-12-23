<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens\Actions;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\ConsumedEmailToken;
use Igne\Auth\EmailTokens\ConsumeEmailTokenResult;
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Igne\Auth\Feature;
use Igne\Auth\Lockout\Lockout;
use Igne\Auth\Lockout\LockoutMethod;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Date;
use LogicException;
use SensitiveParameter;

/**
 * Checks an emailed code or link token and uses its row up.
 *
 * Every step that changes the row is one conditional update checked on its
 * affected rows, so concurrent requests can't both use a token and can't
 * exceed a code's attempts.
 */
final class ConsumeEmailToken
{
    public function __construct(
        private readonly Repository $config,
        private readonly Contexts $contexts,
        private readonly Lockout $lockout,
    ) {}

    /**
     * Check a typed code against the user's newest unused token for the
     * purpose. A wrong code counts against the token and towards the
     * lockout; a correct one resets the lockout.
     */
    public function consumeCode(HasEmailTokens $user, EmailTokenPurpose $purpose, #[SensitiveParameter] string $code): ConsumeEmailTokenResult
    {
        if ($this->lockout->lockedUntil($user, LockoutMethod::EmailCode) !== null) {
            return ConsumeEmailTokenResult::Locked;
        }

        $emailToken = $this->newestUnusedCode($user, $purpose);

        if ($emailToken === null) {
            return ConsumeEmailTokenResult::NotFound;
        }

        if (! $this->reserveAttempt($emailToken)) {
            return $emailToken->attempts >= $this->maxAttempts()
                ? ConsumeEmailTokenResult::TooManyAttempts
                : ConsumeEmailTokenResult::NotFound;
        }

        if (! $emailToken->matchesCode($code)) {
            $this->lockout->recordFailure($user, LockoutMethod::EmailCode);

            return ConsumeEmailTokenResult::Incorrect;
        }

        if (! $this->markConsumed($emailToken)) {
            return ConsumeEmailTokenResult::NotFound;
        }

        $this->lockout->reset($user, LockoutMethod::EmailCode);

        return ConsumeEmailTokenResult::Ok;
    }

    /**
     * Use up the unused, unexpired token for the purpose with the given link
     * token, of a user of the given morph type. A link token is too long to
     * guess, so it has no attempts and works while typed codes are locked.
     *
     * @return EmailToken|null the used-up token, or null when none matches
     */
    public function consumeToken(EmailTokenPurpose $purpose, #[SensitiveParameter] string $token, string $authenticatableType): ?EmailToken
    {
        if (strlen($token) !== IssueEmailToken::TOKEN_LENGTH) {
            return null;
        }

        $emailToken = $this->model()::query()
            ->where('purpose', $purpose)
            ->where('authenticatable_type', $authenticatableType)
            ->whereIn('token_hash', EmailToken::hashesFor($token))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', Date::now())
            ->first();

        if ($emailToken === null || ! $this->markConsumed($emailToken)) {
            return null;
        }

        return $emailToken;
    }

    /**
     * Use up a link token of a user of the provider's model, and get the user
     * through the provider. Without an Eloquent provider no token matches.
     */
    public function consumeTokenOf(UserProvider $provider, EmailTokenPurpose $purpose, #[SensitiveParameter] string $token): ?ConsumedEmailToken
    {
        if (! $provider instanceof EloquentUserProvider) {
            return null;
        }

        $emailToken = $this->consumeToken($purpose, $token, $provider->createModel()->getMorphClass());
        $user = $emailToken === null ? null : $provider->retrieveById($emailToken->authenticatable_id);

        return $emailToken !== null && $user !== null ? new ConsumedEmailToken($emailToken, $user) : null;
    }

    private function newestUnusedCode(HasEmailTokens $user, EmailTokenPurpose $purpose): ?EmailToken
    {
        $relation = $user->emailTokens();

        $emailToken = $relation
            ->where('purpose', $purpose)
            ->whereNotNull('code_hash')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', Date::now())
            ->orderByDesc('created_at')
            ->orderByDesc($relation->getRelated()->getKeyName())
            ->first();

        return $emailToken instanceof EmailToken ? $emailToken : null;
    }

    /**
     * Count an attempt before the code is checked, unless the token is used
     * up, expired or out of attempts. Reserving first means concurrent
     * guesses each take an attempt, however they interleave.
     */
    private function reserveAttempt(EmailToken $emailToken): bool
    {
        $reserved = $emailToken->newQuery()
            ->whereKey($emailToken->getKey())
            ->whereNull('consumed_at')
            ->where('attempts', '<', $this->maxAttempts())
            ->where('expires_at', '>', Date::now())
            ->increment('attempts');

        if ($reserved !== 1) {
            $emailToken->refresh();

            return false;
        }

        return true;
    }

    /**
     * Use the token up, unless another request did so first or it lapsed in
     * the meantime.
     */
    private function markConsumed(EmailToken $emailToken): bool
    {
        $now = Date::now();

        $updated = $emailToken->newQuery()
            ->whereKey($emailToken->getKey())
            ->whereNull('consumed_at')
            ->where('expires_at', '>', $now)
            ->update(['consumed_at' => $now]);

        if ($updated !== 1) {
            return false;
        }

        $emailToken->consumed_at = $now;
        $emailToken->syncOriginalAttribute('consumed_at');

        return true;
    }

    private function maxAttempts(): int
    {
        return $this->contexts->current()->integerOption(Feature::MagicLink, 'code.max_attempts', 5);
    }

    /**
     * @return class-string<EmailToken>
     *
     * @throws LogicException
     */
    private function model(): string
    {
        $model = $this->config->string('authentication.email_tokens.model', EmailToken::class);

        if (! is_a($model, EmailToken::class, true)) {
            throw new LogicException("The email token model [{$model}] must extend [".EmailToken::class.'].');
        }

        return $model;
    }
}
