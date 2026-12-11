<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Models;

use Carbon\CarbonInterface;
use Igne\Auth\Suspension\Database\Factories\AccountSuspensionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Date;

/**
 * A suspension of an account: from its creation until "ends_at" (null for
 * no end) or until an admin lifts it. Rows are kept as the history. The
 * reason is for admins only; the user never sees it.
 *
 * @property string $id
 * @property string $authenticatable_type
 * @property int|string $authenticatable_id
 * @property string|null $reason
 * @property CarbonInterface|null $ends_at
 * @property CarbonInterface|null $lifted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['reason', 'ends_at'])]
#[UseFactory(AccountSuspensionFactory::class)]
class AccountSuspension extends Model
{
    /** @use HasFactory<AccountSuspensionFactory> */
    use HasFactory, HasUuids;

    /**
     * Get the suspended account.
     *
     * @return MorphTo<Model, $this>
     */
    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the admin who suspended the account, if one did.
     *
     * @return MorphTo<Model, $this>
     */
    public function suspendedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the admin who lifted the suspension, if one did.
     *
     * @return MorphTo<Model, $this>
     */
    public function liftedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Only the suspensions in force: not lifted and not ended.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('lifted_at')->where(static function (Builder $query): void {
            $query->whereNull('ends_at')->orWhere('ends_at', '>', Date::now());
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ends_at' => 'datetime',
            'lifted_at' => 'datetime',
        ];
    }
}
