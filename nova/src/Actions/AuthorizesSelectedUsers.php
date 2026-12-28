<?php

declare(strict_types=1);

namespace Igne\Auth\Nova\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Lets a gate decide, per selected user, who may see and run an account
 * action.
 */
trait AuthorizesSelectedUsers
{
    /**
     * The gate is called with the admin and the target user.
     */
    abstract protected static function gate(): string;

    /**
     * @return class-string
     */
    abstract protected static function targetContract(): string;

    private function authorizeSelectedUsers(): void
    {
        // With one selected user, the gate decides for that user; otherwise an
        // unsaved user stands in, and canRun() decides per selected user.
        $this->canSee(static fn (NovaRequest $request): bool => static::allows($request, $request->findModel(static::selectedResourceId($request))));

        $this->canRun(static fn (Request $request, mixed $target): bool => static::allows($request, $target));
    }

    /**
     * Mirrors how Nova's action controller finds the one selected user.
     */
    private static function selectedResourceId(NovaRequest $request): int|string|null
    {
        $resources = $request->input('resources');
        $resourceId = \is_array($resources) && \count($resources) === 1 ? ($resources[0] ?? null) : null;

        return \is_int($resourceId) || \is_string($resourceId) ? $resourceId : null;
    }

    private static function allows(Request $request, mixed $target): bool
    {
        $user = $request->user();

        return $user instanceof Authenticatable
            && \is_object($target)
            && is_a($target, static::targetContract())
            && Gate::forUser($user)->allows(static::gate(), [$target]);
    }
}
