<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens\Models;

use Carbon\CarbonInterface;
use Igne\Auth\EmailTokens\Database\Factories\EmailTokenFactory;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Support\Facades\Date;
use SensitiveParameter;

/**
 * A secret the package emails a user: a short code to type, a long token for
 * a link, or both. Only HMACs keyed with the app key are stored, so a leaked
 * table reveals nothing usable. Using either secret uses the row up.
 *
 * @property string $id
 * @property string $authenticatable_type
 * @property int|string $authenticatable_id
 * @property EmailTokenPurpose $purpose
 * @property string|null $code_hash
 * @property string|null $token_hash
 * @property string|null $device_hash
 * @property string|null $email
 * @property int $attempts
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $consumed_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonInterface|null $two_factor_changed_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['purpose', 'code_hash', 'token_hash', 'device_hash', 'email', 'attempts', 'expires_at', 'consumed_at', 'ip_address', 'user_agent', 'two_factor_changed_at'])]
#[Hidden(['code_hash', 'token_hash', 'device_hash'])]
#[UseFactory(EmailTokenFactory::class)]
class EmailToken extends Model
{
    /** @use HasFactory<EmailTokenFactory> */
    use HasFactory, HasUuids, MassPrunable;

    /**
     * Get the hash that is stored for a code or token: an HMAC-SHA256 keyed
     * with the current app key.
     */
    public static function hashFor(#[SensitiveParameter] string $secret): string
    {
        return self::hashWithKey($secret, self::currentKey());
    }

    /**
     * Get the hashes a secret may be stored under: with the current app key
     * and every previous one ("app.previous_keys"), so rotating the key
     * doesn't break tokens that are on their way.
     *
     * @return list<string>
     */
    public static function hashesFor(#[SensitiveParameter] string $secret): array
    {
        return array_map(
            static fn (string $key): string => self::hashWithKey($secret, $key),
            [self::currentKey(), ...self::previousKeys()],
        );
    }

    /**
     * Get the user the token belongs to.
     *
     * @return MorphTo<Model, $this>
     */
    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Determine whether the given code is this token's code.
     */
    public function matchesCode(#[SensitiveParameter] string $code): bool
    {
        if ($this->code_hash === null) {
            return false;
        }

        foreach (self::hashesFor($code) as $hash) {
            if (hash_equals($this->code_hash, $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether the given device secret is the one of the device the
     * token was issued to. A token not bound to a device matches any.
     */
    public function matchesDevice(#[SensitiveParameter] ?string $deviceSecret): bool
    {
        if ($this->device_hash === null) {
            return true;
        }

        if ($deviceSecret === null) {
            return false;
        }

        foreach (self::hashesFor($deviceSecret) as $hash) {
            if (hash_equals($this->device_hash, $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the tokens that can be deleted: expired or used more than
     * "authentication.expiration.email_token.prune_after_days" ago.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $cutoff = Date::now()->subDays(config()->integer('authentication.expiration.email_token.prune_after_days', 1));

        return static::query()
            ->where('expires_at', '<', $cutoff)
            ->orWhere('consumed_at', '<', $cutoff);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => EmailTokenPurpose::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'two_factor_changed_at' => 'datetime',
        ];
    }

    private static function hashWithKey(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $key): string
    {
        return hash_hmac('sha256', $secret, $key);
    }

    private static function currentKey(): string
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new MissingAppKeyException;
        }

        return $key;
    }

    /**
     * @return list<string>
     */
    private static function previousKeys(): array
    {
        $keys = config('app.previous_keys', []);

        return array_values(array_filter(is_array($keys) ? $keys : [], static fn (mixed $key): bool => is_string($key) && $key !== ''));
    }
}
