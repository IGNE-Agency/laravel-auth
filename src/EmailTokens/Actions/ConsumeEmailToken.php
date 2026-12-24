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
use Igne\Auth\MagicLinks\Exceptions\MagicLinkOtherDeviceException;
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
     * lockout; a correct one resets the lockout. A token bound to a device
     * only takes codes typed on that device, with its secret.
     */
    public function consumeCode(
        HasEmailTokens $user,
        EmailTokenPurpose $purpose,
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] ?string $deviceSecret = null,
    ): ConsumeEmailTokenResult {
        if ($this->lockout->lockedUntil($user, LockoutMethod::EmailCode) !== null) {
            return ConsumeEmailTokenResult::Locked;
        }

        $emailToken = $this->newestUnusedCode($user, $purpose);

        if ($emailToken === null) {
            return ConsumeEmailTokenResult::NotFound;
        }

        if (! $emailToken->matchesDevice($deviceSecret)) {
            return ConsumeEmailTokenResult::OtherDevice;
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
     * Only magic links are bound to the device that asked for them. Opened on
     * another device, the token stays unused and the request is refused with
     * an answer that says so: whoever holds the token knows it is valid.
     *
     * @return EmailToken|null the used-up token, or null when none matches
     *
     * @throws MagicLinkOtherDeviceException
     */
    public function consumeToken(
        EmailTokenPurpose $purpose,
        #[SensitiveParameter] string $token,
        string $authenticatableType,
        #[SensitiveParameter] ?string $deviceSecret = null,
    ): ?EmailToken {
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

        if ($emailToken === null) {
            return null;
        }

        if (! $emailToken->matchesDevice($deviceSecret)) {
            throw new MagicLinkOtherDeviceException;
        }

        return $this->markConsumed($emailToken) ? $emailToken : null;
    }

    /**
     * Use up a link token of a user of the provider's model, and get the user
     * through the provider. Without an Eloquent provider no token matches.
     */
    public function consumeTokenOf(
        UserProvider $provider,
        EmailTokenPurpose $purpose,
        #[SensitiveParameter] string $token,
        #[SensitiveParameter] ?string $deviceSecret = null,
    ): ?ConsumedEmailToken {
        if (! $provider instanceof EloquentUserProvider) {
            return null;
        }

        $emailToken = $this->consumeToken($purpose, $token, $provider->createModel()->getMorphClass(), $deviceSecret);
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
